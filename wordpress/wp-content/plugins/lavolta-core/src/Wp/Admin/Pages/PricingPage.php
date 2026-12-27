<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use DateTimeImmutable;
use DateTimeZone;
use LaVolta\Admin\ErrorMessages;
use LaVolta\Admin\Labels;
use LaVolta\Database\RowVersion;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\Money;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Domain\WarningsException;
use LaVolta\Service\PricingConfigService;
use LaVolta\Support\BusinessDay;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Plugin;

/**
 * The price list of one apartment: rate periods, charge rules, dates without a rate, rules that add up and the copy
 * of periods. Screens: view=nuova-tariffa|tariffa|nuova-regola|regola. All writes go through PricingConfigService.
 */
final class PricingPage extends RecordPage
{
    private const RATE_FIELDS = ['apartment_id', 'label_it', 'label_en', 'start_date', 'end_date', 'nightly_rate', 'min_nights'];
    private const RULE_FIELDS = ['apartment_id', 'applies_to', 'charge_basis', 'free_units', 'amount', 'valid_from', 'valid_to', 'sort_order', 'label_it', 'label_en'];

    public function slug(): string
    {
        return AdminUrl::slug('listino');
    }

    public function title(): string
    {
        return __('Listino prezzi', 'lavolta');
    }

    protected function prepare(): void
    {
        $view = Input::query('view');
        if (!$this->hasId()) {
            match ($view) {
                '' => $this->index(),
                'nuova-tariffa' => $this->newRate(),
                'nuova-regola' => $this->ruleForm(null, ['apartment_id' => Input::query('appartamento'), 'is_active' => '1', 'free_units' => '0', 'sort_order' => '0']),
                default => $this->notFound(),
            };
            return;
        }
        match ($view) {
            'tariffa' => $this->editRate(),
            'regola' => $this->editRule(),
            default => $this->notFound(),
        };
    }

    protected function handlePost(): void
    {
        $id = $this->id() ?? 0;
        switch (Input::post('lavolta_form')) {
            case 'rate_create':
                $this->verifyPost('rate_create');
                $this->createRate();
                return;
            case 'rate_update':
                $this->verifyPost('rate_update', $id);
                $this->updateRate();
                return;
            case 'rate_delete':
                $this->verifyPost('rate_delete', $id);
                $this->deleteRate();
                return;
            case 'rule_create':
                $this->verifyPost('rule_create');
                $this->createRule();
                return;
            case 'rule_update':
                $this->verifyPost('rule_update', $id);
                $this->updateRule();
                return;
            case 'rule_delete':
                $this->verifyPost('rule_delete', $id);
                $this->deleteRule();
                return;
            case 'rates_copy':
                // The source is the apartment of the address, the one the nonce is bound to.
                $from = self::positiveId(Input::query('appartamento')) ?? 0;
                $this->verifyPost('rates_copy', $from);
                $this->copyRates($from);
                return;
            default:
                $this->refuse();
        }
    }

    // === Price list ==============================================================

    private function index(): void
    {
        $queries = $this->queries();
        $apartments = $queries->apartments();
        if ($apartments === []) {
            $this->notFound();
            return;
        }
        $selected = $this->selectedApartment($apartments);
        $id = (int) $selected['id'];
        $service = $this->service();
        $today = BusinessDay::today();
        $horizon = (new DateTimeImmutable($today, new DateTimeZone('UTC')))->modify('+12 months')->format('Y-m-d');

        $this->show('pricing/index', $this->title(), [
            'apartments' => $apartments,
            'selected' => $selected,
            'rates' => $queries->ratesOf($id),
            'rules' => $queries->rulesOf($id),
            'gaps' => $service->coverageGaps($id, $today, $horizon),
            'apartmentNames' => array_column($apartments, 'name', 'id'),
            'stacking' => $service->stackingPairs($id),
        ]);
    }

    /**
     * The apartment of the address, otherwise the first one.
     *
     * @param non-empty-list<array<string, mixed>> $apartments
     * @return array<string, mixed>
     */
    private function selectedApartment(array $apartments): array
    {
        $wanted = Input::query('appartamento');
        foreach ($apartments as $apartment) {
            if ((string) $apartment['id'] === $wanted) {
                return $apartment;
            }
        }
        return $apartments[0];
    }

    // === Rate periods ============================================================

    private function newRate(): void
    {
        $apartments = $this->queries()->apartments();
        $apartmentId = $apartments === [] ? 0 : (int) $this->selectedApartment($apartments)['id'];
        $this->rateForm(null, ['apartment_id' => (string) $apartmentId, 'is_active' => '1']);
    }

    private function editRate(): void
    {
        $row = $this->rateRow();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $this->rateForm((int) $row['id'], [
            'apartment_id' => (string) $row['apartment_id'],
            'label_it' => (string) $row['label'],
            'label_en' => (string) ($row['label_en'] ?? ''),
            'start_date' => (string) $row['start_date'],
            'end_date' => (string) $row['end_date'],
            'nightly_rate' => Money::plain((int) $row['nightly_rate_cents']),
            'min_nights' => $row['min_nights'] === null ? '' : (string) $row['min_nights'],
            'is_active' => (string) (int) $row['is_active'],
        ], version: (int) $row['row_version']);
    }

    private function createRate(): void
    {
        $values = self::rateValues();

        try {
            $this->service()->createRate(self::rateInput($values), Input::post('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            $this->rateForm(null, $values, status: 409, warnings: self::warningTexts($e));
            return;
        } catch (ValidationException $e) {
            $this->rateForm(null, $values, self::fieldErrors($e, 'nightly_rate_cents', 'nightly_rate'), 422);
            return;
        } catch (StateException $e) {
            $this->rateForm(null, $values, ['apartment_id' => ErrorMessages::forCode($e->reason)], 422);
            return;
        } catch (BusyException) {
            $this->rateForm(null, $values, status: 409, notice: self::busyMessage());
            return;
        }

        Flash::ok(__('Tariffa creata.', 'lavolta'));
        $this->redirect(self::listUrl($values['apartment_id']));
    }

    private function updateRate(): void
    {
        $row = $this->rateRow();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $id = (int) $row['id'];
        $values = self::rateValues();
        $values['apartment_id'] = (string) $row['apartment_id'];
        // Never null: a form without a version is refused as a stale one (0).
        $version = RowVersion::parse(Input::post(RowVersion::FIELD));

        try {
            $this->service()->updateRate($id, self::rateInput($values), $version, Input::post('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            $this->rateForm($id, $values, status: 409, version: $version, warnings: self::warningTexts($e));
            return;
        } catch (StaleVersionException) {
            $this->rateForm($id, $values, status: 409, notice: self::staleMessage(), version: $version, stale: true);
            return;
        } catch (ValidationException $e) {
            $this->rateForm($id, $values, self::fieldErrors($e, 'nightly_rate_cents', 'nightly_rate'), 422, version: $version);
            return;
        } catch (StateException $e) {
            Flash::error(ErrorMessages::forCode($e->reason));
            $this->redirect(AdminUrl::page('listino'));
        } catch (BusyException) {
            $this->rateForm($id, $values, status: 409, notice: self::busyMessage(), version: $version);
            return;
        }

        Flash::ok(__('Tariffa aggiornata.', 'lavolta'));
        $this->redirect(self::listUrl($values['apartment_id']));
    }

    private function deleteRate(): void
    {
        $row = $this->rateRow();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $back = self::listUrl((string) $row['apartment_id']);
        $this->attempt(
            fn () => $this->service()->deleteRate((int) $row['id']),
            static fn (): string => __('Tariffa eliminata.', 'lavolta'),
            static fn (): string => $back,
            $back,
        );
    }

    /** @return array<string, mixed>|null */
    private function rateRow(): ?array
    {
        $id = $this->id();
        return $id === null ? null : $this->queries()->rate($id);
    }

    // === Copying periods =========================================================

    /** Copy periods to other apartments, or one year later. */
    private function copyRates(int $from): void
    {
        if ($from === 0 || $this->queries()->apartment($from) === null) {
            $this->notFound();
            return;
        }
        $back = self::listUrl((string) $from);
        $rateIds = self::ids(Input::postList('rates'));
        $nextYear = Input::post('mode') === 'next_year';

        $this->attempt(
            fn () => $nextYear
                ? $this->service()->copyRatesToLaterYear($from, $rateIds, 1)
                : $this->service()->copyRatesToApartments($from, $rateIds, self::ids(Input::postList('to'))),
            static fn (array $result): string => match (true) {
                $result['created'] === 0 => __('Non è stato copiato nulla.', 'lavolta'),
                $nextYear => sprintf(__('Periodi copiati all\'anno successivo: %d.', 'lavolta'), $result['created']),
                default => sprintf(__('Periodi copiati sugli altri appartamenti scelti: %d.', 'lavolta'), $result['created']),
            },
            // Called after the message of success: what was skipped is said below it.
            static function (array $result) use ($back): string {
                self::flashSkipped($result['skipped']);
                return $back;
            },
            $back,
        );
    }

    /** @param list<array{apartment: string, label: string, start_date: string, end_date: string}> $skipped */
    private static function flashSkipped(array $skipped): void
    {
        if ($skipped === []) {
            return;
        }
        Flash::warning(sprintf(
            __('Non copiati perché in quelle date c\'è già una tariffa attiva: %s. Quello che c\'era non è stato cambiato.', 'lavolta'),
            implode('; ', array_map(
                static fn (array $s): string => sprintf(__('%1$s — «%2$s» dal %3$s al %4$s', 'lavolta'), $s['apartment'], $s['label'], Labels::date($s['start_date']), Labels::date($s['end_date'])),
                $skipped,
            )),
        ));
    }

    // === Charge rules ============================================================

    private function editRule(): void
    {
        $row = $this->ruleRow();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $this->ruleForm((int) $row['id'], [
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
        ], version: (int) $row['row_version']);
    }

    private function createRule(): void
    {
        $values = self::ruleValues();
        $service = $this->service();

        try {
            $ruleId = $service->createRule(self::ruleInput($values), Input::post('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            $this->ruleForm(null, $values, status: 409, warnings: self::warningTexts($e));
            return;
        } catch (ValidationException $e) {
            $this->ruleForm(null, $values, self::fieldErrors($e, 'amount_cents', 'amount'), 422);
            return;
        } catch (StateException $e) {
            $this->ruleForm(null, $values, ['apartment_id' => ErrorMessages::forCode($e->reason)], 422);
            return;
        } catch (BusyException) {
            $this->ruleForm(null, $values, status: 409, notice: self::busyMessage());
            return;
        }

        Flash::ok(__('Regola creata.', 'lavolta'));
        self::flashStacking($service, $ruleId);
        $this->redirect(self::listUrl($values['apartment_id']));
    }

    private function updateRule(): void
    {
        $row = $this->ruleRow();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $id = (int) $row['id'];
        $values = self::ruleValues();
        // Never null: a form without a version is refused as a stale one (0).
        $version = RowVersion::parse(Input::post(RowVersion::FIELD));
        $service = $this->service();

        try {
            $service->updateRule($id, self::ruleInput($values), $version, Input::post('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            $this->ruleForm($id, $values, status: 409, version: $version, warnings: self::warningTexts($e));
            return;
        } catch (StaleVersionException) {
            $this->ruleForm($id, $values, status: 409, notice: self::staleMessage(), version: $version, stale: true);
            return;
        } catch (ValidationException $e) {
            $this->ruleForm($id, $values, self::fieldErrors($e, 'amount_cents', 'amount'), 422, version: $version);
            return;
        } catch (StateException $e) {
            $this->ruleForm($id, $values, ['apartment_id' => ErrorMessages::forCode($e->reason)], 422, version: $version);
            return;
        } catch (BusyException) {
            $this->ruleForm($id, $values, status: 409, notice: self::busyMessage(), version: $version);
            return;
        }

        Flash::ok(__('Regola aggiornata.', 'lavolta'));
        self::flashStacking($service, $id);
        $this->redirect(self::listUrl($values['apartment_id']));
    }

    private function deleteRule(): void
    {
        $row = $this->ruleRow();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $back = self::listUrl((string) ($row['apartment_id'] ?? ''));
        $this->attempt(
            fn () => $this->service()->deleteRule((int) $row['id']),
            static fn (): string => __('Regola eliminata.', 'lavolta'),
            static fn (): string => $back,
            $back,
        );
    }

    /** @return array<string, mixed>|null */
    private function ruleRow(): ?array
    {
        $id = $this->id();
        return $id === null ? null : $this->queries()->rule($id);
    }

    /** After saving a rule: says which active rules it ADDS UP to (they are not wrong, but the guest pays both). */
    private static function flashStacking(PricingConfigService $service, int $ruleId): void
    {
        $names = array_map(static fn (array $other): string => '«' . $other['label_it'] . '»', $service->stackingWith($ruleId));
        if ($names !== []) {
            Flash::warning(sprintf(__('Questa regola si somma a %s: per le stesse date il cliente paga entrambe. Se non è quello che volevi, correggi o disattiva una delle due. Nel listino trovi l\'elenco delle regole che si sommano.', 'lavolta'), implode(', ', $names)));
        }
    }

    // === Form plumbing ===========================================================

    private function service(): PricingConfigService
    {
        return new PricingConfigService(Plugin::app()->db());
    }

    /** The price list of an apartment; without one, of the first. */
    private static function listUrl(string $apartmentId): string
    {
        return AdminUrl::page('listino', $apartmentId === '' ? [] : ['appartamento' => $apartmentId]);
    }

    private static function positiveId(string $value): ?int
    {
        return preg_match('/^[1-9]\d{0,9}\z/', $value) === 1 ? (int) $value : null;
    }

    /**
     * @param list<string> $values
     * @return list<int> the positive integers among the values
     */
    private static function ids(array $values): array
    {
        return array_values(array_filter(array_map(self::positiveId(...), $values)));
    }

    /** @return array<string, string> */
    private static function rateValues(): array
    {
        $values = [];
        foreach (self::RATE_FIELDS as $field) {
            $values[$field] = Input::post($field);
        }
        $values['is_active'] = Input::post('is_active') === '1' ? '1' : '0';
        return $values;
    }

    /**
     * @param array<string, string> $values
     * @return array<string, mixed>
     */
    private static function rateInput(array $values): array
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
    private static function ruleValues(): array
    {
        $values = [];
        foreach (self::RULE_FIELDS as $field) {
            $values[$field] = Input::post($field);
        }
        foreach (['free_units', 'sort_order'] as $number) {
            if ($values[$number] === '') {
                $values[$number] = '0';
            }
        }
        $values['is_active'] = Input::post('is_active') === '1' ? '1' : '0';
        return $values;
    }

    /**
     * @param array<string, string> $values
     * @return array<string, mixed>
     */
    private static function ruleInput(array $values): array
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

    /** @return array<string, string> field => message, the amount under the name of its field */
    private static function fieldErrors(ValidationException $e, string $serviceField, string $formField): array
    {
        $errors = ErrorMessages::forFields($e->errors());
        if (isset($errors[$serviceField])) {
            $errors[$formField] = $errors[$serviceField];
        }
        return $errors;
    }

    /** @return array<string, string> the warnings of a WarningsException as messages, by field */
    private static function warningTexts(WarningsException $e): array
    {
        $texts = [];
        foreach ($e->warnings() as $field => $code) {
            $texts[$field] = ErrorMessages::warning($code, $e->context());
        }
        return $texts;
    }

    private static function staleMessage(): string
    {
        return __('Qualcun altro ha modificato questa voce mentre la stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).', 'lavolta');
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string> $warnings by field: unusual but allowed ("save anyway")
     */
    private function rateForm(?int $id, array $values, array $errors = [], int $status = 200, ?string $notice = null, int $version = 1, bool $stale = false, array $warnings = []): void
    {
        $this->show('pricing/rate_form', $id === null ? __('Nuova tariffa', 'lavolta') : __('Modifica tariffa', 'lavolta'), [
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

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string> $warnings by field
     */
    private function ruleForm(?int $id, array $values, array $errors = [], int $status = 200, ?string $notice = null, int $version = 1, bool $stale = false, array $warnings = []): void
    {
        $this->show('pricing/rule_form', $id === null ? __('Nuova regola', 'lavolta') : __('Modifica regola', 'lavolta'), [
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
