<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Service\PricingConfigService;
use LaVolta\Tests\Support\Http\BookingHttpTestCase;
use LaVolta\Tests\Support\PricingFixtures;

/** "Prenotazioni": list, manual booking, modification, cancellation, restore. */
final class BookingsPageTest extends BookingHttpTestCase
{
    /** @return array<string, string> the values of the modification form, filled in completely */
    private function changes(array $overrides = []): array
    {
        return $overrides + [
            'check_in' => '2027-06-10', 'check_out' => '2027-06-15', 'adults' => '2', 'children' => '0', 'pets' => '0',
            'guest_name' => 'Cliente Telefono', 'email' => '', 'phone' => '', 'total' => '', 'notes' => '',
        ];
    }

    public function testTheListFiltersByOriginStatusAndPeriod(): void
    {
        $this->service->createManualBooking($this->manualInput('2027-06-10', '2027-06-15', ['guest_name' => 'Telefonista']));
        $this->service->createManualBooking($this->manualInput('2027-07-10', '2027-07-15', ['origin' => 'agency', 'guest_name' => 'Agenziale']));
        $gone = $this->service->createManualBooking($this->manualInput('2027-08-10', '2027-08-15', ['guest_name' => 'Cancellato']));
        $this->service->cancelBooking($gone);

        $agency = $this->page(self::BOOKINGS, '&origine=agency')->body;
        self::assertStringContainsString('Agenziale', $agency);
        self::assertStringNotContainsString('Telefonista', $agency);

        $cancelled = $this->page(self::BOOKINGS, '&stato=cancelled')->body;
        self::assertStringContainsString('Cancellato', $cancelled);
        self::assertStringNotContainsString('Agenziale', $cancelled);

        $june = $this->page(self::BOOKINGS, '&dal=2027-06-01&al=2027-07-01')->body;
        self::assertStringContainsString('Telefonista', $june);
        self::assertStringNotContainsString('Agenziale', $june);
    }

    // === Manual booking ============================================================

    public function testTheManualFormDoesNotOfferTheWebsiteOrigin(): void
    {
        $page = $this->page(self::BOOKINGS, '&view=nuova');

        self::assertSame(200, $page->status);
        self::assertStringContainsString('value="phone"', $page->body);
        self::assertStringContainsString('value="novasol"', $page->body);
        self::assertStringNotContainsString('value="website"', $page->body);
    }

    public function testManualBookingEndToEnd(): void
    {
        $response = $this->createFromForm([
            'origin' => 'agency', 'children' => '1', 'pets' => '', 'guest_name' => 'Famiglia Bianchi', 'email' => 'bianchi@example.com',
            'phone' => '0524 1234', 'total' => '123,45', 'notes' => 'Arrivo tardi',
        ]);

        self::assertSame(303, $response->status);
        $row = $this->row('SELECT * FROM {{bookings}}');
        self::assertSame(['agency', 'confirmed', 'Famiglia Bianchi', 12345, 1], [$row['origin'], $row['status'], $row['guest_name'], (int) $row['total_cents'], (int) $row['children']]);
        self::assertStringEndsWith('page=lavolta-prenotazioni&id=' . $row['id'], (string) $response->location());
        self::assertSame(1, $this->audit('booking', 'created'));

        $detail = $this->follow($response)->body;
        self::assertStringContainsString('Prenotazione registrata', $detail);
        self::assertStringContainsString('Agenzia', $detail);
        self::assertStringContainsString('€ 123,45', $detail);

        // It occupies the dates for everyone.
        self::assertSame(409, $this->createFromForm(['check_in' => '2027-06-14', 'check_out' => '2027-06-16', 'guest_name' => 'Secondo'])->status);
    }

    public function testTakenDatesKeepWhatWasTypedAndExplainTheConflict(): void
    {
        $existing = $this->book();
        $form = $this->bookingForm('create');
        $before = $this->snapshot();

        $response = $this->send($form, [
            'apartment_id' => (string) $this->apartmentId(), 'origin' => 'phone', 'check_in' => '2027-06-12', 'check_out' => '2027-06-14',
            'adults' => '3', 'guest_name' => 'Signor Rossi', 'notes' => 'da non perdere',
        ]);

        self::assertSame(409, $response->status);
        self::assertStringContainsString('Le date non sono disponibili: prenotazione n. ' . $existing, $response->body);
        self::assertStringContainsString('value="Signor Rossi"', $response->body, 'typed values are kept');
        self::assertStringContainsString('da non perdere', $response->body);
        self::assertStringContainsString('value="2027-06-12"', $response->body);
        $this->assertDatabaseUnchanged($before, 'a conflicting booking must not be stored');
    }

    public function testValidationErrorsAreShownNextToTheFields(): void
    {
        $form = $this->bookingForm('create');
        $before = $this->snapshot();

        $response = $this->send($form, [
            'apartment_id' => (string) $this->apartmentId(), 'origin' => 'website', 'check_in' => '2027-06-15', 'check_out' => '2027-06-10',
            'adults' => '0', 'guest_name' => '"><script>alert(1)</script>', 'email' => 'non-una-email', 'total' => '12x',
        ]);

        self::assertSame(422, $response->status);
        foreach (['Origine non valida', 'La data di partenza deve essere successiva', 'Numero di adulti non valido', 'Indirizzo email non valido', 'Importo totale non valido'] as $message) {
            self::assertStringContainsString($message, $response->body);
        }
        self::assertStringContainsString('aria-invalid="true" aria-describedby="hint-origin err-origin"', $response->body, 'the explanation is still read with the error');
        self::assertStringContainsString('href="#origin"', $response->body, 'the summary at the top links to the field');
        self::assertStringContainsString('id="err-check_out"', $response->body);
        self::assertStringContainsString('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $response->body, 'the retyped value is escaped');
        self::assertStringNotContainsString('<script>alert(1)</script>', $response->body);
        $this->assertDatabaseUnchanged($before, 'invalid input must not be stored');
    }

    public function testCapacityIsRespectedWhenConfigured(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 2 WHERE slug = 'margherita'");

        $response = $this->createFromForm(['adults' => '3', 'guest_name' => 'Troppi']);

        self::assertSame(422, $response->status);
        self::assertStringContainsString('capienza', $response->body);
        self::assertSame(0, $this->countRows('bookings'));
    }

    public function testBelowTheMinimumTheManualBookingAsksToConfirm(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 4, min_guests_enabled = 1, min_guests = 2 WHERE slug = 'margherita'");

        $first = $this->createFromForm(['adults' => '1']);
        self::assertSame(409, $first->status);
        self::assertStringContainsString('Attenzione, non è stato salvato nulla', $first->body);
        self::assertStringContainsString('name="confirm_warnings"', $first->body);
        self::assertStringContainsString('(2)', $first->body, 'the minimum is named');
        self::assertSame(0, $this->countRows('bookings'));

        self::assertSame(303, $this->createFromForm(['adults' => '1', 'confirm_warnings' => '1'])->status);
        self::assertSame(1, $this->countRows('bookings'));
    }

    public function testTheTotalCanBeSuggestedByThePriceListAndNothingIsSaved(): void
    {
        (new PricingConfigService($this->db))->createRate(PricingFixtures::rateInput($this->apartmentId(), '[TEST] Estate', '2027-05-01', '2027-09-01', 10000));

        $response = $this->createFromForm(['suggest' => '1', 'check_out' => '2027-06-14', 'guest_name' => '']);

        self::assertSame(200, $response->status);
        self::assertStringContainsString('Totale suggerito dal listino: € 400,00', $response->body);
        self::assertStringContainsString('value="400,00"', $response->body, 'the amount is in the field, ready to change');
        self::assertSame(0, $this->countRows('bookings'));
    }

    public function testNoSuggestionWhenTheListDoesNotCoverTheNights(): void
    {
        $response = $this->createFromForm(['suggest' => '1', 'check_in' => '2027-11-10', 'check_out' => '2027-11-12']);

        self::assertSame(200, $response->status);
        self::assertStringContainsString('non c&#039;è un totale da suggerire', $response->body);
        self::assertSame(0, $this->countRows('bookings'));
    }

    public function testASuggestionWithBadDatesShowsTheErrorBesideTheField(): void
    {
        $response = $this->createFromForm(['suggest' => '1', 'check_in' => '2027-11-12', 'check_out' => '2027-11-10']);

        self::assertSame(422, $response->status);
        self::assertStringContainsString('La data di partenza deve essere successiva a quella di arrivo.', $response->body);
    }

    public function testABusyDatabaseGives409AndKeepsWhatWasTyped(): void
    {
        $form = $this->bookingForm('create');
        $this->db->beginTransaction();
        try {
            $this->scalar('SELECT id FROM {{apartments}} WHERE id = ? FOR UPDATE', [$this->apartmentId()]);
            $response = $this->send($form, [
                'apartment_id' => (string) $this->apartmentId(), 'origin' => 'phone', 'check_in' => '2027-06-10', 'check_out' => '2027-06-15',
                'adults' => '2', 'guest_name' => 'In attesa del lucchetto',
            ]);
        } finally {
            $this->db->rollBack();
        }

        self::assertSame(409, $response->status);
        self::assertStringContainsString('Il sistema è occupato', $response->body);
        self::assertStringContainsString('value="In attesa del lucchetto"', $response->body);
        self::assertSame(0, $this->countRows('bookings'));
    }

    // === What the request carries ===================================================

    public function testSlashesAndInvisibleCharactersAreRemovedFromWhatIsTyped(): void
    {
        $response = $this->createFromForm([
            'guest_name' => "\u{FEFF}O'Brien \u{202E}\"Jr\"\u{202C} \\ fine\u{200B}",
            'notes' => "L'arrivo\u{200F} è tardi",
        ]);

        self::assertSame(303, $response->status);
        $row = $this->row('SELECT * FROM {{bookings}}');
        self::assertSame("O'Brien \"Jr\" \\ fine", $row['guest_name']);
        self::assertSame("L'arrivo è tardi", $row['notes']);
    }

    public function testTextWithEntitiesIsNotAlteredByOpeningAndSavingIt(): void
    {
        $name = 'Rossi &amp; figli &lt;b&gt;';
        $this->follow($this->createFromForm(['guest_name' => $name, 'notes' => 'Portano &amp; riportano']));
        $id = (int) $this->scalar('SELECT id FROM {{bookings}}');

        for ($round = 0; $round < 2; $round++) {
            $form = $this->bookingForm('update', $id);
            self::assertSame($name, $form->fields['guest_name'], 'the form shows exactly what is stored');
            self::assertSame(303, $this->send($form, ['total' => (string) (100 + $round)])->status);
        }

        $row = $this->row('SELECT * FROM {{bookings}}');
        self::assertSame([$name, 'Portano &amp; riportano'], [$row['guest_name'], $row['notes']]);
        self::assertStringContainsString('Rossi &amp;amp; figli', $this->page(self::BOOKINGS, "&id=$id")->body);
    }

    // === Modification ==============================================================

    public function testModifyingEndToEnd(): void
    {
        $id = $this->book();

        $show = $this->page(self::BOOKINGS, "&id=$id")->body;
        self::assertStringContainsString('Modifica la prenotazione', $show);
        self::assertStringNotContainsString('modificata', $show);

        $page = $this->page(self::BOOKINGS, "&id=$id&view=modifica");
        self::assertSame(200, $page->status);
        self::assertStringContainsString('value="2027-06-10"', $page->body);
        self::assertStringContainsString('Non parte nessuna email', $page->body);
        self::assertStringContainsString('page=lavolta-simulatore', $page->body, 'the link to the simulator');

        $saved = $this->send($this->bookingForm('update', $id), $this->changes([
            'check_in' => '2027-06-12', 'check_out' => '2027-06-16', 'adults' => '3', 'guest_name' => 'Famiglia Bianchi', 'total' => '480,00', 'notes' => 'Arrivo tardi',
        ]));
        $after = $this->follow($saved)->body;
        self::assertStringContainsString('Prenotazione modificata. Nessuna email è stata inviata', $after);
        self::assertStringContainsString('12/06/2027', $after);
        self::assertStringContainsString('€ 480,00', $after);
        self::assertStringContainsString('modificata', $after);
        self::assertSame(1, $this->audit('booking', 'updated'));
        self::assertSame(0, $this->countRows('email_outbox'));
    }

    public function testADateConflictIsExplainedAndWhatWasTypedIsKept(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $other = $this->book('2027-06-20', '2027-06-25');

        $response = $this->send($this->bookingForm('update', $id), $this->changes(['check_in' => '2027-06-18', 'check_out' => '2027-06-22', 'guest_name' => 'Nome da non perdere']));

        self::assertSame(409, $response->status);
        self::assertStringContainsString('Le date non sono disponibili: prenotazione n. ' . $other, $response->body);
        self::assertStringContainsString('value="Nome da non perdere"', $response->body);
        self::assertSame('2027-06-10', $this->scalar('SELECT check_in FROM {{bookings}} WHERE id = ?', [$id]));
    }

    public function testInvalidValuesOfAModificationAre422(): void
    {
        $id = $this->book();

        $response = $this->send($this->bookingForm('update', $id), $this->changes(['guest_name' => '', 'total' => 'abc', 'notes' => 'resta']));

        self::assertSame(422, $response->status);
        self::assertStringContainsString('Indica il nome', $response->body);
        self::assertStringContainsString('Importo totale non valido', $response->body);
        self::assertStringContainsString('value="abc"', $response->body);
        self::assertSame('Cliente Telefono', $this->scalar('SELECT guest_name FROM {{bookings}} WHERE id = ?', [$id]));
    }

    public function testTwoTabsTheSecondIsToldAndNothingIsLost(): void
    {
        $id = $this->book();
        $form = $this->bookingForm('update', $id);

        self::assertSame(303, $this->send($form, $this->changes(['guest_name' => 'Primo']))->status);
        $second = $this->send($form, $this->changes(['guest_name' => 'Secondo']));

        self::assertSame(409, $second->status);
        self::assertStringContainsString('Qualcun altro ha modificato questa prenotazione', $second->body);
        self::assertStringContainsString('Ricarica i valori attuali', $second->body);
        self::assertStringContainsString('value="Secondo"', $second->body);
        self::assertSame('Primo', $this->scalar('SELECT guest_name FROM {{bookings}} WHERE id = ?', [$id]));
    }

    public function testBelowTheMinimumTheModificationAsksToConfirm(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 4, min_guests_enabled = 1, min_guests = 2 WHERE slug = 'margherita'");
        $id = $this->book();
        $form = $this->bookingForm('update', $id);

        $first = $this->send($form, $this->changes(['adults' => '1']));
        self::assertSame(409, $first->status);
        self::assertStringContainsString('Attenzione, non è stato salvato nulla', $first->body);
        self::assertStringContainsString('name="confirm_warnings"', $first->body);
        self::assertSame(2, (int) $this->scalar('SELECT adults FROM {{bookings}} WHERE id = ?', [$id]));

        self::assertSame(303, $this->send($form, $this->changes(['adults' => '1', 'confirm_warnings' => '1']))->status);
        self::assertSame(1, (int) $this->scalar('SELECT adults FROM {{bookings}} WHERE id = ?', [$id]));
    }

    public function testACancelledBookingHasNoModifyScreen(): void
    {
        $id = $this->book();
        $this->service->cancelBooking($id);

        $redirect = $this->page(self::BOOKINGS, "&id=$id&view=modifica");

        self::assertStringContainsString('non è confermata', $this->follow($redirect)->body);
    }

    public function testARecordThatDisappearedIs404OnPostToo(): void
    {
        $id = $this->book();
        $form = $this->bookingForm('update', $id);
        $this->db->exec("DELETE FROM {{bookings}} WHERE id = $id");

        $response = $this->send($form, $this->changes());

        self::assertSame(404, $response->status);
        self::assertStringContainsString('Pagina non trovata', $response->body);
    }

    // === Cancellation and restore ===================================================

    public function testCancellationNeedsItsScreenAndReopensTheDates(): void
    {
        $id = $this->book();

        $screen = $this->page(self::BOOKINGS, "&id=$id&view=cancella");
        self::assertSame(200, $screen->status);
        self::assertStringContainsString('Conferma la cancellazione', $screen->body);
        self::assertSame('confirmed', $this->scalar('SELECT status FROM {{bookings}} WHERE id = ?', [$id]), 'opening it changes nothing');
        $form = $this->bookingForm('cancel', $id);

        $response = $this->send($form, ['motivo' => 'Il cliente ha rinunciato']);

        $row = $this->row('SELECT status, cancellation_reason, cancelled_at FROM {{bookings}} WHERE id = ?', [$id]);
        self::assertSame(['cancelled', 'Il cliente ha rinunciato'], [$row['status'], $row['cancellation_reason']]);
        self::assertNotNull($row['cancelled_at']);
        $page = $this->follow($response)->body;
        self::assertStringContainsString('Prenotazione cancellata', $page);
        self::assertStringContainsString('Il cliente ha rinunciato', $page);
        self::assertSame(1, $this->audit('booking', 'status_changed'));

        // The dates are free again, through the admin itself.
        self::assertSame(303, $this->createFromForm(['guest_name' => 'Nuovo'])->status);

        // A cancelled booking cannot be cancelled again.
        self::assertStringContainsString('non è confermata', $this->follow($this->page(self::BOOKINGS, "&id=$id&view=cancella"))->body);
        self::assertStringContainsString('non è confermata', $this->follow($this->send($form, ['motivo' => 'ancora']))->body);
    }

    public function testATooLongReasonIs422AndKept(): void
    {
        $id = $this->book();

        $response = $this->cancel($id, str_repeat('x', 1001));

        self::assertSame(422, $response->status);
        self::assertStringContainsString('Il testo è troppo lungo', $response->body);
        self::assertStringContainsString(str_repeat('x', 1001), $response->body);
        self::assertSame('confirmed', $this->scalar('SELECT status FROM {{bookings}} WHERE id = ?', [$id]));
    }

    public function testCancellingABookingFromARequestAlsoMarksTheRequest(): void
    {
        $request = $this->makeRequest();
        $this->follow($this->confirm($request['id']));

        $this->follow($this->cancel((int) $this->scalar('SELECT id FROM {{bookings}}')));

        self::assertSame('cancelled', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$request['id']]));
    }

    public function testRestoringFromThePageOfACancelledBooking(): void
    {
        $id = $this->book();
        $this->service->cancelBooking($id);
        self::assertStringContainsString('Cancellata per errore?', $this->page(self::BOOKINGS, "&id=$id")->body);
        $form = $this->bookingForm('restore', $id);

        self::assertStringContainsString('Prenotazione ripristinata', $this->follow($this->send($form))->body);
        self::assertSame('confirmed', $this->scalar('SELECT status FROM {{bookings}} WHERE id = ?', [$id]));

        // A second click: a clear message, no error page.
        self::assertStringContainsString('non è cancellata', $this->follow($this->send($form))->body);
    }

    public function testRestoringOverTakenDatesIsRefusedWithTheReason(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $this->service->cancelBooking($id);
        $form = $this->bookingForm('restore', $id);
        $other = $this->book('2027-06-12', '2027-06-14');

        $response = $this->send($form);

        self::assertStringContainsString('Le date non sono disponibili: prenotazione n. ' . $other, $this->follow($response)->body);
        self::assertSame('cancelled', $this->scalar('SELECT status FROM {{bookings}} WHERE id = ?', [$id]));
    }

    // === Escaping ====================================================================

    public function testGuestSuppliedTextIsEscapedOnEveryScreen(): void
    {
        $xss = '<script>alert(1)</script>';
        $pending = $this->makeRequest('2027-07-10', '2027-07-15', ['first_name' => $xss, 'last_name' => '<b>x</b>', 'notes' => '"><img src=x onerror=alert(1)>']);
        $request = $this->makeRequest('2027-06-10', '2027-06-15', ['first_name' => $xss, 'last_name' => '<b>x</b>', 'notes' => '"><img src=x onerror=alert(1)>']);
        $this->follow($this->confirm($request['id']));
        $booking = (int) $this->scalar('SELECT id FROM {{bookings}}');

        $pages = [
            [self::REQUESTS, ''], [self::REQUESTS, '&id=' . $request['id']], [self::REQUESTS, '&id=' . $pending['id']],
            [self::REQUESTS, '&view=rifiuta&id=' . $pending['id']], [self::BOOKINGS, ''], [self::BOOKINGS, "&id=$booking"],
            [self::BOOKINGS, "&id=$booking&view=modifica"], [self::BOOKINGS, "&id=$booking&view=cancella"],
        ];
        $check = function (array $pages): void {
            foreach ($pages as [$page, $query]) {
                $response = $this->page($page, $query);
                self::assertSame(200, $response->status, $page . $query);
                foreach ([$xss = '<script>alert(1)</script>', '<img src=x', '<b>x</b>'] as $raw) {
                    self::assertStringNotContainsString($raw, $response->body, "$page$query contains unescaped text: $raw");
                }
            }
        };
        $check($pages);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $this->page(self::REQUESTS, '&id=' . $request['id'])->body);

        $this->follow($this->cancel($booking, '<b>x</b>'));
        $check([[self::BOOKINGS, "&id=$booking"], [self::BOOKINGS, "&id=$booking&view=bozza"]]);
    }
}
