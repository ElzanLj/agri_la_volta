<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Service\SiteSettingsService;
use LaVolta\Site\SiteSettings;
use LaVolta\Tests\Support\Http\SettingsHttpTestCase;

/** The settings screen: the form, saving, two tabs, the history and the cache file of the public settings. */
final class SettingsPageTest extends SettingsHttpTestCase
{
    public function testTheMenuAndTheApartmentFormLinkToTheSettings(): void
    {
        self::assertStringContainsString('page=lavolta-impostazioni', $this->admin->get(self::adminPath('lavolta'))->body);

        $apartment = $this->page(self::APARTMENTS, '&id=' . $this->apartmentId());
        self::assertMatchesRegularExpression('#<a href="[^"]*page=lavolta-impostazioni">Impostazioni</a>#', $apartment->body);
    }

    public function testTheFormShowsEveryFieldWithItsLimitAndWhatHappensWhenItIsEmpty(): void
    {
        $page = $this->page(self::SETTINGS);
        self::assertSame(200, $page->status);

        foreach (SiteSettings::FIELDS as $field) {
            self::assertStringContainsString('name="' . $field . '"', $page->body, $field);
            self::assertStringContainsString('<label for="f-' . $field . '">', $page->body, "$field has a real label");
        }
        self::assertStringContainsString('name="_version" value="' . $this->stored()['version'] . '"', $page->body);
        self::assertStringContainsString('name="_lavolta_nonce"', $page->body);
        self::assertStringContainsString('Massimo 100 caratteri', $page->body);
        self::assertStringContainsString('Se lo lasci vuoto', $page->body);
        self::assertStringContainsString('aria-describedby="hint-company_name"', $page->body);
    }

    public function testTheFormShowsTheStoredValuesEscaped(): void
    {
        $this->saveSettings(['company_name' => '"><script>alert(1)</script>', 'email' => 'info@example.test']);
        $page = $this->page(self::SETTINGS);
        self::assertStringContainsString('value="info@example.test"', $page->body);
        self::assertStringContainsString('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $page->body);
        self::assertStringNotContainsString('<script>alert(1)', $page->body);
    }

    public function testTextTypedByTheOwnerIsAlwaysEscapedAfterSaving(): void
    {
        $saved = $this->submitSettings([
            'company_name' => '<script>alert("c")</script>', 'address' => 'Via </textarea><script>alert(1)</script> 1',
            'phone_hours_it' => '<b>9–20</b>', 'rea_number' => '"><img src=x onerror=alert(1)>',
        ]);
        $body = $this->follow($saved)->body;
        self::assertStringNotContainsString('<script>alert', $body);
        self::assertStringNotContainsString('<img src=x', $body);
        self::assertStringNotContainsString('<b>9–20</b>', $body);
        self::assertStringContainsString('&lt;/textarea&gt;&lt;script&gt;', $body);
    }

    public function testSavingWritesEveryValueAndSaysSo(): void
    {
        $values = [
            'phone_landline' => '+39 0524 111111', 'phone_mobile' => '+39 333 1234567', 'email' => 'info@example.test',
            'address' => "Via Esempio 1\n43000 Parma", 'whatsapp' => '333 1234567', 'company_name' => 'Società Agricola di Prova',
            'vat_number' => '12345678903', 'maps_url' => 'https://maps.app.goo.gl/abc123', 'notice_active' => '1',
            'notice_text_it' => 'Chiusi per ferie', 'default_check_in_from' => '15:00', 'media_quota_mb' => '1500',
        ];
        $response = $this->submitSettings($values);

        self::assertStringContainsString('page=lavolta-impostazioni', (string) $response->location());
        self::assertStringContainsString('Impostazioni salvate.', $this->follow($response)->body);
        $stored = $this->stored()['values'];
        foreach ($values as $field => $value) {
            self::assertSame($value, $stored[$field], $field);
        }
    }

    public function testSendingTheFormAsItIsChangesNothingEvenWithEntitiesAndQuotes(): void
    {
        $this->saveSettings(['company_name' => "Rossi &amp; O'Brien", 'house_rules_it' => "Riga &lt; uno\nRiga d'angolo", 'media_quota_mb' => '900']);
        $before = $this->stored();

        $response = $this->submitSettings();

        self::assertStringContainsString('Nessuna modifica da salvare.', $this->follow($response)->body);
        self::assertSame($before, $this->stored(), 'same values, same version');
        self::assertSame(1, $this->audit('site_settings', 'updated'), 'only the first save is in the history');
    }

    public function testNewBookingFieldsAreSavedAndAWrongNoticeIsExplained(): void
    {
        $saved = $this->submitSettings(['min_notice_days' => '2', 'conditions_it' => 'Caparra del 30%.', 'tourist_tax_note_it' => 'Tassa esclusa.']);
        self::assertSame(303, $saved->status);
        self::assertSame(['2', 'Caparra del 30%.', 'Tassa esclusa.'], array_map(fn (string $f): string => $this->stored()['values'][$f], ['min_notice_days', 'conditions_it', 'tourist_tax_note_it']));

        $bad = $this->submitSettings(['min_notice_days' => '99']);
        self::assertSame(422, $bad->status);
        self::assertStringContainsString('Preavviso non valido', $bad->body);
        self::assertStringContainsString('id="err-min_notice_days"', $bad->body);
        self::assertSame('2', $this->stored()['values']['min_notice_days']);
    }

    public function testAnInvalidFormIsNotSavedAndKeepsEverythingTyped(): void
    {
        $version = $this->stored()['version'];
        $response = $this->submitSettings([
            'email' => 'non-una-email', 'vat_number' => '12345678904', 'maps_url' => 'javascript:alert(1)',
            'company_name' => 'Nome che deve restare', 'phone_landline' => '+39 0524 111111',
        ]);

        self::assertSame(422, $response->status);
        self::assertSame($version, $this->stored()['version'], 'nothing is saved');
        self::assertSame('', $this->stored()['values']['company_name'], 'not even the valid fields');

        self::assertStringContainsString('Non salvato: 3 campi da correggere', $response->body);
        self::assertStringContainsString('role="alert"', $response->body);
        self::assertStringContainsString('Indirizzo email non valido', $response->body);
        self::assertStringContainsString('Controlla le cifre', $response->body);
        self::assertStringContainsString('deve iniziare con https://', $response->body);
        self::assertStringContainsString('aria-invalid="true"', $response->body);
        self::assertMatchesRegularExpression('/id="f-email"[^>]*aria-describedby="[^"]*err-email/', $response->body);
        self::assertStringContainsString('href="#f-email"', $response->body, 'the summary links to the field');
        self::assertStringContainsString('value="non-una-email"', $response->body);
        self::assertStringContainsString('value="Nome che deve restare"', $response->body);
        self::assertStringContainsString('value="+39 0524 111111"', $response->body);
        self::assertStringNotContainsString('href="javascript:', $response->body);
    }

    public function testAnActiveNoticeNeedsItsItalianText(): void
    {
        $response = $this->submitSettings(['notice_active' => '1']);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('Scrivi il testo dell&#039;avviso in italiano', $response->body);
        self::assertStringContainsString('Non salvato: 1 campo da correggere.', $response->body);
        self::assertStringContainsString('name="notice_active" value="1" checked>', $response->body, 'the switch stays on');
    }

    public function testASecondTabWithAnOldFormIsRefusedWithoutLosingWhatWasTyped(): void
    {
        $first = $this->settingsForm();
        $second = $this->settingsForm();
        self::assertSame(303, $this->sendForm($first, ['email' => 'prima@example.test'])->status);

        $refused = $this->sendForm($second, ['email' => 'seconda@example.test', 'company_name' => 'Scritto nella seconda scheda']);
        self::assertSame(409, $refused->status);
        self::assertStringContainsString('Qualcun altro ha modificato queste impostazioni', $refused->body);
        self::assertStringContainsString('role="alert"', $refused->body);
        self::assertStringContainsString('value="seconda@example.test"', $refused->body, 'what was typed is kept');
        self::assertStringContainsString('value="Scritto nella seconda scheda"', $refused->body);
        self::assertStringContainsString('Ricarica le impostazioni attuali', $refused->body);

        $stored = $this->stored();
        self::assertSame('prima@example.test', $stored['values']['email'], 'the first save is untouched');
        self::assertSame('', $stored['values']['company_name']);

        self::assertSame(303, $this->submitSettings(['email' => 'terza@example.test'])->status);
        self::assertSame('terza@example.test', $this->stored()['values']['email']);
    }

    public function testAFormWithoutOrWithAForgedVersionIsRefused(): void
    {
        $form = $this->settingsForm();
        foreach (['', '0', 'abc', '999999', null] as $version) {
            $response = $this->sendForm($form, ['_version' => $version, 'email' => 'x@example.test']);
            self::assertSame(409, $response->status, 'version ' . var_export($version, true));
        }
        self::assertSame('', $this->stored()['values']['email']);
    }

    /**
     * The service replaces every field: one it does not receive becomes empty. The page therefore keeps the stored
     * value of a field that the request does not carry at all.
     */
    public function testAFieldMissingFromTheRequestIsNotEmptiedWithoutAWord(): void
    {
        $service = new SiteSettingsService($this->db);
        self::assertSame('', $service->validate([])['company_name'], 'what the service does with a missing field');

        $this->saveSettings(['company_name' => 'Deve restare', 'media_quota_mb' => '900', 'house_rules_it' => 'Silenzio', 'notice_text_it' => 'Testo']);
        $response = $this->submitSettings(['company_name' => null, 'media_quota_mb' => null, 'house_rules_it' => null, 'email' => 'info@example.test']);

        self::assertSame(303, $response->status);
        $stored = $this->stored()['values'];
        self::assertSame(['Deve restare', '900', 'Silenzio', 'info@example.test'], [$stored['company_name'], $stored['media_quota_mb'], $stored['house_rules_it'], $stored['email']]);

        // A field sent empty is emptied, as asked.
        $this->submitSettings(['company_name' => '']);
        self::assertSame('', $this->stored()['values']['company_name']);
    }

    public function testEverySaveIsInTheHistory(): void
    {
        $this->submitSettings(['email' => 'info@example.test']);

        $row = $this->row("SELECT * FROM {{audit_log}} WHERE entity_type = 'site_settings'");
        self::assertSame('updated', $row['action']);
        self::assertSame('info@example.test', json_decode((string) $row['new_values'], true)['email']);
        self::assertStringContainsString('Impostazioni del sito modificate', $this->page('lavolta-storico')->body);
    }

    public function testTheCacheFileIsRewrittenAfterASaveAndCannotBeReadFromTheWeb(): void
    {
        $this->submitSettings(['email' => 'prima@example.test']);
        self::assertStringContainsString('prima@example.test', (string) file_get_contents(self::CACHE));

        $this->submitSettings(['email' => 'seconda@example.test']);
        $cache = (string) file_get_contents(self::CACHE);
        self::assertStringStartsWith("<?php exit; ?>\n", $cache);
        self::assertStringContainsString('seconda@example.test', $cache);
        self::assertStringNotContainsString('prima@example.test', $cache);

        $response = $this->client()->get('/wp-content/lavolta-storage/cache/settings.php');
        self::assertSame(403, $response->status);
        self::assertStringNotContainsString('seconda@example.test', $response->body);
    }

    public function testWhenTheCacheCannotBeWrittenTheSaveSucceedsWithAnErrorMessage(): void
    {
        // A folder with a file in it where the cache file goes: the rename over it fails.
        if (!is_dir(self::CACHE)) {
            mkdir(self::CACHE, 0775, true);
        }
        file_put_contents(self::CACHE . '/occupato', 'x');

        $response = $this->submitSettings(['email' => 'info@example.test']);

        self::assertSame(303, $response->status);
        self::assertSame('info@example.test', $this->stored()['values']['email']);
        $body = $this->follow($response)->body;
        self::assertStringContainsString('class="alert alert-error"', $body);
        self::assertStringContainsString('controlla i permessi della cartella wp-content/lavolta-storage/cache', $body);
        self::assertStringNotContainsString('Impostazioni salvate.', $body);
        self::assertStringContainsString('Site settings cache could not be written', self::pluginLog());
    }
}
