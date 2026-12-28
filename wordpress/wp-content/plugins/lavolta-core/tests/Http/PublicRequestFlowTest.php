<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Service\BookingService;
use LaVolta\Site\SettingsCache;
use LaVolta\Tests\Support\Http\Form;
use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/**
 * The availability request walked over real HTTP as a browser does: dates, available apartments with price,
 * customer data, summary and consent, "request received".
 */
final class PublicRequestFlowTest extends RequestFlowHttpTestCase
{
    private function book(string $in, string $out): void
    {
        (new BookingService($this->db))->createManualBooking([
            'apartment_id' => $this->apartmentId('margherita'), 'check_in' => $in, 'check_out' => $out,
            'adults' => 2, 'origin' => 'phone', 'guest_name' => 'Cliente Telefono',
        ]);
    }

    // === The whole flow ===========================================================

    public function testFullFlowStoresAPendingRequestWithTheServerSidePrice(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out], 10000);
        $client = $this->client();

        $summary = $this->toSummary($client, 'margherita', $in, $out);
        self::assertSame(200, $summary->status);
        self::assertStringContainsString('<h1>Riepilogo e invio</h1>', $summary->body);
        self::assertStringContainsString('Margherita', $summary->body);
        self::assertStringContainsString('400,00', $summary->body);
        self::assertStringContainsString('name="privacy_accepted"', $summary->body);
        self::assertStringContainsString('<a href="/privacy" target="_blank" rel="noopener">informativa sulla privacy</a>', $summary->body);
        self::assertStringContainsString('e acconsento al trattamento dei miei dati per rispondere alla richiesta.', $summary->body);
        self::assertSame(0, $this->requestCount(), 'nothing is stored before the final step');

        $sent = $this->sendFromSummary($client, $summary);
        self::assertSame(303, $sent->status);
        self::assertSame(1, preg_match('#^/richiedi-disponibilita/ricevuta\?rif=(LV-[A-Z0-9]+)$#', (string) $sent->location(), $m), (string) $sent->location());

        $received = $client->get((string) $sent->location());
        self::assertSame(200, $received->status);
        self::assertStringContainsString('<h1>Richiesta ricevuta</h1>', $received->body);
        self::assertStringContainsString($m[1], $received->body);
        self::assertStringNotContainsStringIgnoringCase('prenotazione confermata', $received->body);

        $row = $this->row('SELECT * FROM {{booking_requests}}');
        self::assertSame('pending', $row['status']);
        self::assertSame($m[1], $row['reference']);
        self::assertSame($this->apartmentId('margherita'), (int) $row['apartment_id']);
        self::assertSame($in, $row['check_in']);
        self::assertSame($out, $row['check_out']);
        self::assertSame([2, 0, 0], [(int) $row['adults'], (int) $row['children'], (int) $row['pets']]);
        self::assertSame('Mario', $row['first_name']);
        self::assertSame('mario.rossi@example.test', $row['email']);
        self::assertSame('it', $row['locale']);
        self::assertNotNull($row['privacy_accepted_at']);
        self::assertSame(40000, (int) $row['quoted_total_cents']);
        self::assertSame(0, $this->countRows('bookings'), 'a request never creates a booking');
        self::assertSame(1, $this->countRows('email_outbox', "type = 'new_request_admin'"), 'the manager is notified');
        self::assertSame([], $client->cookies, 'no cookie at any step of the flow');
    }

    public function testEnglishFlowStoresTheEnglishLocale(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();

        $summary = $this->toSummary($client, 'margherita', $in, $out, self::CUSTOMER, 'en');
        self::assertStringContainsString('<html lang="en">', $summary->body);
        self::assertStringContainsString('Summary and send', $summary->body);
        $sent = $this->sendFromSummary($client, $summary, ['privacy_accepted' => '1'], 'en');

        self::assertSame(303, $sent->status);
        self::assertStringContainsString('/en/request-availability/received?rif=', (string) $sent->location());
        $received = $client->get((string) $sent->location());
        self::assertStringContainsString('Request received', $received->body);
        self::assertStringNotContainsStringIgnoringCase('booking confirmed', $received->body);
        self::assertSame('en', $this->row('SELECT locale FROM {{booking_requests}}')['locale']);
    }

    public function testNothingSentByTheBrowserCanChangeThePriceOrTheStatus(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out], 10000);
        $client = $this->client();

        $summary = $this->toSummary($client, 'margherita', $in, $out);
        $sent = $this->sendFromSummary($client, $summary, [
            'privacy_accepted' => '1',
            'total_cents' => '1', 'quoted_total_cents' => '1', 'price' => '0,01', 'total' => '1', 'nightly_rate_cents' => '1',
            'status' => 'confirmed', 'apartment_id' => (string) $this->apartmentId('rosa'), 'reference' => 'HACKED',
        ]);

        self::assertSame(303, $sent->status);
        $row = $this->row('SELECT * FROM {{booking_requests}}');
        self::assertSame(40000, (int) $row['quoted_total_cents']);
        self::assertSame('pending', $row['status']);
        self::assertSame($this->apartmentId('margherita'), (int) $row['apartment_id']);
        self::assertNotSame('HACKED', $row['reference']);
    }

    public function testTheLanguageOfTheAddressWinsOverAFieldSentByTheBrowser(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();

        $this->sendFromSummary($client, $this->toSummary($client, 'margherita', $in, $out), ['privacy_accepted' => '1', 'locale' => 'en']);

        self::assertSame('it', $this->row('SELECT locale FROM {{booking_requests}}')['locale']);
    }

    public function testWithoutAPriceListTheRequestIsStillSavedAsPriceToBeConfirmed(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4); // capacity only, no rates
        $client = $this->client();

        self::assertStringContainsString('Prezzo da confermare', $this->step('request.apartments', $this->searchParams($in, $out))->body);
        $summary = $this->toSummary($client, 'margherita', $in, $out);
        self::assertStringContainsString('Prezzo da confermare', $summary->body);
        self::assertSame(303, $this->sendFromSummary($client, $summary)->status);
        self::assertNull($this->row('SELECT quoted_total_cents FROM {{booking_requests}}')['quoted_total_cents']);
    }

    public function testTheAdminSeesTheNewRequestAsPending(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $this->sendFromSummary($client, $this->toSummary($client, 'margherita', $in, $out));

        $list = $this->loggedInClient()->get(self::adminPath('lavolta-richieste', '&stato=pending'));

        self::assertStringContainsString('Rossi', $list->body);
        self::assertStringContainsString('Margherita', $list->body);
    }

    public function testDatesTakenBetweenSummaryAndSendAreRefusedWithoutStoringAnything(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $summary = $this->toSummary($client, 'margherita', $in, $out);

        $this->book($in, $out); // taken meanwhile
        $sent = $this->sendFromSummary($client, $summary);

        self::assertSame(303, $sent->status);
        self::assertStringContainsString('/richiedi-disponibilita/appartamenti', (string) $sent->location(), 'back to the choice of apartment');
        self::assertSame(0, $this->requestCount());
    }

    // === The summary ==============================================================

    public function testTheSummaryShowsTheConditionsAndTheTaxNoteAsPlainText(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->db->exec("UPDATE {{site_settings}} SET conditions_it = 'Cancellazione gratuita entro 14 giorni.\nCaparra <b>30%</b>.', conditions_en = 'Free cancellation within 14 days.', tourist_tax_note_it = 'Tassa di soggiorno esclusa.', tourist_tax_note_en = 'Tourist tax not included.' WHERE id = 1");
        SettingsCache::delete();

        $it = $this->toSummary($this->client(), 'margherita', $in, $out);
        self::assertStringContainsString('Condizioni di cancellazione e pagamento', $it->body);
        self::assertStringContainsString('Cancellazione gratuita entro 14 giorni.<br', $it->body);
        self::assertStringContainsString('Caparra &lt;b&gt;30%&lt;/b&gt;.', $it->body, 'shown as text, never as markup');
        self::assertStringNotContainsString('<b>30%</b>', $it->body);
        self::assertStringContainsString('Tassa di soggiorno esclusa.', $it->body);
        self::assertStringNotContainsString('Free cancellation', $it->body);

        $en = $this->toSummary($this->client(), 'margherita', $in, $out, self::CUSTOMER, 'en');
        self::assertStringContainsString('Cancellation and payment conditions', $en->body);
        self::assertStringContainsString('Free cancellation within 14 days.', $en->body);
        self::assertStringContainsString('Tourist tax not included.', $en->body);
        self::assertStringNotContainsString('Cancellazione', $en->body);
    }

    public function testNothingIsShownWhenNothingIsWrittenAndNeverTheOtherLanguage(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $plain = $this->toSummary($this->client(), 'margherita', $in, $out);
        self::assertStringNotContainsString('Condizioni di cancellazione', $plain->body);

        $this->db->exec("UPDATE {{site_settings}} SET conditions_it = 'Solo italiano.', tourist_tax_note_it = 'Nota italiana.' WHERE id = 1");
        SettingsCache::delete();
        $en = $this->toSummary($this->client(), 'margherita', $in, $out, self::CUSTOMER, 'en');
        self::assertStringNotContainsString('Solo italiano', $en->body);
        self::assertStringNotContainsString('Nota italiana', $en->body);
        self::assertStringNotContainsString('Cancellation and payment conditions', $en->body);
    }

    // === Sending: validation and refusals =========================================

    public function testCustomerDataErrorsShowMessagesAndKeepTheOtherFields(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $cases = [
            'email' => [['email' => 'not-an-email'], 'indirizzo email valido', 'f-email'],
            'phone' => [['phone' => 'abc'], 'numero di telefono valido', 'f-phone'],
            'first name' => [['first_name' => ''], 'Inserisci il nome', 'f-first_name'],
            'last name' => [['last_name' => '   '], 'Inserisci il cognome', 'f-last_name'],
            'notes' => [['notes' => str_repeat('x', 2001)], 'note sono troppo lunghe', 'f-notes'],
            'name not in UTF-8' => [['first_name' => "\xC3\x28"], 'Inserisci il nome', 'f-first_name'],
        ];

        foreach ($cases as $name => [$override, $message, $anchor]) {
            $response = $this->toSummary($this->client(), 'margherita', $in, $out, $override + self::CUSTOMER);

            self::assertSame(422, $response->status, $name);
            self::assertStringContainsString('<h1>I tuoi dati</h1>', $response->body, $name);
            self::assertStringContainsString($message, $response->body, $name);
            self::assertStringContainsString('href="#' . $anchor . '"', $response->body, "$name: the error links to its field");
            self::assertStringContainsString('aria-invalid="true"', $response->body, $name);
            self::assertStringContainsString('name="_form"', $response->body, "$name: the form can be sent again");
            if (!isset($override['first_name'])) {
                self::assertStringContainsString('value="Mario"', $response->body, "$name keeps the other fields");
            }
        }
        self::assertSame(0, $this->requestCount());
    }

    public function testBytesThatAreNotTextAreRefusedAtTheSendingToo(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $summary = $this->toSummary($client, 'margherita', $in, $out);

        $response = $this->sendFromSummary($client, $summary, ['privacy_accepted' => '1', 'first_name' => "\xC3\x28", 'notes' => "\xFF"]);

        self::assertSame(422, $response->status);
        self::assertSame(0, $this->requestCount());
    }

    public function testPrivacyConsentIsRequiredAndNothingIsStoredWithoutIt(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $summary = $this->toSummary($client, 'margherita', $in, $out);

        foreach ([[], ['privacy_accepted' => '0'], ['privacy_accepted' => ''], ['privacy_accepted' => 'on'], ['privacy_accepted' => 'true'], ['privacy_accepted' => ['1']]] as $extra) {
            $response = $this->sendFromSummary($client, $summary, $extra);
            $label = (string) json_encode($extra);

            self::assertSame(422, $response->status, $label);
            self::assertStringContainsString('accettare l’informativa sulla privacy', $response->body, $label);
            self::assertStringContainsString('<h1>Riepilogo e invio</h1>', $response->body, $label);
            self::assertStringContainsString('href="#f-privacy_accepted"', $response->body, $label);
            self::assertStringContainsString('aria-invalid="true" aria-describedby="err-privacy_accepted"', $response->body, $label);
        }
        self::assertSame(0, $this->requestCount());
        self::assertSame(0, $this->countRows('email_outbox'));
    }

    public function testEnglishErrorMessagesAreInEnglish(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);

        $step1 = $this->step('request.apartments', $this->searchParams($out, $in), 'en');
        self::assertSame(422, $step1->status);
        self::assertStringContainsString('The departure must be after the arrival', $step1->body);

        $step3 = $this->toSummary($this->client(), 'margherita', $in, $out, ['email' => 'bad'] + self::CUSTOMER, 'en');
        self::assertSame(422, $step3->status);
        self::assertStringContainsString('Enter a valid email address', $step3->body);
        self::assertStringNotContainsString('indirizzo email', $step3->body);
    }

    public function testCustomerTextIsStoredExactlyAndShownEscaped(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $notes = "Arriveremo tardi <b>forse</b>\n\"con\" l'auto & 2 cani";
        $customer = ['first_name' => '<script>alert(1)</script>', 'last_name' => "O'Brien \"Jr\"", 'notes' => $notes] + self::CUSTOMER;

        $summary = $this->toSummary($client, 'margherita', $in, $out, $customer);

        self::assertSame(200, $summary->status);
        self::assertStringNotContainsString('<script>alert(1)</script>', $summary->body);
        self::assertStringNotContainsString('<b>forse</b>', $summary->body);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $summary->body);

        self::assertSame(303, $this->sendFromSummary($client, $summary)->status);
        $row = $this->row('SELECT * FROM {{booking_requests}}');
        self::assertSame('<script>alert(1)</script>', $row['first_name'], 'stored as typed; output is always escaped');
        self::assertSame("O'Brien \"Jr\"", $row['last_name'], 'without the slashes WordPress adds');
        self::assertSame($notes, str_replace("\r\n", "\n", (string) $row['notes']));
    }

    public function testEditingTheDataFromTheSummaryShowsTheFormFilledInAgain(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $summary = $this->toSummary($client, 'margherita', $in, $out, ['notes' => 'una nota'] + self::CUSTOMER);
        $edit = Form::find($summary->body, 'first_name');
        self::assertNotNull($edit);
        preg_match('#<form id="f-edit" method="post" action="([^"]+)">(.*?)</form>#s', $summary->body, $m);
        self::assertSame(self::path('request.details'), $m[1] ?? null);
        self::assertStringContainsString('form="f-edit"', $summary->body);

        $page = $client->post($m[1], $this->hiddenFields($m[2]));

        self::assertSame(200, $page->status);
        self::assertStringContainsString('value="Mario"', $page->body);
        self::assertStringContainsString('value="mario.rossi@example.test"', $page->body);
        self::assertStringContainsString('una nota', $page->body);
        self::assertSame(0, $this->requestCount(), 'editing writes nothing');
    }

    public function testUnknownOrMaliciousApartmentSlugsCannotBeSent(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $summary = $this->toSummary($client, 'margherita', $in, $out);

        foreach (['nope', "margherita' OR '1'='1", '../admin', 'MARGHERITA', '', str_repeat('a', 500)] as $slug) {
            $response = $this->sendFromSummary($client, $summary, ['apartment' => $slug, 'privacy_accepted' => '1']);

            self::assertSame(303, $response->status, "slug: $slug");
            self::assertStringContainsString('/richiedi-disponibilita/appartamenti', (string) $response->location());
        }
        self::assertSame(0, $this->requestCount());
    }

    // === Received page ============================================================

    public function testTheReceivedPageShowsOnlyARealRecentReference(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $sent = $this->sendFromSummary($client, $this->toSummary($client, 'margherita', $in, $out));
        self::assertSame(303, $sent->status);
        $reference = (string) $this->scalar('SELECT reference FROM {{booking_requests}}');

        self::assertStringContainsString($reference, $client->get((string) $sent->location())->body, 'shown right after sending');
        foreach (['LV-ZZZZZZZZ', 'LV-ABCD2345', 'LV-HACKED-BY'] as $made) {
            $page = $client->get(self::path('request.received') . '?rif=' . $made);
            self::assertSame(200, $page->status);
            self::assertStringNotContainsString($made, $page->body, "a reference that does not exist is not echoed: $made");
        }
        foreach (['<script>alert(1)</script>', 'LV-X<b>x</b>', 'abc', 'ABC 234', str_repeat('A', 40), 'ABC234%0A'] as $bad) {
            $body = $client->get(self::path('request.received') . '?rif=' . rawurlencode($bad))->body;
            self::assertStringNotContainsString('Riferimento della richiesta', $body, $bad);
            self::assertStringNotContainsString('<script>alert(1)', $body);
            self::assertStringNotContainsString('<b>x</b>', $body);
        }

        $this->db->exec('UPDATE {{booking_requests}} SET created_at = UTC_TIMESTAMP() - INTERVAL 16 MINUTE');
        self::assertStringNotContainsString($reference, $client->get((string) $sent->location())->body, 'an old reference is not shown any more');
        $generic = $client->get(self::path('request.received'));
        self::assertSame(200, $generic->status);
        self::assertStringContainsString('Richiesta ricevuta', $generic->body);
        self::assertStringContainsString('non una prenotazione', $generic->body);
    }

    // === The steps ================================================================

    public function testTheThreeStepsCarryTheSearchAndTheChosenApartment(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out], 10000);
        $query = $this->searchParams($in, $out);
        $before = $this->snapshot();

        $list = $this->step('request.apartments', $query);
        self::assertSame(200, $list->status);
        self::assertStringContainsString('<h1>Appartamenti disponibili</h1>', $list->body);
        self::assertStringContainsString('400,00', $list->body, '4 nights at the fictitious 100,00 rate');
        self::assertStringContainsString('Scegli Margherita', $list->body);
        self::assertSame(1, preg_match('#<form method="get" action="/richiedi-disponibilita/dati">(.*?)Scegli Margherita#s', $list->body, $form));
        self::assertSame($query + ['apartment' => 'margherita'], $this->hiddenFields($form[1]));

        $details = $this->step('request.details', $query + ['apartment' => 'margherita']);
        self::assertSame(200, $details->status);
        self::assertStringContainsString('<h1>I tuoi dati</h1>', $details->body);
        self::assertStringContainsString('<form class="panel" method="post" action="/richiedi-disponibilita/riepilogo" novalidate>', $details->body);
        $hidden = $this->hiddenFields($details->body);
        self::assertSame(['_form', ...array_keys($query), 'apartment'], array_keys($hidden));
        [$issued, $signature] = explode('.', $hidden['_form']);
        self::assertSame(hash_hmac('sha256', 'public-request|' . $issued, self::TEST_SECRET), $signature, 'signed for the public request');
        self::assertMatchesRegularExpression('#<div class="hp" aria-hidden="true">.*?name="contact_website" value="" tabindex="-1" autocomplete="off">#s', $details->body);
        $this->assertDatabaseUnchanged($before, 'steps 1-3 only read');
    }

    public function testTheEnglishStepsAreInEnglish(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $query = $this->searchParams($in, $out);

        $list = $this->step('request.apartments', $query, 'en');
        self::assertStringContainsString('<html lang="en">', $list->body);
        self::assertStringContainsString('action="/en/request-availability/details"', $list->body);
        $details = $this->step('request.details', $query + ['apartment' => 'margherita'], 'en');
        self::assertSame(200, $details->status);
        self::assertStringContainsString('action="/en/request-availability/summary"', $details->body);
        $visible = strip_tags($list->body . $details->body);
        self::assertStringNotContainsString('Appartament', $visible);
        self::assertSame(0, preg_match('/\b(?:flow|err|form|unit|alt|group|request)\.[a-z_]+\b/', $visible, $m), 'raw text key: ' . ($m[0] ?? ''));
    }

    public function testEachApartmentAndAnEmptyListOfferWhatsAppOnlyWithANumber(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->only('margherita');
        self::assertStringNotContainsString('wa.me', $this->step('request.apartments', $this->searchParams($in, $out))->body);

        $this->saveSettings(['whatsapp' => '393331234567']);
        $message = 'Buongiorno%2C%20vorrei%20informazioni%20sull%27appartamento%20Margherita%20dal%20';
        self::assertStringContainsString($message, $this->step('request.apartments', $this->searchParams($in, $out))->body);
        $none = $this->step('request.apartments', $this->searchParams($in, $out, ['adults' => '5']))->body;
        self::assertStringContainsString('href="https://wa.me/393331234567?text=Buongiorno%2C%20vorrei%20informazioni%20dal%20', $none);
    }

    // === Availability and apartment limits ======================================

    public function testApartmentsAlreadyBookedAreNotOffered(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->equip('girasole', 4, [$in, $out]);
        $this->book($in, $out);

        $list = $this->step('request.apartments', $this->searchParams($in, $out));

        self::assertStringNotContainsString('Scegli Margherita', $list->body);
        self::assertStringContainsString('Scegli Girasole', $list->body);
    }

    public function testBlockedDatesAndPartialOverlapsAreNotOffered(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->only('margherita');
        (new BookingService($this->db))->createBlock($this->apartmentId('margherita'), self::day(92), self::day(93));

        $list = $this->step('request.apartments', $this->searchParams($in, $out));

        self::assertStringNotContainsString('Scegli Margherita', $list->body);
        self::assertStringContainsString('non ci sono appartamenti disponibili', $list->body);
    }

    public function testBackToBackStaysRemainAvailable(): void
    {
        [$in, $out] = $this->stay(90, 4);
        $this->equip('margherita', 4, [$in, $out]);
        $this->book(self::day(87), $in); // leaves on the day we arrive

        $list = $this->step('request.apartments', $this->searchParams($in, $out));

        self::assertStringContainsString('Scegli Margherita', $list->body, '[check_in, check_out): the departure day is free');
    }

    public function testTooManyGuestsLeavesNoApartmentAndSaysSo(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->only('margherita');

        $list = $this->step('request.apartments', $this->searchParams($in, $out, ['adults' => '5']));

        self::assertSame(200, $list->status);
        self::assertStringNotContainsString('Scegli', $list->body);
        self::assertStringContainsString('non ci sono appartamenti disponibili', $list->body);
    }

    public function testPetsNotAllowedAndMinimumStayAreExplainedAndCannotBeChosen(): void
    {
        [$in, $out] = $this->stay(90, 4);
        $this->equip('margherita', 4);
        $this->equip('girasole', 4, [$in, $out], 10000);
        $this->db->exec("UPDATE {{apartments}} SET max_pets = 0 WHERE slug = 'margherita'");
        $this->db->exec("UPDATE {{apartments}} SET max_children = 1 WHERE slug = 'girasole'");

        $pets = $this->step('request.apartments', $this->searchParams($in, $out, ['pets' => '1']));
        self::assertStringContainsString('animali non sono ammessi', $pets->body);
        self::assertStringNotContainsString('Scegli Margherita', $pets->body);

        $children = $this->step('request.apartments', $this->searchParams($in, $out, ['children' => '2']));
        self::assertStringContainsString('al massimo 1', $children->body);
        self::assertStringNotContainsString('Scegli Girasole', $children->body);

        $details = $this->step('request.details', $this->searchParams($in, $out, ['pets' => '1']) + ['apartment' => 'margherita']);
        self::assertSame(303, $details->status, 'an unsuitable apartment cannot be reached by typing the URL');

        // Minimum stay.
        $this->db->exec('UPDATE {{seasonal_rates}} SET min_nights = 7');
        $short = $this->step('request.apartments', $this->searchParams($in, $out));
        self::assertStringContainsString('soggiorno minimo è di 7 notti', $short->body);
        self::assertStringNotContainsString('Scegli Girasole', $short->body);
    }

    public function testAnApartmentThatTakesNoOnlineRequestsCannotBeChosen(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->db->exec("UPDATE {{apartments}} SET accepts_online_requests = 0 WHERE slug = 'margherita'");

        $list = $this->step('request.apartments', $this->searchParams($in, $out));
        self::assertStringNotContainsString('Margherita', $list->body);

        $details = $this->step('request.details', $this->searchParams($in, $out) + ['apartment' => 'margherita']);
        self::assertSame(303, $details->status);
        self::assertStringContainsString('non è possibile inviare la richiesta online', $this->body(self::path('apartment', 'it', ['slug' => 'margherita'])));
    }

    public function testAChoiceThatIsNoLongerValidGoesBackToTheListWithTheSearchOnly(): void
    {
        [$in, $out] = $this->stay();
        $query = $this->searchParams($in, $out);
        foreach (['../x', 'Margherita', 'nessuno', ''] as $slug) {
            $response = $this->step('request.details', $query + ['apartment' => $slug, 'email' => 'mario@example.com']);

            self::assertSame(303, $response->status, $slug);
            self::assertSame('/richiedi-disponibilita/appartamenti?' . http_build_query($query), $response->location(), $slug);
        }
    }

    // === Validation =============================================================

    public function testStepOneRejectsInvalidDatesAndGuestsKeepingWhatWasTyped(): void
    {
        [$in, $out] = $this->stay();
        $cases = [
            'check-out before check-in' => [['check_in' => $out, 'check_out' => $in], 'La partenza deve essere dopo l’arrivo'],
            'same day' => [['check_in' => $in, 'check_out' => $in], 'La partenza deve essere dopo l’arrivo'],
            'garbage date' => [['check_in' => '31/02/2027', 'check_out' => $out], 'Inserisci una data valida'],
            'past arrival' => [['check_in' => self::day(-1), 'check_out' => self::day(2)], 'non può essere passata'],
            'no adults' => [['adults' => '0'], 'almeno un adulto'],
            'negative children' => [['children' => '-1'], 'numero valido di bambini'],
            'text pets' => [['pets' => 'many'], 'numero valido di animali'],
            'far future' => [['check_in' => '2099-01-01', 'check_out' => '2099-01-05'], 'troppo lontana'],
        ];

        foreach ($cases as $name => [$override, $message]) {
            $response = $this->step('request.apartments', $this->searchParams($in, $out, $override));

            self::assertSame(422, $response->status, $name);
            self::assertStringContainsString('<h1>Richiedi disponibilità</h1>', $response->body, $name);
            self::assertStringContainsString($message, $response->body, $name);
            self::assertStringContainsString('role="alert"', $response->body, $name);
            self::assertStringContainsString('aria-invalid="true"', $response->body, $name);
            self::assertStringContainsString('value="' . ($override['adults'] ?? '2') . '"', $response->body, "$name keeps the typed adults");
        }
        self::assertSame(0, $this->countRows('booking_requests'));
    }

    public function testStepOneSurvivesArraysAndEmptyInput(): void
    {
        $client = $this->client();

        self::assertSame(303, $client->get(self::path('request.apartments'))->status, 'no parameters: back to the form');
        self::assertSame(303, $client->get(self::path('request.apartments') . '?check_in[]=a&check_out[]=b&adults[]=1')->status, 'arrays count as missing');
        self::assertSame(303, $client->get(self::path('request.apartments') . '?check_in=&check_out=&adults=')->status, 'empty dates count as missing');
        self::assertSame(self::path('request'), $client->get(self::path('request.apartments'))->location());
        foreach (['?check_in=' . str_repeat('9', 5000), '?adults=999999999999999999999&check_in=2027-01-01&check_out=2027-01-02'] as $query) {
            self::assertSame(422, $client->get(self::path('request.apartments') . $query)->status, $query);
        }
        self::assertSame(200, $client->get(self::path('request') . '?check_in[]=x')->status);
    }

    // === "Edit my details" (posted to step 3) ===================================

    public function testEditingShowsWhatWasTypedAsItWasTyped(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $before = $this->snapshot();

        $response = $this->client()->post(self::path('request.details'), $this->searchParams($in, $out) + [
            'apartment' => 'margherita', 'first_name' => "D'Amico", 'last_name' => "O'Brien \"<b>\"", 'email' => 'mario@example.com',
            'phone' => '333 1234567', 'notes' => "Arriviamo <tardi>\nl'ora è incerta & \"nota\"",
        ]);

        self::assertSame(200, $response->status);
        self::assertStringContainsString('value="D&#039;Amico"', $response->body);
        self::assertStringContainsString('value="O&#039;Brien &quot;&lt;b&gt;&quot;"', $response->body);
        self::assertStringContainsString('value="mario@example.com"', $response->body);
        self::assertStringContainsString("Arriviamo &lt;tardi&gt;\nl&#039;ora è incerta &amp; &quot;nota&quot;</textarea>", $response->body);
        self::assertStringNotContainsString('\\', strip_tags($response->body));
        $this->assertDatabaseUnchanged($before, 'editing writes nothing');
    }

    public function testEditingFromAnotherSiteIsRefused(): void
    {
        [$in, $out] = $this->stay();
        $fields = $this->searchParams($in, $out) + ['apartment' => 'margherita', 'first_name' => 'Segretissimo'];

        foreach ([['Origin' => 'https://evil.example'], ['Origin' => 'null'], ['Referer' => 'https://evil.example/x']] as $headers) {
            $response = $this->client()->post(self::path('request.details'), $fields, $headers);

            self::assertSame(403, $response->status, (string) json_encode($headers));
            self::assertStringContainsString('<h1>Richiesta non consentita</h1>', $response->body);
            self::assertStringNotContainsString('Segretissimo', $response->body);
        }
        $own = $this->client()->post(self::path('request.details'), $fields, ['Origin' => self::BASE_URL]);
        self::assertSame(200, $own->status);
        self::assertStringContainsString('value="Segretissimo"', $own->body);
    }

    public function testWhatTheGuestWritesIsNeverReadFromTheAddress(): void
    {
        [$in, $out] = $this->stay();
        $response = $this->step('request.details', $this->searchParams($in, $out) + ['apartment' => 'margherita', 'first_name' => 'Segretissimo', 'notes' => 'nota privata']);

        self::assertSame(200, $response->status);
        self::assertStringNotContainsString('value="Segretissimo"', $response->body);
        self::assertStringNotContainsString('nota privata</textarea>', $response->body);
    }

    public function testTheNameOfTheApartmentIsEscapedOnTheSteps(): void
    {
        [$in, $out] = $this->stay();
        $this->db->prepare("UPDATE {{apartments}} SET name = ? WHERE slug = 'margherita'")->execute(['"><img src=x onerror=alert(1)>']);
        $query = $this->searchParams($in, $out);

        foreach ([$this->step('request.apartments', $query), $this->step('request.details', $query + ['apartment' => 'margherita'])] as $response) {
            self::assertSame(200, $response->status);
            self::assertStringNotContainsString('<img src=x', $response->body);
            self::assertStringContainsString('&lt;img src=x', $response->body);
        }
    }
}
