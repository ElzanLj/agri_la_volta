<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\Support\PublicSiteTestCase;

/** Prompt 23 over real HTTP: the minimum number of people, the arrival notice and the manager's forms. */
final class MinimumGuestsHttpTest extends PublicSiteTestCase
{
    private function ruleOn(int $min = 2, int $max = 4): void
    {
        $this->db->prepare("UPDATE apartments SET max_guests = ?, min_guests_enabled = 1, min_guests = ? WHERE slug = 'margherita'")->execute([$max, $min]);
        $this->db->exec("UPDATE apartments SET accepts_online_requests = 0 WHERE slug <> 'margherita'");
    }

    private function search(string $in, string $out, int $adults, int $children = 0, string $locale = 'it'): \Tests\Support\HttpResponse
    {
        return $this->client()->get(self::path('request.apartments', $locale) . '?' . http_build_query($this->searchParams($in, $out, ['adults' => (string) $adults, 'children' => (string) $children])));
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
        $this->db->exec("UPDATE apartments SET min_guests_enabled = 0 WHERE slug = 'margherita'");

        $page = $this->search($in, $out, 1);
        self::assertStringContainsString('Scegli Margherita', $page->body);
        self::assertStringNotContainsString('almeno 2 persone', $page->body);
    }

    // === Steps 3 and 4: the browser cannot skip the rule ================================

    public function testTheAddressOfStep3WithOnePersonSendsBackToTheList(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $this->ruleOn();

        $query = http_build_query($this->searchParams($in, $out, ['adults' => '1', 'apartment' => 'margherita']));
        $response = $this->client()->get(self::path('request.details') . '?' . $query);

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

        // The browser changes the number of adults in the last form (the later key wins).
        $forged = array_merge($this->hiddenFields($summary->body), ['privacy_accepted' => '1', 'adults' => '1']);
        $sent = $client->post(self::path('request.submit'), $forged);

        // Sent back to the list of apartments (where the reason is shown), never to "request received".
        self::assertSame(303, $sent->status);
        self::assertStringContainsString('/richiedi-disponibilita/appartamenti', (string) $sent->location());
        self::assertStringNotContainsString('ricevuta', (string) $sent->location());
        self::assertSame(0, $this->requestCount());
    }

    // === Arrival notice =============================================================

    public function testTodayIsRefusedWithTheDefaultNoticeAndTomorrowIsAccepted(): void
    {
        $this->ruleOn();
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $tomorrow = (new \DateTimeImmutable('tomorrow'))->format('Y-m-d');
        $after = (new \DateTimeImmutable('+4 days'))->format('Y-m-d');

        $refused = $this->search($today, $after, 2);
        self::assertSame(422, $refused->status);
        self::assertStringContainsString('l’arrivo si può richiedere a partire dal ' . (new \DateTimeImmutable('tomorrow'))->format('d/m/Y'), $refused->body);

        self::assertSame(200, $this->search($tomorrow, $after, 2)->status);
        $english = $this->search($today, $after, 2, 0, 'en');
        self::assertSame(422, $english->status);
        self::assertStringContainsString('the arrival can be requested from ' . (new \DateTimeImmutable('tomorrow'))->format('d/m/Y'), $english->body);
    }

    public function testTheNoticeFollowsTheSettings(): void
    {
        $this->ruleOn();
        $this->db->exec('UPDATE site_settings SET min_notice_days = 0 WHERE id = 1');
        \App\Site\SettingsCache::delete();
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $after = (new \DateTimeImmutable('+3 days'))->format('Y-m-d');
        self::assertSame(200, $this->search($today, $after, 2)->status, 'no notice: today is fine');

        $this->db->exec('UPDATE site_settings SET min_notice_days = 3 WHERE id = 1');
        \App\Site\SettingsCache::delete();
        $soon = (new \DateTimeImmutable('+2 days'))->format('Y-m-d');
        $later = (new \DateTimeImmutable('+6 days'))->format('Y-m-d');
        self::assertSame(422, $this->search($soon, $later, 2)->status);
        self::assertSame(200, $this->search((new \DateTimeImmutable('+3 days'))->format('Y-m-d'), $later, 2)->status);
    }

    // === The manager's forms ==========================================================

    private function manualPost(\Tests\Support\HttpClient $client, array $over = []): \Tests\Support\HttpResponse
    {
        $token = $this->tokenFor($client, '/admin/prenotazioni/nuova');
        return $client->post('/admin/prenotazioni', $over + [
            '_csrf' => $token, 'apartment_id' => (string) $this->apartmentId(), 'origin' => 'phone', 'check_in' => '2027-06-10', 'check_out' => '2027-06-12',
            'adults' => '1', 'children' => '0', 'pets' => '0', 'guest_name' => 'Telefonata',
        ]);
    }

    public function testAManualBookingBelowTheMinimumShowsAWarningThenSavesWhenConfirmed(): void
    {
        $this->ruleOn();
        $client = $this->loggedInClient();

        $first = $this->manualPost($client);
        self::assertSame(409, $first->status);
        self::assertStringContainsString('Attenzione, non è stato salvato nulla', $first->body);
        self::assertStringContainsString('persone minime previste per questo appartamento (2)', $first->body);
        self::assertStringContainsString('name="confirm_warnings"', $first->body);
        self::assertStringContainsString('value="Telefonata"', $first->body, 'what was typed is kept');
        self::assertSame(0, $this->countRows('bookings'));

        $second = $this->manualPost($client, ['confirm_warnings' => '1']);
        self::assertSame(303, $second->status);
        self::assertSame(1, $this->countRows('bookings'));
    }

    public function testApartmentFormShowsTheRuleSavesItAndKeepsTheNumberWhenSwitchedOff(): void
    {
        $client = $this->loggedInClient();
        $id = $this->apartmentId();
        $page = $client->get("/admin/appartamenti/$id");
        self::assertStringContainsString('name="min_guests_enabled"', $page->body);
        self::assertStringContainsString('name="min_guests"', $page->body);
        self::assertStringContainsString('Regola «numero minimo di persone» attiva', $page->body);

        $fields = $this->hiddenFields($page->body);
        $save = fn (array $over) => $client->post("/admin/appartamenti/$id", $over + $fields + ['name' => 'Margherita', 'management_mode' => 'direct', 'is_active' => '1', 'accepts_online_requests' => '1', 'max_guests' => '4', 'sort_order' => '1']);

        self::assertSame(303, $save(['min_guests_enabled' => '1', 'min_guests' => '2'])->status);
        self::assertSame([1, 2], [(int) $this->scalar('SELECT min_guests_enabled FROM apartments WHERE id = ' . $id), (int) $this->scalar('SELECT min_guests FROM apartments WHERE id = ' . $id)]);

        $fields = $this->hiddenFields($client->get("/admin/appartamenti/$id")->body);
        $off = $client->post("/admin/appartamenti/$id", $fields + ['name' => 'Margherita', 'management_mode' => 'direct', 'is_active' => '1', 'accepts_online_requests' => '1', 'max_guests' => '4', 'sort_order' => '1', 'min_guests' => '2']);
        self::assertSame(303, $off->status);
        self::assertSame([0, 2], [(int) $this->scalar('SELECT min_guests_enabled FROM apartments WHERE id = ' . $id), (int) $this->scalar('SELECT min_guests FROM apartments WHERE id = ' . $id)], 'off, the number stays');

        $page = $client->get("/admin/appartamenti/$id");
        self::assertMatchesRegularExpression('/id="f-min_guests"[^>]*value="2"/', $page->body);
    }

    public function testTheFormExplainsAWrongMinimumNextToTheField(): void
    {
        $client = $this->loggedInClient();
        $id = $this->apartmentId();
        $fields = $this->hiddenFields($client->get("/admin/appartamenti/$id")->body);
        $response = $client->post("/admin/appartamenti/$id", $fields + ['name' => 'Margherita', 'management_mode' => 'direct', 'is_active' => '1', 'accepts_online_requests' => '1', 'max_guests' => '4', 'sort_order' => '1', 'min_guests_enabled' => '1', 'min_guests' => '9']);

        self::assertSame(422, $response->status);
        self::assertStringContainsString('Il numero minimo di persone non può superare gli ospiti massimi.', $response->body);
        self::assertStringContainsString('id="err-min_guests"', $response->body);
        self::assertMatchesRegularExpression('/id="f-min_guests"[^>]*value="9"/', $response->body, 'the typed value is kept');
        self::assertSame(0, (int) $this->scalar('SELECT min_guests_enabled FROM apartments WHERE id = ' . $id));
    }
}
