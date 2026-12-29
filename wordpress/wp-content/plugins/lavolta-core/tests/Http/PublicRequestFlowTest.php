<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Service\BookingService;
use LaVolta\Site\SettingsCache;
use LaVolta\Tests\Support\Http\Form;
use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/**
 * The availability check and the request walked over real HTTP as a browser does without scripts: dates, free
 * apartments with price, the one chosen with its conditions, the form "Scriveteci", "request received".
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

    /** @param array<string, string> $over */
    private function chosenPage(string $in, string $out, string $locale = 'it', array $over = []): string
    {
        $page = $this->requestPage($this->searchParams($in, $out, $over) + ['apartment' => 'margherita'], $locale);
        self::assertSame(200, $page->status);
        return $page->body;
    }

    // === The whole flow ===========================================================

    public function testFullFlowStoresAPendingRequestWithTheServerSidePrice(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out], 10000);
        $client = $this->client();
        $before = $this->snapshot();

        $results = $this->requestPage($this->searchParams($in, $out));
        self::assertSame(200, $results->status);
        self::assertStringContainsString('<h1>Richiedi disponibilità</h1>', $results->body);
        self::assertStringContainsString('id="risultati"', $results->body);
        self::assertStringContainsString('400,00', $results->body, '4 nights at the fictitious 100,00 rate');
        self::assertStringContainsString('Scegli Margherita', $results->body);
        self::assertSame(1, preg_match('#<form method="get" action="/richiedi-disponibilita\#scrivici">((?:(?!</form>).)*?)Scegli Margherita#s', $results->body, $form));
        self::assertSame($this->searchParams($in, $out) + ['apartment' => 'margherita'], $this->hiddenFields($form[1]));
        self::assertStringNotContainsString('id="t-scelta"', $results->body);

        $chosen = $this->chosenPage($in, $out);
        self::assertStringContainsString('id="t-scelta"', $chosen);
        self::assertStringContainsString('400,00', $chosen);
        self::assertStringContainsString('value="margherita" checked', $chosen, 'the form is already filled in');
        self::assertStringContainsString('name="check_in" value="' . $in . '"', $chosen);
        self::assertStringContainsString('name="privacy_accepted"', $chosen);
        self::assertStringContainsString('<a href="/privacy" target="_blank" rel="noopener">informativa sulla privacy</a>', $chosen);
        self::assertStringContainsString('e acconsento al trattamento dei miei dati per rispondere alla richiesta.', $chosen);
        $token = Form::find($chosen, 'first_name')?->fields['_form'] ?? '';
        [$issued, $signature] = explode('.', $token) + ['', ''];
        self::assertSame(hash_hmac('sha256', 'public-enquiry|' . $issued, self::TEST_SECRET), $signature, 'signed for the public form');
        $this->assertDatabaseUnchanged($before, 'looking only reads');

        $sent = $this->send($client, 'margherita', $in, $out, ['city' => 'Parma', 'country' => 'Italia', 'message' => 'Arriviamo la sera'] + self::CUSTOMER);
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
        self::assertSame(['Parma', 'Italia', null, 'Arriviamo la sera'], [$row['city'], $row['country'], $row['children_ages'], $row['notes']]);
        self::assertSame('it', $row['locale']);
        self::assertNotNull($row['privacy_accepted_at']);
        self::assertSame(40000, (int) $row['quoted_total_cents']);
        self::assertSame(0, $this->countRows('bookings'), 'a request never creates a booking');
        self::assertSame(0, $this->countRows('contact_messages'));
        self::assertSame(1, $this->countRows('email_outbox', "type = 'new_request_admin'"), 'the manager is notified');
        self::assertSame([], $client->cookies, 'no cookie at any step');
    }

    public function testEnglishFlowStoresTheEnglishLocale(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();

        $chosen = $this->chosenPage($in, $out, 'en');
        self::assertStringContainsString('<html lang="en">', $chosen);
        self::assertStringContainsString('Your choice', $chosen);
        $visible = strip_tags($chosen);
        self::assertStringNotContainsString('Appartament', $visible);
        self::assertSame(0, preg_match('/\b(?:flow|err|form|unit|alt|group|request|enquiry)\.[a-z_]+\b/', $visible, $m), 'raw text key: ' . ($m[0] ?? ''));

        $sent = $this->send($client, 'margherita', $in, $out, self::CUSTOMER, 'en');
        self::assertSame(303, $sent->status);
        self::assertStringContainsString('/en/request-availability/received?rif=', (string) $sent->location());
        $received = $client->get((string) $sent->location());
        self::assertStringContainsString('Request received', $received->body);
        self::assertStringNotContainsStringIgnoringCase('booking confirmed', $received->body);
        self::assertSame('en', $this->row('SELECT locale FROM {{booking_requests}}')['locale']);
    }

    public function testNothingSentByTheBrowserCanChangeThePriceTheStatusOrTheLanguage(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out], 10000);

        $sent = $this->send($this->client(), 'margherita', $in, $out, self::CUSTOMER, 'it', [
            'privacy_accepted' => '1', 'locale' => 'en',
            'total_cents' => '1', 'quoted_total_cents' => '1', 'price' => '0,01', 'total' => '1', 'nightly_rate_cents' => '1',
            'status' => 'confirmed', 'apartment_id' => (string) $this->apartmentId('rosa'), 'reference' => 'HACKED',
        ]);

        self::assertSame(303, $sent->status);
        $row = $this->row('SELECT * FROM {{booking_requests}}');
        self::assertSame(40000, (int) $row['quoted_total_cents']);
        self::assertSame('pending', $row['status']);
        self::assertSame('it', $row['locale']);
        self::assertSame($this->apartmentId('margherita'), (int) $row['apartment_id']);
        self::assertNotSame('HACKED', $row['reference']);
    }

    public function testWithoutAPriceListTheRequestIsStillSavedAsPriceToBeConfirmed(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4); // capacity only, no rates

        self::assertStringContainsString('Prezzo da confermare', $this->requestPage($this->searchParams($in, $out))->body);
        self::assertStringContainsString('Prezzo da confermare', $this->chosenPage($in, $out));
        self::assertSame(303, $this->send($this->client(), 'margherita', $in, $out)->status);
        self::assertNull($this->row('SELECT quoted_total_cents FROM {{booking_requests}}')['quoted_total_cents']);
    }

    public function testTheAdminSeesTheNewRequestAsPending(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->send($this->client(), 'margherita', $in, $out);

        $list = $this->loggedInClient()->get(self::adminPath('lavolta-richieste', '&stato=pending'));

        self::assertStringContainsString('Rossi', $list->body);
        self::assertStringContainsString('Margherita', $list->body);
    }

    public function testDatesTakenMeanwhileAreRefusedAndCanBeSentAsAMessage(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $this->chosenPage($in, $out);

        $this->book($in, $out); // taken meanwhile
        $fields = ['privacy_accepted' => '1'] + $this->enquiryFields('margherita', $in, $out);
        $sent = $client->post(self::path('request.submit'), $fields);

        self::assertSame(409, $sent->status);
        self::assertStringContainsString('non è più libero', $sent->body);
        self::assertStringContainsString('name="as_message" value="1"', $sent->body);
        self::assertStringContainsString('value="Mario"', $sent->body);
        self::assertSame(0, $this->requestCount());
        self::assertSame(0, $this->countRows('contact_messages'));

        $message = $client->post(self::path('request.submit'), ['as_message' => '1'] + $fields);
        self::assertSame(303, $message->status);
        self::assertSame(self::path('contact.received'), $message->location());
        self::assertSame(0, $this->requestCount());
        self::assertSame(1, $this->countRows('contact_messages'));
    }

    // === The chosen apartment =====================================================

    public function testTheChoiceShowsTheConditionsAndTheTaxNoteAsPlainText(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->db->exec("UPDATE {{site_settings}} SET conditions_it = 'Cancellazione gratuita entro 14 giorni.\nCaparra <b>30%</b>.', conditions_en = 'Free cancellation within 14 days.', tourist_tax_note_it = 'Tassa di soggiorno esclusa.', tourist_tax_note_en = 'Tourist tax not included.' WHERE id = 1");
        SettingsCache::delete();

        $it = $this->chosenPage($in, $out);
        self::assertStringContainsString('Condizioni di cancellazione e pagamento', $it);
        self::assertStringContainsString('Cancellazione gratuita entro 14 giorni.<br', $it);
        self::assertStringContainsString('Caparra &lt;b&gt;30%&lt;/b&gt;.', $it, 'shown as text, never as markup');
        self::assertStringNotContainsString('<b>30%</b>', $it);
        self::assertStringContainsString('Tassa di soggiorno esclusa.', $it);
        self::assertStringNotContainsString('Free cancellation', $it);

        $en = $this->chosenPage($in, $out, 'en');
        self::assertStringContainsString('Cancellation and payment conditions', $en);
        self::assertStringContainsString('Free cancellation within 14 days.', $en);
        self::assertStringContainsString('Tourist tax not included.', $en);
        self::assertStringNotContainsString('Cancellazione', $en);
    }

    public function testNothingIsShownWhenNothingIsWrittenAndNeverTheOtherLanguage(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        self::assertStringNotContainsString('Condizioni di cancellazione', $this->chosenPage($in, $out));

        $this->db->exec("UPDATE {{site_settings}} SET conditions_it = 'Solo italiano.', tourist_tax_note_it = 'Nota italiana.' WHERE id = 1");
        SettingsCache::delete();
        $en = $this->chosenPage($in, $out, 'en');
        self::assertStringNotContainsString('Solo italiano', $en);
        self::assertStringNotContainsString('Nota italiana', $en);
        self::assertStringNotContainsString('Cancellation and payment conditions', $en);
    }

    // === Sending: validation and refusals =========================================

    public function testCustomerDataErrorsShowMessagesAndKeepTheOtherFields(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $cases = [
            'email' => [['email' => 'not-an-email'], 'indirizzo email valido', 'm-email'],
            'phone' => [['phone' => 'abc'], 'numero di telefono valido', 'm-phone'],
            'first name' => [['first_name' => ''], 'Inserisci il nome', 'm-first_name'],
            'last name' => [['last_name' => '   '], 'Inserisci il cognome', 'm-last_name'],
            'message' => [['message' => str_repeat('x', 2001)], 'messaggio è troppo lungo', 'm-message'],
            'name not in UTF-8' => [['first_name' => "\xC3\x28"], 'Inserisci il nome', 'm-first_name'],
        ];

        foreach ($cases as $name => [$override, $message, $anchor]) {
            // Sent directly: the limit of six sendings an hour is emptied between the cases.
            $this->db->exec('DELETE FROM {{rate_limit_hits}}');
            $response = $this->client()->post(self::path('request.submit'), ['privacy_accepted' => '1']
                + $this->enquiryFields('margherita', $in, $out, $override + self::CUSTOMER));

            self::assertSame(422, $response->status, $name);
            self::assertStringContainsString($message, $response->body, $name);
            self::assertStringContainsString('href="#' . $anchor . '"', $response->body, "$name: the error links to its field");
            self::assertStringContainsString('aria-invalid="true"', $response->body, $name);
            self::assertStringContainsString('name="_form"', $response->body, "$name: the form can be sent again");
            if (!isset($override['first_name'])) {
                self::assertStringContainsString('value="Mario"', $response->body, "$name keeps the other fields");
            }
        }
        self::assertSame(0, $this->requestCount());
        self::assertSame(0, $this->countRows('contact_messages'));
    }

    public function testBytesThatAreNotTextAreRefused(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);

        $response = $this->send($this->client(), 'margherita', $in, $out, ['first_name' => "\xC3\x28", 'message' => "\xFF"] + self::CUSTOMER);

        self::assertSame(422, $response->status);
        self::assertSame(0, $this->requestCount());
    }

    public function testPrivacyConsentIsRequiredAndNothingIsStoredWithoutIt(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();

        foreach ([[], ['privacy_accepted' => '0'], ['privacy_accepted' => ''], ['privacy_accepted' => 'on'], ['privacy_accepted' => 'true'], ['privacy_accepted' => ['1']]] as $extra) {
            $response = $client->post(self::path('request.submit'), $extra + $this->enquiryFields('margherita', $in, $out));
            $label = (string) json_encode($extra);

            self::assertSame(422, $response->status, $label);
            self::assertStringContainsString('accettare l’informativa sulla privacy', $response->body, $label);
            self::assertStringContainsString('href="#m-privacy_accepted"', $response->body, $label);
            self::assertStringContainsString('aria-invalid="true" aria-describedby="err-privacy_accepted"', $response->body, $label);
        }
        self::assertSame(0, $this->requestCount());
        self::assertSame(0, $this->countRows('email_outbox'));
    }

    public function testEnglishErrorMessagesAreInEnglish(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);

        $search = $this->requestPage($this->searchParams($out, $in), 'en');
        self::assertSame(422, $search->status);
        self::assertStringContainsString('The departure must be after the arrival', $search->body);

        $sent = $this->send($this->client(), 'margherita', $in, $out, ['email' => 'bad'] + self::CUSTOMER, 'en');
        self::assertSame(422, $sent->status);
        self::assertStringContainsString('Enter a valid email address', $sent->body);
        self::assertStringNotContainsString('indirizzo email', $sent->body);
    }

    public function testCustomerTextIsStoredExactlyAndShownEscaped(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $text = "Arriveremo tardi <b>forse</b>\n\"con\" l'auto & 2 cani";
        $customer = ['first_name' => '<script>alert(1)</script>', 'last_name' => "O'Brien \"Jr\"", 'message' => $text] + self::CUSTOMER;

        $again = $this->send($client, 'margherita', $in, $out, $customer, 'it', []); // no consent: shown again

        self::assertSame(422, $again->status);
        self::assertStringNotContainsString('<script>alert(1)</script>', $again->body);
        self::assertStringNotContainsString('<b>forse</b>', $again->body);
        self::assertStringContainsString('value="&lt;script&gt;alert(1)&lt;/script&gt;"', $again->body);
        self::assertStringContainsString('value="O&#039;Brien &quot;Jr&quot;"', $again->body);
        self::assertStringContainsString("l&#039;auto &amp; 2 cani</textarea>", $again->body);

        self::assertSame(303, $this->send($client, 'margherita', $in, $out, $customer)->status);
        $row = $this->row('SELECT * FROM {{booking_requests}}');
        self::assertSame('<script>alert(1)</script>', $row['first_name'], 'stored as typed; output is always escaped');
        self::assertSame("O'Brien \"Jr\"", $row['last_name'], 'without the slashes WordPress adds');
        self::assertSame($text, str_replace("\r\n", "\n", (string) $row['notes']));
    }

    public function testWhatTheGuestWritesIsNeverReadFromTheAddress(): void
    {
        [$in, $out] = $this->stay();
        $page = $this->requestPage($this->searchParams($in, $out) + ['apartment' => 'margherita', 'first_name' => 'Segretissimo', 'message' => 'nota privata']);

        self::assertSame(200, $page->status);
        self::assertStringNotContainsString('value="Segretissimo"', $page->body);
        self::assertStringNotContainsString('nota privata</textarea>', $page->body);
    }

    public function testUnknownOrMaliciousApartmentSlugsNeverMakeARequest(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();

        foreach (['nope', "margherita' OR '1'='1", '../admin', 'MARGHERITA', str_repeat('a', 500)] as $slug) {
            $this->db->exec('DELETE FROM {{rate_limit_hits}}');
            $response = $client->post(self::path('request.submit'), ['privacy_accepted' => '1'] + $this->enquiryFields($slug, $in, $out));

            self::assertSame(422, $response->status, "slug: $slug");
            self::assertStringContainsString('Scegli un appartamento', $response->body);
        }
        self::assertSame(0, $this->requestCount());
        self::assertSame(0, $this->countRows('contact_messages'));
    }

    public function testTheNameOfTheApartmentIsEscaped(): void
    {
        [$in, $out] = $this->stay();
        $this->db->prepare("UPDATE {{apartments}} SET name = ? WHERE slug = 'margherita'")->execute(['"><img src=x onerror=alert(1)>']);

        $body = $this->chosenPage($in, $out);

        self::assertStringNotContainsString('<img src=x', $body);
        self::assertStringContainsString('&lt;img src=x', $body);
    }

    // === Received page ============================================================

    public function testTheReceivedPageShowsOnlyARealRecentReference(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $sent = $this->send($client, 'margherita', $in, $out);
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

    // === Availability and apartment limits ======================================

    public function testEachApartmentAndAnEmptyListOfferWhatsAppOnlyWithANumber(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->only('margherita');
        self::assertStringNotContainsString('wa.me', $this->requestPage($this->searchParams($in, $out))->body);

        $this->saveSettings(['whatsapp' => '393331234567']);
        $message = 'Buongiorno%2C%20vorrei%20informazioni%20sull%27appartamento%20Margherita%20dal%20';
        self::assertStringContainsString($message, $this->requestPage($this->searchParams($in, $out))->body);
        $none = $this->requestPage($this->searchParams($in, $out, ['adults' => '5']))->body;
        self::assertStringContainsString('href="https://wa.me/393331234567?text=Buongiorno%2C%20vorrei%20informazioni%20dal%20', $none);
    }

    public function testApartmentsAlreadyBookedAreNotOffered(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->equip('girasole', 4, [$in, $out]);
        $this->book($in, $out);

        $list = $this->requestPage($this->searchParams($in, $out));

        self::assertStringNotContainsString('Scegli Margherita', $list->body);
        self::assertStringContainsString('Scegli Girasole', $list->body);
    }

    public function testBlockedDatesAndPartialOverlapsAreNotOffered(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->only('margherita');
        (new BookingService($this->db))->createBlock($this->apartmentId('margherita'), self::day(92), self::day(93));

        $list = $this->requestPage($this->searchParams($in, $out));

        self::assertStringNotContainsString('Scegli Margherita', $list->body);
        self::assertStringContainsString('non ci sono appartamenti disponibili', $list->body);
    }

    public function testBackToBackStaysRemainAvailable(): void
    {
        [$in, $out] = $this->stay(90, 4);
        $this->equip('margherita', 4, [$in, $out]);
        $this->book(self::day(87), $in); // leaves on the day we arrive

        $list = $this->requestPage($this->searchParams($in, $out));

        self::assertStringContainsString('Scegli Margherita', $list->body, '[check_in, check_out): the departure day is free');
    }

    public function testTooManyGuestsLeavesNoApartmentAndSaysSo(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->only('margherita');

        $list = $this->requestPage($this->searchParams($in, $out, ['adults' => '5']));

        self::assertSame(200, $list->status);
        self::assertStringNotContainsString('Scegli Margherita', $list->body);
        self::assertStringContainsString('non ci sono appartamenti disponibili', $list->body);
    }

    public function testPetsNotAllowedAndMinimumStayAreExplainedAndCannotBeChosen(): void
    {
        [$in, $out] = $this->stay(90, 4);
        $this->equip('margherita', 4);
        $this->equip('girasole', 4, [$in, $out], 10000);
        $this->db->exec("UPDATE {{apartments}} SET max_pets = 0 WHERE slug = 'margherita'");
        $this->db->exec("UPDATE {{apartments}} SET max_children = 1 WHERE slug = 'girasole'");

        $pets = $this->requestPage($this->searchParams($in, $out, ['pets' => '1']));
        self::assertStringContainsString('animali non sono ammessi', $pets->body);
        self::assertStringNotContainsString('Scegli Margherita', $pets->body);

        $children = $this->requestPage($this->searchParams($in, $out, ['children' => '2']));
        self::assertStringContainsString('al massimo 1', $children->body);
        self::assertStringNotContainsString('Scegli Girasole', $children->body);

        self::assertStringNotContainsString('id="t-scelta"', $this->chosenPage($in, $out, 'it', ['pets' => '1']), 'typing the address does not choose it');

        // Minimum stay.
        $this->db->exec('UPDATE {{seasonal_rates}} SET min_nights = 7');
        $short = $this->requestPage($this->searchParams($in, $out));
        self::assertStringContainsString('soggiorno minimo è di 7 notti', $short->body);
        self::assertStringNotContainsString('Scegli Girasole', $short->body);
    }

    public function testAnApartmentThatTakesNoOnlineRequestsCannotBeChosen(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->db->exec("UPDATE {{apartments}} SET accepts_online_requests = 0 WHERE slug = 'margherita'");

        self::assertStringNotContainsString('Scegli Margherita', $this->requestPage($this->searchParams($in, $out))->body);
        self::assertStringNotContainsString('id="t-scelta"', $this->chosenPage($in, $out));
        self::assertStringContainsString('non è possibile inviare la richiesta online', $this->body(self::path('apartment', 'it', ['slug' => 'margherita'])));

        // Sent all the same, it is a message for the owner, never a request.
        self::assertSame(303, $this->client()->post(self::path('request.submit'), ['privacy_accepted' => '1'] + $this->enquiryFields('margherita', $in, $out))->status);
        self::assertSame(0, $this->requestCount());
        self::assertSame(1, $this->countRows('contact_messages'));
    }

    // === The search ===============================================================

    public function testTheSearchRejectsInvalidDatesAndGuestsKeepingWhatWasTyped(): void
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
            $response = $this->requestPage($this->searchParams($in, $out, $override));

            self::assertSame(422, $response->status, $name);
            self::assertStringContainsString('<h1>Richiedi disponibilità</h1>', $response->body, $name);
            self::assertStringContainsString($message, $response->body, $name);
            self::assertStringContainsString('role="alert"', $response->body, $name);
            self::assertStringContainsString('aria-invalid="true"', $response->body, $name);
            self::assertStringNotContainsString('id="risultati"', $response->body, $name);
        }
        self::assertSame(0, $this->requestCount());
    }

    public function testThePageSurvivesArraysAndEmptyInput(): void
    {
        $client = $this->client();

        self::assertSame(200, $client->get(self::path('request') . '?check_in[]=a&check_out[]=b&adults[]=1')->status, 'arrays count as missing');
        self::assertSame(200, $client->get(self::path('request') . '?check_in=&check_out=&adults=')->status, 'empty dates count as missing');
        foreach (['?check_in=' . str_repeat('9', 5000), '?adults=999999999999999999999&check_in=2027-01-01&check_out=2027-01-02'] as $query) {
            self::assertSame(422, $client->get(self::path('request') . $query)->status, $query);
        }
    }
}
