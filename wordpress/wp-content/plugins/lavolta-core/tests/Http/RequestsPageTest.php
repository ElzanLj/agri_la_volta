<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Service\PricingConfigService;
use LaVolta\Tests\Support\Http\BookingHttpTestCase;
use LaVolta\Tests\Support\Http\Form;
use LaVolta\Tests\Support\PricingFixtures;

/** "Richieste" in the admin of WordPress: list, detail, confirmation, rejection. */
final class RequestsPageTest extends BookingHttpTestCase
{
    private function rate(int $cents): int
    {
        return (new PricingConfigService($this->db))->createRate(PricingFixtures::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-01', '2027-07-01', $cents));
    }

    public function testTheListFiltersByStatusApartmentAndPeriod(): void
    {
        $a = $this->makeRequest('2027-06-10', '2027-06-15');
        $b = $this->makeRequest('2027-07-10', '2027-07-15', ['apartment_id' => $this->apartmentId('girasole')]);
        $c = $this->makeRequest('2027-09-10', '2027-09-15');
        $this->service->rejectRequest($c['id']);

        // «Tutte» is the explicit stato=tutte (fase WP 9): without a status the list opens on «Da gestire».
        $all = $this->page(self::REQUESTS, '&stato=tutte');
        self::assertSame(200, $all->status);
        foreach ([$a, $b, $c] as $r) {
            self::assertStringContainsString($r['reference'], $all->body);
        }

        $pending = $this->page(self::REQUESTS, '&stato=pending')->body;
        self::assertStringContainsString($a['reference'], $pending);
        self::assertStringNotContainsString($c['reference'], $pending);

        $girasole = $this->page(self::REQUESTS, '&appartamento=' . $this->apartmentId('girasole'))->body;
        self::assertStringContainsString($b['reference'], $girasole);
        self::assertStringNotContainsString($a['reference'], $girasole);

        $period = $this->page(self::REQUESTS, '&dal=2027-07-01&al=2027-08-01')->body;
        self::assertStringContainsString($b['reference'], $period);
        self::assertStringNotContainsString($a['reference'], $period);
        self::assertStringNotContainsString($c['reference'], $period);

        // A stay that only touches the period boundary does not count: [dal, al) is half-open.
        self::assertStringNotContainsString($b['reference'], $this->page(self::REQUESTS, '&dal=2027-07-15&al=2027-07-20')->body);

        $combined = $this->page(self::REQUESTS, '&stato=rejected&appartamento=' . $this->apartmentId())->body;
        self::assertStringContainsString($c['reference'], $combined);
        self::assertStringNotContainsString($a['reference'], $combined);

        // The form of the filters, sent by a browser, comes back to this page.
        self::assertStringContainsString('<input type="hidden" name="page" value="lavolta-richieste">', $all->body);
    }

    public function testTheListIsPaginated(): void
    {
        for ($i = 0; $i < 55; $i++) {
            $this->makeRequest('2027-06-10', '2027-06-12', ['first_name' => sprintf('Cliente%02d', $i)]);
        }

        $first = $this->page(self::REQUESTS)->body;
        $second = $this->page(self::REQUESTS, '&pagina=2')->body;

        // A row is one link to its request (the whole row is clickable): the links are counted.
        self::assertSame(50, substr_count($first, 'class="a-row-link"'), 'first page: 50 rows');
        self::assertSame(5, substr_count($second, 'class="a-row-link"'), 'second page: the remaining 5');
        self::assertStringContainsString('55 risultati', $first);
        self::assertStringContainsString('pagina 2 di 2', $second);
        self::assertStringContainsString('stato=pending&#038;pagina=2', $first, 'the next page keeps the view');
    }

    public function testEachListOpensOnItsDefaultView(): void
    {
        $pending = $this->makeRequest('2027-06-10', '2027-06-15', ['last_name' => 'Attesa']);
        $rejected = $this->makeRequest('2027-07-10', '2027-07-15', ['last_name' => 'Rifiutato']);
        $this->service->rejectRequest($rejected['id']);
        // Expired: still pending, arrival passed (written directly: the service refuses a past arrival).
        $this->db->prepare("UPDATE {{booking_requests}} SET check_in = '2020-01-10', check_out = '2020-01-12' WHERE id = ?")->execute([$this->makeRequest('2027-08-10', '2027-08-12', ['last_name' => 'Scaduto'])['id']]);

        $requests = $this->page(self::REQUESTS);
        self::assertSame(200, $requests->status);
        self::assertStringContainsString('Mario Attesa', $requests->body);
        self::assertStringContainsString('Mario Scaduto', $requests->body, 'the expired ones are still to close');
        self::assertStringNotContainsString('Mario Rifiutato', $requests->body);
        self::assertMatchesRegularExpression('#stato=pending" aria-current="page">Da gestire <span class="a-count">\(2\)</span>#', $requests->body);
        self::assertStringContainsString('<span class="badge badge-expired">Scaduta</span>', $requests->body, 'a badge of its own');
        self::assertSame(1, substr_count($requests->body, 'badge-expired'));
        self::assertStringContainsString('Tutte <span class="a-count">(3)</span>', $requests->body);
        self::assertStringNotContainsString('<details class="a-more" open', $requests->body, 'no other filter: closed');

        // Bookings: «In arrivo e in corso» = confirmed, not finished; the nearest first.
        $later = $this->service->createManualBooking($this->manualInput('2027-09-10', '2027-09-12', ['guest_name' => 'Ospite Settembre']));
        $sooner = $this->service->createManualBooking($this->manualInput('2027-06-10', '2027-06-12', ['guest_name' => 'Ospite Giugno']));
        $gone = $this->service->createManualBooking($this->manualInput('2027-07-10', '2027-07-12', ['guest_name' => 'Ospite Cancellato']));
        $this->service->cancelBooking($gone);
        $past = $this->service->createManualBooking($this->manualInput('2027-10-10', '2027-10-12', ['guest_name' => 'Ospite Passato']));
        $this->db->prepare("UPDATE {{bookings}} SET check_in = '2020-03-01', check_out = '2020-03-03' WHERE id = ?")->execute([$past]);

        $bookings = $this->page(self::BOOKINGS)->body;
        self::assertStringContainsString('Ospite Giugno', $bookings);
        self::assertStringNotContainsString('Ospite Cancellato', $bookings);
        self::assertStringNotContainsString('Ospite Passato', $bookings);
        self::assertLessThan(strpos($bookings, 'Ospite Settembre'), strpos($bookings, 'Ospite Giugno'), 'the nearest arrival first');
        self::assertMatchesRegularExpression('#periodo=future" aria-current="page">In arrivo e in corso <span class="a-count">\(2\)</span>#', $bookings);
        self::assertStringContainsString('Ospite Passato', $this->page(self::BOOKINGS, '&stato=confirmed&periodo=past')->body);
        self::assertStringContainsString('Ospite Cancellato', $this->page(self::BOOKINGS, '&stato=cancelled')->body);
        $everything = $this->page(self::BOOKINGS, '&stato=tutte')->body;
        foreach (['Ospite Giugno', 'Ospite Settembre', 'Ospite Cancellato', 'Ospite Passato'] as $name) {
            self::assertStringContainsString($name, $everything, $name);
        }
        unset($later, $sooner);
    }

    public function testPageTwoOfAllStaysOnAll(): void
    {
        for ($i = 0; $i < 52; $i++) {
            $this->makeRequest('2027-06-10', '2027-06-12', ['first_name' => sprintf('Cliente%02d', $i)]);
        }
        $this->service->rejectRequest($this->makeRequest('2027-07-10', '2027-07-12', ['last_name' => 'Rifiutato'])['id']);

        $first = $this->page(self::REQUESTS, '&stato=tutte')->body;
        self::assertStringContainsString('stato=tutte&#038;pagina=2', $first, 'the link of page 2 carries «Tutte»');

        $second = $this->page(self::REQUESTS, '&stato=tutte&pagina=2');
        self::assertSame(200, $second->status);
        self::assertSame(3, substr_count($second->body, 'class="a-row-link"'), '53 rows: 3 on page 2');
        self::assertMatchesRegularExpression('#stato=tutte" aria-current="page">Tutte#', $second->body, 'still «Tutte»');
        self::assertStringContainsString('stato=tutte&#038;pagina=1', $second->body, 'and back');
    }

    public function testOtherFiltersAreInAClosedBoxUnlessUsed(): void
    {
        $this->makeRequest('2027-06-10', '2027-06-15');
        $rosa = $this->apartmentId('rosa');

        $page = $this->page(self::REQUESTS, "&appartamento=$rosa&dal=2027-07-01")->body;

        self::assertStringContainsString('<details class="a-more" open>', $page);
        self::assertStringContainsString('Filtri attivi: <strong>Rosa · dal 01/07/2027</strong>', $page);
        self::assertMatchesRegularExpression('#<a href="[^"]*page=lavolta-richieste&\#038;stato=pending">Togli i filtri</a>#', $page);
        self::assertStringContainsString('<input type="hidden" name="stato" value="pending">', $page, 'filtering keeps the view');
        self::assertMatchesRegularExpression('#stato=tutte&\#038;appartamento=' . $rosa . '&\#038;dal=2027-07-01"#', $page, 'changing view keeps the filters');
        self::assertStringContainsString('Nessuna richiesta in questa vista.', $page, 'an empty state that says so');
    }

    public function testAWrongPeriodOfTheBookingsIs400AndListsNothing(): void
    {
        $this->book('2027-08-01', '2027-08-05');

        foreach (['futuro', "future' OR '1'='1", 'tutte'] as $period) {
            $response = $this->page(self::BOOKINGS, '&periodo=' . rawurlencode($period));
            self::assertSame(400, $response->status, $period);
            self::assertStringContainsString('Filtri non validi', $response->body);
            self::assertStringNotContainsString('Cliente Telefono', $response->body, "$period must not list data");
        }
        self::assertSame(400, $this->page(self::REQUESTS, '&periodo=future')->status, 'the requests have no period');
    }

    public function testInvalidFiltersAreRefusedAndNothingIsListed(): void
    {
        $this->makeRequest();
        $this->book('2027-08-01', '2027-08-05');
        $before = $this->snapshot();

        foreach ([
            [self::REQUESTS, 'stato=' . rawurlencode("' OR 1=1 --")],
            [self::REQUESTS, 'stato=pending%27%3B%20DROP%20TABLE%20bookings%3B--'],
            [self::REQUESTS, 'appartamento=' . rawurlencode('1 OR 1=1')],
            [self::REQUESTS, 'dal=' . rawurlencode("2027-01-01'; DROP TABLE bookings;--")],
            [self::REQUESTS, 'al=2027-13-45'],
            [self::REQUESTS, 'dal=2027-07-10&al=2027-07-01'],
            [self::REQUESTS, 'pagina=-1'],
            [self::REQUESTS, 'pagina=1;DROP'],
            [self::REQUESTS, 'pagina=0'],
            [self::REQUESTS, 'stato[]=pending'],
            [self::BOOKINGS, 'origine=' . rawurlencode("x' OR '1'='1")],
            [self::BOOKINGS, 'stato=pending'], // valid for requests, not for bookings
        ] as [$page, $query]) {
            $response = $this->page($page, '&' . $query);
            self::assertSame(400, $response->status, $query);
            self::assertStringContainsString('Filtri non validi', $response->body, $query);
            self::assertStringNotContainsString('SQLSTATE', $response->body, $query);
            self::assertStringNotContainsString('Mario', $response->body, "$query must not list data");
            self::assertStringNotContainsString('Cliente Telefono', $response->body, "$query must not list data");
        }
        $this->assertDatabaseUnchanged($before, 'invalid filters must not change anything');
    }

    public function testUnknownRecordsAre404InsideTheFrameOfWordPress(): void
    {
        foreach ([
            [self::REQUESTS, '&id=0'], [self::REQUESTS, '&id=999999'], [self::REQUESTS, '&id=1%20OR%201=1'], [self::REQUESTS, "&id=1'--"],
            [self::REQUESTS, '&id[]=1'], [self::REQUESTS, '&id=999999&view=rifiuta'], [self::REQUESTS, '&id=abc&view=rifiuta'], [self::REQUESTS, '&view=nuova'],
            [self::BOOKINGS, '&id=abc'], [self::BOOKINGS, '&id=999999'], [self::BOOKINGS, '&id=999999&view=modifica'], [self::BOOKINGS, '&id=abc&view=modifica'],
            [self::BOOKINGS, '&id=999999&view=cancella'], [self::BOOKINGS, '&id=999999&view=bozza'], [self::BOOKINGS, '&view=modifica'],
        ] as [$page, $query]) {
            $response = $this->page($page, $query);
            self::assertSame(404, $response->status, $page . $query);
            self::assertStringContainsString('Pagina non trovata', $response->body);
            self::assertStringContainsString('id="adminmenu"', $response->body, 'still inside WordPress');
            self::assertStringNotContainsString('SQLSTATE', $response->body);
        }
    }

    // === Detail ====================================================================

    public function testTheDetailShowsTheServerCalculatedPriceAndWarnsWhenTheListChanged(): void
    {
        $rate = $this->rate(1000);
        $request = $this->makeRequest('2027-06-10', '2027-06-13');

        $page = $this->page(self::REQUESTS, '&id=' . $request['id']);

        self::assertSame(200, $page->status);
        self::assertStringContainsString('[TEST] Bassa', $page->body);
        self::assertStringContainsString('3 notti × € 10,00', $page->body);
        self::assertStringContainsString('€ 30,00', $page->body);
        self::assertStringContainsString('Conferma la richiesta', $page->body);
        self::assertStringNotContainsString('Il listino è cambiato', $page->body);

        $this->db->exec("UPDATE {{seasonal_rates}} SET nightly_rate_cents = 2000 WHERE id = $rate");
        $changed = $this->page(self::REQUESTS, '&id=' . $request['id'])->body;
        self::assertStringContainsString('Il listino è cambiato', $changed);
        self::assertStringContainsString('€ 60,00', $changed);
    }

    public function testAnExpiredRequestCanOnlyBeRejected(): void
    {
        $request = $this->makeRequest();
        $form = $this->requestForm($request['id']); // opened while it was still valid
        $this->db->exec("UPDATE {{booking_requests}} SET check_in = '2020-01-10', check_out = '2020-01-12' WHERE id = {$request['id']}");

        $page = $this->page(self::REQUESTS, '&id=' . $request['id'])->body;
        self::assertStringContainsString('La data di arrivo di questa richiesta è già passata', $page);
        self::assertNull(Form::find($page, 'lavolta_form', 'confirm'));
        self::assertStringContainsString('view=rifiuta', $page);

        self::assertStringContainsString('già passata: non si può confermare', $this->follow($this->send($form))->body);
        self::assertSame(0, $this->countRows('bookings'));
    }

    // === Confirm ====================================================================

    public function testConfirmingCreatesTheBookingAndIsVisibleEverywhere(): void
    {
        $request = $this->makeRequest();

        $response = $this->confirm($request['id']);

        self::assertSame(303, $response->status);
        $booking = (int) $this->scalar('SELECT id FROM {{bookings}} WHERE booking_request_id = ?', [$request['id']]);
        self::assertStringEndsWith("page=lavolta-prenotazioni&id=$booking", (string) $response->location());
        self::assertSame('confirmed', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$request['id']]));
        self::assertSame('website', $this->scalar('SELECT origin FROM {{bookings}} WHERE id = ?', [$booking]));
        self::assertSame(1, $this->audit('booking_request', 'status_changed'));
        self::assertSame(1, $this->audit('booking', 'created'));

        $detail = $this->follow($response);
        self::assertStringContainsString('Richiesta confermata', $detail->body, 'message on the next page');
        self::assertStringContainsString('Mario Rossi', $detail->body);
        self::assertStringNotContainsString('Richiesta confermata', $this->page(self::BOOKINGS, "&id=$booking")->body, 'shown once');

        self::assertStringNotContainsString('Conferma la richiesta', $this->page(self::REQUESTS, '&id=' . $request['id'])->body, 'no more decision buttons');
        self::assertStringContainsString('Confermata', $this->page(self::REQUESTS, '&stato=confirmed')->body);
    }

    public function testConfirmingATakenPeriodSaysWhatBlocksItAndChangesNothing(): void
    {
        $first = $this->makeRequest('2027-06-10', '2027-06-15');
        $second = $this->makeRequest('2027-06-12', '2027-06-18', ['first_name' => 'Anna']);
        $this->follow($this->confirm($first['id']));
        $form = $this->requestForm($second['id']);
        $before = $this->snapshot();

        $response = $this->send($form);

        self::assertSame(303, $response->status);
        self::assertStringEndsWith('page=lavolta-richieste&id=' . $second['id'], (string) $response->location());
        $page = $this->follow($response)->body;
        self::assertStringContainsString('Le date non sono disponibili', $page);
        self::assertStringContainsString('prenotazione n.', $page);
        self::assertStringContainsString('10/06/2027', $page);
        $this->assertDatabaseUnchanged($before, 'a refused confirmation must not change anything');
    }

    public function testRepeatingAConfirmationDoesNotDuplicateTheBooking(): void
    {
        $request = $this->makeRequest();
        $form = $this->requestForm($request['id']);
        $this->follow($this->send($form));

        $again = $this->send($form);

        self::assertStringContainsString('già stata gestita', $this->follow($again)->body);
        self::assertSame(1, $this->countRows('bookings'));
    }

    // === Reject ====================================================================

    public function testRejecting(): void
    {
        $request = $this->makeRequest();
        $confirm = $this->requestForm($request['id']);

        $response = $this->reject($request['id']);

        self::assertStringEndsWith('page=lavolta-richieste&id=' . $request['id'], (string) $response->location());
        self::assertSame('rejected', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$request['id']]));
        self::assertSame(0, $this->countRows('bookings'));
        self::assertStringContainsString('Richiesta rifiutata', $this->follow($response)->body);
        self::assertSame(1, $this->audit('booking_request', 'status_changed'));

        self::assertStringContainsString('già stata gestita', $this->follow($this->send($confirm))->body, 'a rejected request cannot be confirmed');
        self::assertSame(0, $this->countRows('bookings'));
    }

    public function testADirectRejectionWithoutTheConfirmationStepChangesNothing(): void
    {
        $request = $this->makeRequest();
        $form = $this->requestForm($request['id'], 'reject');
        $before = $this->snapshot();

        $response = $this->send($form, ['conferma' => '']);

        self::assertSame(303, $response->status);
        self::assertStringEndsWith('page=lavolta-richieste&id=' . $request['id'] . '&view=rifiuta', (string) $response->location());
        self::assertSame(0, $this->countRows('email_outbox', "type = 'request_rejected'"));
        $this->assertDatabaseUnchanged($before, 'a rejection without the confirmation step must not write anything');
    }

    public function testTheConfirmationScreenShowsTheSummaryAndWritesNothing(): void
    {
        $request = $this->makeRequest('2027-06-10', '2027-06-15', ['email' => 'ospite.prova@example.test']);
        $before = $this->snapshot();

        $page = $this->page(self::REQUESTS, '&view=rifiuta&id=' . $request['id']);

        self::assertSame(200, $page->status);
        self::assertStringContainsString($request['reference'], $page->body);
        self::assertStringContainsString('ospite.prova@example.test', $page->body);
        self::assertStringContainsString('Rifiuta e avvisa', $page->body);
        self::assertStringContainsString('Torna indietro', $page->body);
        $this->assertDatabaseUnchanged($before, 'the confirmation screen only reads');
    }

    public function testADecidedRequestHasNoConfirmationScreen(): void
    {
        $request = $this->makeRequest();
        $this->follow($this->reject($request['id']));

        $again = $this->page(self::REQUESTS, '&view=rifiuta&id=' . $request['id']);

        self::assertSame(303, $again->status);
        self::assertStringEndsWith('page=lavolta-richieste&id=' . $request['id'], (string) $again->location());
        self::assertStringContainsString('già stata gestita', $this->follow($again)->body);
    }

    public function testTheRejectionIsSeparatedFromTheConfirmation(): void
    {
        $request = $this->makeRequest();

        $body = $this->page(self::REQUESTS, '&id=' . $request['id'])->body;

        self::assertStringContainsString('Conferma la richiesta', $body);
        self::assertStringContainsString('button-danger', $body);
        self::assertNull(Form::find($body, 'lavolta_form', 'reject'), 'no one-click rejection on the request page');
    }
}
