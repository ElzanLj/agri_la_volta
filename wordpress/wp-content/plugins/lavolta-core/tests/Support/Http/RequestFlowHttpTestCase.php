<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

use LaVolta\Service\PricingConfigService;
use LaVolta\Support\BusinessDay;
use LaVolta\Tests\Support\PricingFixtures;

/**
 * Tests of the availability request, walked as a browser does. The test site starts and ends without
 * rates; all prices are FICTITIOUS.
 */
abstract class RequestFlowHttpTestCase extends PublicSiteHttpTestCase
{
    protected const CUSTOMER = [
        'first_name' => 'Mario',
        'last_name' => 'Rossi',
        'email' => 'mario.rossi@example.test',
        'phone' => '+39 333 1234567',
        'city' => '',
        'country' => '',
        'children_ages' => '',
        'message' => '',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->exec('DELETE FROM {{seasonal_rates}}');
    }

    protected function tearDown(): void
    {
        $this->db->exec('DELETE FROM {{seasonal_rates}}');
        parent::tearDown();
    }

    /** The date $days from today, in the time zone of the farm. */
    protected static function day(int $days): string
    {
        return (new \DateTimeImmutable(BusinessDay::today()))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /** Arrival and departure far enough ahead to be valid whatever day the tests run. @return array{string, string} */
    protected function stay(int $startInDays = 90, int $nights = 4): array
    {
        return [self::day($startInDays), self::day($startInDays + $nights)];
    }

    /** Capacity and a fictitious price list ([TEST] data) for one apartment around the given stay. */
    protected function equip(string $slug = 'margherita', int $maxGuests = 4, ?array $stay = null, int $nightlyCents = 10000): int
    {
        $id = $this->apartmentId($slug);
        $this->db->prepare('UPDATE {{apartments}} SET max_guests = ? WHERE id = ?')->execute([$maxGuests, $id]);
        if ($stay !== null) {
            $start = (new \DateTimeImmutable($stay[0]))->modify('-30 days')->format('Y-m-d');
            $end = (new \DateTimeImmutable($stay[1]))->modify('+30 days')->format('Y-m-d');
            (new PricingConfigService($this->db))->createRate(PricingFixtures::rateInput($id, '[TEST] Periodo', $start, $end, $nightlyCents));
        }
        return $id;
    }

    /** The other apartments take no online requests, so lists show only this one. */
    protected function only(string $slug): void
    {
        $this->db->prepare('UPDATE {{apartments}} SET accepts_online_requests = 0 WHERE slug <> ?')->execute([$slug]);
    }

    /** @param array<string, string> $over @return array<string, string> */
    protected function searchParams(string $in, string $out, array $over = []): array
    {
        return $over + ['check_in' => $in, 'check_out' => $out, 'adults' => '2', 'children' => '0', 'pets' => '0'];
    }

    /** @param array<string, string> $query */
    protected function step(string $key, array $query, string $locale = 'it'): HttpResponse
    {
        return $this->client()->get(self::path($key, $locale) . '?' . http_build_query($query));
    }

    /** The request page with a search (and, when given, the apartment chosen). @param array<string, string> $query */
    protected function requestPage(array $query, string $locale = 'it'): HttpResponse
    {
        return $this->step('request', $query, $locale);
    }

    /**
     * What the form "Scriveteci" posts for this stay. The token is old enough for the minimum filling time of the test
     * site, instead of waiting.
     *
     * @param array<string, string> $customer
     * @return array<string, string>
     */
    protected function enquiryFields(string $slug, string $in, string $out, array $customer = self::CUSTOMER, int $tokenAge = 100): array
    {
        return $customer + $this->searchParams($in, $out) + ['apartment' => $slug, '_form' => self::formToken($tokenAge), 'contact_website' => ''];
    }

    /**
     * Opens the page as a browser does, checks its form, then sends it.
     *
     * @param array<string, string> $customer
     * @param array<string, mixed> $extra
     */
    protected function send(HttpClient $client, string $slug, string $in, string $out, array $customer = self::CUSTOMER, string $locale = 'it', array $extra = ['privacy_accepted' => '1']): HttpResponse
    {
        $page = $client->get(self::path('request', $locale) . '?' . http_build_query($this->searchParams($in, $out) + ($slug === '' ? [] : ['apartment' => $slug])));
        self::assertSame(200, $page->status);
        self::assertStringContainsString('<form class="enquiry" method="post" action="' . self::path('request.submit', $locale) . '" novalidate>', $page->body);
        return $client->post(self::path('request.submit', $locale), $extra + $this->enquiryFields($slug, $in, $out, $customer));
    }

    protected function requestCount(): int
    {
        return $this->countRows('booking_requests');
    }

    /** @return array<string, mixed> the first row */
    protected function row(string $sql): array
    {
        $row = $this->db->query($sql)->fetch();
        self::assertIsArray($row, $sql);
        return $row;
    }

    /** Hidden inputs of the page as the browser would send them back. @return array<string, string> */
    protected function hiddenFields(string $html): array
    {
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $html, $matches, PREG_SET_ORDER);
        $fields = [];
        foreach ($matches as $m) {
            $fields[html_entity_decode($m[1], ENT_QUOTES)] = html_entity_decode($m[2], ENT_QUOTES);
        }
        return $fields;
    }
}
