<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\BookingHttpTestCase;
use LaVolta\Tests\Support\Http\Form;
use LaVolta\Tests\Support\Http\HttpResponse;

/** Closed dates, calendar, history and the figures of the dashboard. */
final class OperationsPagesTest extends BookingHttpTestCase
{
    private const BLOCKS = 'lavolta-blocchi';
    private const CALENDAR = 'lavolta-calendario';
    private const AUDIT = 'lavolta-storico';

    private function blockForm(): Form
    {
        return $this->form($this->admin, self::adminPath(self::BLOCKS), 'lavolta_form', 'create');
    }

    /** @param array<string, string> $values */
    private function block(array $values): HttpResponse
    {
        return $this->send($this->blockForm(), $values);
    }

    private function removeForm(int $id): Form
    {
        $form = $this->form($this->admin, self::adminPath(self::BLOCKS), 'lavolta_form', 'remove');
        self::assertStringEndsWith('&id=' . $id, $form->action);
        return $form;
    }

    /** The main row of an apartment in the month table (its request lanes are rows of their own). */
    private static function calendarRow(string $html, string $apartment): string
    {
        self::assertSame(1, preg_match('#<th scope="row" class="cal-apt">(?:<a [^>]*>)?' . $apartment . '(?:</a>)?</th>(.*?)</tr>#s', $html, $m), $apartment);
        return $m[1];
    }

    /** Nights covered by the bars of one kind (booking, closed) in a row: each bar is one cell with data-nights. */
    private static function nights(string $row, string $kind): int
    {
        preg_match_all('#class="cal-bar cal-' . $kind . '[^"]*" data-nights="(\d+)"#', $row, $m);
        return array_sum(array_map('intval', $m[1]));
    }

    // === Blocks ===================================================================

    public function testBlockLifecycleAndCalendar(): void
    {
        $create = $this->block(['apartment_id' => (string) $this->apartmentId('rosa'), 'start_date' => '2027-06-20', 'end_date' => '2027-06-23', 'reason' => "Imbiancatura dell'ingresso"]);

        $blockId = (int) $this->scalar('SELECT id FROM {{availability_blocks}}');
        $page = $this->follow($create)->body;
        self::assertStringContainsString('Date chiuse: non sono più prenotabili', $page);
        self::assertStringContainsString('Imbiancatura dell&#039;ingresso', $page, 'no backslash added');
        self::assertSame(1, $this->audit('availability_block', 'created'));

        $calendar = $this->page(self::CALENDAR, '&mese=2027-06')->body;
        self::assertSame(3, self::nights(self::calendarRow($calendar, 'Rosa'), 'closed'), 'nights 20, 21 and 22 are blocked, the 23rd is free');
        self::assertStringContainsString('data-from="2027-06-20" data-to="2027-06-23"', self::calendarRow($calendar, 'Rosa'));

        // The block really closes the dates.
        self::assertSame(409, $this->createFromForm(['apartment_id' => (string) $this->apartmentId('rosa'), 'check_in' => '2027-06-21', 'check_out' => '2027-06-22'])->status);

        $remove = $this->removeForm($blockId);
        self::assertStringContainsString('Date riaperte', $this->follow($this->send($remove))->body);
        self::assertSame(0, $this->countRows('availability_blocks'));
        self::assertSame(1, $this->audit('availability_block', 'deleted'));

        self::assertStringContainsString('Blocco non trovato', $this->follow($this->send($remove))->body);
    }

    public function testBlockOverAConfirmedBookingIsRefusedWithTheConflictShown(): void
    {
        $booking = $this->book('2027-06-10', '2027-06-15');
        $form = $this->blockForm();
        $before = $this->snapshot();

        $response = $this->send($form, ['apartment_id' => (string) $this->apartmentId(), 'start_date' => '2027-06-12', 'end_date' => '2027-06-20']);

        self::assertSame(409, $response->status);
        self::assertStringContainsString('prenotazione n. ' . $booking, $response->body);
        self::assertStringContainsString('value="2027-06-12"', $response->body);
        $this->assertDatabaseUnchanged($before, 'a refused block must not be stored');
    }

    public function testABusyDatabaseGives409OnANewBlockAndKeepsWhatWasTyped(): void
    {
        $form = $this->blockForm();
        $this->db->beginTransaction();
        try {
            $this->scalar('SELECT id FROM {{apartments}} WHERE id = ? FOR UPDATE', [$this->apartmentId()]);
            $response = $this->send($form, ['apartment_id' => (string) $this->apartmentId(), 'start_date' => '2027-06-20', 'end_date' => '2027-06-23', 'reason' => 'In attesa del lucchetto']);
        } finally {
            $this->db->rollBack();
        }

        self::assertSame(409, $response->status);
        self::assertStringContainsString('Il sistema è occupato', $response->body);
        foreach (['value="2027-06-20"', 'value="2027-06-23"', 'value="In attesa del lucchetto"'] as $kept) {
            self::assertStringContainsString($kept, $response->body);
        }
        self::assertSame(0, $this->countRows('availability_blocks'));
    }

    public function testABusyDatabaseOnARemovalGivesAMessageAndKeepsTheBlock(): void
    {
        $this->follow($this->block(['apartment_id' => (string) $this->apartmentId(), 'start_date' => '2027-06-20', 'end_date' => '2027-06-23']));
        $form = $this->removeForm((int) $this->scalar('SELECT id FROM {{availability_blocks}}'));

        $this->db->beginTransaction();
        try {
            $this->scalar('SELECT id FROM {{apartments}} WHERE id = ? FOR UPDATE', [$this->apartmentId()]);
            $response = $this->send($form);
        } finally {
            $this->db->rollBack();
        }

        self::assertSame(303, $response->status);
        self::assertStringEndsWith('page=' . self::BLOCKS, (string) $response->location());
        self::assertStringContainsString('Il sistema è occupato', $this->follow($response)->body);
        self::assertSame(1, $this->countRows('availability_blocks'));
    }

    public function testBlockValidationMapsDateErrorsToTheFormFields(): void
    {
        $response = $this->block(['apartment_id' => (string) $this->apartmentId(), 'start_date' => '2027-06-20', 'end_date' => '2027-06-10']);

        self::assertSame(422, $response->status);
        self::assertStringContainsString('id="err-end_date"', $response->body);
        self::assertSame(422, $this->block(['apartment_id' => '999999', 'start_date' => '2027-06-10', 'end_date' => '2027-06-12'])->status);
        self::assertSame(0, $this->countRows('availability_blocks'));
    }

    public function testASeasonalClosureFromTheBlocksPage(): void
    {
        self::assertStringContainsString('Tutti gli appartamenti (chiusura)', $this->page(self::BLOCKS)->body);

        $response = $this->block(['apartment_id' => 'all', 'start_date' => '2027-01-15', 'end_date' => '2027-02-15', 'reason' => 'chiusura invernale']);

        self::assertStringContainsString('Date chiuse su tutti gli appartamenti (6)', $this->follow($response)->body);
        self::assertSame(6, $this->countRows('availability_blocks'));
    }

    public function testAClosureWithABookingInTheWayCreatesNothingAndNamesTheApartment(): void
    {
        $this->book('2027-01-20', '2027-01-25', 'rosa');

        $response = $this->block(['apartment_id' => 'all', 'start_date' => '2027-01-15', 'end_date' => '2027-02-15']);

        self::assertSame(409, $response->status);
        self::assertStringContainsString('Rosa: prenotazione n.', $response->body);
        self::assertStringContainsString('value="2027-01-15"', $response->body);
        self::assertSame(0, $this->countRows('availability_blocks'));
    }

    // === Calendar =================================================================

    public function testCalendarShowsBookingsOnTheRightNightsAndValidatesTheMonth(): void
    {
        $this->book('2027-06-10', '2027-06-15'); // nights 10..14

        $page = $this->page(self::CALENDAR, '&mese=2027-06');
        self::assertSame(200, $page->status);
        self::assertSame(5, self::nights(self::calendarRow($page->body, 'Margherita'), 'booking'));
        self::assertSame(1, substr_count(self::calendarRow($page->body, 'Margherita'), 'cal-booking'), 'one bar, not one cell per night');
        self::assertSame(0, self::nights(self::calendarRow($page->body, 'Rosa'), 'booking'));
        self::assertStringContainsString('giugno 2027', $page->body);
        self::assertStringContainsString('mese=2027-05', $page->body);
        self::assertStringContainsString('mese=2027-07', $page->body);

        // A stay crossing the month boundary shows only in the nights that belong to each month.
        $this->book('2027-07-29', '2027-08-03', 'girasole');
        $july = self::calendarRow($this->page(self::CALENDAR, '&mese=2027-07')->body, 'Girasole');
        self::assertSame(3, self::nights($july, 'booking'), 'nights 29, 30 and 31 July');
        self::assertStringContainsString('cal-cont-end', $july);
        $august = self::calendarRow($this->page(self::CALENDAR, '&mese=2027-08')->body, 'Girasole');
        self::assertSame(2, self::nights($august, 'booking'), 'nights 1 and 2 August; check-out day 3 is free');
        self::assertStringContainsString('cal-cont-start', $august);

        foreach (['2027-13', 'abc', '2027-6', '1999-12', '2101-01', '2027-06-01'] as $month) {
            self::assertSame(400, $this->page(self::CALENDAR, '&mese=' . $month)->status, $month);
        }
        self::assertSame(200, $this->page(self::CALENDAR)->status, 'default: current month');
    }

    // === History, dashboard, filters ==============================================

    public function testAuditLogListsWhatHappened(): void
    {
        $request = $this->makeRequest();
        $this->follow($this->confirm($request['id']));
        $this->follow($this->block(['apartment_id' => (string) $this->apartmentId('rosa'), 'start_date' => '2027-09-01', 'end_date' => '2027-09-03', 'reason' => 'Prova']));

        $all = $this->page(self::AUDIT);
        self::assertSame(200, $all->status);
        self::assertStringContainsString('Richiesta pending → confirmed', $all->body);
        self::assertStringContainsString('Blocco disponibilità creato', $all->body);
        self::assertStringContainsString('<pre>', $all->body);

        $onlyBlocks = $this->page(self::AUDIT, '&tipo=availability_block')->body;
        self::assertStringContainsString('Blocco disponibilità creato', $onlyBlocks);
        self::assertStringNotContainsString('Richiesta pending → confirmed', $onlyBlocks);
    }

    public function testAuditLogIsPaginatedAndKeepsItsFilter(): void
    {
        $insert = $this->db->prepare("INSERT INTO {{audit_log}} (entity_type, entity_id, action, summary) VALUES ('booking', ?, 'created', 'Voce di prova')");
        for ($i = 1; $i <= 55; $i++) {
            $insert->execute([$i]);
        }

        $first = $this->page(self::AUDIT, '&tipo=booking')->body;

        self::assertSame(50, substr_count($first, 'Voce di prova'));
        self::assertStringContainsString('pagina 1 di 2', $first);
        self::assertStringContainsString('tipo=booking&#038;pagina=2', $first);
        self::assertSame(5, substr_count($this->page(self::AUDIT, '&tipo=booking&pagina=2')->body, 'Voce di prova'));
    }

    public function testInvalidFiltersAndUnknownRecordsAreRefusedAndChangeNothing(): void
    {
        $this->book('2027-08-01', '2027-08-05');
        $before = $this->snapshot();

        foreach ([
            [self::AUDIT, '&tipo=' . rawurlencode('audit_log; DROP TABLE x'), 400],
            [self::AUDIT, '&tipo[]=booking', 400],
            [self::AUDIT, '&pagina=0', 400],
            ['lavolta-email', '&stato=inviata', 400],
            ['lavolta-email', '&stato=' . rawurlencode("' OR 1=1"), 400],
            ['lavolta-email', '&stato[]=sent', 400],
            ['lavolta-email', '&pagina=0', 400],
            [self::BLOCKS, '&id=1', 404],
            ['lavolta-email', '&id=1', 404],
        ] as [$page, $query, $status]) {
            $response = $this->page($page, $query);
            self::assertSame($status, $response->status, $page . $query);
            self::assertStringNotContainsString('SQLSTATE', $response->body);
        }
        $this->assertDatabaseUnchanged($before, 'reading must not change anything');
    }

    public function testTheDashboardLinksToBlocksAndEmail(): void
    {
        $this->book('2099-01-10', '2099-01-12');
        $this->service->createBlock($this->apartmentId('rosa'), '2099-02-01', '2099-02-03');

        $page = $this->page('lavolta')->body;

        // Fase WP 9, block B: the figures that stay are small links at the bottom; the e-mail is a warning only when
        // something did not leave.
        self::assertMatchesRegularExpression('#<a href="[^"]*page=lavolta-blocchi">Date chiuse da oggi in poi: 1</a>#', $page);
        self::assertMatchesRegularExpression('#<a href="[^"]*page=lavolta-prenotazioni">Prenotazioni in arrivo e in corso: 1</a>#', $page);
        self::assertStringNotContainsString('email non inviat', $page, 'no warning without a failed e-mail');
        foreach (['lavolta-calendario', 'lavolta-storico', 'lavolta-export'] as $slug) {
            self::assertStringContainsString('page=' . $slug, $page, "$slug is in the menu");
        }
    }

    public function testGuestSuppliedTextIsEscapedOnTheseScreens(): void
    {
        $this->service->createManualBooking($this->manualInput('2027-06-10', '2027-06-12', ['guest_name' => '"><script>alert(1)</script>']));
        $this->service->createBlock($this->apartmentId('rosa'), '2027-06-20', '2027-06-22', '<i onmouseover=alert(1)>blocco</i>');

        foreach ([self::adminPath(self::CALENDAR, '&mese=2027-06'), self::adminPath(self::BLOCKS), self::adminPath(self::AUDIT)] as $path) {
            $body = $this->admin->get($path)->body;
            self::assertStringNotContainsString('<script>alert(1)</script>', $body, $path);
            self::assertStringNotContainsString('<i onmouseover', $body, $path);
        }
        self::assertStringContainsString('&lt;i onmouseover=alert(1)&gt;blocco&lt;/i&gt;', $this->page(self::BLOCKS)->body);
        self::assertStringContainsString('title="&quot;&gt;&lt;script&gt;', $this->page(self::CALENDAR, '&mese=2027-06')->body, 'attribute context is escaped too');
    }
}
