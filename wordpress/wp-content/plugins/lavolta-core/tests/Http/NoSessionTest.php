<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/** The visitor who walks the steps gets no cookie and leaves nothing behind. */
final class NoSessionTest extends RequestFlowHttpTestCase
{
    public function testWalkingTheStepsSetsNoCookieAndWritesNothing(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $query = http_build_query($this->searchParams($in, $out));
        $before = $this->snapshot();
        $client = $this->client();

        foreach (['it', 'en'] as $locale) {
            foreach ([
                self::path('request', $locale),
                self::path('request.apartments', $locale) . '?' . $query,
                self::path('request.details', $locale) . '?' . $query . '&apartment=margherita',
            ] as $url) {
                $response = $client->get($url);
                self::assertSame(200, $response->status, $url);
                self::assertSame([], $response->setCookies(), $url);
                self::assertSame([], $client->cookies, $url);
            }
        }
        $this->assertDatabaseUnchanged($before, 'the steps only read');
    }

    public function testTheWholeFlowSetsNoCookieAndStoresTheRequestOnly(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $options = "SELECT COUNT(*) FROM {{_}}options WHERE option_name LIKE '%transient%lavolta%'";
        $before = $this->snapshot();

        foreach (['it', 'en'] as $locale) {
            $client = $this->client();
            $summary = $this->toSummary($client, 'margherita', $in, $out, ['first_name' => 'Ospite ' . $locale] + self::CUSTOMER, $locale);
            $sent = $this->sendFromSummary($client, $summary, ['privacy_accepted' => '1'], $locale);
            $received = $client->get((string) $sent->location());
            foreach ([$summary, $sent, $received] as $response) {
                self::assertSame([], $response->setCookies(), $locale);
            }
            self::assertSame([], $client->cookies, $locale);
        }

        $changed = array_keys(array_diff_assoc($this->snapshot(), $before));
        sort($changed);
        self::assertSame(['audit_log', 'booking_requests', 'email_outbox', 'rate_limit_hits'], $changed);
        self::assertSame(0, (int) $this->scalar($options));
    }
}
