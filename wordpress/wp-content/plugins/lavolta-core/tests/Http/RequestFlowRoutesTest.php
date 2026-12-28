<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Site\Locale;
use LaVolta\Site\Text;
use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;

/** The addresses of the request flow: which method each step takes, and where its language switch leads. */
final class RequestFlowRoutesTest extends PublicSiteHttpTestCase
{
    /** route => [methods, text key of the heading] */
    private const STEPS = [
        'request' => [['GET', 'HEAD'], 'request.title'],
        'request.apartments' => [['GET', 'HEAD'], 'flow.apartments.title'],
        'request.details' => [['GET', 'HEAD', 'POST'], 'flow.details.title'],
        'request.summary' => [['POST'], 'flow.summary.title'],
        'request.submit' => [['POST'], 'flow.summary.title'],
        'request.received' => [['GET', 'HEAD'], 'flow.received.title'],
    ];

    public function testEveryStepTakesItsMethodsAndRefusesTheOthersNamingWhatItAllows(): void
    {
        $before = $this->snapshot();

        foreach (self::STEPS as $key => [$allowed, $heading]) {
            foreach (Locale::SUPPORTED as $locale) {
                $path = self::path($key, $locale);
                foreach (['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
                    $response = $this->client()->send($method, $path, $method === 'POST' ? 'x=y' : null);
                    $label = "$method $path";

                    $allows = in_array($method, $allowed, true);
                    // Without a search or a choice, steps 2 and 3 send the visitor back.
                    if ($allows && in_array($key, ['request.apartments', 'request.details'], true)) {
                        self::assertSame(303, $response->status, $label);
                        $back = $key === 'request.apartments' ? 'request' : 'request.apartments';
                        self::assertSame(self::path($back, $locale), $response->location(), $label);
                        continue;
                    }
                    self::assertNull($response->location(), $label);
                    if ($allows && in_array($key, ['request.summary', 'request.submit'], true)) {
                        self::assertSame(403, $response->status, "$label: without a token");
                        $title = Text::get('error.forbidden_title', $locale);
                    } elseif ($allows) {
                        self::assertSame(200, $response->status, $label);
                        self::assertNull($response->header('Allow'), $label);
                        $title = Text::get($heading, $locale);
                    } else {
                        self::assertSame(405, $response->status, $label);
                        self::assertSame(implode(', ', $allowed), $response->header('Allow'), $label);
                        $title = Text::get('error.method_title', $locale);
                    }
                    if ($method !== 'HEAD') {
                        self::assertStringContainsString('<html lang="' . $locale . '">', $response->body, $label);
                        self::assertStringContainsString('<h1>' . htmlspecialchars($title, ENT_QUOTES) . '</h1>', $response->body, $label);
                    }
                }
            }
        }
        $this->assertDatabaseUnchanged($before, 'no step writes anything');
    }

    public function testATrailingSlashRedirectsAReadAndRefusesAPost(): void
    {
        $before = $this->snapshot();

        foreach (array_keys(self::STEPS) as $key) {
            foreach (Locale::SUPPORTED as $locale) {
                $path = self::path($key, $locale);
                $read = $this->client()->get($path . '/');
                self::assertSame(301, $read->status, "$path/");
                self::assertSame(self::BASE_URL . $path, $read->location(), "$path/");

                $post = $this->client()->post($path . '/', ['first_name' => 'Mario']);
                self::assertSame(404, $post->status, "POST $path/");
                self::assertNull($post->location(), "POST $path/");
            }
        }
        $this->assertDatabaseUnchanged($before, 'a refused address writes nothing');
    }

    public function testAnotherLetterCaseIsNotAStep(): void
    {
        foreach (array_keys(self::STEPS) as $key) {
            foreach (Locale::SUPPORTED as $locale) {
                $path = self::path($key, $locale);
                $head = substr($path, 0, (int) strrpos($path, '/') + 1);
                $upper = $head . strtoupper(substr($path, strlen($head)));
                self::assertSame(404, $this->client()->get($upper)->status, $upper);
                self::assertSame(404, $this->client()->post($upper, ['a' => 'b'])->status, "POST $upper");
            }
        }
    }

    public function testTheLanguageSwitchOfAStepLeadsToTheFirstStepWithTheSearchOnly(): void
    {
        $search = ['check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '2', 'children' => '1', 'pets' => '0'];
        $personal = ['apartment' => 'margherita', 'first_name' => 'Mario', 'last_name' => 'Segretissimo', 'email' => 'mario@example.com',
            'phone' => '3331234567', 'notes' => 'nota privata', '_form' => self::formToken()];
        $query = htmlspecialchars(http_build_query($search), ENT_QUOTES);

        foreach (['it' => 'en', 'en' => 'it'] as $from => $to) {
            $expected = '<a href="' . self::path('request', $to) . '?' . $query . '" lang="' . $to . '" hreflang="' . $to . '">';

            foreach (['request', 'request.apartments', 'request.details', 'request.received'] as $key) {
                $body = $this->body(self::path($key, $from) . '?' . http_build_query($search + $personal));
                self::assertStringContainsString($expected, $body, "$from $key");
            }
            foreach (['request.details', 'request.summary', 'request.submit'] as $key) {
                $body = $this->client()->post(self::path($key, $from), $search + $personal)->body;
                self::assertStringContainsString($expected, $body, "$from POST $key");
                // The steps show again what was typed, in their text and fields only: never in an address.
                preg_match_all('#\b(?:href|action)="([^"]*)"#', $body, $addresses);
                $shown = implode(' ', $addresses[1]);
                foreach (['Segretissimo', 'mario', '3331234567', 'nota'] as $value) {
                    self::assertStringNotContainsString($value, $shown, "$from POST $key");
                }
            }
            // A step refused for its method, and a step without a search.
            $refused = $this->client()->get(self::path('request.summary', $from) . '?' . http_build_query($search))->body;
            self::assertStringContainsString($expected, $refused, "$from 405");
            self::assertStringContainsString('<a href="' . self::path('request', $to) . '" lang="' . $to . '"', $this->body(self::path('request.received', $from)));
        }
    }

    public function testOnlyDatesAndSmallNumbersReachTheAddressOfTheLanguageSwitch(): void
    {
        $body = $this->client()->post(self::path('request.summary'), [
            'check_in' => "\u{200B} 2027-06-10 \u{202E}", 'check_out' => 'mario@example.com', 'adults' => ['2'], 'children' => '<b>', 'pets' => '1',
        ])->body;

        self::assertStringContainsString('<a href="/en/request-availability?check_in=2027-06-10&amp;pets=1" lang="en"', $body);
    }

    /** The helpers and constants the tests of the next steps rely on. */
    public function testTheTestSiteAcceptsForgedTokensAndKeepsTheRealMinimumFillingTime(): void
    {
        $tokens = [self::formToken(), self::formToken(0), self::formToken(7300), self::formToken(100, 'another secret')];
        $code = '$out = [];
            foreach (' . var_export($tokens, true) . ' as $token) { $out[] = LaVolta\Site\FormToken::check($token, "public-request", 3); }
            $out[] = LaVolta\Wp\Plugin::app()->config->int("PUBLIC_FORM_MIN_SECONDS", 0);
            echo wp_json_encode($out);';

        self::assertSame(['ok', 'too_fast', 'expired', 'invalid', 3], json_decode($this->wp('eval', $code), true));
    }
}
