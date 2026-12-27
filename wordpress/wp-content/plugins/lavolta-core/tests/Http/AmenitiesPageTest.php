<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\SiteHttpTestCase;

/** The screen of the catalogue of amenities. */
final class AmenitiesPageTest extends SiteHttpTestCase
{
    /** @return list<string> */
    private function names(): array
    {
        return $this->db->query('SELECT name_it FROM {{amenities}} ORDER BY sort_order, id')->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function testTheCataloguePageListsTheSeededInactiveServices(): void
    {
        $page = $this->page(self::AMENITIES);

        self::assertSame(200, $page->status);
        foreach (['Piscina', 'Posto auto', 'Terrazzo o portico', 'Televisione', 'Barbecue', 'Animali ammessi', 'Ricarica auto elettriche'] as $name) {
            self::assertStringContainsString($name, $page->body);
        }
        self::assertSame(7, substr_count($page->body, 'non attivo</td>'));
        self::assertStringContainsString('tutti non attivi', $page->body);
        self::assertStringContainsString('maxlength="60"', $page->body);
        self::assertStringContainsString('Da 2 a 60 caratteri', $page->body);
    }

    public function testAServiceIsAddedEditedMovedAndDeleted(): void
    {
        $added = $this->sendForm($this->amenityForm('amenity_create'), ['name_it' => 'Lavatrice', 'name_en' => 'Washing machine', 'is_active' => '1']);
        self::assertSame(303, $added->status, $added->body);
        self::assertStringContainsString('Servizio aggiunto.', $this->follow($added)->body);
        $id = $this->amenityId('Lavatrice');

        $edit = $this->amenityForm('amenity_update', $id);
        self::assertSame('Lavatrice', $edit['fields']['name_it']);
        $saved = $this->sendForm($edit, ['name_en' => 'Washer', 'is_active' => null]);
        self::assertStringContainsString('Servizio aggiornato.', $this->follow($saved)->body);
        self::assertSame('Washer', $this->scalar('SELECT name_en FROM {{amenities}} WHERE id = ?', [$id]));
        self::assertStringContainsString('Nessuna modifica da salvare.', $this->follow($this->sendForm($this->amenityForm('amenity_update', $id)))->body);

        self::assertSame(303, $this->sendForm($this->amenityForm('amenity_up', $id))->status);
        self::assertSame('Lavatrice', $this->names()[6]);
        self::assertSame(303, $this->sendForm($this->amenityForm('amenity_down', $id))->status);
        self::assertSame('Lavatrice', $this->names()[7]);

        $confirm = $this->page(self::AMENITIES, "&id=$id&view=elimina");
        self::assertStringContainsString('Non si può annullare', $confirm->body);
        self::assertSame(8, $this->countRows('amenities'), 'looking at the page deletes nothing');
        $deleted = $this->sendForm($this->amenityForm('amenity_delete', $id));
        self::assertStringContainsString('Servizio eliminato.', $this->follow($deleted)->body);
        self::assertSame(7, $this->countRows('amenities'));
    }

    public function testBadServicesShowErrorsAndKeepWhatWasTyped(): void
    {
        $form = $this->amenityForm('amenity_create');

        $duplicate = $this->sendForm($form, ['name_it' => 'piscina', 'name_en' => '']);
        self::assertSame(422, $duplicate->status);
        self::assertStringContainsString('Esiste già un servizio con questo nome', $duplicate->body);
        self::assertStringContainsString('value="piscina"', $duplicate->body);
        self::assertStringContainsString('aria-invalid="true"', $duplicate->body);
        $short = $this->sendForm($form, ['name_it' => 'A', 'name_en' => 'x']);
        self::assertSame(422, $short->status);
        self::assertSame(2, substr_count($short->body, 'Nome non valido (da 2 a 60 caratteri).'), 'both names are reported');
        self::assertSame(7, $this->countRows('amenities'));
    }

    public function testAServiceInUseCannotBeDeletedAndTheRefusalNamesTheApartments(): void
    {
        $id = $this->amenityId('Piscina');
        $form = $this->amenityForm('amenity_delete', $id); // opened before anyone had it
        $this->assign('rosa', $id);
        $this->assign('mimosa', $id);

        $confirm = $this->page(self::AMENITIES, "&id=$id&view=elimina");
        self::assertStringContainsString('è assegnato a: ', $confirm->body);
        self::assertStringContainsString('Rosa', $confirm->body);
        self::assertStringNotContainsString('Sì, elimina il servizio', $confirm->body);

        $refused = $this->sendForm($form);
        self::assertSame(303, $refused->status, $refused->body);
        $page = $this->follow($refused);
        self::assertStringContainsString('Questo servizio è assegnato a: ', $page->body);
        self::assertStringContainsString('Rosa', $page->body);
        self::assertStringContainsString('Mimosa', $page->body);
        self::assertSame(1, $this->countRows('amenities', "id = $id"));
    }

    public function testTwoTabsOnAServiceAreHandled(): void
    {
        $id = $this->amenityId('Barbecue');
        $first = $this->amenityForm('amenity_update', $id);
        $second = $this->amenityForm('amenity_update', $id);

        self::assertSame(303, $this->sendForm($first, ['name_en' => 'BBQ', 'is_active' => '1'])->status);
        $refused = $this->sendForm($second, ['name_en' => 'Scritto dopo', 'is_active' => '1']);

        self::assertSame(409, $refused->status);
        self::assertStringContainsString('Qualcun altro ha modificato questo servizio', $refused->body);
        self::assertStringContainsString('value="Scritto dopo"', $refused->body);
        self::assertSame(409, $this->sendForm($second, ['_version' => null])->status, 'a form without a version is refused');
        self::assertSame('BBQ', $this->scalar('SELECT name_en FROM {{amenities}} WHERE id = ?', [$id]));
    }

    public function testUnknownServicesAreNotFound(): void
    {
        $id = $this->amenityId('Barbecue');
        foreach (['&id=999999', '&id=abc', '&id=999999&view=elimina', "&id=$id&view=altro"] as $query) {
            self::assertSame(404, $this->page(self::AMENITIES, $query)->status, $query);
        }

        // A record that is gone while its forms are open.
        $forms = [
            $this->amenityForm('amenity_update', $id), $this->amenityForm('amenity_up', $id),
            $this->amenityForm('amenity_down', $id), $this->amenityForm('amenity_delete', $id),
        ];
        $this->db->exec("DELETE FROM {{amenities}} WHERE id = $id");
        foreach ($forms as $form) {
            self::assertSame(404, $this->sendForm($form)->status, $form['fields']['lavolta_form']);
        }
    }

    public function testHtmlInServiceNamesIsShownAsText(): void
    {
        $this->sendForm($this->amenityForm('amenity_create'), ['name_it' => '<script>alert(1)</script>', 'name_en' => '<b>Bold</b>', 'is_active' => '1']);

        $page = $this->page(self::AMENITIES);
        self::assertStringNotContainsString('<script>alert', $page->body);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $page->body);
        $id = $this->amenityId('<script>alert(1)</script>');
        foreach ([[self::AMENITIES, "&id=$id"], [self::AMENITIES, "&id=$id&view=elimina"], [self::APARTMENTS, '&id=' . $this->apartmentId()]] as [$screen, $query]) {
            self::assertStringNotContainsString('<script>alert', $this->page($screen, $query)->body, $screen . $query);
        }
    }

    public function testNamesAreNotAlteredByOpeningAndSaving(): void
    {
        $id = $this->amenityId('Barbecue');
        $text = "O'Brien &amp; figli";
        self::assertSame(303, $this->sendForm($this->amenityForm('amenity_update', $id), ['name_it' => $text, 'name_en' => $text])->status);
        self::assertSame(303, $this->sendForm($this->amenityForm('amenity_update', $id))->status);

        $row = $this->row('SELECT * FROM {{amenities}} WHERE id = ?', [$id]);
        self::assertSame([$text, $text], [$row['name_it'], $row['name_en']]);
    }
}
