<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Database\RowVersion;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\ValidationException;
use LaVolta\Service\SiteSettingsService;
use LaVolta\Site\SettingsCache;
use LaVolta\Site\SiteSettings;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use LaVolta\Tests\Support\DatabaseTestCase;

/** Prompt 18: validation, history, optimistic lock and cache of the site settings, against the test database. */
final class SiteSettingsServiceTest extends DatabaseTestCase
{
    private SiteSettingsService $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = new SiteSettingsService($this->db, '39', static fn (): string => '2027-01-10');
    }

    protected function tearDown(): void
    {
        SettingsCache::delete();
        SiteSettings::forget();
    }

    private function countRows(string $table, string $where = '1=1'): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM {{{$table}}} WHERE {$where}");
    }

    /** All fields as a browser would send them. @param array<string, string> $over @return array<string, string> */
    private function form(array $over = []): array
    {
        return $over + array_fill_keys(SiteSettings::FIELDS, '') + ['notice_active' => '0'];
    }

    private function save(array $over = [], ?int $version = null): array
    {
        return $this->settings->save($this->form($over), $version ?? $this->settings->load()['version']);
    }

    /** @return array<string, string> the errors by field */
    private function errorsOf(array $over): array
    {
        try {
            $this->save($over);
        } catch (ValidationException $e) {
            return $e->errors();
        }
        self::fail('the settings should have been refused');
    }

    // === Starting point =========================================================

    public function testTheMigrationCreatesOneEmptyRowWithoutAnyInventedValue(): void
    {
        self::assertSame(1, $this->countRows('site_settings'));
        $loaded = $this->settings->load();
        self::assertSame(1, $loaded['version']);
        foreach ($loaded['values'] as $field => $value) {
            self::assertSame($field === 'notice_active' ? '0' : '', $value, $field);
        }
    }

    public function testTheTableCannotHoldASecondRow(): void
    {
        $this->expectException(PDOException::class);
        $this->db->exec('INSERT INTO {{site_settings}} (id) VALUES (2)');
    }

    // === Saving ================================================================

    public function testSavingStoresTheValuesRaisesTheVersionAndWritesTheHistory(): void
    {
        $result = $this->save([
            'phone_landline' => '  +39 0524 111111 ', 'phone_mobile' => '333 1234567', 'email' => 'info@example.test',
            'address' => "Via Esempio 1 \r\n 43000 Parma", 'whatsapp' => '333 1234567',
            'phone_hours_it' => 'tutti i giorni 9–20', 'company_name' => 'Società Agricola di Prova',
            'vat_number' => '12345678903', 'rea_number' => 'PR-123456',
            'maps_url' => 'https://maps.app.goo.gl/abc', 'tripadvisor_url' => 'https://www.tripadvisor.it/x',
            'default_check_in_from' => '15:00', 'default_check_in_until' => '19:00', 'default_check_out_until' => '10:00',
            'house_rules_it' => "Silenzio dalle 23\nNiente fuochi",
        ]);
        self::assertTrue($result['changed']);
        self::assertTrue($result['cacheWritten']);

        $loaded = $this->settings->load();
        self::assertSame(2, $loaded['version']);
        self::assertSame('+39 0524 111111', $loaded['values']['phone_landline']);
        self::assertSame("Via Esempio 1\n43000 Parma", $loaded['values']['address'], 'line breaks are normalised');
        self::assertSame('12345678903', $loaded['values']['vat_number']);
        self::assertSame('15:00', $loaded['values']['default_check_in_from']);
        self::assertSame('', $loaded['values']['phone_hours_en'], 'what was left empty stays empty');

        $row = $this->row("SELECT phone_hours_en, default_check_in_from FROM {{site_settings}} WHERE id = 1");
        self::assertNull($row['phone_hours_en'], 'empty values are NULL in the database');
        self::assertSame('15:00:00', $row['default_check_in_from']);

        $audit = $this->row("SELECT * FROM {{audit_log}} WHERE entity_type = 'site_settings'");
        self::assertNotFalse($audit);
        $new = json_decode((string) $audit['new_values'], true);
        $old = json_decode((string) $audit['old_values'], true);
        self::assertSame('info@example.test', $new['email']);
        self::assertSame('', $old['email'], 'old and new values are both recorded');
        self::assertArrayNotHasKey('phone_hours_en', $new, 'only the fields that changed');
    }

    public function testSavingEmptyValuesBackEmptiesTheFields(): void
    {
        $this->save(['email' => 'info@example.test', 'company_name' => 'Prova']);
        $this->save(['email' => '   ', 'company_name' => '']);
        $values = $this->settings->load()['values'];
        self::assertSame('', $values['email'], 'only spaces counts as empty');
        self::assertSame('', $values['company_name']);
    }

    public function testSavingTheSameValuesChangesNothing(): void
    {
        $this->save(['email' => 'info@example.test']);
        $versionBefore = $this->settings->load()['version'];
        $auditBefore = $this->countRows('audit_log');

        $result = $this->save(['email' => 'info@example.test']);
        self::assertFalse($result['changed']);
        self::assertSame($versionBefore, $this->settings->load()['version']);
        self::assertSame($auditBefore, $this->countRows('audit_log'));
    }

    public function testHtmlIsStoredAsTextAndNeverInterpreted(): void
    {
        $this->save(['company_name' => '<b>Prova</b> <script>alert(1)</script>', 'house_rules_it' => '<img src=x onerror=alert(1)>']);
        $values = $this->settings->load()['values'];
        self::assertSame('<b>Prova</b> <script>alert(1)</script>', $values['company_name']);
        self::assertSame('<img src=x onerror=alert(1)>', $values['house_rules_it']);
    }

    // === Validation =============================================================

    /** @param array<string, string> $over */
    #[DataProvider('invalidValues')]
    public function testInvalidValuesAreRefusedAndNothingIsSaved(array $over, string $field, string $code): void
    {
        $before = $this->settings->load();
        self::assertSame($code, $this->errorsOf($over)[$field] ?? null);
        self::assertSame($before, $this->settings->load(), 'nothing is saved when one field is wrong');
        self::assertSame(0, $this->countRows('audit_log'));
    }

    /** @return array<string, array{array<string, string>, string, string}> */
    public static function invalidValues(): array
    {
        $long = static fn (int $n): string => str_repeat('a', $n);
        return [
            'phone with letters' => [['phone_landline' => '0524 abc'], 'phone_landline', 'invalid_phone_number'],
            'phone too short' => [['phone_mobile' => '12345'], 'phone_mobile', 'invalid_phone_number'],
            'phone too long' => [['phone_mobile' => '+' . str_repeat('1', 21)], 'phone_mobile', 'invalid_phone_number'],
            'phone with script' => [['phone_landline' => '<script>'], 'phone_landline', 'invalid_phone_number'],
            'email without at' => [['email' => 'info.example.test'], 'email', 'invalid_email'],
            'email with space' => [['email' => 'info @example.test'], 'email', 'invalid_email'],
            'email too long' => [['email' => $long(250) . '@x.it'], 'email', 'invalid_email'],
            'whatsapp with letters' => [['whatsapp' => 'chiamami'], 'whatsapp', 'invalid_whatsapp'],
            'address too long' => [['address' => $long(301)], 'address', 'text_too_long'],
            'hours too long' => [['phone_hours_it' => $long(101)], 'phone_hours_it', 'text_too_long'],
            'company too long' => [['company_name' => $long(201)], 'company_name', 'text_too_long'],
            'rea too long' => [['rea_number' => $long(31)], 'rea_number', 'text_too_long'],
            'rules too long' => [['house_rules_en' => $long(2001)], 'house_rules_en', 'text_too_long'],
            'vat too short' => [['vat_number' => '1234567890'], 'vat_number', 'invalid_vat_length'],
            'vat with letters' => [['vat_number' => '1234567890A'], 'vat_number', 'invalid_vat_length'],
            'vat wrong check digit' => [['vat_number' => '12345678904'], 'vat_number', 'invalid_vat_checksum'],
            'javascript link' => [['instagram_url' => 'javascript:alert(1)'], 'instagram_url', 'invalid_url'],
            'http link' => [['maps_url' => 'http://maps.example.com/x'], 'maps_url', 'invalid_url'],
            'data link' => [['facebook_url' => 'data:text/html,x'], 'facebook_url', 'invalid_url'],
            'link with credentials' => [['tripadvisor_url' => 'https://u:p@www.tripadvisor.it/x'], 'tripadvisor_url', 'invalid_url'],
            'link with space' => [['google_reviews_url' => 'https://www.google.com/a b'], 'google_reviews_url', 'invalid_url'],
            'link too long' => [['maps_url' => 'https://www.example.com/' . $long(500)], 'maps_url', 'invalid_url'],
            'photo space too small' => [['media_quota_mb' => '199'], 'media_quota_mb', 'invalid_media_quota'],
            'photo space too big' => [['media_quota_mb' => '20001'], 'media_quota_mb', 'invalid_media_quota'],
            'photo space with letters' => [['media_quota_mb' => 'abc'], 'media_quota_mb', 'invalid_media_quota'],
            'photo space with decimals' => [['media_quota_mb' => '500.5'], 'media_quota_mb', 'invalid_media_quota'],
            'bad time' => [['default_check_in_from' => '25:00'], 'default_check_in_from', 'invalid_time'],
            'arrival window reversed' => [['default_check_in_from' => '19:00', 'default_check_in_until' => '15:00'], 'default_check_in_until', 'check_in_order'],
            'arrival window empty' => [['default_check_in_from' => '15:00', 'default_check_in_until' => '15:00'], 'default_check_in_until', 'check_in_order'],
            'notice on without text' => [['notice_active' => '1'], 'notice_text_it', 'notice_text_required'],
            'notice on with spaces only' => [['notice_active' => '1', 'notice_text_it' => '   '], 'notice_text_it', 'notice_text_required'],
            'notice text too long' => [['notice_text_it' => $long(201)], 'notice_text_it', 'text_too_long'],
            'notice end not a date' => [['notice_until' => '31/12/2027'], 'notice_until', 'invalid_date'],
            'notice end impossible date' => [['notice_until' => '2027-02-30'], 'notice_until', 'invalid_date'],
            'notice end in the past while on' => [['notice_active' => '1', 'notice_text_it' => 'Chiusi', 'notice_until' => '2027-01-09'], 'notice_until', 'notice_ended'],
        ];
    }

    public function testSeveralErrorsAreReportedTogether(): void
    {
        $errors = $this->errorsOf(['email' => 'no', 'vat_number' => '1', 'maps_url' => 'http://x.it']);
        self::assertSame(['email', 'vat_number', 'maps_url'], array_keys($errors));
    }

    public function testAnEndedNoticeDateIsAcceptedWhileTheNoticeIsOff(): void
    {
        $this->save(['notice_active' => '0', 'notice_text_it' => 'Vecchio avviso', 'notice_until' => '2027-01-09']);
        self::assertSame('2027-01-09', $this->settings->load()['values']['notice_until']);
    }

    public function testThePhotoSpaceAcceptsItsLimitsAndCanBeEmptied(): void
    {
        foreach (['200', '1500', '20000'] as $mb) {
            $this->save(['media_quota_mb' => $mb]);
            self::assertSame($mb, $this->settings->load()['values']['media_quota_mb']);
            self::assertSame($mb . '', (string) $this->scalar('SELECT media_quota_mb FROM {{site_settings}} WHERE id = 1'));
        }
        $this->save(['media_quota_mb' => '']);
        self::assertNull($this->scalar('SELECT media_quota_mb FROM {{site_settings}} WHERE id = 1'), 'empty means the default');
    }

    public function testBoundaryValuesAreAccepted(): void
    {
        $this->save([
            'phone_landline' => '+' . str_repeat('1', 20), 'phone_mobile' => '123456', 'email' => str_repeat('a', 64) . '@example.test',
            'address' => str_repeat('a', 300), 'company_name' => str_repeat('a', 200), 'house_rules_it' => str_repeat('a', 2000),
            'maps_url' => 'https://www.example.com/' . str_repeat('a', 476), 'notice_text_it' => str_repeat('a', 200),
            'notice_active' => '1', 'notice_until' => '2027-01-10',
        ]);
        self::assertSame(2, $this->settings->load()['version']);
    }

    // === The database refuses impossible states too =============================

    public function testTheDatabaseRefusesAnActiveNoticeWithoutText(): void
    {
        $this->expectException(PDOException::class);
        $this->db->exec('UPDATE {{site_settings}} SET notice_active = 1, notice_text_it = NULL WHERE id = 1');
    }

    public function testTheDatabaseRefusesAReversedArrivalWindowAndABadVatNumber(): void
    {
        try {
            $this->db->exec("UPDATE {{site_settings}} SET default_check_in_from = '19:00:00', default_check_in_until = '15:00:00' WHERE id = 1");
            self::fail('a reversed window should be refused by the database');
        } catch (PDOException) {
            // expected
        }
        $this->expectException(PDOException::class);
        $this->db->exec("UPDATE {{site_settings}} SET vat_number = 'ABCDEFGHIJK' WHERE id = 1");
    }

    // === Two people saving together =============================================

    public function testASecondSaveFromAnOldFormIsRefusedAndNothingIsOverwritten(): void
    {
        $opened = $this->settings->load()['version']; // both tabs open on the same version

        $this->settings->save($this->form(['email' => 'first@example.test']), $opened);

        try {
            $this->settings->save($this->form(['email' => 'second@example.test', 'company_name' => 'Altra']), $opened);
            self::fail('the stale save should be refused');
        } catch (StaleVersionException) {
            // expected
        }
        $values = $this->settings->load()['values'];
        self::assertSame('first@example.test', $values['email'], 'the first save is kept');
        self::assertSame('', $values['company_name'], 'nothing from the refused save is written');
        self::assertSame(1, $this->countRows('audit_log', "entity_type = 'site_settings'"));
    }

    public function testAFormWithoutAVersionIsRefused(): void
    {
        $this->expectException(StaleVersionException::class);
        $this->settings->save($this->form(['email' => 'a@example.test']), RowVersion::parse(''));
    }

    public function testTheVersionHelperAcceptsOnlyPositiveIntegers(): void
    {
        self::assertSame(7, RowVersion::parse('7'));
        foreach (['', '0', '-1', '1.5', 'abc', '07', '99999999999', ' 1'] as $bad) {
            self::assertSame(0, RowVersion::parse($bad), $bad);
        }
    }

    public function testTheVersionHelperRefusesStrangeTableNames(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RowVersion::update($this->db, 'site_settings; DROP TABLE admin', 'id', 1, ['email' => 'x'], 1);
    }

    // === The cache file =========================================================

    public function testEverySaveRewritesTheCacheWithThePublicSettings(): void
    {
        self::assertNull(SettingsCache::read());

        $this->save(['email' => 'info@example.test', 'phone_landline' => '+39 0524 111111']);
        $cached = SiteSettings::fromArray(SettingsCache::read() ?? []);
        self::assertSame('info@example.test', $cached->get('email'));

        $this->save(['email' => 'nuova@example.test', 'phone_landline' => '+39 0524 111111']);
        self::assertSame('nuova@example.test', SiteSettings::fromArray(SettingsCache::read() ?? [])->get('email'));
    }

    public function testAnUnchangedSaveLeavesTheCacheAlone(): void
    {
        $this->save(['email' => 'info@example.test']);
        SettingsCache::delete();
        $this->save(['email' => 'info@example.test']);
        self::assertNull(SettingsCache::read(), 'nothing changed, so nothing was rewritten');
    }

    public function testAMissingCacheIsRebuiltFromTheDatabase(): void
    {
        $this->save(['email' => 'info@example.test']);
        SettingsCache::delete();
        SiteSettings::forget();

        self::assertSame('info@example.test', SiteSettings::current()->get('email'));
        self::assertSame('info@example.test', SiteSettings::fromArray(SettingsCache::read() ?? [])->get('email'), 'the file is back');
    }

    public function testAChangeMadeDirectlyInTheDatabaseIsNotSeenUntilTheNextSave(): void
    {
        // Documented behaviour (docs/CMS_DESIGN.md section 6): the cache is rewritten by the admin save.
        $this->save(['email' => 'info@example.test']);
        $this->db->exec("UPDATE {{site_settings}} SET email = 'altra@example.test' WHERE id = 1");
        SiteSettings::forget();
        self::assertSame('info@example.test', SiteSettings::current()->get('email'));

        $this->settings->rewriteCache();
        SiteSettings::forget();
        self::assertSame('altra@example.test', SiteSettings::current()->get('email'));
    }
}
