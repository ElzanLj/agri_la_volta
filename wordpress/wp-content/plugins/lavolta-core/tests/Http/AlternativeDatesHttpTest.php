<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Service\BookingService;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/** Step 2: nearby dates when nothing is free (D8) and the word for a group no apartment holds (D13). */
final class AlternativeDatesHttpTest extends RequestFlowHttpTestCase
{
    private function onlyMargherita(int $capacity = 4): void
    {
        $this->only('margherita');
        $this->equip('margherita', $capacity);
    }

    private function block(string $from, string $to): void
    {
        (new BookingService($this->db))->createBlock($this->apartmentId('margherita'), $from, $to, 'prova');
    }

    private function search(string $in, string $out, int $adults = 2, string $locale = 'it'): HttpResponse
    {
        return $this->step('request.apartments', $this->searchParams($in, $out, ['adults' => (string) $adults]), $locale);
    }

    public function testWhenNothingIsFreeTheNearbyDatesAreOfferedAndWork(): void
    {
        $this->onlyMargherita();
        [$in, $out] = $this->stay(60, 2);
        $this->block($in, self::day(64));

        $page = $this->search($in, $out);

        self::assertStringContainsString('Date vicine con disponibilità', $page->body);
        self::assertStringContainsString('arrivo 2 gg prima', $page->body);
        self::assertStringContainsString('arrivo 3 gg prima', $page->body);
        self::assertStringNotContainsString('arrivo 1 gg prima', $page->body, 'that candidate touches the block');
        self::assertStringContainsString('non ci sono appartamenti disponibili', $page->body);

        // The link searches the same people and works as a normal search.
        preg_match('#href="([^"]*check_in=' . self::day(58) . '[^"]*)"#', $page->body, $m);
        self::assertNotEmpty($m, 'the link of the -2 days candidate');
        $follow = $this->client()->get(html_entity_decode($m[1]));
        self::assertSame(200, $follow->status);
        self::assertStringContainsString('Scegli Margherita', $follow->body);
        self::assertStringContainsString('adults=2', html_entity_decode($m[1]));
    }

    public function testNoBlockOfAlternativesWhenTheDatesAreFree(): void
    {
        $this->onlyMargherita();
        [$in, $out] = $this->stay(60, 2);
        $this->equip('margherita', 4, [$in, $out]);

        $page = $this->search($in, $out);

        self::assertStringContainsString('Scegli Margherita', $page->body);
        self::assertStringNotContainsString('Date vicine', $page->body);
    }

    public function testTheEnglishPageOffersThemInEnglish(): void
    {
        $this->onlyMargherita();
        [$in, $out] = $this->stay(60, 2);
        $this->block($in, self::day(64));

        $page = $this->search($in, $out, 2, 'en');

        self::assertStringContainsString('Nearby dates with availability', $page->body);
        self::assertStringContainsString('arriving 2 d earlier', $page->body);
        self::assertStringNotContainsString('Date vicine', $page->body);
    }

    public function testAGroupNoApartmentHoldsGetsAMessageToContactUs(): void
    {
        $this->onlyMargherita(4);
        [$in, $out] = $this->stay(60, 2);

        $big = $this->search($in, $out, 7);
        self::assertStringContainsString('Siete un gruppo numeroso?', $big->body);
        self::assertStringContainsString('Nessun appartamento da solo ospita', $big->body);
        self::assertStringContainsString('/contatti', $big->body);

        $english = $this->search($in, $out, 7, 'en');
        self::assertStringContainsString('A large group?', $english->body);

        // A group the apartment holds, but on taken dates, is NOT a "big group".
        $this->block($in, $out);
        self::assertStringNotContainsString('gruppo numeroso', $this->search($in, $out, 3)->body);
    }

    public function testNoGroupMessageWhenAnApartmentHasNoCapacityConfigured(): void
    {
        $this->only('margherita');
        // max_guests NULL = not configured = no limit.
        $this->db->exec("UPDATE {{apartments}} SET max_guests = NULL WHERE slug = 'margherita'");
        [$in, $out] = $this->stay(60, 2);
        $this->block($in, $out);

        self::assertStringNotContainsString('gruppo numeroso', $this->search($in, $out, 9)->body);
    }
}
