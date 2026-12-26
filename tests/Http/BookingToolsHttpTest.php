<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Service\PricingConfigService;
use Tests\Support\HttpClient;
use Tests\Support\HttpResponse;
use Tests\Support\PricingFixtures as F;
use Tests\Support\PublicSiteTestCase;

/** Prompt 23 (D13) over real HTTP: the manager's tools. FICTITIOUS data. */
final class BookingToolsHttpTest extends PublicSiteTestCase
{
    private function post(HttpClient $client, string $path, array $fields = [], string $formPage = '/admin'): HttpResponse
    {
        return $client->post($path, $fields + ['_csrf' => $this->tokenFor($client, $formPage)]);
    }

    private function version(string $html): string
    {
        self::assertSame(1, preg_match('/name="_version" value="(\d+)"/', $html, $m));
        return $m[1];
    }

    private function priceList(): void
    {
        $this->equip('margherita', 4);
        (new PricingConfigService($this->db))->createRate(F::rateInput($this->apartmentId(), '[TEST] Estate', '2027-05-01', '2027-09-01', 10000));
    }

    // === Simulator ===================================================================

    public function testTheSimulatorShowsEveryApartmentWithItsPriceLineByLine(): void
    {
        $this->priceList();
        $client = $this->loggedInClient();

        $form = $client->get('/admin/simulatore');
        self::assertSame(200, $form->status);
        self::assertStringContainsString('Simulatore prezzi', $form->body);
        self::assertStringNotContainsString('<h2>Dal ', $form->body, 'nothing is simulated before a search');

        $stored = $this->countRows('bookings') + $this->countRows('booking_requests') + $this->countRows('audit_log');
        $page = $client->get('/admin/simulatore?' . http_build_query(['check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '3', 'children' => '0', 'pets' => '0']));
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Dal 10/06/2027 al 14/06/2027 (4 notti)', $page->body);
        foreach (['Margherita', 'Girasole', 'Rosa', 'Mimosa', 'Ciclamino', 'Viola'] as $name) {
            self::assertStringContainsString($name, $page->body);
        }
        self::assertStringContainsString('">si può chiedere</span>', $page->body);
        self::assertStringContainsString('[TEST] Estate', $page->body, 'the lines of the price');
        self::assertStringContainsString('400,00', $page->body);
        self::assertStringContainsString('da confermare', $page->body, 'apartments without a price list say so');
        self::assertSame($stored, $this->countRows('bookings') + $this->countRows('booking_requests') + $this->countRows('audit_log'), 'a search stores nothing');
    }

    public function testTheSimulatorExplainsAndKeepsTypedValuesOnErrors(): void
    {
        $client = $this->loggedInClient();
        $page = $client->get('/admin/simulatore?' . http_build_query(['check_in' => '2027-06-14', 'check_out' => '2027-06-10', 'adults' => '0']));

        self::assertSame(422, $page->status);
        self::assertStringContainsString('Controlla i campi evidenziati', $page->body);
        self::assertStringContainsString('La data di partenza deve essere successiva a quella di arrivo.', $page->body);
        self::assertStringContainsString('Numero di adulti non valido', $page->body);
        self::assertStringContainsString('value="2027-06-14"', $page->body);
    }

    public function testTheSimulatorEscapesWhatIsTyped(): void
    {
        $page = $this->loggedInClient()->get('/admin/simulatore?check_in=' . urlencode('"><script>alert(1)</script>') . '&check_out=2027-06-14');
        self::assertStringNotContainsString('<script>alert(1)</script>', $page->body);
    }

    // === Modify a booking =============================================================

    public function testModifyingABookingEndToEnd(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $client = $this->loggedInClient();

        $show = $client->get("/admin/prenotazioni/$id");
        self::assertStringContainsString('Modifica la prenotazione', $show->body);
        self::assertStringNotContainsString('modificata', $show->body);

        $form = $client->get("/admin/prenotazioni/$id/modifica");
        self::assertSame(200, $form->status);
        self::assertStringContainsString('value="2027-06-10"', $form->body);
        self::assertStringContainsString('Non parte nessuna email', $form->body);
        $version = $this->version($form->body);

        $saved = $this->post($client, "/admin/prenotazioni/$id/modifica", [
            'check_in' => '2027-06-12', 'check_out' => '2027-06-16', 'adults' => '3', 'children' => '0', 'pets' => '0', 'guest_name' => 'Famiglia Bianchi', 'email' => '', 'phone' => '', 'total' => '480,00', 'notes' => 'Arrivo tardi', '_version' => $version,
        ]);
        self::assertSame(303, $saved->status);
        $after = $client->get((string) $saved->location());
        self::assertStringContainsString('Prenotazione modificata. Nessuna email è stata inviata', $after->body);
        self::assertStringContainsString('12/06/2027', $after->body);
        self::assertStringContainsString('€ 480,00', $after->body);
        self::assertStringContainsString('modificata', $after->body);
        self::assertSame(0, $this->countRows('email_outbox'));
    }

    public function testTheModificationExplainsADateConflictAndKeepsWhatWasTyped(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $other = $this->book('2027-06-20', '2027-06-25');
        $client = $this->loggedInClient();
        $version = $this->version($client->get("/admin/prenotazioni/$id/modifica")->body);

        $response = $this->post($client, "/admin/prenotazioni/$id/modifica", [
            'check_in' => '2027-06-18', 'check_out' => '2027-06-22', 'adults' => '2', 'children' => '0', 'pets' => '0', 'guest_name' => 'Nome da non perdere', '_version' => $version,
        ]);

        self::assertSame(409, $response->status);
        self::assertStringContainsString('Le date non sono disponibili: prenotazione n. ' . $other, $response->body);
        self::assertStringContainsString('value="Nome da non perdere"', $response->body);
        self::assertSame('2027-06-10', $this->scalar('SELECT check_in FROM bookings WHERE id = ' . $id));
    }

    public function testTwoTabsOnABookingTheSecondIsToldAndNothingIsLost(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $client = $this->loggedInClient();
        $version = $this->version($client->get("/admin/prenotazioni/$id/modifica")->body);
        $fields = ['check_in' => '2027-06-10', 'check_out' => '2027-06-15', 'adults' => '2', 'children' => '0', 'pets' => '0', 'guest_name' => 'Primo', '_version' => $version];

        self::assertSame(303, $this->post($client, "/admin/prenotazioni/$id/modifica", $fields)->status);
        $second = $this->post($client, "/admin/prenotazioni/$id/modifica", ['guest_name' => 'Secondo'] + $fields);

        self::assertSame(409, $second->status);
        self::assertStringContainsString('Qualcun altro ha modificato questa prenotazione', $second->body);
        self::assertStringContainsString('value="Secondo"', $second->body);
        self::assertSame('Primo', $this->scalar('SELECT guest_name FROM bookings WHERE id = ' . $id));
    }

    public function testBelowTheMinimumTheModificationAsksToConfirm(): void
    {
        $this->db->exec("UPDATE apartments SET max_guests = 4, min_guests_enabled = 1, min_guests = 2 WHERE slug = 'margherita'");
        $id = $this->book('2027-06-10', '2027-06-15');
        $client = $this->loggedInClient();
        $version = $this->version($client->get("/admin/prenotazioni/$id/modifica")->body);
        $fields = ['check_in' => '2027-06-10', 'check_out' => '2027-06-15', 'adults' => '1', 'children' => '0', 'pets' => '0', 'guest_name' => 'Cliente Telefono', '_version' => $version];

        $first = $this->post($client, "/admin/prenotazioni/$id/modifica", $fields);
        self::assertSame(409, $first->status);
        self::assertStringContainsString('Attenzione, non è stato salvato nulla', $first->body);
        self::assertStringContainsString('name="confirm_warnings"', $first->body);
        self::assertSame(2, (int) $this->scalar('SELECT adults FROM bookings WHERE id = ' . $id));

        self::assertSame(303, $this->post($client, "/admin/prenotazioni/$id/modifica", $fields + ['confirm_warnings' => '1'])->status);
        self::assertSame(1, (int) $this->scalar('SELECT adults FROM bookings WHERE id = ' . $id));
    }

    public function testACancelledBookingHasNoModifyPageAndAnUnknownOneIs404(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $this->service->cancelBooking($id);
        $client = $this->loggedInClient();

        $redirect = $client->get("/admin/prenotazioni/$id/modifica");
        self::assertSame(303, $redirect->status);
        self::assertStringContainsString('non è confermata', $client->get((string) $redirect->location())->body);
        self::assertSame(404, $client->get('/admin/prenotazioni/99999/modifica')->status);
        self::assertSame(404, $client->get('/admin/prenotazioni/abc/modifica')->status);
    }

    // === Restore ===================================================================

    public function testRestoringFromThePageOfACancelledBooking(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $this->service->cancelBooking($id);
        $client = $this->loggedInClient();

        $page = $client->get("/admin/prenotazioni/$id");
        self::assertStringContainsString('Cancellata per errore?', $page->body);
        self::assertStringContainsString("/admin/prenotazioni/$id/ripristina", $page->body);

        $restored = $this->post($client, "/admin/prenotazioni/$id/ripristina");
        self::assertSame(303, $restored->status);
        self::assertStringContainsString('Prenotazione ripristinata', $client->get((string) $restored->location())->body);
        self::assertSame('confirmed', $this->scalar('SELECT status FROM bookings WHERE id = ' . $id));

        // A second click: a clear message, no error page.
        $again = $this->post($client, "/admin/prenotazioni/$id/ripristina");
        self::assertSame(303, $again->status);
        self::assertStringContainsString('non è cancellata', $client->get((string) $again->location())->body);
    }

    public function testRestoringOverTakenDatesIsRefusedWithTheReason(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $this->service->cancelBooking($id);
        $other = $this->book('2027-06-12', '2027-06-14');
        $client = $this->loggedInClient();

        $response = $this->post($client, "/admin/prenotazioni/$id/ripristina");
        self::assertSame(303, $response->status);
        self::assertStringContainsString('Le date non sono disponibili: prenotazione n. ' . $other, $client->get((string) $response->location())->body);
        self::assertSame('cancelled', $this->scalar('SELECT status FROM bookings WHERE id = ' . $id));
    }

    // === Close every apartment ==========================================================

    public function testASeasonalClosureFromTheBlocksPage(): void
    {
        $client = $this->loggedInClient();
        $page = $client->get('/admin/blocchi');
        self::assertStringContainsString('Tutti gli appartamenti (chiusura)', $page->body);

        $response = $this->post($client, '/admin/blocchi', ['apartment_id' => 'all', 'start_date' => '2027-01-15', 'end_date' => '2027-02-15', 'reason' => 'chiusura invernale'], '/admin/blocchi');
        self::assertSame(303, $response->status);
        self::assertStringContainsString('Blocchi creati su tutti gli appartamenti (6)', $client->get((string) $response->location())->body);
        self::assertSame(6, $this->countRows('availability_blocks'));
    }

    public function testAClosureWithABookingInTheWayCreatesNothingAndNamesTheApartment(): void
    {
        $this->book('2027-01-20', '2027-01-25', 'rosa');
        $client = $this->loggedInClient();

        $response = $this->post($client, '/admin/blocchi', ['apartment_id' => 'all', 'start_date' => '2027-01-15', 'end_date' => '2027-02-15'], '/admin/blocchi');

        self::assertSame(409, $response->status);
        self::assertStringContainsString('Rosa: prenotazione n.', $response->body);
        self::assertStringContainsString('value="2027-01-15"', $response->body);
        self::assertSame(0, $this->countRows('availability_blocks'));
    }

    // === Copy periods =====================================================================

    public function testCopyingPeriodsFromTheListinoPage(): void
    {
        $service = new PricingConfigService($this->db);
        $rate = $service->createRate(F::rateInput($this->apartmentId(), '[TEST] Estate', '2027-06-01', '2027-09-01', 12000));
        $service->createRate(F::rateInput($this->apartmentId('rosa'), '[TEST] Di Rosa', '2027-07-01', '2027-08-01', 9000));
        $client = $this->loggedInClient();

        $page = $client->get('/admin/listino?appartamento=' . $this->apartmentId());
        self::assertStringContainsString('Copia periodi', $page->body);
        self::assertStringContainsString('name="rates[]"', $page->body);

        $response = $this->post($client, '/admin/listino/copia', ['from' => (string) $this->apartmentId(), 'mode' => 'apartments', 'rates' => [(string) $rate], 'to' => [(string) $this->apartmentId('rosa'), (string) $this->apartmentId('viola')]], '/admin/listino');
        self::assertSame(303, $response->status);
        $after = $client->get((string) $response->location());
        self::assertStringContainsString('Periodi copiati sugli altri appartamenti scelti: 1.', $after->body);
        self::assertStringContainsString('Non copiati perché in quelle date c', $after->body);
        self::assertStringContainsString('Rosa — «[TEST] Estate»', $after->body);
        self::assertSame(1, $this->countRows('seasonal_rates', 'apartment_id = ' . $this->apartmentId('viola')));
        self::assertSame(9000, (int) $this->scalar('SELECT nightly_rate_cents FROM seasonal_rates WHERE apartment_id = ' . $this->apartmentId('rosa')), 'what Rosa had is untouched');
    }

    public function testCopyingToNextYear(): void
    {
        $rate = (new PricingConfigService($this->db))->createRate(F::rateInput($this->apartmentId(), '[TEST] Estate', '2027-06-01', '2027-09-01', 12000));
        $client = $this->loggedInClient();

        $response = $this->post($client, '/admin/listino/copia', ['from' => (string) $this->apartmentId(), 'mode' => 'next_year', 'rates' => [(string) $rate]], '/admin/listino');

        self::assertSame(303, $response->status);
        self::assertStringContainsString('all\'anno successivo', html_entity_decode($client->get((string) $response->location())->body, ENT_QUOTES));
        self::assertSame('2028-06-01', $this->scalar("SELECT MIN(start_date) FROM seasonal_rates WHERE start_date > '2027-12-31'"));
    }

    public function testCopyWithoutAChoiceExplainsAndChangesNothing(): void
    {
        (new PricingConfigService($this->db))->createRate(F::rateInput($this->apartmentId(), '[TEST] Estate', '2027-06-01', '2027-09-01', 12000));
        $client = $this->loggedInClient();

        $response = $this->post($client, '/admin/listino/copia', ['from' => (string) $this->apartmentId(), 'mode' => 'apartments'], '/admin/listino');

        self::assertSame(303, $response->status);
        self::assertStringContainsString('Scegli almeno un periodo da copiare', $client->get((string) $response->location())->body);
        self::assertSame(1, $this->countRows('seasonal_rates'));
        self::assertSame(404, $this->post($client, '/admin/listino/copia', ['from' => '99999', 'mode' => 'apartments'], '/admin/listino')->status);
    }

    public function testAPeriodOfAnotherApartmentCannotBeSmuggledIntoACopy(): void
    {
        $theirs = (new PricingConfigService($this->db))->createRate(F::rateInput($this->apartmentId('rosa'), '[TEST] Rosa', '2027-06-01', '2027-09-01', 9000));
        $client = $this->loggedInClient();

        $response = $this->post($client, '/admin/listino/copia', ['from' => (string) $this->apartmentId(), 'mode' => 'apartments', 'rates' => [(string) $theirs], 'to' => [(string) $this->apartmentId('viola')]], '/admin/listino');

        self::assertStringContainsString('Tariffa non trovata', $client->get((string) $response->location())->body);
        self::assertSame(0, $this->countRows('seasonal_rates', 'apartment_id = ' . $this->apartmentId('viola')));
    }

    // === Suggested total in the manual form ====================================================

    public function testTheTotalCanBeSuggestedByTheListAndNothingIsSaved(): void
    {
        $this->priceList();
        $client = $this->loggedInClient();

        $response = $this->post($client, '/admin/prenotazioni', [
            'suggest' => '1', 'apartment_id' => (string) $this->apartmentId(), 'origin' => 'phone', 'check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '2', 'children' => '0', 'pets' => '0', 'guest_name' => '',
        ], '/admin/prenotazioni/nuova');

        self::assertSame(200, $response->status);
        self::assertStringContainsString('Totale suggerito dal listino: € 400,00', $response->body);
        self::assertStringContainsString('value="400,00"', $response->body, 'the amount is in the field, ready to change');
        self::assertSame(0, $this->countRows('bookings'));
    }

    public function testNoSuggestionWhenTheListDoesNotCoverTheNights(): void
    {
        $this->priceList();
        $client = $this->loggedInClient();

        $response = $this->post($client, '/admin/prenotazioni', [
            'suggest' => '1', 'apartment_id' => (string) $this->apartmentId(), 'origin' => 'phone', 'check_in' => '2027-11-10', 'check_out' => '2027-11-12', 'adults' => '2', 'children' => '0', 'pets' => '0',
        ], '/admin/prenotazioni/nuova');

        self::assertSame(200, $response->status);
        self::assertStringContainsString('non c&#039;è un totale da suggerire', $response->body);
        self::assertSame(0, $this->countRows('bookings'));
    }

    public function testSuggestionWithBadDatesShowsTheErrorBesideTheField(): void
    {
        $client = $this->loggedInClient();
        $response = $this->post($client, '/admin/prenotazioni', ['suggest' => '1', 'apartment_id' => (string) $this->apartmentId(), 'check_in' => '2027-11-12', 'check_out' => '2027-11-10', 'adults' => '2'], '/admin/prenotazioni/nuova');

        self::assertSame(422, $response->status);
        self::assertStringContainsString('La data di partenza deve essere successiva a quella di arrivo.', $response->body);
    }
}
