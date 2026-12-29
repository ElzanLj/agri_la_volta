<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Database\PrefixedPdo;
use PHPUnit\Framework\TestCase;

/**
 * Scope guarantees of SPEC §3 and §41 on the plugin: no payment system, no card data, no guest accounts, a
 * request starts as pending. (Who may decide about requests is checked with the admin pages, phase 2.)
 */
final class ScopeTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> */
    private function siteFiles(): array
    {
        $files = [self::root() . '/bootstrap.php', self::root() . '/lavolta-core.php', self::root() . '/uninstall.php'];
        foreach (['bin', 'src', 'content', 'dropins', 'migrations', 'templates', 'assets'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (preg_match('/\.(php|sql|css|js|svg|txt|json)$/', $file->getFilename()) === 1) {
                    $files[] = $file->getPathname();
                }
            }
        }
        return $files;
    }

    public function testNoPaymentProviderAndNoCardOrBankFieldExistsAnywhere(): void
    {
        $pattern = '/\b(stripe|paypal|braintree|adyen|nexi|satispay|klarna|mollie|payplug|worldpay|checkout\.session|payment[_-]?intent|card[_-]?number|numero[_ ]carta|cvv|cvc|iban|bic|swift|carta di credito|credit card|debit card|cc-number|cc-exp|cc-csc|expiry[_-]?date|pagamento online)\b/i';
        $files = $this->siteFiles();
        self::assertGreaterThan(90, count($files));
        $hits = [];
        foreach ($files as $file) {
            // The one approved sentence that names payments, to say there are none (home page).
            $source = str_replace('Nessun pagamento online', '', (string) file_get_contents($file));
            if (preg_match_all($pattern, $source, $m) > 0) {
                $hits[] = basename($file) . ': ' . implode(', ', array_unique($m[0]));
            }
        }

        self::assertSame([], $hits, "possible payment code or card data:\n" . implode("\n", $hits));
    }

    /** SPEC §35 and §39: the plugin is copied as it is on the hosting, no package is installed for it. */
    public function testThePluginHasNoDependenciesOfItsOwn(): void
    {
        foreach (['composer.json', 'composer.lock', 'vendor', 'package.json', 'node_modules'] as $name) {
            self::assertFileDoesNotExist(self::root() . '/' . $name, $name);
        }
        foreach ($this->siteFiles() as $file) {
            self::assertStringNotContainsString('vendor/autoload', (string) file_get_contents($file), basename($file));
        }
    }

    public function testNoGuestAccountsExistInTheDatabaseSchema(): void
    {
        $sql = '';
        foreach (glob(self::root() . '/migrations/*.sql') ?: [] as $file) {
            $sql .= (string) file_get_contents($file);
        }
        preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`\{\{([a-z_]+)\}\}`/', $sql, $m);
        $tables = $m[1];
        $known = PrefixedPdo::TABLES;
        sort($tables);
        sort($known);

        // Exactly these tables: a customer/user/account table must be a deliberate, reviewed change. "admin" is gone (WordPress user).
        self::assertSame([
            'amenities', 'apartment_amenities', 'apartment_photos', 'apartment_translations', 'apartments', 'audit_log',
            'availability_blocks', 'booking_requests', 'bookings', 'contact_messages', 'email_outbox', 'media', 'page_section_translations',
            'page_sections', 'page_translations', 'pages', 'pricing_rules', 'rate_limit_hits', 'schema_migrations',
            'seasonal_rates', 'site_settings', 'videos',
        ], $tables);
        self::assertSame($tables, $known, 'the list of the prefixed connection and the schema must match');
    }

    public function testANewRequestIsPendingByDefaultInTheSchema(): void
    {
        $schema = (string) file_get_contents(self::root() . '/migrations/0001_schema.sql');

        self::assertMatchesRegularExpression("/CREATE TABLE `\{\{booking_requests\}\}`[^;]*`status` varchar\(20\) NOT NULL DEFAULT 'pending'/", $schema);
    }

    public function testThePublicSiteAsksOnlyForTheDataOfTheRequestFormAndNoPassword(): void
    {
        $allowed = ['_form', 'check_in', 'check_out', 'adults', 'children', 'pets', 'privacy_accepted', 'first_name', 'last_name', 'email', 'phone', 'city', 'country', 'children_ages', 'apartment', 'message'];
        $names = [];
        $theme = self::root() . '/../../themes/lavolta';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($theme, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = (string) file_get_contents($file->getPathname());
            self::assertStringNotContainsString('type="password"', $source, $file->getFilename());
            preg_match_all('#<(?:input|select|textarea)\b[^\n]*?\bname="([^"<]+)"#', $source, $m);
            foreach ($m[1] as $name) {
                $names[$name] = $file->getFilename();
            }
        }
        // The other fields (the chosen apartment, the trap field) are printed from the lists of the plugin.
        self::assertSame([], array_diff_key($names, array_flip($allowed)), 'unexpected public form field');
        self::assertArrayHasKey('privacy_accepted', $names);
    }

    public function testThePublicFlowOnlyEverCreatesPendingRequests(): void
    {
        $front = '';
        foreach (glob(self::root() . '/src/Wp/Front/*.php') ?: [] as $file) {
            $front .= (string) file_get_contents($file);
        }

        self::assertStringContainsString('->createRequest(', $front);
        // The price shown before sending is computed by the server (the one stored is computed again under lock).
        self::assertStringContainsString('priceQuoter()->quote(', $front);
        // Deciding about requests and stays belongs to the admin.
        self::assertDoesNotMatchRegularExpression('/\b(confirmRequest|rejectRequest|cancelBooking|createManualBooking|createBlock|removeBlock)\s*\(/', $front);
        self::assertDoesNotMatchRegularExpression('/status.{0,20}confirmed/i', $front);
    }

    public function testNoPublicTextCallsARequestAConfirmedBooking(): void
    {
        foreach (['it', 'en'] as $locale) {
            foreach (require self::root() . '/content/' . $locale . '.php' as $key => $text) {
                if (!str_starts_with($key, 'flow.') && !str_starts_with($key, 'request.') && !str_starts_with($key, 'form.')) {
                    continue;
                }
                self::assertDoesNotMatchRegularExpression('/prenotazione confermata|booking confirmed|reservation confirmed|prenotazione effettuata|booked successfully/i', $text, "$locale:$key");
            }
        }
    }
}
