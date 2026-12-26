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

        $all = $this->page(self::REQUESTS);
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

        self::assertSame(50, substr_count($first, '<td>LV-'), 'first page: 50 rows');
        self::assertSame(5, substr_count($second, '<td>LV-'), 'second page: the remaining 5');
        self::assertStringContainsString('55 risultati', $first);
        self::assertStringContainsString('pagina 2 di 2', $second);
        self::assertStringContainsString('pagina=2', $first);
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
        self::assertStringContainsString('Conferma richiesta', $page->body);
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

        self::assertStringNotContainsString('Conferma richiesta', $this->page(self::REQUESTS, '&id=' . $request['id'])->body, 'no more decision buttons');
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

        self::assertStringContainsString('Conferma richiesta', $body);
        self::assertStringContainsString('button-danger', $body);
        self::assertNull(Form::find($body, 'lavolta_form', 'reject'), 'no one-click rejection on the request page');
    }
}
