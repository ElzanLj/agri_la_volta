<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Database\RowVersion;
use App\Domain\BusyException;
use App\Domain\StaleVersionException;
use App\Domain\Money;
use App\Domain\StateException;
use App\Domain\ValidationException;
use App\Domain\WarningsException;
use App\Http\Admin\ErrorMessages;
use App\Http\Admin\Flash;
use App\Http\Admin\Labels;
use App\Http\Request;
use App\Http\Response;
use App\Service\PricingConfigService;
use DateTimeImmutable;
use DateTimeZone;

/** Price list editor: rate periods and charge rules. All writes go through PricingConfigService. */
final class PricingController extends BasePage
{
    public function index(Request $request): Response
    {
        $queries = $this->queries();
        $apartments = $queries->apartments();
        if ($apartments === []) {
            return $this->notFound();
        }

        $wanted = $request->query('appartamento');
        $selected = $apartments[0];
        foreach ($apartments as $apartment) {
            if ((string) $apartment['id'] === $wanted) {
                $selected = $apartment;
            }
        }

        $today = $this->today();
        $horizon = (new DateTimeImmutable($today, new DateTimeZone('UTC')))->modify('+12 months')->format('Y-m-d');

        return $this->render('admin/pricing/index', [
            'title' => 'Listino prezzi',
            'apartments' => $apartments,
            'selected' => $selected,
            'rates' => $queries->ratesOf((int) $selected['id']),
            'rules' => $queries->rulesOf((int) $selected['id']),
            'gaps' => (new PricingConfigService($this->app->db()))->coverageGaps((int) $selected['id'], $today, $horizon),
            'apartmentNames' => array_column($apartments, 'name', 'id'),
            'stacking' => (new PricingConfigService($this->app->db()))->stackingPairs((int) $selected['id']),
        ]);
    }

    // === Rate periods ========================================================

    public function rateNew(Request $request): Response
    {
        $apartmentId = $this->apartmentFromQuery($request);
        return $this->rateForm(null, ['apartment_id' => (string) $apartmentId, 'is_active' => '1'], [], 200);
    }

    public function rateCreate(Request $request): Response
    {
        $values = $this->rateValues($request);
        $input = $this->rateInput($values);

        try {
            (new PricingConfigService($this->app->db()))->createRate($input, $request->input('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            return $this->rateForm(null, $values, [], 409, null, 1, false, $this->warningTexts($e));
        } catch (ValidationException $e) {
            return $this->rateForm(null, $values, $this->rateErrors($e), 422);
        } catch (StateException $e) {
            return $this->rateForm(null, $values, ['apartment_id' => ErrorMessages::forCode($e->reason)], 422);
        } catch (BusyException) {
            return $this->rateForm(null, $values, [], 503, 'Il sistema è occupato: riprova tra qualche istante.');
        }

        Flash::ok('Tariffa creata.');
        return $this->redirect('/admin/listino?appartamento=' . urlencode($values['apartment_id']));
    }

    /** @param array<string, string> $params */
    public function rateEdit(Request $request, array $params): Response
    {
        $id = $this->id($params);
        $row = $id === null ? null : $this->queries()->rate($id);
        if ($row === null) {
            return $this->notFound();
        }
        return $this->rateForm((int) $row['id'], [
            'apartment_id' => (string) $row['apartment_id'],
            'label_it' => (string) $row['label'],
            'label_en' => (string) ($row['label_en'] ?? ''),
            'start_date' => (string) $row['start_date'],
            'end_date' => (string) $row['end_date'],
            'nightly_rate' => Money::plain((int) $row['nightly_rate_cents']),
            'min_nights' => $row['min_nights'] === null ? '' : (string) $row['min_nights'],
            'is_active' => (string) (int) $row['is_active'],
        ], [], 200, null, (int) $row['row_version']);
    }

    /** @param array<string, string> $params */
    public function rateUpdate(Request $request, array $params): Response
    {
        $id = $this->id($params);
        $row = $id === null ? null : $this->queries()->rate($id);
        if ($row === null) {
            return $this->notFound();
        }

        $values = $this->rateValues($request) + [];
        $values['apartment_id'] = (string) $row['apartment_id'];

        $version = RowVersion::parse($request->rawInput(RowVersion::FIELD));
        try {
            (new PricingConfigService($this->app->db()))->updateRate((int) $row['id'], $this->rateInput($values), $version, $request->input('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            return $this->rateForm((int) $row['id'], $values, [], 409, null, $version, false, $this->warningTexts($e));
        } catch (StaleVersionException) {
            return $this->rateForm((int) $row['id'], $values, [], 409, self::STALE, $version, true);
        } catch (ValidationException $e) {
            return $this->rateForm((int) $row['id'], $values, $this->rateErrors($e), 422, null, $version);
        } catch (StateException $e) {
            Flash::error(ErrorMessages::forCode($e->reason));
            return $this->redirect('/admin/listino');
        } catch (BusyException) {
            return $this->rateForm((int) $row['id'], $values, [], 503, 'Il sistema è occupato: riprova tra qualche istante.', $version);
        }

        Flash::ok('Tariffa aggiornata.');
        return $this->redirect('/admin/listino?appartamento=' . $row['apartment_id']);
    }

    /** @param array<string, string> $params */
    public function rateDelete(Request $request, array $params): Response
    {
        $id = $this->id($params);
        $row = $id === null ? null : $this->queries()->rate($id);
        if ($row === null) {
            return $this->notFound();
        }
        return $this->attempt(
            fn () => (new PricingConfigService($this->app->db()))->deleteRate((int) $row['id']),
            'Tariffa eliminata.',
            '/admin/listino?appartamento=' . $row['apartment_id'],
            '/admin/listino?appartamento=' . $row['apartment_id'],
        );
    }

    /** Copy periods to other apartments, or one year later (POST; a form of the price list page). */
    public function copyRates(Request $request): Response
    {
        $from = $this->id(['id' => $request->input('from')]);
        $back = '/admin/listino' . ($from !== null ? '?appartamento=' . $from : '');
        if ($from === null || $this->queries()->apartment($from) === null) {
            return $this->notFound();
        }
        $rateIds = array_map('intval', array_filter($request->inputList('rates'), static fn (string $v): bool => preg_match('/^[1-9]\d{0,9}$/', $v) === 1));
        $service = new PricingConfigService($this->app->db());
        try {
            if ($request->input('mode') === 'next_year') {
                $result = $service->copyRatesToLaterYear($from, $rateIds, 1);
                $where = 'all\'anno successivo';
            } else {
                $targets = array_map('intval', array_filter($request->inputList('to'), static fn (string $v): bool => preg_match('/^[1-9]\d{0,9}$/', $v) === 1));
                $result = $service->copyRatesToApartments($from, $rateIds, $targets);
                $where = 'sugli altri appartamenti scelti';
            }
        } catch (ValidationException $e) {
            Flash::error(implode(' ', ErrorMessages::forFields($e->errors())));
            return $this->redirect($back);
        } catch (StateException $e) {
            Flash::error(ErrorMessages::forCode($e->reason));
            return $this->redirect($back);
        } catch (BusyException) {
            Flash::error('Il sistema è occupato: riprova tra qualche istante.');
            return $this->redirect($back);
        }

        Flash::ok($result['created'] === 0 ? 'Non è stato copiato nulla.' : 'Periodi copiati ' . $where . ': ' . $result['created'] . '.');
        if ($result['skipped'] !== []) {
            Flash::warning('Non copiati perché in quelle date c\'è già una tariffa attiva: ' . implode('; ', array_map(
                static fn (array $s): string => $s['apartment'] . ' — «' . $s['label'] . '» dal ' . Labels::date($s['start_date']) . ' al ' . Labels::date($s['end_date']),
                $result['skipped'],
            )) . '. Quello che c\'era non è stato cambiato.');
        }
        return $this->redirect($back);
    }

    // === Charge rules ========================================================

    public function ruleNew(Request $request): Response
    {
        return $this->ruleForm(null, ['apartment_id' => $request->query('appartamento'), 'is_active' => '1', 'free_units' => '0', 'sort_order' => '0'], [], 200);
    }

    public function ruleCreate(Request $request): Response
    {
        $values = $this->ruleValues($request);

        $service = new PricingConfigService($this->app->db());
        try {
            $ruleId = $service->createRule($this->ruleInput($values), $request->input('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            return $this->ruleForm(null, $values, [], 409, null, 1, false, $this->warningTexts($e));
        } catch (ValidationException $e) {
            return $this->ruleForm(null, $values, $this->ruleErrors($e), 422);
        } catch (StateException $e) {
            return $this->ruleForm(null, $values, ['apartment_id' => ErrorMessages::forCode($e->reason)], 422);
        } catch (BusyException) {
            return $this->ruleForm(null, $values, [], 503, 'Il sistema è occupato: riprova tra qualche istante.');
        }

        Flash::ok('Regola creata.');
        $this->flashStacking($service, $ruleId);
        return $this->redirect('/admin/listino' . ($values['apartment_id'] !== '' ? '?appartamento=' . urlencode($values['apartment_id']) : ''));
    }

    /** @param array<string, string> $params */
    public function ruleEdit(Request $request, array $params): Response
    {
        $id = $this->id($params);
        $row = $id === null ? null : $this->queries()->rule($id);
        if ($row === null) {
            return $this->notFound();
        }
        return $this->ruleForm((int) $row['id'], [
            'apartment_id' => $row['apartment_id'] === null ? '' : (string) $row['apartment_id'],
            'applies_to' => (string) $row['applies_to'],
            'charge_basis' => (string) $row['charge_basis'],
            'free_units' => (string) $row['free_units'],
            'amount' => Money::plain((int) $row['amount_cents']),
            'valid_from' => (string) ($row['valid_from'] ?? ''),
            'valid_to' => (string) ($row['valid_to'] ?? ''),
            'sort_order' => (string) $row['sort_order'],
            'label_it' => (string) $row['label_it'],
            'label_en' => (string) ($row['label_en'] ?? ''),
            'is_active' => (string) (int) $row['is_active'],
        ], [], 200, null, (int) $row['row_version']);
    }

    /** @param array<string, string> $params */
    public function ruleUpdate(Request $request, array $params): Response
    {
        $id = $this->id($params);
        $row = $id === null ? null : $this->queries()->rule($id);
        if ($row === null) {
            return $this->notFound();
        }

        $values = $this->ruleValues($request);

        $version = RowVersion::parse($request->rawInput(RowVersion::FIELD));
        $service = new PricingConfigService($this->app->db());
        try {
            $service->updateRule((int) $row['id'], $this->ruleInput($values), $version, $request->input('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            return $this->ruleForm((int) $row['id'], $values, [], 409, null, $version, false, $this->warningTexts($e));
        } catch (StaleVersionException) {
            return $this->ruleForm((int) $row['id'], $values, [], 409, self::STALE, $version, true);
        } catch (ValidationException $e) {
            return $this->ruleForm((int) $row['id'], $values, $this->ruleErrors($e), 422, null, $version);
        } catch (StateException $e) {
            return $this->ruleForm((int) $row['id'], $values, ['apartment_id' => ErrorMessages::forCode($e->reason)], 422, null, $version);
        } catch (BusyException) {
            return $this->ruleForm((int) $row['id'], $values, [], 503, 'Il sistema è occupato: riprova tra qualche istante.', $version);
        }

        Flash::ok('Regola aggiornata.');
        $this->flashStacking($service, (int) $row['id']);
        return $this->redirect('/admin/listino' . ($values['apartment_id'] !== '' ? '?appartamento=' . urlencode($values['apartment_id']) : ''));
    }

    /** @param array<string, string> $params */
    public function ruleDelete(Request $request, array $params): Response
    {
        $id = $this->id($params);
        $row = $id === null ? null : $this->queries()->rule($id);
        if ($row === null) {
            return $this->notFound();
        }
        $back = '/admin/listino' . ($row['apartment_id'] !== null ? '?appartamento=' . $row['apartment_id'] : '');
        return $this->attempt(
            fn () => (new PricingConfigService($this->app->db()))->deleteRule((int) $row['id']),
            'Regola eliminata.',
            $back,
            $back,
        );
    }

    // === Form plumbing ===========================================================

    private function apartmentFromQuery(Request $request): int
    {
        $wanted = $request->query('appartamento');
        $apartments = $this->queries()->apartments();
        foreach ($apartments as $apartment) {
            if ((string) $apartment['id'] === $wanted) {
                return (int) $apartment['id'];
            }
        }
        return (int) ($apartments[0]['id'] ?? 0);
    }

    /** @return array<string, string> */
    private function rateValues(Request $request): array
    {
        $values = [];
        foreach (['apartment_id', 'label_it', 'label_en', 'start_date', 'end_date', 'nightly_rate', 'min_nights'] as $field) {
            $values[$field] = $request->input($field);
        }
        $values['is_active'] = $request->input('is_active') === '1' ? '1' : '0';
        return $values;
    }

    /**
     * @param array<string, string> $values
     * @return array<string, mixed>
     */
    private function rateInput(array $values): array
    {
        return [
            'apartment_id' => $values['apartment_id'],
            'label_it' => $values['label_it'],
            'label_en' => $values['label_en'],
            'start_date' => $values['start_date'],
            'end_date' => $values['end_date'],
            // An unparsable amount is passed as text so the service reports invalid_amount.
            'nightly_rate_cents' => Money::parse($values['nightly_rate']) ?? 'invalid',
            'min_nights' => $values['min_nights'],
            'is_active' => $values['is_active'] === '1',
        ];
    }

    /** @return array<string, string> */
    private function rateErrors(ValidationException $e): array
    {
        $errors = ErrorMessages::forFields($e->errors());
        if (isset($errors['nightly_rate_cents'])) {
            $errors['nightly_rate'] = $errors['nightly_rate_cents'];
        }
        return $errors;
    }

    /** @return array<string, string> */
    private function ruleValues(Request $request): array
    {
        $values = [];
        foreach (['apartment_id', 'applies_to', 'charge_basis', 'free_units', 'amount', 'valid_from', 'valid_to', 'sort_order', 'label_it', 'label_en'] as $field) {
            $values[$field] = $request->input($field);
        }
        foreach (['free_units', 'sort_order'] as $number) {
            if (trim($values[$number]) === '') {
                $values[$number] = '0';
            }
        }
        $values['is_active'] = $request->input('is_active') === '1' ? '1' : '0';
        return $values;
    }

    /**
     * @param array<string, string> $values
     * @return array<string, mixed>
     */
    private function ruleInput(array $values): array
    {
        return [
            'apartment_id' => $values['apartment_id'],
            'applies_to' => $values['applies_to'],
            'charge_basis' => $values['charge_basis'],
            'free_units' => $values['free_units'],
            'amount_cents' => Money::parse($values['amount']) ?? 'invalid',
            'valid_from' => $values['valid_from'],
            'valid_to' => $values['valid_to'],
            'sort_order' => $values['sort_order'],
            'label_it' => $values['label_it'],
            'label_en' => $values['label_en'],
            'is_active' => $values['is_active'] === '1',
        ];
    }

    /** @return array<string, string> */
    private function ruleErrors(ValidationException $e): array
    {
        $errors = ErrorMessages::forFields($e->errors());
        if (isset($errors['amount_cents'])) {
            $errors['amount'] = $errors['amount_cents'];
        }
        return $errors;
    }

    private const STALE = 'Qualcun altro ha modificato questa voce mentre la stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).';

    /** @return array<string, string> the warnings of a WarningsException as messages, by field */
    private function warningTexts(WarningsException $e): array
    {
        $texts = [];
        foreach ($e->warnings() as $field => $code) {
            $texts[$field] = ErrorMessages::warning($code, $e->context());
        }
        return $texts;
    }

    /** After saving a rule: says which active rules it ADDS UP to (they are not wrong, but the guest pays both). */
    private function flashStacking(PricingConfigService $service, int $ruleId): void
    {
        $names = array_map(static fn (array $other): string => '«' . $other['label_it'] . '»', $service->stackingWith($ruleId));
        if ($names !== []) {
            Flash::warning('Questa regola si somma a ' . implode(', ', $names) . ': per le stesse date il cliente paga entrambe. Se non è quello che volevi, correggi o disattiva una delle due. Nel listino trovi l\'elenco delle regole che si sommano.');
        }
    }

    /** @param array<string, string> $values @param array<string, string> $errors @param array<string, string> $warnings by field: unusual but allowed ("save anyway") */
    private function rateForm(?int $id, array $values, array $errors, int $status, ?string $notice = null, int $version = 1, bool $stale = false, array $warnings = []): Response
    {
        return $this->render('admin/pricing/rate_form', [
            'title' => $id === null ? 'Nuova tariffa' : 'Modifica tariffa',
            'id' => $id,
            'values' => $values,
            'errors' => $errors,
            'notice' => $notice,
            'version' => $version,
            'stale' => $stale,
            'warnings' => $warnings,
            'apartments' => $this->queries()->apartments(),
        ], $status);
    }

    /** @param array<string, string> $values @param array<string, string> $errors @param array<string, string> $warnings by field */
    private function ruleForm(?int $id, array $values, array $errors, int $status, ?string $notice = null, int $version = 1, bool $stale = false, array $warnings = []): Response
    {
        return $this->render('admin/pricing/rule_form', [
            'title' => $id === null ? 'Nuova regola' : 'Modifica regola',
            'id' => $id,
            'values' => $values,
            'errors' => $errors,
            'notice' => $notice,
            'version' => $version,
            'stale' => $stale,
            'warnings' => $warnings,
            'apartments' => $this->queries()->apartments(),
        ], $status);
    }
}
