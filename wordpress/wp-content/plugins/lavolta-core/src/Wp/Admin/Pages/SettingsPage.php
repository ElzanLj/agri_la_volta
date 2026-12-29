<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\ErrorMessages;
use LaVolta\Database\RowVersion;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\ValidationException;
use LaVolta\Service\SiteSettingsService;
use LaVolta\Site\SiteSettings;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Plugin;

/**
 * The global site settings: contact details, company data, links, the site-wide notice, shared times and house rules.
 * All writes go through SiteSettingsService, which replaces every field: the form must always carry all of them.
 */
final class SettingsPage extends RecordPage
{
    public function slug(): string
    {
        return AdminUrl::slug('impostazioni');
    }

    public function title(): string
    {
        return __('Impostazioni', 'lavolta');
    }

    protected function prepare(): void
    {
        $loaded = $this->service()->load();
        $this->form($loaded['values'], $loaded['version']);
    }

    protected function handlePost(): void
    {
        if (Input::post('lavolta_form') !== 'settings_save') {
            $this->refuse();
        }
        $this->verifyPost('settings_save');
        $this->save();
    }

    private function save(): void
    {
        $service = $this->service();
        // A field that the request does not carry at all keeps what is stored: it is never emptied without a word.
        // (A browser sends every field, even empty; the box of the notice is the exception.) If somebody saved in the
        // meantime the version below no longer matches and nothing is written.
        $stored = $service->load()['values'];
        $sent = Input::postAll();
        $values = [];
        foreach (SiteSettings::FIELDS as $field) {
            $values[$field] = array_key_exists($field, $sent) ? Input::post($field) : $stored[$field];
        }
        $values['notice_active'] = Input::post('notice_active') === '1' ? '1' : '0';
        // Never null: a form without a version is refused as a stale one (0).
        $version = RowVersion::parse(Input::post(RowVersion::FIELD));

        try {
            $result = $service->save($values, $version);
        } catch (ValidationException $e) {
            $this->form($values, $version, ErrorMessages::forFields($e->errors()), 422);
            return;
        } catch (StaleVersionException) {
            // Nothing was saved; the form comes back with everything the person wrote.
            $this->form($values, $version, status: 409, notice: __('Qualcun altro ha modificato queste impostazioni mentre le stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali, poi rifai le tue modifiche (quello che hai scritto qui sotto resta visibile).', 'lavolta'), stale: true);
            return;
        } catch (BusyException) {
            $this->form($values, $version, status: 409, notice: self::busyMessage());
            return;
        }

        if (!$result['cacheWritten']) {
            Plugin::app()->logger->warning('Site settings cache could not be written; the old copy was removed');
            Flash::error(__('Impostazioni salvate, ma la copia di sicurezza per i momenti in cui il database non risponde non si è potuta aggiornare (controlla i permessi della cartella wp-content/lavolta-storage/cache).', 'lavolta'));
        } else {
            Flash::ok($result['changed'] ? __('Impostazioni salvate.', 'lavolta') : __('Nessuna modifica da salvare.', 'lavolta'));
        }
        $this->redirect(AdminUrl::page('impostazioni'));
    }

    /** @return list<array{id: int, label: string}> */
    private function photos(): array
    {
        $rows = Plugin::app()->db()->query('SELECT id, alt_it FROM {{media}} ORDER BY id DESC')->fetchAll();
        return array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'label' => (int) $row['id'] . ' - ' . $row['alt_it']], $rows);
    }

    private function service(): SiteSettingsService
    {
        return new SiteSettingsService(Plugin::app()->db(), Plugin::app()->config->string('WHATSAPP_DEFAULT_COUNTRY_CODE', '39'));
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function form(array $values, int $version, array $errors = [], int $status = 200, ?string $notice = null, bool $stale = false): void
    {
        $this->show('settings/index', $this->title(), [
            'values' => $values,
            'version' => $version,
            'photos' => $this->photos(),
            'errors' => $errors,
            'notice' => $notice,
            'stale' => $stale,
        ], $status);
    }
}
