<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Service\BookingService;
use LaVolta\Tests\Support\Http\Form;
use LaVolta\Tests\Support\Http\HttpClient;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/**
 * The whole life of a stay: a visitor asks for dates, the admin confirms in the panel, the dates disappear from the
 * public offer, the stay appears in the calendar and the history, the admin cancels it, and the dates come back.
 * (The CSV exports are in AdminExportTest.) All prices are FICTITIOUS test values.
 */
final class EndToEndTest extends RequestFlowHttpTestCase
{
    private const REQUESTS = 'lavolta-richieste';
    private const BOOKINGS = 'lavolta-prenotazioni';

    private function offers(string $in, string $out): bool
    {
        $list = $this->step('request.apartments', $this->searchParams($in, $out));
        self::assertSame(200, $list->status);
        return str_contains($list->body, 'Scegli Margherita');
    }

    private function requestForm(HttpClient $admin, int $id, string $kind = 'confirm'): Form
    {
        return $this->form($admin, self::adminPath(self::REQUESTS, "&id=$id" . ($kind === 'reject' ? '&view=rifiuta' : '')), 'lavolta_form', $kind);
    }

    private function send(HttpClient $admin, Form $form, array $values = []): HttpResponse
    {
        $response = $this->submit($admin, $form, $values);
        self::assertSame(303, $response->status);
        return $response;
    }

    private function onlyMargheritaPriced(string $in, string $out): void
    {
        $this->equip('margherita', 4, [$in, $out], 10000);
        $this->only('margherita');
    }

    public function testTheWholeJourneyFromVisitorToCancellation(): void
    {
        [$in, $out] = $this->stay();
        $this->onlyMargheritaPriced($in, $out);
        $visitor = $this->client();
        $admin = $this->loggedInClient();

        // 1. The visitor sees the apartment, its price, and sends a request.
        self::assertTrue($this->offers($in, $out));
        $summary = $this->toSummary($visitor, 'margherita', $in, $out);
        self::assertStringContainsString('400,00', $summary->body);
        self::assertSame(303, $this->sendFromSummary($visitor, $summary)->status);
        $request = $this->row('SELECT * FROM {{booking_requests}}');
        self::assertSame('pending', $request['status']);
        self::assertSame(0, $this->countRows('bookings'));
        self::assertSame(1, $this->countRows('email_outbox', "type = 'new_request_admin'"), 'the manager is told');

        // 2. A pending request does not take the dates away from anyone.
        self::assertTrue($this->offers($in, $out), 'only a confirmation occupies dates');

        // 3. The admin sees it and confirms it.
        self::assertStringContainsString((string) $request['reference'], $admin->get(self::adminPath(self::REQUESTS, '&stato=pending'))->body);
        $this->send($admin, $this->requestForm($admin, (int) $request['id']));
        $booking = $this->row('SELECT * FROM {{bookings}}');
        self::assertSame('confirmed', $booking['status']);
        self::assertSame('website', $booking['origin']);
        self::assertSame(40000, (int) $booking['total_cents']);
        self::assertSame(1, $this->countRows('email_outbox', "type = 'request_confirmed'"), 'the guest is told');

        // 4. The dates have left the public offer, for the exact stay and for any overlap.
        self::assertFalse($this->offers($in, $out));
        $inside = (new \DateTimeImmutable($in))->modify('+1 day')->format('Y-m-d');
        $after = (new \DateTimeImmutable($out))->modify('+2 days')->format('Y-m-d');
        self::assertFalse($this->offers($inside, $after), 'a partial overlap is not offered either');
        self::assertTrue($this->offers($out, $after), 'the day of departure is free for the next guest');

        // 5. The stay shows up in the list, the calendar and the history.
        self::assertStringContainsString('Mario Rossi', $admin->get(self::adminPath(self::BOOKINGS))->body);
        $month = substr($in, 0, 7);
        self::assertStringContainsString('Mario', $admin->get(self::adminPath('lavolta-calendario', "&mese=$month"))->body);
        self::assertStringContainsString((string) $request['reference'], $admin->get(self::adminPath('lavolta-storico'))->body);

        // 6. The admin cancels: the dates return and nothing is sent by itself.
        $cancel = $this->form($admin, self::adminPath(self::BOOKINGS, "&id={$booking['id']}&view=cancella"), 'lavolta_form', 'cancel');
        $this->send($admin, $cancel, ['motivo' => 'Il cliente ha rinunciato']);
        self::assertSame('cancelled', $this->scalar('SELECT status FROM {{bookings}} WHERE id = ?', [$booking['id']]));
        self::assertTrue($this->offers($in, $out), 'a cancelled stay frees the dates');
        self::assertSame(0, $this->countRows('email_outbox', "type NOT IN ('new_request_admin', 'request_confirmed')"), 'a cancellation e-mail is never sent automatically');

        // 7. And the dates can be requested again.
        $again = $this->toSummary($this->client(), 'margherita', $in, $out, ['first_name' => 'Anna'] + self::CUSTOMER);
        self::assertSame(303, $this->sendFromSummary($this->client(), $again)->status, 'a second visitor can ask for the freed dates');
        self::assertSame(2, $this->requestCount());
    }

    public function testTwoVisitorsAskForTheSameDatesAndOnlyOneRequestCanBeConfirmed(): void
    {
        [$in, $out] = $this->stay();
        $this->onlyMargheritaPriced($in, $out);
        $admin = $this->loggedInClient();

        foreach (['Mario', 'Anna'] as $name) {
            $visitor = $this->client();
            $sent = $this->sendFromSummary($visitor, $this->toSummary($visitor, 'margherita', $in, $out, ['first_name' => $name] + self::CUSTOMER));
            self::assertSame(303, $sent->status, "$name's request is accepted: pending requests do not compete");
        }
        $ids = array_map('intval', $this->db->query('SELECT id FROM {{booking_requests}} ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN));
        self::assertCount(2, $ids);

        $this->send($admin, $this->requestForm($admin, $ids[0]));
        $second = $this->send($admin, $this->requestForm($admin, $ids[1]));
        $page = $admin->get((string) $second->location())->body;

        self::assertSame(1, $this->countRows('bookings'), 'the second confirmation must not create a booking');
        self::assertSame('pending', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$ids[1]]), 'and the request stays open for the admin to decide');
        self::assertStringContainsString('Le date non sono disponibili', $page, 'the admin is told why');

        // The admin can still refuse the second one.
        $this->send($admin, $this->requestForm($admin, $ids[1], 'reject'));
        self::assertSame('rejected', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$ids[1]]));
        self::assertSame(1, $this->countRows('email_outbox', "type = 'request_rejected'"));
    }

    public function testAVisitorCannotConfirmRejectOrCancelEvenWithAValidPublicToken(): void
    {
        [$in, $out] = $this->stay();
        $this->onlyMargheritaPriced($in, $out);
        $visitor = $this->client();
        $summary = $this->toSummary($visitor, 'margherita', $in, $out);
        self::assertSame(303, $this->sendFromSummary($visitor, $summary)->status);
        $id = (int) $this->scalar('SELECT id FROM {{booking_requests}}');
        $bookingId = (new BookingService($this->db))->createManualBooking([
            'apartment_id' => $this->apartmentId('rosa'), 'check_in' => self::day(120), 'check_out' => self::day(124),
            'adults' => 2, 'origin' => 'phone', 'guest_name' => 'Cliente Telefono',
        ]);
        // What the admin would send, read with the admin's session, sent by the visitor with the public token.
        $admin = $this->loggedInClient();
        $forms = [
            $this->requestForm($admin, $id),
            $this->requestForm($admin, $id, 'reject'),
            $this->form($admin, self::adminPath(self::BOOKINGS, "&id=$bookingId&view=cancella"), 'lavolta_form', 'cancel'),
        ];
        $before = $this->snapshot();
        $token = $this->hiddenFields($summary->body)['_form'];

        foreach ($forms as $form) {
            foreach ([$form->fields, ['_wpnonce' => $token, '_form' => $token] + $form->fields] as $fields) {
                $response = $visitor->post($form->action, $fields);

                self::assertNotSame(200, $response->status, $form->action);
                self::assertStringNotContainsString('Mario', $response->body, $form->action);
            }
        }
        $this->assertDatabaseUnchanged($before, 'a visitor must not be able to change anything in the panel');
        self::assertSame('pending', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$id]));
    }
}
