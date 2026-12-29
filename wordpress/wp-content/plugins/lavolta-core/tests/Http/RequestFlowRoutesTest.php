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
        'request.apartments' => [['GET', 'HEAD'], 'request.title'],
        'request.details' => [['GET', 'HEAD', 'POST'], 'request.title'],
        'request.summary' => [['GET', 'HEAD', 'POST'], 'request.title'],
        'request.submit' => [['POST'], 'request.title'],
        'request.received' => [['GET', 'HEAD'], 'flow.received.title'],
        'contact.submit' => [['POST'], 'contact.write'],
        'contact.received' => [['GET', 'HEAD'], 'enquiry.sent.title'],
    ];

    /** The addresses of the old steps: they lead to the one page. */
    private const OLD = ['request.apartments', 'request.details', 'request.summary'];
    private const SENDINGS = ['request.submit', 'contact.submit'];

    public function testEveryAddressTakesItsMethodsAndRefusesTheOthersNamingWhatItAllows(): void
    {
        $before = $this->snapshot();

        foreach (self::STEPS as $key => [$allowed, $heading]) {
            foreach (Locale::SUPPORTED as $locale) {
                $path = self::path($key, $locale);
                foreach (['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
                    $response = $this->client()->send($method, $path, $method === 'POST' ? 'x=y' : null);
                    $label = "$method $path";

                    $allows = in_array($method, $allowed, true);
                    if ($allows && in_array($key, self::OLD, true)) {
                        self::assertSame(303, $response->status, $label);
                        self::assertSame(self::path('request', $locale), $response->location(), $label);
                        continue;
                    }
                    self::assertNull($response->location(), $label);
                    if ($allows && in_array($key, self::SENDINGS, true)) {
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
        $this->assertDatabaseUnchanged($before, 'nothing is written');
    }

    public function testTheOldStepsCarryTheSearchAndTheApartmentButNothingPersonal(): void
    {
        $search = ['check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '2'];
        $personal = ['first_name' => 'Mario', 'email' => 'mario@example.com', 'notes' => 'nota'];

        foreach (self::OLD as $key) {
            $expected = self::path('request') . '?' . http_build_query($search + ['apartment' => 'margherita']);
            $read = $this->client()->get(self::path($key) . '?' . http_build_query($search + $personal + ['apartment' => 'margherita']));
            self::assertSame(303, $read->status, $key);
            self::assertSame($expected, $read->location(), $key);
        }
        $posted = $this->client()->post(self::path('request.summary'), $search + $personal + ['apartment' => '../x']);
        self::assertSame(303, $posted->status);
        self::assertSame(self::path('request') . '?' . http_build_query($search), $posted->location());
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

    public function testTheLanguageSwitchOfAStepCarriesTheSearchOnly(): void
    {
        $search = ['check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '2', 'children' => '1', 'pets' => '0'];
        $personal = ['apartment' => 'margherita', 'first_name' => 'Mario', 'last_name' => 'Segretissimo', 'email' => 'mario@example.com',
            'phone' => '3331234567', 'message' => 'nota privata', '_form' => self::formToken()];
        $query = htmlspecialchars(http_build_query($search), ENT_QUOTES);

        foreach (['it' => 'en', 'en' => 'it'] as $from => $to) {
            $expected = '<a href="' . self::path('request', $to) . '?' . $query . '" lang="' . $to . '" hreflang="' . $to . '">';

            foreach (['request', 'request.received'] as $key) {
                $body = $this->body(self::path($key, $from) . '?' . http_build_query($search + $personal));
                self::assertStringContainsString($expected, $body, "$from $key");
            }
            // A sending shows again what was typed, in its text and fields only: never in an address.
            $body = $this->client()->post(self::path('request.submit', $from), $search + $personal)->body;
            self::assertStringContainsString($expected, $body, "$from POST request.submit");
            preg_match_all('#\b(?:href|action)="([^"]*)"#', $body, $addresses);
            $shown = implode(' ', $addresses[1]);
            foreach (['Segretissimo', 'mario', '3331234567', 'nota'] as $value) {
                self::assertStringNotContainsString($value, $shown, "$from POST request.submit");
            }
            // The message without dates leads to the contact page of the other language.
            $alone = $this->client()->post(self::path('contact.submit', $from), ['check_in' => '', 'check_out' => ''] + $personal)->body;
            self::assertStringContainsString('<a href="' . self::path('contact', $to) . '" lang="' . $to . '"', $alone);
            self::assertStringContainsString('<a href="' . self::path('request', $to) . '" lang="' . $to . '"', $this->body(self::path('request.received', $from)));
        }
    }

    public function testOnlyDatesAndSmallNumbersReachTheAddressOfTheLanguageSwitch(): void
    {
        $body = $this->client()->post(self::path('request.submit'), [
            'check_in' => "\u{200B} 2027-06-10 \u{202E}", 'check_out' => 'mario@example.com', 'adults' => ['2'], 'children' => '<b>', 'pets' => '1',
            '_form' => self::formToken(),
        ])->body;

        self::assertStringContainsString('<a href="/en/request-availability?check_in=2027-06-10&amp;pets=1" lang="en"', $body);
    }

    /** The helpers and constants the tests of the next steps rely on. */
    public function testTheTestSiteAcceptsForgedTokensAndKeepsTheRealMinimumFillingTime(): void
    {
        $tokens = [self::formToken(), self::formToken(0), self::formToken(7300), self::formToken(100, 'another secret')];
        $code = '$out = [];
            foreach (' . var_export($tokens, true) . ' as $token) { $out[] = LaVolta\Site\FormToken::check($token, "public-enquiry", 3); }
            $out[] = LaVolta\Wp\Plugin::app()->config->int("PUBLIC_FORM_MIN_SECONDS", 0);
            echo wp_json_encode($out);';

        self::assertSame(['ok', 'too_fast', 'expired', 'invalid', 3], json_decode($this->wp('eval', $code), true));
    }
}
