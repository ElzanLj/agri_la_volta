<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Site\SettingsCache;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/** Steps 2 and 3: the minimum number of people and the arrival notice (the browser cannot skip them). */
final class MinimumGuestsHttpTest extends RequestFlowHttpTestCase
{
    private function ruleOn(int $min = 2, int $max = 4): void
    {
        $this->db->prepare("UPDATE {{apartments}} SET max_guests = ?, min_guests_enabled = 1, min_guests = ? WHERE slug = 'margherita'")->execute([$max, $min]);
        $this->only('margherita');
    }

    private function search(string $in, string $out, int $adults, int $children = 0, string $locale = 'it'): HttpResponse
    {
        return $this->step('request.apartments', $this->searchParams($in, $out, ['adults' => (string) $adults, 'children' => (string) $children]), $locale);
    }

    private function notice(int $days): void
    {
        $this->db->exec('UPDATE {{site_settings}} SET min_notice_days = ' . $days . ' WHERE id = 1');
        SettingsCache::delete();
    }

    // === Step 2 ====================================================================

    public function testOnePersonSeesTheReasonAndNoButton(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->ruleOn();

        $page = $this->search($in, $out, 1);

        self::assertSame(200, $page->status);
        self::assertStringContainsString('Margherita', $page->body);
        self::assertStringContainsString('almeno 2 persone', $page->body);
        self::assertStringContainsString('scriveteci o chiamateci', $page->body, 'the invitation to get in touch');
        self::assertStringNotContainsString('Scegli Margherita', $page->body, 'no button for this apartment');
    }

    public function testTwoPeopleSeeTheButtonAndTheEnglishPageSaysTheSame(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->ruleOn();

        self::assertStringContainsString('Scegli Margherita', $this->search($in, $out, 2)->body);
        self::assertStringContainsString('Scegli Margherita', $this->search($in, $out, 1, 1)->body, 'one adult and one child are two people');

        $english = $this->search($in, $out, 1, 0, 'en');
        self::assertStringContainsString('at least 2 people', $english->body);
        self::assertStringNotContainsString('almeno 2 persone', $english->body);
    }

    public function testWithTheRuleOffOneAdultIsOffered(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->ruleOn();
        $this->db->exec("UPDATE {{apartments}} SET min_guests_enabled = 0 WHERE slug = 'margherita'");

        $page = $this->search($in, $out, 1);
        self::assertStringContainsString('Scegli Margherita', $page->body);
        self::assertStringNotContainsString('almeno 2 persone', $page->body);
    }

    // === Step 3 ======================================================================

    public function testTheAddressOfStep3WithOnePersonSendsBackToTheList(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->ruleOn();

        $response = $this->step('request.details', $this->searchParams($in, $out, ['adults' => '1']) + ['apartment' => 'margherita']);

        self::assertSame(303, $response->status);
        self::assertStringContainsString('/richiedi-disponibilita/appartamenti', (string) $response->location());
    }

    public function testAForgedSubmitWithOnePersonStoresNothing(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $client = $this->client();
        $summary = $this->toSummary($client, 'margherita', $in, $out); // 2 adults: a real summary and token
        $this->ruleOn();

        // The browser changes the number of adults in the last form.
        $sent = $this->sendFromSummary($client, $summary, ['privacy_accepted' => '1', 'adults' => '1']);

        // Sent back to the list of apartments (where the reason is shown), never to "request received".
        self::assertSame(303, $sent->status);
        self::assertStringContainsString('/richiedi-disponibilita/appartamenti', (string) $sent->location());
        self::assertStringNotContainsString('ricevuta', (string) $sent->location());
        self::assertSame(0, $this->countRows('booking_requests'));
    }

    // === Arrival notice =============================================================

    public function testTodayIsRefusedWithTheDefaultNoticeAndTomorrowIsAccepted(): void
    {
        $this->ruleOn();
        [$today, $tomorrow, $after] = [self::day(0), self::day(1), self::day(4)];
        $earliest = (new \DateTimeImmutable($tomorrow))->format('d/m/Y');

        $refused = $this->search($today, $after, 2);
        self::assertSame(422, $refused->status);
        self::assertStringContainsString('l’arrivo si può richiedere a partire dal ' . $earliest, $refused->body);

        self::assertSame(200, $this->search($tomorrow, $after, 2)->status);
        $english = $this->search($today, $after, 2, 0, 'en');
        self::assertSame(422, $english->status);
        self::assertStringContainsString('the arrival can be requested from ' . $earliest, $english->body);
    }

    public function testTheNoticeFollowsTheSettings(): void
    {
        $this->ruleOn();
        $this->notice(0);
        self::assertSame(200, $this->search(self::day(0), self::day(3), 2)->status, 'no notice: today is fine');

        $this->notice(3);
        self::assertSame(422, $this->search(self::day(2), self::day(6), 2)->status);
        self::assertSame(200, $this->search(self::day(3), self::day(6), 2)->status);
    }
}
