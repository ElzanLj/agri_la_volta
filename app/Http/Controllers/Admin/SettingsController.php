<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Database\RowVersion;
use App\Domain\BusyException;
use App\Domain\StaleVersionException;
use App\Domain\ValidationException;
use App\Http\Admin\ErrorMessages;
use App\Http\Admin\Flash;
use App\Http\Request;
use App\Http\Response;
use App\Service\SiteSettingsService;
use App\Site\SiteSettings;

/** Admin > Impostazioni: contact details, company data, links, the site-wide notice, shared times and house rules. */
final class SettingsController extends BasePage
{
    public function index(Request $request): Response
    {
        $loaded = $this->service()->load();
        return $this->form($loaded['values'], $loaded['version'], [], 200);
    }

    public function update(Request $request): Response
    {
        $values = [];
        foreach (SiteSettings::FIELDS as $field) {
            $values[$field] = $request->input($field);
        }
        $values['notice_active'] = $request->input('notice_active') === '1' ? '1' : '0';
        $version = RowVersion::parse($request->rawInput(RowVersion::FIELD));

        try {
            $result = $this->service()->save($values, $version);
        } catch (ValidationException $e) {
            return $this->form($values, $version, ErrorMessages::forFields($e->errors()), 422);
        } catch (StaleVersionException) {
            // Nothing was saved; the form comes back with everything the person wrote.
            return $this->form($values, $version, [], 409, 'Qualcun altro ha modificato queste impostazioni mentre le stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali, poi rifai le tue modifiche (quello che hai scritto qui sotto resta visibile).', true);
        } catch (BusyException) {
            return $this->form($values, $version, [], 503, 'Il sistema è occupato: riprova tra qualche istante.');
        }

        if (!$result['cacheWritten']) {
            $this->app->logger->warning('Site settings cache could not be written; the old copy was removed');
            Flash::error('Impostazioni salvate, ma la copia di sicurezza per i momenti in cui il database non risponde non si è potuta aggiornare (controlla i permessi della cartella storage/cache).');
        } else {
            Flash::ok($result['changed'] ? 'Impostazioni salvate.' : 'Nessuna modifica da salvare.');
        }
        return $this->redirect('/admin/impostazioni');
    }

    private function service(): SiteSettingsService
    {
        return new SiteSettingsService($this->app->db(), $this->defaultCountryCode());
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function form(array $values, int $version, array $errors, int $status, ?string $notice = null, bool $stale = false): Response
    {
        return $this->render('admin/settings/index', [
            'title' => 'Impostazioni',
            'values' => $values,
            'version' => $version,
            'errors' => $errors,
            'notice' => $notice,
            'stale' => $stale,
        ], $status);
    }
}
