<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\Support\PublicSiteTestCase;

/** Prompt 23 over HTTP: nearby dates when nothing is free (D8) and the word for a group no apartment holds (D13). */
final class AlternativeDatesHttpTest extends PublicSiteTestCase
{
    private function onlyMargherita(int $capacity = 4): void
    {
        $this->db->exec("UPDATE apartments SET accepts_online_requests = 0 WHERE slug <> 'margherita'");
        $this->db->prepare("UPDATE apartments SET max_guests = ? WHERE slug = 'margherita'")->execute([$capacity]);
    }

    private function search(string $in, string $out, int $adults = 2, string $locale = 'it'): \Tests\Support\HttpResponse
    {
        return $this->client()->get(self::path('request.apartments', $locale) . '?' . http_build_query($this->searchParams($in, $out, ['adults' => (string) $adults])));
    }

    public function testWhenNothingIsFreeTheNearbyDatesAreOfferedAndWork(): void
    {
        $this->onlyMargherita();
        $in = (new \DateTimeImmutable('+60 days'))->format('Y-m-d');
        $out = (new \DateTimeImmutable('+62 days'))->format('Y-m-d');
        $this->service->createBlock($this->apartmentId(), $in, (new \DateTimeImmutable('+64 days'))->format('Y-m-d'), 'prova');

        $page = $this->search($in, $out);

        self::assertStringContainsString('Date vicine con disponibilità', $page->body);
        self::assertStringContainsString('arrivo 2 gg prima', $page->body);
        self::assertStringContainsString('arrivo 3 gg prima', $page->body);
        self::assertStringNotContainsString('arrivo 1 gg prima', $page->body, 'that candidate touches the block');
        self::assertStringContainsString('non ci sono appartamenti disponibili', $page->body);

        // The link searches the same people and works as a normal search.
        preg_match('#href="([^"]*check_in=' . (new \DateTimeImmutable('+58 days'))->format('Y-m-d') . '[^"]*)"#', $page->body, $m);
        self::assertNotEmpty($m, 'the link of the -2 days candidate');
        $follow = $this->client()->get(html_entity_decode($m[1]));
        self::assertSame(200, $follow->status);
        self::assertStringContainsString('adults=2', html_entity_decode($m[1]));
    }

    public function testNoBlockOfAlternativesWhenTheDatesAreFree(): void
    {
        $this->onlyMargherita();
        $in = (new \DateTimeImmutable('+60 days'))->format('Y-m-d');
        $out = (new \DateTimeImmutable('+62 days'))->format('Y-m-d');
        $this->equip('margherita', 4, [$in, $out]);

        $page = $this->search($in, $out);

        self::assertStringContainsString('Scegli Margherita', $page->body);
        self::assertStringNotContainsString('Date vicine', $page->body);
    }

    public function testTheEnglishPageOffersThemInEnglish(): void
    {
        $this->onlyMargherita();
        $in = (new \DateTimeImmutable('+60 days'))->format('Y-m-d');
        $out = (new \DateTimeImmutable('+62 days'))->format('Y-m-d');
        $this->service->createBlock($this->apartmentId(), $in, (new \DateTimeImmutable('+64 days'))->format('Y-m-d'));

        $page = $this->search($in, $out, 2, 'en');

        self::assertStringContainsString('Nearby dates with availability', $page->body);
        self::assertStringContainsString('arriving 2 d earlier', $page->body);
        self::assertStringNotContainsString('Date vicine', $page->body);
    }

    public function testAGroupNoApartmentHoldsGetsAMessageToContactUs(): void
    {
        $this->onlyMargherita(4);
        $in = (new \DateTimeImmutable('+60 days'))->format('Y-m-d');
        $out = (new \DateTimeImmutable('+62 days'))->format('Y-m-d');

        $big = $this->search($in, $out, 7);
        self::assertStringContainsString('Siete un gruppo numeroso?', $big->body);
        self::assertStringContainsString('Nessun appartamento da solo ospita', $big->body);
        self::assertStringContainsString('/contatti', $big->body);

        $english = $this->search($in, $out, 7, 'en');
        self::assertStringContainsString('A large group?', $english->body);

        // A group the apartment holds, but on taken dates, is NOT a "big group".
        $this->service->createBlock($this->apartmentId(), $in, $out);
        self::assertStringNotContainsString('gruppo numeroso', $this->search($in, $out, 3)->body);
    }

    public function testNoGroupMessageWhenAnApartmentHasNoCapacityConfigured(): void
    {
        $this->db->exec("UPDATE apartments SET accepts_online_requests = 0 WHERE slug <> 'margherita'");
        // max_guests NULL = not configured = no limit.
        $in = (new \DateTimeImmutable('+60 days'))->format('Y-m-d');
        $out = (new \DateTimeImmutable('+62 days'))->format('Y-m-d');
        self::assertStringNotContainsString('gruppo numeroso', $this->search($in, $out, 9)->body);
    }
}
