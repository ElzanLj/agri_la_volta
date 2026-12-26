<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Service\PricingConfigService;
use Tests\Support\HttpClient;
use Tests\Support\HttpResponse;
use Tests\Support\PricingFixtures as F;
use Tests\Support\PublicSiteTestCase;

/** Prompt 23 over real HTTP: the manager's forms for prices and decisions, and what the guest reads in the summary. */
final class RulesAndPricesHttpTest extends PublicSiteTestCase
{
    private function post(HttpClient $client, string $form, string $path, array $fields): HttpResponse
    {
        return $client->post($path, $fields + ['_csrf' => $this->tokenFor($client, $form)]);
    }

    private function version(HttpResponse $page): string
    {
        self::assertSame(1, preg_match('/name="_version" value="(\d+)"/', $page->body, $m));
        return $m[1];
    }

    /** A pending request for 4 nights from 2027-06-10 at a fictitious 100,00 a night. @return int request id */
    private function pendingRequest(): int
    {
        $this->equip('margherita', 4);
        (new PricingConfigService($this->db))->createRate(F::rateInput($this->apartmentId(), '[TEST] Periodo', '2027-05-01', '2027-09-01', 10000));
        return $this->service->createRequest($this->requestInput('2027-06-10', '2027-06-14'))['id'];
    }

    // === D9: the price list changed since the quote ======================================

    public function testTheManagerSeesWhenTheListChangedAndConfirmationKeepsTheQuotedPrice(): void
    {
        $id = $this->pendingRequest();
        $client = $this->loggedInClient();
        self::assertStringNotContainsString('Il listino è cambiato', $client->get("/admin/richieste/$id")->body, 'nothing to say while the price is the same');

        $this->db->exec('UPDATE seasonal_rates SET nightly_rate_cents = 12000');
        $page = $client->get("/admin/richieste/$id");
        self::assertStringContainsString('Il listino è cambiato', $page->body);
        self::assertStringContainsString('400,00', $page->body, 'quoted to the guest');
        self::assertStringContainsString('480,00', $page->body, 'what today\'s list would give');
        self::assertStringContainsString('prende il prezzo preventivato', $page->body);

        $confirm = $this->post($client, "/admin/richieste/$id", "/admin/richieste/$id/conferma", []);
        self::assertSame(303, $confirm->status);
        self::assertSame(40000, (int) $this->scalar('SELECT total_cents FROM bookings'), 'the booking keeps the quoted price');
    }

    public function testNoNoticeOnADecidedRequest(): void
    {
        $id = $this->pendingRequest();
        $client = $this->loggedInClient();
        $this->post($client, "/admin/richieste/$id", "/admin/richieste/$id/conferma", []);
        $this->db->exec('UPDATE seasonal_rates SET nightly_rate_cents = 12000');
        self::assertStringNotContainsString('Il listino è cambiato', $client->get("/admin/richieste/$id")->body);
    }

    // === Expired requests =============================================================

    public function testARequestWhoseArrivalHasPassedIsExpiredAndCannotBeConfirmed(): void
    {
        $id = $this->pendingRequest();
        $this->db->exec("UPDATE booking_requests SET check_in = '2020-06-10', check_out = '2020-06-14'");
        $client = $this->loggedInClient();

        $page = $client->get("/admin/richieste/$id");
        self::assertStringContainsString('scaduta', $page->body);
        self::assertStringContainsString('non si può più confermare', $page->body);
        self::assertStringNotContainsString('Conferma richiesta', $page->body, 'no confirm button');
        self::assertStringContainsString('Rifiuta la richiesta', $page->body, 'it can still be rejected');
        self::assertStringContainsString('<span class="tag">scaduta</span>', $client->get('/admin/richieste')->body);

        // A forged POST changes nothing.
        $confirm = $this->post($client, "/admin/richieste/$id", "/admin/richieste/$id/conferma", []);
        self::assertSame(303, $confirm->status);
        self::assertStringContainsString('già passata', $client->get("/admin/richieste/$id")->body);
        self::assertSame(0, $this->countRows('bookings'));
        self::assertSame('pending', $this->scalar('SELECT status FROM booking_requests'));
    }

    public function testAFutureRequestIsNotExpired(): void
    {
        $id = $this->pendingRequest();
        $page = $this->loggedInClient()->get("/admin/richieste/$id");
        self::assertStringNotContainsString('scaduta', $page->body);
        self::assertStringContainsString('Conferma richiesta', $page->body);
    }

    // === Double click ===============================================================

    public function testASecondConfirmOrCancelGivesAClearMessageNotAnError(): void
    {
        $id = $this->pendingRequest();
        $client = $this->loggedInClient();

        self::assertSame(303, $this->post($client, "/admin/richieste/$id", "/admin/richieste/$id/conferma", [])->status);
        $second = $this->post($client, "/admin/richieste/$id", "/admin/richieste/$id/conferma", []);
        self::assertSame(303, $second->status);
        self::assertStringContainsString('La richiesta è già stata gestita', $client->get((string) $second->location())->body);
        self::assertSame(1, $this->countRows('bookings'));

        $bookingId = (int) $this->scalar('SELECT id FROM bookings');
        $cancel = fn (): HttpResponse => $this->post($client, '/admin', "/admin/prenotazioni/$bookingId/cancella", ['motivo' => '']);
        self::assertSame(303, $cancel()->status);
        $again = $cancel();
        self::assertSame(303, $again->status);
        self::assertStringContainsString('non è confermata', $client->get((string) $again->location())->body);
    }

    // === The forms of the price list ============================================================

    public function testARateOfZeroOrAHugeOneAsksForConfirmation(): void
    {
        $client = $this->loggedInClient();
        $fields = ['apartment_id' => (string) $this->apartmentId(), 'label_it' => '[TEST] Gratis', 'start_date' => '2027-06-01', 'end_date' => '2027-07-01', 'nightly_rate' => '0', 'min_nights' => '', 'is_active' => '1'];

        $first = $this->post($client, '/admin/listino/tariffe/nuova', '/admin/listino/tariffe', $fields);
        self::assertSame(409, $first->status);
        self::assertStringContainsString('Attenzione, non è stato salvato nulla', $first->body);
        self::assertStringContainsString('importo è 0 euro', $first->body);
        self::assertStringContainsString('name="confirm_warnings"', $first->body);
        self::assertStringContainsString('value="[TEST] Gratis"', $first->body, 'what was typed is kept');
        self::assertSame(0, $this->countRows('seasonal_rates'));

        $second = $this->post($client, '/admin/listino/tariffe/nuova', '/admin/listino/tariffe', $fields + ['confirm_warnings' => '1']);
        self::assertSame(303, $second->status);
        self::assertSame(1, $this->countRows('seasonal_rates'));

        $huge = $this->post($client, '/admin/listino/tariffe/nuova', '/admin/listino/tariffe', ['nightly_rate' => '5000', 'start_date' => '2027-08-01', 'end_date' => '2027-09-01'] + $fields);
        self::assertSame(409, $huge->status);
        self::assertStringContainsString('supera i 1.000 euro', $huge->body);
    }

    public function testTwoTabsOnARateAreNotOverwrittenAndTheTypedValuesStay(): void
    {
        $id = (new PricingConfigService($this->db))->createRate(F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-01', '2027-07-01', 9000));
        $client = $this->loggedInClient();
        $form = $client->get("/admin/listino/tariffe/$id");
        $version = $this->version($form);
        $base = ['label_it' => '[TEST] Bassa', 'start_date' => '2027-06-01', 'end_date' => '2027-07-01', 'min_nights' => '', 'is_active' => '1'];

        self::assertSame(303, $this->post($client, "/admin/listino/tariffe/$id", "/admin/listino/tariffe/$id", $base + ['nightly_rate' => '95', '_version' => $version])->status);
        $second = $this->post($client, "/admin/listino/tariffe/$id", "/admin/listino/tariffe/$id", $base + ['nightly_rate' => '70', '_version' => $version]);

        self::assertSame(409, $second->status);
        self::assertStringContainsString('Qualcun altro ha modificato questa voce', $second->body);
        self::assertStringContainsString('value="70"', $second->body, 'the typed value is kept');
        self::assertSame(9500, (int) $this->scalar('SELECT nightly_rate_cents FROM seasonal_rates'));
    }

    public function testTwoRulesThatAddUpAreSavedWithANoticeAndListed(): void
    {
        $client = $this->loggedInClient();
        $fields = ['apartment_id' => '', 'applies_to' => 'adult', 'charge_basis' => 'per_night', 'free_units' => '2', 'amount' => '15', 'sort_order' => '0', 'is_active' => '1'];

        $first = $this->post($client, '/admin/listino/regole/nuova', '/admin/listino/regole', $fields + ['label_it' => '[TEST] Adulto in più']);
        self::assertSame(303, $first->status);
        self::assertStringNotContainsString('si somma', $client->get((string) $first->location())->body);

        $second = $this->post($client, '/admin/listino/regole/nuova', '/admin/listino/regole', $fields + ['label_it' => '[TEST] Adulto extra estate']);
        self::assertSame(303, $second->status, 'a warning, not a block');
        self::assertSame(2, $this->countRows('pricing_rules'));
        $page = $client->get((string) $second->location());
        self::assertStringContainsString('Questa regola si somma a «[TEST] Adulto in più»', $page->body);
        self::assertStringContainsString('Regole che si sommano', $page->body);
        self::assertStringContainsString('«[TEST] Adulto in più» (tutti gli appartamenti', $page->body);
        // The notice is one-shot.
        self::assertStringNotContainsString('Questa regola si somma a', $client->get('/admin/listino')->body);
    }

    public function testRuleFormCarriesTheVersionAndRefusesAStaleOne(): void
    {
        $id = (new PricingConfigService($this->db))->createRule(F::ruleInput('adult', 'per_night', 1500));
        $client = $this->loggedInClient();
        $version = $this->version($client->get("/admin/listino/regole/$id"));
        $base = ['apartment_id' => '', 'applies_to' => 'adult', 'charge_basis' => 'per_night', 'free_units' => '0', 'sort_order' => '0', 'label_it' => '[TEST] Regola', 'is_active' => '1'];

        self::assertSame(303, $this->post($client, "/admin/listino/regole/$id", "/admin/listino/regole/$id", $base + ['amount' => '16', '_version' => $version])->status);
        $stale = $this->post($client, "/admin/listino/regole/$id", "/admin/listino/regole/$id", $base + ['amount' => '17', '_version' => $version]);
        self::assertSame(409, $stale->status);
        self::assertSame(1600, (int) $this->scalar('SELECT amount_cents FROM pricing_rules'));
        $noVersion = $this->post($client, "/admin/listino/regole/$id", "/admin/listino/regole/$id", $base + ['amount' => '18']);
        self::assertSame(409, $noVersion->status, 'a form without a version is refused too');
    }

    public function testTheIndicativePriceNoteAppearsAfterSavingTheApartment(): void
    {
        (new PricingConfigService($this->db))->createRate(F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-01', '2027-07-01', 9000));
        $client = $this->loggedInClient();
        $id = $this->apartmentId();
        $form = $client->get("/admin/appartamenti/$id");
        $fields = $this->hiddenFields($form->body) + ['name' => 'Margherita', 'management_mode' => 'direct', 'is_active' => '1', 'accepts_online_requests' => '1', 'max_guests' => '4', 'sort_order' => '1', 'indicative_price' => '50'];
        $saved = $client->post("/admin/appartamenti/$id", $fields);

        self::assertSame(303, $saved->status);
        $page = $client->get((string) $saved->location());
        self::assertStringContainsString('Appartamento aggiornato.', $page->body);
        self::assertStringContainsString('è più basso della tariffa più bassa attiva', $page->body);
        self::assertSame(5000, (int) $this->scalar('SELECT indicative_price_cents FROM apartments WHERE id = ' . $id), 'saved as written');
    }

    // === Settings and what the guest reads (D7, D11, D12) ==============================================

    public function testTheSettingsPageHasTheNewFieldsAndSavesThem(): void
    {
        $client = $this->loggedInClient();
        $page = $client->get('/admin/impostazioni');
        foreach (['min_notice_days', 'conditions_it', 'conditions_en', 'tourist_tax_note_it', 'tourist_tax_note_en'] as $name) {
            self::assertStringContainsString('name="' . $name . '"', $page->body, $name);
        }
        $fields = array_fill_keys(\App\Site\SiteSettings::FIELDS, '') + ['notice_active' => '0'];
        $saved = $client->post('/admin/impostazioni', ['min_notice_days' => '2', 'conditions_it' => 'Caparra del 30%.', 'tourist_tax_note_it' => 'Tassa esclusa.', '_csrf' => $this->tokenFor($client, '/admin/impostazioni'), '_version' => $this->version($page)] + $fields);
        self::assertSame(303, $saved->status);
        self::assertSame(['2', 'Caparra del 30%.'], [(string) $this->scalar('SELECT min_notice_days FROM site_settings'), (string) $this->scalar('SELECT conditions_it FROM site_settings')]);

        $bad = $client->post('/admin/impostazioni', ['min_notice_days' => '99', '_csrf' => $this->tokenFor($client, '/admin/impostazioni'), '_version' => $this->version($client->get('/admin/impostazioni'))] + $fields);
        self::assertSame(422, $bad->status);
        self::assertStringContainsString('Preavviso non valido', $bad->body);
        self::assertStringContainsString('id="err-min_notice_days"', $bad->body);
    }

    private ?array $summaryStay = null;

    /** The summary page (step 4) of a request for Margherita, in this language; the price list is created once per test. */
    private function summaryFor(string $locale): HttpResponse
    {
        $this->db->exec("UPDATE apartments SET accepts_online_requests = 0 WHERE slug <> 'margherita'");
        if ($this->summaryStay === null) {
            $this->summaryStay = [(new \DateTimeImmutable('+60 days'))->format('Y-m-d'), (new \DateTimeImmutable('+63 days'))->format('Y-m-d')];
            $this->equip('margherita', 4, $this->summaryStay);
        }
        return $this->toSummary($this->client(), 'margherita', $this->summaryStay[0], $this->summaryStay[1], self::CUSTOMER, $locale);
    }

    public function testTheSummaryShowsTheConditionsAndTheTaxNoteAsPlainText(): void
    {
        $this->db->exec("UPDATE site_settings SET conditions_it = 'Cancellazione gratuita entro 14 giorni.\nCaparra <b>30%</b>.', conditions_en = 'Free cancellation within 14 days.', tourist_tax_note_it = 'Tassa di soggiorno esclusa.', tourist_tax_note_en = 'Tourist tax not included.' WHERE id = 1");
        \App\Site\SettingsCache::delete();

        $it = $this->summaryFor('it');
        self::assertStringContainsString('Condizioni di cancellazione e pagamento', $it->body);
        self::assertStringContainsString('Cancellazione gratuita entro 14 giorni.<br', $it->body);
        self::assertStringContainsString('Caparra &lt;b&gt;30%&lt;/b&gt;.', $it->body, 'shown as text, never as markup');
        self::assertStringNotContainsString('<b>30%</b>', $it->body);
        self::assertStringContainsString('Tassa di soggiorno esclusa.', $it->body);
        self::assertStringNotContainsString('Free cancellation', $it->body);

        $en = $this->summaryFor('en');
        self::assertStringContainsString('Cancellation and payment conditions', $en->body);
        self::assertStringContainsString('Free cancellation within 14 days.', $en->body);
        self::assertStringContainsString('Tourist tax not included.', $en->body);
        self::assertStringNotContainsString('Cancellazione', $en->body);
    }

    public function testNothingIsShownWhenNothingIsWrittenAndNeverTheOtherLanguage(): void
    {
        $plain = $this->summaryFor('it');
        self::assertStringNotContainsString('Condizioni di cancellazione', $plain->body);

        $this->db->exec("UPDATE site_settings SET conditions_it = 'Solo italiano.', tourist_tax_note_it = 'Nota italiana.' WHERE id = 1");
        \App\Site\SettingsCache::delete();
        $en = $this->summaryFor('en');
        self::assertStringNotContainsString('Solo italiano', $en->body);
        self::assertStringNotContainsString('Nota italiana', $en->body);
        self::assertStringNotContainsString('Cancellation and payment conditions', $en->body);
    }
}
