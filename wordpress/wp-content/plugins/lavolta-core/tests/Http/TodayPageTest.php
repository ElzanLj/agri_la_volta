<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Admin\CalendarMonth;
use LaVolta\Support\BusinessDay;
use LaVolta\Tests\Support\Http\BookingHttpTestCase;

/**
 * Gestione › Oggi (fase WP 9, block B): what to do, who arrives and leaves, tonight. The dates are the farm's
 * (BusinessDay, Europe/Rome): the queries at 00:30 Italian time are proved in Integration/TodayQueriesTest.
 */
final class TodayPageTest extends BookingHttpTestCase
{
    /** A confirmed booking moved to these dates (the service refuses an arrival in the past). */
    private function stay(string $in, string $out, string $slug, string $guest): int
    {
        $id = $this->service->createManualBooking($this->manualInput('2030-01-10', '2030-01-12', ['apartment_id' => $this->apartmentId($slug), 'guest_name' => $guest]));
        $this->db->prepare('UPDATE {{bookings}} SET check_in = ?, check_out = ? WHERE id = ?')->execute([$in, $out, $id]);
        return $id;
    }

    public function testArrivalsDeparturesAndTonight(): void
    {
        $today = BusinessDay::today();
        $this->stay($today, CalendarMonth::addDays($today, 3), 'rosa', 'Ospite Arriva');
        $this->stay(CalendarMonth::addDays($today, -4), $today, 'girasole', 'Ospite Parte');
        $this->stay(CalendarMonth::addDays($today, -1), CalendarMonth::addDays($today, 2), 'margherita', 'Ospite Resta');
        $this->stay(CalendarMonth::addDays($today, 7), CalendarMonth::addDays($today, 9), 'rosa', 'Ospite Lontano');

        $page = $this->page('lavolta');
        self::assertSame(200, $page->status);
        $body = $page->body;

        self::assertMatchesRegularExpression('#<h3>Oggi, [a-zì]+ \d{1,2} [a-z]+</h3>\s*<ul class="a-today-list" data-day="' . $today . '">#', $body);
        preg_match('#data-day="' . $today . '">(.*?)</ul>#s', $body, $todayList);
        self::assertNotEmpty($todayList);
        self::assertLessThan(strpos($todayList[1], 'Ospite Arriva'), strpos($todayList[1], 'Ospite Parte'), 'who leaves comes first');
        self::assertStringContainsString('<span class="badge badge-confirmed">Arriva</span>', $todayList[1]);
        self::assertStringContainsString('<span class="badge badge-skipped">Parte</span>', $todayList[1]);
        self::assertStringNotContainsString('Ospite Lontano', $body, 'the eighth day is outside the week');
        self::assertStringContainsString('2 appartamenti occupati su 6', $body, 'Rosa and Margherita; Girasole is free from today');
    }

    public function testExpiredRequestsAreAWarningAndNotATask(): void
    {
        $open = $this->makeRequest('2027-06-10', '2027-06-15', ['last_name' => 'Aperta']);
        $this->db->prepare("UPDATE {{booking_requests}} SET check_in = '2020-01-10', check_out = '2020-01-12' WHERE id = ?")
            ->execute([$this->makeRequest('2027-08-10', '2027-08-12', ['last_name' => 'Scaduta'])['id']]);

        $body = $this->page('lavolta')->body;

        self::assertMatchesRegularExpression('#<a href="[^"]*page=lavolta-richieste&\#038;stato=pending">1 richiesta scaduta da chiudere</a>#', $body);
        self::assertStringContainsString('Mario Aperta', $body);
        self::assertStringNotContainsString('Mario Scaduta', $body, 'not among the requests to answer');
        self::assertMatchesRegularExpression('#href="tel:\+393331234567"[^>]*>Chiama</a>#', $body);
        self::assertStringContainsString('href="mailto:mario.rossi@example.com"', $body);
        unset($open);
    }

    public function testNothingOnTodayWrites(): void
    {
        $this->makeRequest();
        $this->book('2027-08-01', '2027-08-05');
        $before = $this->snapshot();

        $body = $this->page('lavolta')->body;

        preg_match('#<div class="wrap lavolta-admin">.*#s', $body, $content);
        self::assertNotEmpty($content);
        self::assertSame(0, preg_match('#<form[^>]*method="post"#i', $content[0]), 'no button that writes: confirming and refusing happen on the page of the request');
        self::assertStringNotContainsString('lavolta_form', $content[0]);
        $this->assertDatabaseUnchanged($before, 'opening «Oggi» changes nothing');
    }

    public function testEmptyStatesSaySomethingUseful(): void
    {
        $body = $this->page('lavolta')->body;

        self::assertStringContainsString('Nessuna richiesta da gestire. Le nuove richieste arrivano anche per email.', $body);
        self::assertStringContainsString('Nessun arrivo né partenza nei prossimi 7 giorni.', $body);
        self::assertStringContainsString('Nessun messaggio da leggere.', $body);
        self::assertStringContainsString('0 appartamenti occupati su 6', $body);
    }

    public function testGuestTextIsEscaped(): void
    {
        $this->makeRequest('2027-06-10', '2027-06-15', ['first_name' => '<script>alert(1)</script>', 'last_name' => '<b>x</b>']);
        $this->stay(BusinessDay::today(), CalendarMonth::addDays(BusinessDay::today(), 2), 'rosa', '"><img src=x onerror=alert(1)>');

        $body = $this->page('lavolta')->body;

        foreach (['<script>alert(1)</script>', '<b>x</b>', '<img src=x'] as $raw) {
            self::assertStringNotContainsString($raw, $body, $raw);
        }
    }
}
