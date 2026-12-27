<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Service\AmenityService;
use LaVolta\Service\ApartmentAdminService;
use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;

/** What the apartment pages, the cards and the comparison show of the data entered in the admin (no photographs yet). */
final class ApartmentContentHttpTest extends PublicSiteHttpTestCase
{
    private function amenityId(string $name): int
    {
        return (int) $this->scalar('SELECT id FROM {{amenities}} WHERE name_it = ?', [$name]);
    }

    private function assignAndActivate(string $slug, string $name, string $nameEn = ''): void
    {
        $id = $this->amenityId($name);
        $amenities = new AmenityService($this->db);
        $row = $amenities->find($id);
        $amenities->update($id, ['name_it' => $name, 'name_en' => $nameEn, 'is_active' => '1'], (int) $row['row_version']);
        $this->assign($slug, $id);
    }

    private function assign(string $slug, int $amenityId): void
    {
        $this->db->prepare('INSERT INTO {{apartment_amenities}} (apartment_id, amenity_id) VALUES (?, ?)')->execute([$this->apartmentId($slug), $amenityId]);
    }

    public function testWithoutPhotosThePagesShowThePlaceholder(): void
    {
        foreach (['/', '/appartamenti', '/appartamenti/rosa'] as $path) {
            $body = $this->body($path);
            self::assertStringContainsString('photo-placeholder', $body, $path);
            self::assertStringContainsString('Fotografia in arrivo', $body, $path);
            self::assertStringNotContainsString('<picture', $body, $path);
            self::assertStringNotContainsString('og:image', $body, $path);
            self::assertStringNotContainsString('class="gallery"', $body, $path);
        }
    }

    public function testAnInactiveApartmentStaysNotFoundWhateverItHas(): void
    {
        $this->assignAndActivate('rosa', 'Piscina');
        $this->db->exec("UPDATE {{apartments}} SET is_active = 0 WHERE slug = 'rosa'");

        self::assertSame(404, $this->client()->get('/appartamenti/rosa')->status);
    }

    public function testShortDescriptionsAppearOnTheCardsOnlyInTheLanguageThatHasThem(): void
    {
        $id = $this->apartmentId('rosa');
        $this->db->prepare("INSERT INTO {{apartment_translations}} (apartment_id, locale, short_description) VALUES (?, 'it', ?), (?, 'en', NULL)")
            ->execute([$id, 'Due camere con vista <sulle> colline', $id]);

        self::assertStringContainsString('<p>Due camere con vista &lt;sulle&gt; colline</p>', $this->body('/appartamenti'));
        self::assertStringNotContainsString('Due camere', $this->body('/en/apartments'), 'an Italian text is never put on an English page');
        self::assertStringContainsString('Due camere', $this->body('/'));
    }

    public function testAmenitiesFromTheCatalogueAreShownAndTheInactiveOnesAreNot(): void
    {
        $this->assignAndActivate('rosa', 'Piscina', 'Swimming pool');
        $this->assignAndActivate('rosa', 'Barbecue');
        $this->assign('rosa', $this->amenityId('Posto auto')); // assigned but inactive

        $it = $this->body('/appartamenti/rosa');
        self::assertStringContainsString('<li>Piscina</li>', $it);
        self::assertStringContainsString('<li>Barbecue</li>', $it);
        self::assertStringNotContainsString('Posto auto', $it);
        self::assertStringContainsString('apt-amenities', $it);

        $en = $this->body('/en/apartments/rosa');
        self::assertStringContainsString('<li>Swimming pool</li>', $en);
        self::assertStringContainsString('<li>Barbecue</li>', $en, 'no English name: the Italian one');
    }

    public function testAnApartmentWithoutAmenitiesHasNoServicesSectionAndTheOldTextStillWorks(): void
    {
        self::assertStringNotContainsString('apt-amenities', $this->body('/appartamenti/rosa'));

        $this->db->prepare("INSERT INTO {{apartment_translations}} (apartment_id, locale, amenities) VALUES (?, 'it', ?)")->execute([$this->apartmentId('rosa'), "Piscina\nCamino"]);
        self::assertStringContainsString('<li>Camino</li>', $this->body('/appartamenti/rosa'), 'the old free-text list is used while no amenity is assigned');

        $this->assignAndActivate('rosa', 'Barbecue');
        $body = $this->body('/appartamenti/rosa');
        self::assertStringContainsString('<li>Barbecue</li>', $body);
        self::assertStringNotContainsString('<li>Camino</li>', $body, 'once amenities are assigned the old text is not used');
    }

    public function testFloorAndAccessibilityAreShownOnlyWhenStated(): void
    {
        $rosa = $this->apartmentId('rosa');
        $body = $this->body('/appartamenti/rosa');
        self::assertStringNotContainsString('Piano:', $body);
        self::assertStringNotContainsString('senza scale', $body);

        $this->db->prepare('UPDATE {{apartments}} SET floor = ?, step_free = 1 WHERE id = ?')->execute(['Piano terra <b>', $rosa]);
        $body = $this->body('/appartamenti/rosa');
        self::assertStringContainsString('<li>Piano: Piano terra &lt;b&gt;</li>', $body);
        self::assertStringContainsString('<li>Accessibile senza scale</li>', $body);
        $en = $this->body('/en/apartments/rosa');
        self::assertStringContainsString('Floor: Piano terra', $en);
        self::assertStringContainsString('Step-free access', $en);

        $this->db->exec('UPDATE {{apartments}} SET step_free = 0 WHERE id = ' . $rosa);
        self::assertStringContainsString('<li>Non accessibile senza scale</li>', $this->body('/appartamenti/rosa'));
    }

    public function testTheComparisonTableIsBuiltFromTheData(): void
    {
        $this->assignAndActivate('rosa', 'Piscina');
        $this->assignAndActivate('rosa', 'Barbecue');
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 4, bedrooms = 2, beds = 5, max_pets = 0, floor = 'Primo piano', indicative_price_cents = 8000 WHERE slug = 'rosa'");
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 6, max_pets = 2 WHERE slug = 'mimosa'");

        $body = $this->body('/appartamenti');
        self::assertStringContainsString('<div class="table-wrap" role="region" aria-labelledby="compare-h" tabindex="0">', $body, 'scrolls inside its own container');
        self::assertStringContainsString('<caption class="visually-hidden">', $body);
        foreach (['Persone', 'Camere', 'Letti', 'Animali', 'Piano', 'Servizi principali', 'Prezzo da (a notte)'] as $header) {
            self::assertStringContainsString('<th scope="col">' . $header . '</th>', $body);
        }
        self::assertMatchesRegularExpression('#<th scope="row"><a href="/appartamenti/rosa">Rosa</a></th>\s*<td>4</td>\s*<td>2</td>\s*<td>5</td>\s*<td>Non ammessi</td>\s*<td>Primo piano</td>\s*<td>Piscina, Barbecue</td>#', $body);
        self::assertStringContainsString('<td>Fino a 2</td>', $body);
        self::assertStringContainsString('<span aria-hidden="true">—</span><span class="visually-hidden">non indicato</span>', $body, 'a missing value is a dash with a hidden "not stated"');

        $en = $this->body('/en/apartments');
        self::assertStringContainsString('<th scope="col">Bedrooms</th>', $en);
        self::assertStringContainsString('<td>Not allowed</td>', $en);
    }

    public function testTheComparisonTableNeedsAtLeastTwoApartments(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET is_active = 0 WHERE slug <> 'rosa'");
        $body = $this->body('/appartamenti');

        self::assertStringNotContainsString('compare-h', $body);
        self::assertStringContainsString('Rosa', $body);
    }

    public function testTextsOfTheAdminAreEscapedOnThePublicPages(): void
    {
        $rosa = $this->apartmentId('rosa');
        $this->assignAndActivate('rosa', 'Piscina', '<b>Pool</b>');
        $this->db->prepare("INSERT INTO {{apartment_translations}} (apartment_id, locale, short_description) VALUES (?, 'it', ?)")->execute([$rosa, '"><img src=x onerror=alert(1)>']);

        foreach (['/appartamenti/rosa', '/en/apartments/rosa', '/appartamenti', '/'] as $path) {
            $body = $this->body($path);
            self::assertStringNotContainsString('<img src=x', $body, $path);
            self::assertStringNotContainsString('<b>Pool</b>', $body, $path);
        }
    }

    public function testTheDescriptionForSearchEnginesFallsBackToTheShortOneAndThenTheStartOfTheText(): void
    {
        $id = $this->apartmentId('rosa');
        $meta = fn (): string => preg_match('/<meta name="description" content="([^"]*)">/', $this->body('/appartamenti/rosa'), $m) === 1 ? html_entity_decode($m[1], ENT_QUOTES) : '';

        self::assertSame('', $meta());
        $this->db->prepare("INSERT INTO {{apartment_translations}} (apartment_id, locale, description) VALUES (?, 'it', ?)")->execute([$id, str_repeat('Una frase di prova molto lunga. ', 12)]);
        $fromText = $meta();
        self::assertSame(155, mb_strlen($fromText), 'the start of the description, 155 characters');
        self::assertStringEndsWith('…', $fromText);

        $this->db->prepare("UPDATE {{apartment_translations}} SET short_description = ? WHERE apartment_id = ? AND locale = 'it'")->execute(['Descrizione breve per le schede', $id]);
        self::assertSame('Descrizione breve per le schede', $meta());

        $this->db->prepare("UPDATE {{apartment_translations}} SET meta_description = ? WHERE apartment_id = ? AND locale = 'it'")->execute(['Descrizione per Google', $id]);
        self::assertSame('Descrizione per Google', $meta());
    }
}
