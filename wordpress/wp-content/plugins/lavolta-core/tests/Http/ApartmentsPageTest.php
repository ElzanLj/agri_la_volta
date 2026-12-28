<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Service\PricingConfigService;
use LaVolta\Tests\Support\Http\SiteHttpTestCase;
use LaVolta\Tests\Support\PricingFixtures as F;

/** The screen of the apartments (its gallery is in ApartmentPhotosHttpTest). All prices are FICTITIOUS. */
final class ApartmentsPageTest extends SiteHttpTestCase
{
    /** @return array<string, string> a whole set of valid details */
    private static function details(): array
    {
        return [
            'name' => 'Margherita', 'is_active' => '1', 'accepts_online_requests' => '1', 'management_mode' => 'direct', 'managing_agency' => '',
            'max_guests' => '4', 'max_children' => '2', 'max_pets' => '1', 'bedrooms' => '2', 'beds' => '3',
            'check_in_from' => '15:00', 'check_in_until' => '19:30', 'check_out_until' => '10:00', 'indicative_price' => '80,50', 'sort_order' => '1',
            'description_it' => 'Appartamento di prova', 'rules_it' => '', 'meta_title_it' => '', 'meta_description_it' => '',
            'description_en' => '', 'rules_en' => 'Test house rules', 'meta_title_en' => '', 'meta_description_en' => '',
        ];
    }

    private function column(string $column, string $slug = 'margherita'): mixed
    {
        return $this->scalar("SELECT $column FROM {{apartments}} WHERE slug = ?", [$slug]);
    }

    public function testTheListShowsTheApartments(): void
    {
        $page = $this->page(self::APARTMENTS);

        self::assertSame(200, $page->status);
        self::assertStringContainsString('Margherita', $page->body);
        self::assertStringContainsString('page=lavolta-appartamenti&#038;id=' . $this->apartmentId(), $page->body);
        self::assertStringContainsString('<th scope="col">Foto</th>', $page->body);
        self::assertSame(6, substr_count($page->body, 'senza foto'));
    }

    public function testTheFormShowsEveryFieldWithItsHints(): void
    {
        $body = $this->page(self::APARTMENTS, '&id=' . $this->apartmentId())->body;

        $names = ['name', 'sort_order', 'is_active', 'accepts_online_requests', 'management_mode', 'managing_agency', 'max_guests',
            'min_guests_enabled', 'min_guests', 'max_children', 'max_pets', 'bedrooms', 'beds', 'floor', 'step_free', 'check_in_from',
            'check_in_until', 'check_out_until', 'indicative_price'];
        foreach (['it', 'en'] as $locale) {
            foreach (['short_description', 'description', 'rules', 'amenities', 'meta_title', 'meta_description'] as $text) {
                $names[] = "{$text}_{$locale}";
            }
        }
        foreach ($names as $name) {
            self::assertStringContainsString('name="' . $name . '"', $body, $name);
        }
        self::assertStringContainsString('name="_version" value="' . $this->column('row_version') . '"', $body);
        self::assertStringContainsString('Servizi di questo appartamento', $body);
        self::assertStringContainsString('Piscina (non attivo: non compare sul sito)', $body);
        self::assertStringContainsString('name="amenity_ids[]"', $body);
        self::assertStringContainsString('solo dopo aver verificato di persona', $body, 'the accessibility warning');
        self::assertStringContainsString('Massimo 160 caratteri', $body);
        self::assertStringContainsString('Se la lasci vuota', $body);
        self::assertStringContainsString('Non indicato', $body);
        self::assertStringContainsString('Regola «numero minimo di persone» attiva', $body);
        self::assertStringContainsString('margherita', $body);
        // The gallery, empty: the screen (not only the menu of WordPress) links to Sito > Foto.
        $screen = substr($body, (int) strpos($body, 'class="wrap lavolta-admin"'), (int) strpos($body, 'id="wpfooter"') - (int) strpos($body, 'class="wrap lavolta-admin"'));
        self::assertStringContainsString('name="_version"', $screen);
        self::assertStringContainsString('Foto (0 di 20)', $screen);
        self::assertStringContainsString('lavolta-foto', $screen);
        self::assertStringContainsString('page=lavolta-impostazioni', $body, 'the hint links to the settings');
    }

    public function testEditingAnApartment(): void
    {
        $id = $this->apartmentId();

        $response = $this->sendForm($this->apartmentForm(), self::details() + ['slug' => 'hacked-slug']);

        self::assertSame(303, $response->status, $response->body);
        $row = $this->row('SELECT * FROM {{apartments}} WHERE id = ?', [$id]);
        self::assertSame('margherita', $row['slug'], 'the slug is immutable');
        self::assertSame([4, 2, 1, 2, 3, '15:00:00', '19:30:00', '10:00:00', 8050], [
            (int) $row['max_guests'], (int) $row['max_children'], (int) $row['max_pets'], (int) $row['bedrooms'], (int) $row['beds'],
            $row['check_in_from'], $row['check_in_until'], $row['check_out_until'], (int) $row['indicative_price_cents'],
        ]);
        self::assertSame('Appartamento di prova', $this->scalar("SELECT description FROM {{apartment_translations}} WHERE apartment_id = ? AND locale = 'it'", [$id]));
        self::assertSame('Test house rules', $this->scalar("SELECT rules FROM {{apartment_translations}} WHERE apartment_id = ? AND locale = 'en'", [$id]));
        $audit = $this->row("SELECT * FROM {{audit_log}} WHERE entity_type = 'apartment' AND action = 'updated'");
        self::assertSame(4, json_decode($audit['new_values'], true)['max_guests']);
        self::assertStringContainsString('Appartamento aggiornato', $this->follow($response)->body);

        $reopened = $this->apartmentForm();
        self::assertSame('80,50', $reopened['fields']['indicative_price']);
        self::assertSame('15:00', $reopened['fields']['check_in_from']);

        // Saving the same data again records nothing new.
        self::assertSame(303, $this->sendForm($reopened)->status);
        self::assertSame(1, $this->audit('apartment', 'updated'));
    }

    public function testDetailsAndAmenitiesAreSavedAndUntickingAllTakesThemAway(): void
    {
        $pool = $this->amenityId('Piscina');

        $response = $this->sendForm($this->apartmentForm(), [
            'floor' => 'Piano terra', 'step_free' => '1', 'short_description_it' => 'Una casa luminosa', 'short_description_en' => 'A bright home',
            'amenity_ids' => [(string) $pool],
        ]);

        self::assertSame(303, $response->status, $response->body);
        self::assertSame('Piano terra', $this->column('floor'));
        self::assertSame(1, (int) $this->column('step_free'));
        self::assertSame(1, $this->countRows('apartment_amenities', "amenity_id = $pool"));
        $body = $this->page(self::APARTMENTS, '&id=' . $this->apartmentId())->body;
        self::assertMatchesRegularExpression('/id="f-amenity-' . $pool . '"[^>]*checked/', $body);
        self::assertStringContainsString('value="Piano terra"', $body);
        self::assertStringContainsString('<option value="1" selected>', $body);

        self::assertSame(303, $this->sendForm($this->apartmentForm(), ['amenity_ids' => null])->status);
        self::assertSame(0, $this->countRows('apartment_amenities', "amenity_id = $pool"));
    }

    public function testErrorsAreShownNextToTheFieldsAndEverythingTypedIsKept(): void
    {
        $form = $this->apartmentForm();
        $before = $this->snapshot();

        $response = $this->sendForm($form, [
            'max_guests' => '4', 'max_children' => '6', 'floor' => str_repeat('a', 60), 'step_free' => 'forse',
            'short_description_it' => str_repeat('b', 170), 'amenity_ids' => ['99999'], 'name' => 'Nome da non perdere',
        ]);

        self::assertSame(422, $response->status);
        foreach (['I bambini massimi non possono superare la capienza massima', 'Piano troppo lungo', 'Scelta non valida', 'Testo troppo lungo', 'Servizio non valido'] as $message) {
            self::assertStringContainsString($message, $response->body);
        }
        self::assertMatchesRegularExpression('/id="f-max_children"[^>]*aria-describedby="[^"]*err-max_children/', $response->body);
        self::assertStringContainsString('value="Nome da non perdere"', $response->body);
        $this->assertDatabaseUnchanged($before, 'nothing saved');
    }

    public function testInvalidApartmentDataIsRefusedAndTheFormKeepsTheValues(): void
    {
        $form = $this->apartmentForm();
        $before = $this->snapshot();

        $response = $this->sendForm($form, [
            'name' => '', 'max_guests' => 'abc', 'check_in_from' => '25:00', 'indicative_price' => '1,234', 'management_mode' => 'franchise',
            'max_pets' => '999', 'description_it' => str_repeat('x', 5001),
        ] + self::details());

        self::assertSame(422, $response->status);
        foreach (['Nome non valido', 'Numero non valido', 'Orario non valido', 'Importo non valido', 'Modalità di gestione non valida', 'Testo troppo lungo'] as $message) {
            self::assertStringContainsString($message, $response->body);
        }
        self::assertStringContainsString('value="abc"', $response->body);
        self::assertStringContainsString('value="1,234"', $response->body);
        $this->assertDatabaseUnchanged($before, 'invalid apartment data must not be stored');
    }

    public function testTheMinimumOfPeopleIsSavedAndKeptWhenSwitchedOff(): void
    {
        self::assertSame(303, $this->sendForm($this->apartmentForm(), ['max_guests' => '4', 'min_guests_enabled' => '1', 'min_guests' => '2'])->status);
        self::assertSame([1, 2], [(int) $this->column('min_guests_enabled'), (int) $this->column('min_guests')]);

        self::assertSame(303, $this->sendForm($this->apartmentForm(), ['min_guests_enabled' => null])->status);
        self::assertSame([0, 2], [(int) $this->column('min_guests_enabled'), (int) $this->column('min_guests')], 'off, the number stays');
        self::assertMatchesRegularExpression('/id="f-min_guests"[^>]*value="2"/', $this->page(self::APARTMENTS, '&id=' . $this->apartmentId())->body);
    }

    public function testAWrongMinimumIsExplainedNextToTheField(): void
    {
        $form = $this->apartmentForm();
        $before = $this->snapshot();

        $response = $this->sendForm($form, ['max_guests' => '4', 'min_guests_enabled' => '1', 'min_guests' => '9']);

        self::assertSame(422, $response->status);
        self::assertStringContainsString('Il numero minimo di persone non può superare gli ospiti massimi.', $response->body);
        self::assertStringContainsString('id="err-min_guests"', $response->body);
        self::assertMatchesRegularExpression('/id="f-min_guests"[^>]*value="9"/', $response->body, 'the typed value is kept');
        $this->assertDatabaseUnchanged($before, 'nothing saved');
    }

    public function testTwoTabsOnTheApartmentFormAreHandled(): void
    {
        $first = $this->apartmentForm();
        $second = $this->apartmentForm();

        self::assertSame(303, $this->sendForm($first, ['floor' => 'Primo piano'])->status);
        $refused = $this->sendForm($second, ['floor' => 'Secondo piano', 'name' => 'Scritto nella seconda scheda']);

        self::assertSame(409, $refused->status);
        self::assertStringContainsString('Qualcun altro ha modificato questo appartamento', $refused->body);
        self::assertStringContainsString('value="Scritto nella seconda scheda"', $refused->body);
        self::assertSame('Primo piano', $this->column('floor'));
        self::assertSame(409, $this->sendForm($second, ['_version' => null])->status, 'a form without a version is refused');
        self::assertSame('Primo piano', $this->column('floor'));
    }

    public function testDeactivatingAnApartmentWithFutureDemandAsksForConfirmation(): void
    {
        $id = $this->apartmentId();
        $this->book('2027-06-10', '2027-06-17');
        $request = $this->makeRequest('2027-09-10', '2027-09-14');
        $checksum = $this->db->query('CHECKSUM TABLE {{bookings}}, {{booking_requests}}')->fetchAll();
        $form = $this->apartmentForm();

        // Without confirmation: nothing is saved and the page lists what is touched.
        $response = $this->sendForm($form, ['is_active' => null, 'name' => 'Nome nuovo']);
        self::assertSame(409, $response->status);
        self::assertStringContainsString('questa modifica tocca richieste e prenotazioni che esistono già', $response->body);
        self::assertStringContainsString($request['reference'], $response->body);
        self::assertStringContainsString('10/06/2027', $response->body);
        self::assertStringContainsString('Ho capito, salva comunque', $response->body);
        self::assertDoesNotMatchRegularExpression('/name="confirm_consequences"[^>]*checked/', $response->body);
        self::assertStringContainsString('value="Nome nuovo"', $response->body, 'what was typed is kept');
        self::assertSame(1, (int) $this->column('is_active'));
        self::assertSame('Margherita', $this->column('name'));

        // With the box ticked: saved, and the history says so.
        $saved = $this->sendForm($form, ['is_active' => null, 'confirm_consequences' => '1']);
        self::assertSame(303, $saved->status);
        self::assertSame(0, (int) $this->scalar('SELECT is_active FROM {{apartments}} WHERE id = ?', [$id]));
        self::assertSame($checksum, $this->db->query('CHECKSUM TABLE {{bookings}}, {{booking_requests}}')->fetchAll(), 'nothing that existed was changed');
        $audit = (string) $this->scalar("SELECT new_values FROM {{audit_log}} WHERE entity_type = 'apartment' AND action = 'updated' ORDER BY id DESC LIMIT 1");
        self::assertStringContainsString('"consequences_confirmed":2', $audit);
        self::assertStringContainsString('Appartamento modificato', $this->page('lavolta-storico')->body);
    }

    public function testApartmentLimitsAreAppliedByThePublicRequest(): void
    {
        self::assertSame(303, $this->sendForm($this->apartmentForm(), ['max_pets' => '0'])->status);

        try {
            $this->makeRequest('2027-06-10', '2027-06-15', ['pets' => 1]);
            self::fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(['pets' => 'pets_not_allowed'], $e->errors());
        }
    }

    public function testADeactivatedApartmentTakesNoNewRequests(): void
    {
        self::assertSame(303, $this->sendForm($this->apartmentForm(), ['is_active' => null, 'accepts_online_requests' => null])->status);

        self::assertSame(0, (int) $this->column('is_active'));
        try {
            $this->makeRequest();
            self::fail('Expected a StateException');
        } catch (StateException $e) {
            self::assertSame('apartment_not_bookable', $e->reason);
        }
    }

    public function testTheIndicativePriceNoteAppearsAfterSaving(): void
    {
        (new PricingConfigService($this->db))->createRate(F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-01', '2027-07-01', 9000));

        $saved = $this->sendForm($this->apartmentForm(), ['indicative_price' => '50']);

        $page = $this->follow($saved);
        self::assertStringContainsString('Appartamento aggiornato.', $page->body);
        self::assertStringContainsString('è più basso della tariffa più bassa attiva', $page->body);
        self::assertSame(5000, (int) $this->column('indicative_price_cents'), 'saved as written');
    }

    public function testTextsAreNotAlteredByOpeningAndSaving(): void
    {
        $text = "O'Brien &amp; figli \"<b>\"";
        $first = $this->sendForm($this->apartmentForm(), [
            'name' => $text, 'floor' => $text, 'management_mode' => 'agency', 'managing_agency' => $text,
            'description_it' => "$text\nseconda riga", 'short_description_en' => $text, 'meta_title_it' => $text,
        ]);
        self::assertSame(303, $first->status, $first->body);

        for ($i = 0; $i < 2; $i++) {
            self::assertSame(303, $this->sendForm($this->apartmentForm())->status);
        }

        self::assertSame([$text, $text, $text], [$this->column('name'), $this->column('floor'), $this->column('managing_agency')]);
        $row = $this->row("SELECT * FROM {{apartment_translations}} WHERE apartment_id = ? AND locale = 'it'", [$this->apartmentId()]);
        self::assertSame(["$text\nseconda riga", $text], [str_replace("\r\n", "\n", $row['description']), $row['meta_title']]);
        self::assertSame($text, $this->scalar("SELECT short_description FROM {{apartment_translations}} WHERE apartment_id = ? AND locale = 'en'", [$this->apartmentId()]));
        self::assertSame(1, $this->audit('apartment', 'updated'), 'the other saves changed nothing');
    }

    public function testUnknownApartmentsAreNotFound(): void
    {
        foreach (['&id=999999', '&id=abc', '&id=0', '&id='] as $query) {
            self::assertSame(404, $this->page(self::APARTMENTS, $query)->status, $query);
        }
    }
}
