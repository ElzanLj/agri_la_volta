<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

use LaVolta\Service\BookingService;

/**
 * Tests of the requests and bookings screens: a logged-in admin, data created straight through the service on the
 * database of the test site, and forms read from the pages and sent as a browser does. The apartments go back to
 * what they were after each test. All prices are FICTITIOUS.
 */
abstract class BookingHttpTestCase extends HttpTestCase
{
    protected const REQUESTS = 'lavolta-richieste';
    protected const BOOKINGS = 'lavolta-prenotazioni';

    protected HttpClient $admin;
    protected BookingService $service;

    /** @var list<array<string, mixed>> */
    private array $apartments = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->exec('DELETE FROM {{seasonal_rates}}');
        $this->apartments = $this->db->query('SELECT id, max_guests, min_guests_enabled, min_guests FROM {{apartments}}')->fetchAll();
        $this->service = new BookingService($this->db);
        $this->admin = $this->loggedInClient();
    }

    protected function tearDown(): void
    {
        foreach ($this->apartments as $a) {
            $this->db->prepare('UPDATE {{apartments}} SET max_guests = ?, min_guests_enabled = ?, min_guests = ? WHERE id = ?')
                ->execute([$a['max_guests'], $a['min_guests_enabled'], $a['min_guests'], $a['id']]);
        }
        $this->db->exec('DELETE FROM {{seasonal_rates}}');
        parent::tearDown();
    }

    // === Data ===================================================================

    protected function apartmentId(string $slug = 'margherita'): int
    {
        return (int) $this->scalar('SELECT id FROM {{apartments}} WHERE slug = ?', [$slug]);
    }

    /** @param array<string, mixed> $overrides @return array{id: int, reference: string} */
    protected function makeRequest(string $in = '2027-06-10', string $out = '2027-06-15', array $overrides = []): array
    {
        return $this->service->createRequest($overrides + [
            'apartment_id' => $this->apartmentId(), 'check_in' => $in, 'check_out' => $out, 'adults' => 2, 'children' => 0, 'pets' => 0,
            'first_name' => 'Mario', 'last_name' => 'Rossi', 'email' => 'mario.rossi@example.com', 'phone' => '+39 333 1234567',
            'notes' => '', 'locale' => 'it', 'privacy_accepted' => true,
        ]);
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    protected function manualInput(string $in, string $out, array $overrides = []): array
    {
        return $overrides + [
            'apartment_id' => $this->apartmentId(), 'check_in' => $in, 'check_out' => $out, 'adults' => 2,
            'origin' => 'phone', 'guest_name' => 'Cliente Telefono',
        ];
    }

    protected function book(string $in = '2027-06-10', string $out = '2027-06-15', string $slug = 'margherita'): int
    {
        return $this->service->createManualBooking($this->manualInput($in, $out, ['apartment_id' => $this->apartmentId($slug)]));
    }

    /** @param list<mixed> $params @return array<string, mixed> */
    protected function row(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch();
        self::assertIsArray($row);
        return $row;
    }

    protected function audit(string $entity, string $action): int
    {
        return $this->countRows('audit_log', "entity_type = '{$entity}' AND action = '{$action}'");
    }

    // === Pages ==================================================================

    protected function page(string $page, string $query = ''): HttpResponse
    {
        return $this->admin->get(self::adminPath($page, $query));
    }

    protected function follow(HttpResponse $response): HttpResponse
    {
        self::assertSame(303, $response->status, 'expected a redirect: ' . strip_tags($response->body));
        return $this->admin->get((string) $response->location());
    }

    protected function requestForm(int $id, string $kind = 'confirm'): Form
    {
        return $this->form($this->admin, self::adminPath(self::REQUESTS, "&id=$id" . ($kind === 'reject' ? '&view=rifiuta' : '')), 'lavolta_form', $kind);
    }

    /** The form of a screen of the bookings: create, update, cancel, restore or draft. */
    protected function bookingForm(string $kind, ?int $id = null): Form
    {
        $view = ['create' => 'nuova', 'update' => 'modifica', 'cancel' => 'cancella', 'restore' => '', 'draft' => 'bozza'][$kind];
        $query = ($id === null ? '' : "&id=$id") . ($view === '' ? '' : "&view=$view");
        return $this->form($this->admin, self::adminPath(self::BOOKINGS, $query), 'lavolta_form', $kind);
    }

    /** @param array<string, string> $values */
    protected function send(Form $form, array $values = []): HttpResponse
    {
        return $this->submit($this->admin, $form, $values);
    }

    protected function confirm(int $requestId): HttpResponse
    {
        return $this->send($this->requestForm($requestId));
    }

    protected function reject(int $requestId): HttpResponse
    {
        return $this->send($this->requestForm($requestId, 'reject'));
    }

    protected function cancel(int $bookingId, string $reason = ''): HttpResponse
    {
        return $this->send($this->bookingForm('cancel', $bookingId), ['motivo' => $reason]);
    }

    /** A new manual booking sent from the form, with these values over a valid minimum. @param array<string, string> $values */
    protected function createFromForm(array $values): HttpResponse
    {
        return $this->send($this->bookingForm('create'), $values + [
            'apartment_id' => (string) $this->apartmentId(), 'origin' => 'phone', 'check_in' => '2027-06-10', 'check_out' => '2027-06-15',
            'adults' => '2', 'guest_name' => 'Cliente Telefono',
        ]);
    }
}
