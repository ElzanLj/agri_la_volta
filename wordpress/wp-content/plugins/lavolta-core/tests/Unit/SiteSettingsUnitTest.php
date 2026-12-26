<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Config;
use LaVolta\Database\Connection;
use LaVolta\Site\Contacts;
use LaVolta\Site\SettingsCache;
use LaVolta\Site\SiteSettings;
use LaVolta\Support\SafeUrl;
use LaVolta\Support\VatNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Prompt 18: the pure parts of the site settings (no database). */
final class SiteSettingsUnitTest extends TestCase
{
    protected function setUp(): void
    {
        SettingsCache::delete();
        SiteSettings::forget();
    }

    protected function tearDown(): void
    {
        SettingsCache::delete();
        SiteSettings::forget();
    }

    // === Partita IVA ============================================================

    public function testAValidVatNumberIsAccepted(): void
    {
        self::assertTrue(VatNumber::hasValidLength('12345678903'));
        self::assertTrue(VatNumber::hasValidCheckDigit('12345678903'));
    }

    #[DataProvider('badVatNumbers')]
    public function testAVatNumberWithAWrongCheckDigitOrLengthIsRefused(string $value, bool $lengthOk): void
    {
        self::assertSame($lengthOk, VatNumber::hasValidLength($value));
        self::assertFalse(VatNumber::hasValidCheckDigit($value));
    }

    /** @return array<string, array{string, bool}> */
    public static function badVatNumbers(): array
    {
        return [
            'wrong check digit' => ['12345678904', true],
            'too short' => ['1234567890', false],
            'too long' => ['123456789012', false],
            'letters' => ['1234567890A', false],
            'empty' => ['', false],
        ];
    }

    // === Links ==================================================================

    #[DataProvider('links')]
    public function testOnlyPlainHttpsLinksAreAccepted(string $url, bool $valid): void
    {
        self::assertSame($valid, SafeUrl::isValidHttps($url), $url);
    }

    /** @return array<string, array{string, bool}> */
    public static function links(): array
    {
        return [
            'https' => ['https://maps.app.goo.gl/abc123', true],
            'https with path and query' => ['https://www.tripadvisor.it/Hotel_Review-g1-d2-Reviews.html?x=1', true],
            'uppercase scheme' => ['HTTPS://www.instagram.com/lavolta', true],
            'javascript' => ['javascript:alert(1)', false],
            'data' => ['data:text/html;base64,PHNjcmlwdD4=', false],
            'http' => ['http://www.example.com/', false],
            'protocol relative' => ['//www.example.com/', false],
            'mailto' => ['mailto:info@example.com', false],
            'credentials' => ['https://user:pass@www.example.com/', false],
            'user only' => ['https://user@www.example.com/', false],
            'space' => ['https://www.example.com/a b', false],
            'tab' => ["https://www.example.com/\t", false],
            'quote' => ['https://www.example.com/"onmouseover="x', false],
            'angle bracket' => ['https://www.example.com/<script>', false],
            'no dot in host' => ['https://localhost/', false],
            'no host' => ['https:///path', false],
            'empty' => ['', false],
            'too long' => ['https://www.example.com/' . str_repeat('a', 500), false],
        ];
    }

    // === Normalisation ==========================================================

    public function testAFreshInstallationHasEveryFieldEmpty(): void
    {
        $settings = SiteSettings::empty();
        foreach (SiteSettings::FIELDS as $field) {
            self::assertSame($field === 'notice_active' ? '0' : '', $settings->get($field), $field);
        }
        self::assertNull($settings->notice('it'));
        self::assertFalse($settings->hasCompanyDetails());
        self::assertSame([], $settings->externalLinks());
    }

    public function testRowsFromTheDatabaseAreNormalised(): void
    {
        $settings = SiteSettings::fromArray([
            'phone_landline' => '  +39 0521 123456 ',
            'default_check_in_from' => '15:00:00',
            'notice_until' => '2027-02-15',
            'notice_active' => 1,
            'unknown_column' => 'ignored',
            'email' => null,
        ]);
        self::assertSame('+39 0521 123456', $settings->get('phone_landline'));
        self::assertSame('15:00', $settings->get('default_check_in_from'));
        self::assertSame('15:00', $settings->time('default_check_in_from'));
        self::assertNull($settings->time('default_check_out_until'));
        self::assertSame('1', $settings->get('notice_active'));
        self::assertSame('', $settings->get('email'));
        self::assertArrayNotHasKey('unknown_column', $settings->toArray());
    }

    // === The site-wide notice ===================================================

    public function testTheNoticeFollowsItsSwitchLanguageAndLastDay(): void
    {
        $on = SiteSettings::fromArray(['notice_active' => 1, 'notice_text_it' => 'Chiusi fino a febbraio', 'notice_text_en' => 'Closed until February', 'notice_until' => '2027-02-15']);

        self::assertSame('Chiusi fino a febbraio', $on->notice('it', '2027-01-10'));
        self::assertSame('Closed until February', $on->notice('en', '2027-01-10'));
        self::assertSame('Chiusi fino a febbraio', $on->notice('it', '2027-02-15'), 'the last day is still included');
        self::assertNull($on->notice('it', '2027-02-16'), 'after the last day it disappears by itself');
        self::assertNull($on->notice('en', '2027-02-16'));

        $off = SiteSettings::fromArray(['notice_active' => 0, 'notice_text_it' => 'Testo', 'notice_text_en' => 'Text']);
        self::assertNull($off->notice('it'));
        self::assertNull($off->notice('en'));

        $onlyItalian = SiteSettings::fromArray(['notice_active' => 1, 'notice_text_it' => 'Solo italiano']);
        self::assertSame('Solo italiano', $onlyItalian->notice('it'));
        self::assertNull($onlyItalian->notice('en'), 'an English page never shows the Italian text');

        $noEnd = SiteSettings::fromArray(['notice_active' => 1, 'notice_text_it' => 'Senza fine']);
        self::assertSame('Senza fine', $noEnd->notice('it', '2099-01-01'));
    }

    public function testSharedHoursAndRulesAreNeverShownInTheWrongLanguage(): void
    {
        $settings = SiteSettings::fromArray(['phone_hours_it' => 'tutti i giorni 9–20', 'house_rules_it' => 'Silenzio dopo le 23']);
        self::assertSame('tutti i giorni 9–20', $settings->phoneHours('it'));
        self::assertSame('', $settings->phoneHours('en'));
        self::assertSame('Silenzio dopo le 23', $settings->houseRules('it'));
        self::assertSame('', $settings->houseRules('en'));
    }

    public function testOnlyFilledInLinksAreListed(): void
    {
        $settings = SiteSettings::fromArray(['tripadvisor_url' => 'https://www.tripadvisor.it/x', 'facebook_url' => 'https://www.facebook.com/x']);
        self::assertSame(['tripadvisor' => 'https://www.tripadvisor.it/x', 'facebook' => 'https://www.facebook.com/x'], $settings->externalLinks());
    }

    // === The cache file =========================================================

    public function testTheCacheIsWrittenAtomicallyAndReadBack(): void
    {
        self::assertNull(SettingsCache::read(), 'no file yet');

        $settings = SiteSettings::fromArray(['phone_mobile' => '+39 333 1234567', 'address' => "Via Esempio 1\n43000 Parma"]);
        self::assertTrue(SettingsCache::write($settings->toArray()));

        self::assertSame($settings->toArray(), SiteSettings::fromArray(SettingsCache::read() ?? [])->toArray());
        self::assertSame([], glob(dirname(SettingsCache::path()) . '/.settings-*.tmp'), 'no temporary file is left behind');

        // Rewriting replaces the whole file.
        self::assertTrue(SettingsCache::write(SiteSettings::fromArray(['phone_mobile' => '+39 333 7654321'])->toArray()));
        self::assertSame('+39 333 7654321', SiteSettings::fromArray(SettingsCache::read() ?? [])->get('phone_mobile'));
        self::assertSame('', SiteSettings::fromArray(SettingsCache::read() ?? [])->get('address'));
    }

    public function testTheCacheHoldsOnlyPublicSettingsAndNoSecrets(): void
    {
        $settings = SiteSettings::fromArray(['email' => 'info@example.test', 'DB_PASSWORD' => 'secret', 'SMTP_PASSWORD' => 'secret', 'password_hash' => 'x']);
        SettingsCache::write($settings->toArray());

        $stored = SettingsCache::read() ?? [];
        self::assertSame(SiteSettings::FIELDS, array_keys($stored));
        $file = (string) file_get_contents(SettingsCache::path());
        self::assertStringNotContainsStringIgnoringCase('password', $file);
        self::assertStringNotContainsString('secret', $file);
    }

    public function testADamagedOrForeignCacheFileIsIgnored(): void
    {
        $path = SettingsCache::path();
        @mkdir(dirname($path), 0775, true);

        file_put_contents($path, "<?php exit; ?>\n{ this is not valid json");
        self::assertNull(SettingsCache::read());

        file_put_contents($path, "<?php exit; ?>\n" . '{"version":999,"settings":{"email":"x@example.test"}}');
        self::assertNull(SettingsCache::read(), 'another format version is not trusted');

        file_put_contents($path, "<?php exit; ?>\n" . '"just a string"');
        self::assertNull(SettingsCache::read());

        file_put_contents($path, '{"version":1,"settings":{"email":"x@example.test"}}');
        self::assertNull(SettingsCache::read(), 'a file without the first line is not ours');

        file_put_contents($path, '');
        self::assertNull(SettingsCache::read());
    }

    public function testTheCacheFileIsDataAndCannotRunCode(): void
    {
        SettingsCache::write(SiteSettings::fromArray(['company_name' => '<?php echo "pwned"; ?>'])->toArray());
        $contents = (string) file_get_contents(SettingsCache::path());
        self::assertStringStartsWith("<?php exit; ?>\n", $contents);
        self::assertSame(1, substr_count($contents, '<?'), 'no PHP opening tag after the first line');
        self::assertSame('<?php echo "pwned"; ?>', SiteSettings::fromArray(SettingsCache::read() ?? [])->get('company_name'), 'the value itself is intact');

        // Even if somebody ran the file as PHP (in its own process: it ends with exit), it prints nothing.
        self::assertSame('', (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(SettingsCache::path()) . ' 2>&1'));
    }

    public function testValuesWithQuotesAndPhpCodeStayData(): void
    {
        $text = "O'Brien \" \\ <?php echo 'x'; ?> \$var {\$x}";
        SettingsCache::write(SiteSettings::fromArray(['company_name' => $text])->toArray());
        self::assertSame($text, SiteSettings::fromArray(SettingsCache::read() ?? [])->get('company_name'));
    }

    // === "The database is down" is not "a query is wrong" =======================

    public function testOnlyConnectionFailuresAreTreatedAsTheDatabaseBeingDown(): void
    {
        foreach ([2002, 2003, 2006, 2013, 1040, 1129] as $code) {
            self::assertTrue(Connection::isUnavailable(new \PDOException('SQLSTATE[HY000] [' . $code . '] x', $code)), (string) $code);
        }
        // A wrong configuration is not an outage: it stays a 500 in the log, so the owner notices it.
        foreach ([1044, 1045, 1049, 1130] as $code) {
            self::assertFalse(Connection::isUnavailable(new \PDOException('SQLSTATE[HY000] [' . $code . '] x', $code)), (string) $code);
        }

        $queryError = new \PDOException('SQLSTATE[42S02]: Base table or view not found', 0);
        $queryError->errorInfo = ['42S02', 1146, 'Table doesn\'t exist'];
        self::assertFalse(Connection::isUnavailable($queryError), 'a wrong query is a bug (500), not an outage');

        $deadlock = new \PDOException('Deadlock', 0);
        $deadlock->errorInfo = ['40001', 1213, 'Deadlock'];
        self::assertFalse(Connection::isUnavailable($deadlock));

        self::assertFalse(Connection::isUnavailable(new \RuntimeException('boom')));
        self::assertTrue(Connection::isUnavailable(new \RuntimeException('wrapped', 0, new \PDOException('gone', 2006))), 'a wrapped connection error counts');
    }

    // === Contacts: settings first, environment as a fallback ====================

    public function testContactsComeFromTheSettingsAndFallBackToTheEnvironment(): void
    {
        $config = new Config(['PUBLIC_PHONE' => '+39 0521 000000', 'PUBLIC_EMAIL' => 'env@example.test', 'PUBLIC_ADDRESS' => 'Indirizzo da .env', 'WHATSAPP_NUMBER' => '+39 333 0000000']);

        $empty = Contacts::fromSettings(SiteSettings::empty(), $config, 'it');
        self::assertSame('+39 0521 000000', $empty->phone);
        self::assertSame('env@example.test', $empty->email);
        self::assertSame('Indirizzo da .env', $empty->address);
        self::assertSame('393330000000', $empty->whatsappDigits);

        $filled = Contacts::fromSettings(SiteSettings::fromArray([
            'phone_landline' => '+39 0524 111111', 'phone_mobile' => '+39 333 1234567', 'email' => 'db@example.test',
            'whatsapp' => '333 7654321', 'phone_hours_it' => 'tutti i giorni 9–20', 'phone_hours_en' => 'every day 9–20',
        ]), $config, 'en');
        self::assertSame('+39 0524 111111', $filled->phone);
        self::assertSame('+39 333 1234567', $filled->mobile);
        self::assertSame('db@example.test', $filled->email);
        self::assertSame('Indirizzo da .env', $filled->address, 'an empty setting does not erase the environment value');
        self::assertSame('393337654321', $filled->whatsappDigits);
        self::assertSame('every day 9–20', $filled->phoneHours);
        self::assertSame('tel:+390524111111', $filled->phoneHref());
        self::assertSame('tel:+393331234567', $filled->mobileHref());
        self::assertSame('+39 0524 111111', $filled->primaryPhone());
    }

    public function testTheEnvironmentPhoneIsNotUsedWhenAPhoneIsSetInTheSettings(): void
    {
        $config = new Config(['PUBLIC_PHONE' => '+39 0521 000000']);
        $contacts = Contacts::fromSettings(SiteSettings::fromArray(['phone_mobile' => '+39 333 1234567']), $config, 'it');
        self::assertSame('', $contacts->phone, 'the environment number is only a fallback when no phone is filled in');
        self::assertSame('+39 333 1234567', $contacts->primaryPhone());
    }

    public function testTheMapsLinkOfTheSettingsWinsOverTheOneBuiltFromTheAddress(): void
    {
        $config = new Config([]);
        $withLink = Contacts::fromSettings(SiteSettings::fromArray(['address' => 'Via Esempio 1', 'maps_url' => 'https://maps.app.goo.gl/abc']), $config, 'it');
        self::assertSame('https://maps.app.goo.gl/abc', $withLink->mapsLink());

        $fromAddress = Contacts::fromSettings(SiteSettings::fromArray(['address' => 'Via Esempio 1']), $config, 'it');
        self::assertStringStartsWith('https://www.google.com/maps/search/', (string) $fromAddress->mapsLink());

        self::assertNull(Contacts::fromSettings(SiteSettings::empty(), $config, 'it')->mapsLink());
    }

    public function testTheSignatureHasOnlyWhatIsFilledIn(): void
    {
        $config = new Config([]);
        self::assertSame("Agriturismo La Volta\n", Contacts::fromSettings(SiteSettings::empty(), $config, 'it')->signature('Agriturismo La Volta'));

        $signature = Contacts::fromSettings(SiteSettings::fromArray(['phone_landline' => '+39 0524 111111', 'email' => 'info@example.test']), $config, 'it')->signature('Agriturismo La Volta');
        self::assertSame("Agriturismo La Volta\n+39 0524 111111\ninfo@example.test\n", $signature);
    }
}
