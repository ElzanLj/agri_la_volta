<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;

/** Free-text amenities of the old site (SPEC §4) and the Google Maps link (§25). */
final class PublicAdditionsTest extends PublicSiteHttpTestCase
{
    public function testThePublicPageListsTheFreeTextAmenitiesInEachLanguage(): void
    {
        $id = $this->apartmentId('rosa');
        $this->db->prepare("INSERT INTO {{apartment_translations}} (apartment_id, locale, amenities) VALUES (?, 'it', ?), (?, 'en', ?)")
            ->execute([$id, "Piscina\nPosto auto\n<b>Barbecue</b>", $id, "Pool\nParking"]);

        $it = $this->body('/appartamenti/rosa');
        self::assertStringContainsString('<h2 id="apt-amenities">Servizi</h2>', $it);
        foreach (['<li>Piscina</li>', '<li>Posto auto</li>', '<li>&lt;b&gt;Barbecue&lt;/b&gt;</li>'] as $item) {
            self::assertStringContainsString($item, $it);
        }
        self::assertStringNotContainsString('<b>Barbecue</b>', $it, 'amenities are escaped');

        $en = $this->body('/en/apartments/rosa');
        self::assertStringContainsString('<h2 id="apt-amenities">Amenities</h2>', $en);
        self::assertStringContainsString('<li>Pool</li>', $en);
        self::assertStringNotContainsString('Piscina', $en, 'each language shows its own list');
    }

    public function testNoAmenitiesSectionWithoutAmenities(): void
    {
        $body = $this->body('/appartamenti/viola');

        self::assertStringNotContainsString('apt-amenities', $body);
        self::assertStringNotContainsString('Servizi', $body);
    }

    public function testTheMapsLinkAppearsOnlyWithAnAddress(): void
    {
        self::assertStringNotContainsString('google.com/maps', $this->body('/contatti'));

        $this->saveSettings(['address' => "Via Esempio 1\n43000 Parma"]);
        $contact = $this->body('/contatti');
        self::assertStringContainsString('href="https://www.google.com/maps/search/?api=1&amp;query=Via%20Esempio%201%2C%2043000%20Parma"', $contact);
        self::assertStringContainsString('rel="noopener noreferrer"', $contact);
        self::assertStringContainsString('Apri la posizione su Google Maps', $contact);
        self::assertStringContainsString('Open the location on Google Maps', $this->body('/en/contact'));
    }

    public function testTheFormStatesTheLargestCapacityOnlyWhenEveryApartmentHasOne(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 4 WHERE slug IN ('mimosa', 'viola')");
        self::assertStringNotContainsString('ospita al massimo', $this->body('/contatti'), 'an apartment without capacity could hold more');

        $this->db->exec("UPDATE {{apartments}} SET max_guests = 6 WHERE max_guests IS NULL");
        self::assertStringContainsString('Ogni appartamento ospita al massimo 6 persone.', $this->body('/contatti'));
    }

    public function testApartmentStructuredDataHoldsOnlyWhatTheAdminEntered(): void
    {
        $bare = $this->apartmentBlock($this->body('/appartamenti/mimosa'));
        self::assertSame(['@context', '@type', 'name', 'url', 'inLanguage'], array_keys($bare), 'nothing is invented for an empty apartment');
        self::assertSame('Mimosa', $bare['name']);

        $id = $this->apartmentId('mimosa');
        $this->db->prepare('UPDATE {{apartments}} SET max_guests = 5, bedrooms = 2, indicative_price_cents = 9000 WHERE id = ?')->execute([$id]);
        $this->db->prepare("INSERT INTO {{apartment_translations}} (apartment_id, locale, description, amenities) VALUES (?, 'it', 'Testo </script> descrizione', ?)")
            ->execute([$id, "Piscina\nTerrazzo"]);

        $html = $this->body('/appartamenti/mimosa');
        $full = $this->apartmentBlock($html);

        self::assertSame(['@type' => 'QuantitativeValue', 'maxValue' => 5], $full['occupancy']);
        self::assertSame(2, $full['numberOfBedrooms']);
        self::assertSame('Testo </script> descrizione', $full['description']);
        self::assertSame(['Piscina', 'Terrazzo'], array_column($full['amenityFeature'], 'name'));
        self::assertSame(self::BASE_URL . '/appartamenti/mimosa', $full['url']);
        $json = strtolower((string) json_encode($full));
        foreach (['9000', 'price', 'rating', 'image'] as $never) {
            self::assertStringNotContainsString($never, $json, "no $never in structured data");
        }
        self::assertDoesNotMatchRegularExpression('#<script(?![^>]*ld\+json)(?![^>]*/themes/lavolta/assets/site\.js\?ver=)#', $html);

        $english = $this->apartmentBlock($this->body('/en/apartments/mimosa'));
        self::assertSame('en', $english['inLanguage']);
        self::assertArrayNotHasKey('description', $english, 'the English text is empty, so it is omitted');
    }

    /** @return array<string, mixed> */
    private function apartmentBlock(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $blocks = array_map(static fn (string $json): array => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $m[1]);
        $found = array_values(array_filter($blocks, static fn (array $block): bool => $block['@type'] === 'Apartment'));
        self::assertCount(1, $found);
        return $found[0];
    }
}
