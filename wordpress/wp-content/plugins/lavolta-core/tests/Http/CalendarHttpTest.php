<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\BookingHttpTestCase;
use LaVolta\Tests\Support\Http\Form;

/**
 * The calendar of fase WP 9 (blocco C): legend and headers, the choice of free nights in two clicks (GET only, never
 * a write), the short form that closes the chosen dates and returns to the month, the prefilled forms, the filter of
 * one apartment and the agenda. The POST itself stays protected as in OperationsSecurityTest.
 */
final class CalendarHttpTest extends BookingHttpTestCase
{
    private const CALENDAR = 'lavolta-calendario';
    private const BLOCKS = 'lavolta-blocchi';

    private function choice(string $slug, string $from, ?string $to = null, string $month = '2027-06'): string
    {
        return "&mese=$month&sel_apt=" . $this->apartmentId($slug) . "&sel_da=$from" . ($to === null ? '' : "&sel_al=$to");
    }

    /** The form "Chiudi queste date" of the calendar, with the nights chosen. */
    private function closeForm(string $from = '2027-06-10', string $to = '2027-06-14'): Form
    {
        $form = $this->form($this->admin, self::adminPath(self::CALENDAR, $this->choice('rosa', $from, $to)), 'lavolta_form', 'create');
        self::assertStringEndsWith('page=' . self::BLOCKS, $form->action);
        return $form;
    }

    public function testTheMonthHasALegendDayHeadersAndTodayOnlyInTheCurrentMonth(): void
    {
        $june = $this->page(self::CALENDAR, '&mese=2027-06')->body;

        self::assertStringContainsString('<ul class="cal-legend"', $june);
        foreach (['Prenotata', 'Chiusa', 'Richiesta in attesa', 'Libera', 'Oggi'] as $word) {
            self::assertMatchesRegularExpression('#<li><span class="cal-swatch[^"]*" aria-hidden="true"></span>' . $word . '</li>#', $june, "legend: $word");
        }
        self::assertStringContainsString('<caption>giugno 2027</caption>', $june);
        self::assertSame(30, substr_count($june, '<th scope="col" class="cal-day'), 'one column per night of June');
        self::assertStringContainsString('<abbr title="martedì">ma</abbr><span class="cal-num">1</span>', $june, '1 June 2027 is a Tuesday');
        self::assertMatchesRegularExpression('#<th scope="col" class="cal-day cal-we"><abbr title="sabato">sa</abbr><span class="cal-num">5</span>#', $june);
        self::assertStringContainsString('<th scope="col" class="cal-apt">Appartamento</th>', $june);
        self::assertSame(6, substr_count($june, '<th scope="row" class="cal-apt">'), 'one row per apartment');
        self::assertStringContainsString('href="#cal-mesi"', $june);
        self::assertStringContainsString('href="#cal-agenda"', $june);
        self::assertStringContainsString('id="cal-agenda"', $june);
        self::assertStringNotContainsString('aria-current="date"', $june, 'today is not in June 2027');

        $current = $this->page(self::CALENDAR)->body;
        self::assertSame(1, substr_count($current, 'aria-current="date"'));
        self::assertMatchesRegularExpression('#<th scope="col" class="cal-day[^"]* cal-today" aria-current="date">.*?<span class="visually-hidden"> oggi</span></th>#', $current);
    }

    public function testEveryFreeNightIsALinkWithAFullName(): void
    {
        $this->book('2027-06-10', '2027-06-15', 'rosa');
        $page = $this->page(self::CALENDAR, '&mese=2027-06')->body;

        self::assertStringContainsString('aria-label="Notte del 9 giugno, Rosa, libera: scegli come arrivo"', $page);
        self::assertStringNotContainsString('aria-label="Notte del 10 giugno, Rosa, libera', $page, 'a booked night is not offered');
        self::assertStringContainsString('aria-label="Notte del 15 giugno, Rosa, libera: scegli come arrivo"', $page, 'the departure day is free');
        self::assertMatchesRegularExpression('#aria-label="Prenotazione n\. \d+, Cliente Telefono, Rosa, dal 10/06/2027 al 15/06/2027, 5 notti"#', $page);
        self::assertStringContainsString('sel_da=2027-06-09#scelta', $page);
        self::assertStringNotContainsString('<a href="#"', $page);
    }

    public function testChoosingNightsWritesNothingAndOffersTheTwoWays(): void
    {
        $this->book('2027-06-16', '2027-06-20', 'rosa');
        $before = $this->snapshot();

        $first = $this->page(self::CALENDAR, $this->choice('rosa', '2027-06-10'));
        self::assertSame(200, $first->status);
        self::assertStringContainsString('<div class="cal-choice-box" id="scelta" role="status">', $first->body);
        self::assertStringContainsString('Arrivo 10/06/2027 in Rosa.', $first->body);
        self::assertStringContainsString('Solo questa notte', $first->body);
        self::assertStringContainsString('class="cal-free cal-sel-start"', $first->body);
        self::assertSame(5, substr_count($first->body, ': scegli come ultima notte'), 'nights 11..15, up to the booking of the 16th');
        self::assertStringNotContainsString('libera: scegli come arrivo', $first->body, 'meanwhile no other night is a link');
        self::assertStringContainsString('sel_al=2027-06-16#scelta', $first->body, 'leaving the day the next guest arrives');
        self::assertStringNotContainsString('sel_al=2027-06-17', $first->body);

        $second = $this->page(self::CALENDAR, $this->choice('rosa', '2027-06-10', '2027-06-14'));
        self::assertSame(200, $second->status);
        self::assertStringContainsString('Rosa, dal 10/06/2027 al 14/06/2027 (4 notti).', $second->body);
        self::assertSame(4, substr_count($second->body, 'cal-selected'));
        $rosa = $this->apartmentId('rosa');
        self::assertStringContainsString('page=lavolta-prenotazioni&#038;view=nuova&#038;apartment_id=' . $rosa . '&#038;check_in=2027-06-10&#038;check_out=2027-06-14', $second->body);
        $form = Form::find($second->body, 'lavolta_form', 'create');
        self::assertNotNull($form);
        self::assertSame(['apartment_id' => (string) $rosa, 'start_date' => '2027-06-10', 'end_date' => '2027-06-14', 'torna' => 'calendario', 'mese' => '2027-06'],
            array_intersect_key($form->fields, array_flip(['apartment_id', 'start_date', 'end_date', 'torna', 'mese'])));
        self::assertArrayHasKey('_lavolta_nonce', $form->fields);

        $this->assertDatabaseUnchanged($before, 'choosing nights is reading only');
    }

    public function testAWrongChoiceIsIgnoredInSilence(): void
    {
        $this->book('2027-06-16', '2027-06-20', 'rosa');
        $rosa = $this->apartmentId('rosa');
        $before = $this->snapshot();

        foreach ([
            "&sel_apt=999999&sel_da=2027-06-10",
            "&sel_apt=abc&sel_da=2027-06-10",
            "&sel_apt[]=$rosa&sel_da=2027-06-10",
            "&sel_apt=$rosa&sel_da=2027-02-30",
            "&sel_apt=$rosa&sel_da=" . rawurlencode('<b id=x1>'),
            "&sel_apt=$rosa&sel_da=2020-06-10",
            "&sel_apt=$rosa&sel_da=2027-06-17",
            "&sel_apt=$rosa&sel_da=2027-06-10&sel_al=2027-06-10",
            "&sel_apt=$rosa&sel_da=2027-06-10&sel_al=2027-06-18",
            "&sel_apt=$rosa&sel_da=2027-06-10&sel_al=" . rawurlencode("' OR 1=1"),
        ] as $query) {
            $response = $this->page(self::CALENDAR, '&mese=2027-06' . $query);
            self::assertSame(200, $response->status, $query);
            self::assertStringNotContainsString('id="scelta"', $response->body, $query);
            self::assertStringNotContainsString('<b id=x1>', $response->body, $query);
            self::assertStringNotContainsString('SQLSTATE', $response->body, $query);
        }
        $this->assertDatabaseUnchanged($before, 'nothing is written');
    }

    public function testClosingTheChosenDatesReturnsToTheMonth(): void
    {
        $response = $this->send($this->closeForm(), ['reason' => 'lavori']);

        self::assertSame(303, $response->status);
        self::assertStringEndsWith('page=lavolta-calendario&mese=2027-06', (string) $response->location());
        $block = $this->row('SELECT apartment_id, start_date, end_date, reason FROM {{availability_blocks}}');
        self::assertSame([$this->apartmentId('rosa'), '2027-06-10', '2027-06-14', 'lavori'], [(int) $block['apartment_id'], $block['start_date'], $block['end_date'], $block['reason']]);
        self::assertSame(1, $this->audit('availability_block', 'created'));

        $page = $this->follow($response)->body;
        self::assertStringContainsString('Date chiuse: non sono più prenotabili', $page);
        self::assertMatchesRegularExpression('#class="cal-bar cal-closed" data-nights="4" data-from="2027-06-10" data-to="2027-06-14"><a href="[^"]*page=lavolta-blocchi&\#038;appartamento=\d+&\#038;mese=2027-06"#', $page);
        self::assertStringContainsString('Chiuso: lavori', $page);
    }

    public function testTheReturnIsAClosedListNeverAnAddress(): void
    {
        foreach ([
            ['torna' => 'https://evil.example/'],
            ['torna' => '//evil.example'],
            ['torna' => 'calendario', 'mese' => 'https://evil.example'],
            ['torna' => 'calendario', 'mese' => '2027-13'],
            ['torna' => 'storico'],
        ] as $i => $values) {
            $response = $this->send($this->closeForm('2027-07-0' . ($i + 1), '2027-07-0' . ($i + 2)), $values);
            self::assertSame(303, $response->status, json_encode($values));
            self::assertStringEndsWith('page=' . self::BLOCKS, (string) $response->location(), json_encode($values));
        }
        self::assertSame(5, $this->countRows('availability_blocks'));
    }

    public function testNightsTakenMeanwhileAreRefusedUnderLock(): void
    {
        $form = $this->closeForm();
        $this->book('2027-06-12', '2027-06-13', 'rosa');
        $before = $this->snapshot();

        $response = $this->send($form);

        self::assertSame(409, $response->status);
        self::assertStringContainsString('prenotazione n.', $response->body);
        self::assertMatchesRegularExpression('#<input type="hidden" name="torna" value="calendario">\s*<input type="hidden" name="mese" value="2027-06">#', $response->body, 'a retry still returns to the month');
        $this->assertDatabaseUnchanged($before, 'nothing stored');
    }

    public function testTheManualBookingIsPrefilledOnlyWithValidValues(): void
    {
        $rosa = $this->apartmentId('rosa');

        $page = $this->page('lavolta-prenotazioni', "&view=nuova&apartment_id=$rosa&check_in=2027-06-10&check_out=2027-06-14")->body;
        self::assertStringContainsString('<option value="' . $rosa . '" selected>', $page);
        self::assertStringContainsString('id="check_in" name="check_in" value="2027-06-10"', $page);
        self::assertStringContainsString('id="check_out" name="check_out" value="2027-06-14"', $page);

        $before = $this->snapshot();
        $wrong = $this->page('lavolta-prenotazioni', '&view=nuova&apartment_id=999999&check_in=2027-02-30&check_out=' . rawurlencode('"><b id=x1>'));
        self::assertSame(200, $wrong->status);
        self::assertStringNotContainsString('" selected>', $wrong->body);
        self::assertStringContainsString('id="check_in" name="check_in" value=""', $wrong->body);
        self::assertStringContainsString('id="check_out" name="check_out" value=""', $wrong->body);
        self::assertStringNotContainsString('<b id=x1>', $wrong->body);
        $this->assertDatabaseUnchanged($before, 'a form is only shown');
    }

    public function testTheClosedDatesPageIsPrefilledAndFiltered(): void
    {
        $rosa = $this->apartmentId('rosa');
        $this->service->createBlock($rosa, '2027-06-20', '2027-06-22', 'giugno rosa');
        $this->service->createBlock($rosa, '2027-08-01', '2027-08-03', 'agosto rosa');
        $this->service->createBlock($this->apartmentId(), '2027-06-20', '2027-06-22', 'giugno margherita');

        $page = $this->page(self::BLOCKS, "&apartment_id=$rosa&start_date=2027-06-10&end_date=2027-06-14");
        self::assertSame(200, $page->status);
        self::assertStringContainsString('<h1>Date chiuse</h1>', $page->body);
        self::assertStringContainsString('<option value="' . $rosa . '" selected>', $page->body);
        self::assertStringContainsString('value="2027-06-10"', $page->body);
        self::assertStringContainsString('value="2027-06-14"', $page->body);

        $filtered = $this->page(self::BLOCKS, "&appartamento=$rosa&mese=2027-06")->body;
        self::assertStringContainsString('giugno rosa', $filtered);
        self::assertStringNotContainsString('agosto rosa', $filtered);
        self::assertStringNotContainsString('giugno margherita', $filtered);
        self::assertStringContainsString('Rosa · giugno 2027', $filtered);

        $bad = $this->page(self::BLOCKS, '&appartamento=abc&apartment_id=' . rawurlencode('1 OR 1=1') . '&start_date=domani');
        self::assertSame(400, $bad->status);
        self::assertStringContainsString('Filtro non valido', $bad->body);
        self::assertStringContainsString('agosto rosa', $bad->body, 'the whole list instead');
        self::assertStringNotContainsString('" selected>', $bad->body);
    }

    public function testPendingRequestsHaveLanesOfTheirOwn(): void
    {
        $first = $this->makeRequest('2027-06-10', '2027-06-15');
        $this->makeRequest('2027-06-12', '2027-06-14', ['last_name' => 'Bianchi']);

        $page = $this->page(self::CALENDAR, '&mese=2027-06')->body;
        self::assertSame(2, substr_count($page, '<th scope="row" class="cal-lane-head">Richieste in attesa<span class="visually-hidden"> – Margherita</span></th>'), 'two overlapping requests, two lanes');
        self::assertSame(2, substr_count($page, 'class="cal-bar cal-request"'));
        self::assertStringContainsString('page=lavolta-richieste&#038;id=' . $first['id'], $page);
        self::assertStringContainsString('aria-label="Richiesta in attesa ' . $first['reference'] . ', Mario Rossi, Margherita, dal 10/06/2027 al 15/06/2027, 5 notti"', $page);
        self::assertStringContainsString('? Bianchi', $page);
        self::assertStringContainsString('aria-label="Notte del 10 giugno, Margherita, libera: scegli come arrivo"', $page, 'a request does not hold the night');
    }

    public function testOneApartmentShowsThreeMonthsAndTheSelectsChooseTheMonth(): void
    {
        $rosa = $this->apartmentId('rosa');

        $one = $this->page(self::CALENDAR, "&mese=2027-06&appartamento=$rosa");
        self::assertSame(200, $one->status);
        foreach (['giugno', 'luglio', 'agosto'] as $month) {
            self::assertStringContainsString("<caption>$month 2027</caption>", $one->body);
        }
        self::assertSame(3, substr_count($one->body, '<th scope="row" class="cal-apt">Rosa</th>'));
        self::assertStringNotContainsString('Margherita', (string) strstr($one->body, 'id="cal-mesi"'), 'only Rosa below the tools');
        self::assertStringContainsString('mese=2027-07&#038;appartamento=' . $rosa, $one->body, 'next month keeps the apartment');

        $july = $this->page(self::CALENDAR, '&mm=07&anno=2027&appartamento=');
        self::assertSame(200, $july->status);
        self::assertStringContainsString('<caption>luglio 2027</caption>', $july->body);

        self::assertSame(400, $this->page(self::CALENDAR, '&mm=13&anno=2027')->status);
        self::assertSame(400, $this->page(self::CALENDAR, '&mese=2027-06&appartamento=abc')->status);
        self::assertSame(400, $this->page(self::CALENDAR, '&mese=2027-06&appartamento=999999')->status);
    }

    public function testTheAgendaListsTheMonthForPhones(): void
    {
        $this->book('2027-06-10', '2027-06-15', 'rosa');
        $this->service->createBlock($this->apartmentId('rosa'), '2027-06-20', '2027-06-23', 'lavori');

        $page = $this->page(self::CALENDAR, '&mese=2027-06')->body;
        $agenda = (string) strstr($page, 'id="cal-agenda"');
        self::assertStringContainsString('10–15 giu · Cliente Telefono (5 notti)', $agenda);
        self::assertStringContainsString('20–23 giu · Chiuso: lavori', $agenda);
        self::assertStringContainsString('Libero, notti 15–19 giu', $agenda);
        self::assertStringContainsString('aria-label="Scegli 15 giugno come arrivo in Rosa"', $agenda);
    }
}
