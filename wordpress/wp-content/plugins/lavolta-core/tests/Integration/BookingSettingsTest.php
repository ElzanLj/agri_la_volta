<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\App;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\ValidationException;
use LaVolta\Mail\MessageBuilder;
use LaVolta\Service\SiteSettingsService;
use LaVolta\Site\SettingsCache;
use LaVolta\Site\SiteSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use LaVolta\Tests\Support\DatabaseTestCase;

/** Prompt 23: the new settings (arrival notice D7, conditions D11, tourist-tax note D12): the field contract and where they show. */
final class BookingSettingsTest extends DatabaseTestCase
{
    private SiteSettingsService $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = new SiteSettingsService($this->db, '39', static fn (): string => self::TODAY);
    }

    protected function tearDown(): void
    {
        SettingsCache::delete();
        SiteSettings::forget();
    }

    /** @param array<string, string> $over @return array<string, string> */
    private function form(array $over = []): array
    {
        return $over + array_fill_keys(SiteSettings::FIELDS, '') + ['notice_active' => '0'];
    }

    /** @param array<string, string> $over */
    private function save(array $over): array
    {
        return $this->settings->save($this->form($over), $this->settings->load()['version']);
    }

    /** @return array<string, string> */
    private function errorsOf(array $over): array
    {
        try {
            $this->save($over);
        } catch (ValidationException $e) {
            return $e->errors();
        }
        self::fail('refused');
    }

    private function stored(string $field): ?string
    {
        $value = $this->scalar("SELECT $field FROM {{site_settings}} WHERE id = 1");
        return $value === false || $value === null ? null : (string) $value;
    }

    // === min_notice_days =========================================================

    /** @return array<string, array{string, bool}> */
    public static function noticeValues(): array
    {
        return [
            'empty (default)' => ['', true], 'zero' => ['0', true], 'one' => ['1', true], 'thirty' => ['30', true], 'with spaces' => [' 3 ', true],
            'thirty-one' => ['31', false], 'negative' => ['-1', false], 'text' => ['uno', false], 'decimal' => ['1.5', false], 'markup' => ['<b>2</b>', false], 'three digits' => ['100', false],
        ];
    }

    #[DataProvider('noticeValues')]
    public function testTheNoticeFieldContract(string $value, bool $valid): void
    {
        if ($valid) {
            $this->save(['min_notice_days' => $value]);
            $expected = trim($value) === '' ? null : (string) (int) trim($value);
            self::assertSame($expected, $this->stored('min_notice_days'));
            SiteSettings::forget();
            self::assertSame($expected === null ? 1 : (int) $expected, SiteSettings::fromDatabase($this->db)->minNoticeDays());
            return;
        }
        self::assertSame('invalid_min_notice', $this->errorsOf(['min_notice_days' => $value])['min_notice_days'] ?? null);
        self::assertNull($this->stored('min_notice_days'), 'nothing is saved');
    }

    public function testEmptyMeansTheDefaultOfOneDayAndZeroMeansNone(): void
    {
        self::assertSame(1, SiteSettings::empty()->minNoticeDays());
        $this->save(['min_notice_days' => '0']);
        self::assertSame(0, SiteSettings::fromDatabase($this->db)->minNoticeDays());
    }

    // === conditions and the tax note ==================================================

    public function testTextsAreStoredPerLanguageAndRead(): void
    {
        $this->save(['conditions_it' => "Cancellazione gratuita fino a 14 giorni prima.\nCaparra del 30%.", 'conditions_en' => 'Free cancellation up to 14 days before.', 'tourist_tax_note_it' => 'Tassa di soggiorno esclusa, da pagare in struttura.', 'tourist_tax_note_en' => '']);

        $s = SiteSettings::fromDatabase($this->db);
        self::assertSame("Cancellazione gratuita fino a 14 giorni prima.\nCaparra del 30%.", $s->conditions('it'));
        self::assertSame('Free cancellation up to 14 days before.', $s->conditions('en'));
        self::assertSame('Tassa di soggiorno esclusa, da pagare in struttura.', $s->touristTaxNote('it'));
        self::assertSame('', $s->touristTaxNote('en'), 'an English page never gets the Italian text');
    }

    /** @return array<string, array{string, string, bool}> */
    public static function textCases(): array
    {
        return [
            'conditions: 3000 characters' => ['conditions_it', str_repeat('a', 3000), true],
            'conditions: 3001 characters' => ['conditions_it', str_repeat('a', 3001), false],
            'conditions EN: 3001 characters' => ['conditions_en', str_repeat('a', 3001), false],
            'tax note: 300 characters' => ['tourist_tax_note_it', str_repeat('b', 300), true],
            'tax note: 301 characters' => ['tourist_tax_note_it', str_repeat('b', 301), false],
            'tax note EN: 301 characters' => ['tourist_tax_note_en', str_repeat('b', 301), false],
        ];
    }

    #[DataProvider('textCases')]
    public function testLengthLimits(string $field, string $value, bool $valid): void
    {
        if ($valid) {
            $this->save([$field => $value]);
            self::assertSame($value, $this->stored($field));
            return;
        }
        self::assertSame('text_too_long', $this->errorsOf([$field => $value])[$field] ?? null);
    }

    /** @return array<string, array{string}> */
    public static function bankDetails(): array
    {
        return [
            'compact IBAN' => ['Bonifico su IT60X0542811101000000123456 entro 7 giorni.'],
            'spaced IBAN' => ['IBAN: IT60 X054 2811 1010 0000 0123 456'],
            'lower case' => ['it60x0542811101000000123456'],
            'foreign IBAN' => ['DE89 3704 0044 0532 0130 00'],
        ];
    }

    #[DataProvider('bankDetails')]
    public function testBankDetailsAreRefusedInTheConditions(string $text): void
    {
        self::assertSame('no_bank_details', $this->errorsOf(['conditions_it' => $text])['conditions_it'] ?? null);
        self::assertSame('no_bank_details', $this->errorsOf(['conditions_en' => $text])['conditions_en'] ?? null);
        self::assertNull($this->stored('conditions_it'));
    }

    /** @return array<string, array{string}> */
    public static function ordinaryConditions(): array
    {
        return [
            'a deposit' => ['Caparra del 30% alla conferma, saldo all\'arrivo.'],
            'dates and numbers' => ['Cancellazione gratuita fino a 14 giorni prima (entro il 10/06/2027). Telefono 0524 123456.'],
            'a plain sentence' => ['Il pagamento si effettua in struttura, in contanti o con carta.'],
            'a code that is not an IBAN' => ['Codice pratica AB12 per la conferma.'],
        ];
    }

    #[DataProvider('ordinaryConditions')]
    public function testOrdinaryConditionsAreNotMistakenForBankDetails(string $text): void
    {
        $this->save(['conditions_it' => $text]);
        self::assertSame($text, $this->stored('conditions_it'));
    }

    public function testEmptyAndOnlySpacesAreStoredAsNothing(): void
    {
        $this->save(['conditions_it' => "  \n  ", 'tourist_tax_note_it' => '   ']);
        self::assertNull($this->stored('conditions_it'));
        self::assertNull($this->stored('tourist_tax_note_it'));
    }

    public function testTheTaxNoteIsOneLine(): void
    {
        $this->save(['tourist_tax_note_it' => "Tassa\nesclusa"]);
        self::assertSame('Tassa esclusa', $this->stored('tourist_tax_note_it'));
    }

    public function testChangesAreInTheHistoryWithOldAndNewValues(): void
    {
        $this->save(['conditions_it' => 'Prima versione.']);
        $this->save(['conditions_it' => 'Seconda versione.', 'min_notice_days' => '2']);

        $row = $this->row("SELECT * FROM {{audit_log}} WHERE entity_type = 'site_settings' ORDER BY id DESC LIMIT 1");
        $old = json_decode($row['old_values'], true);
        $new = json_decode($row['new_values'], true);
        self::assertSame('Prima versione.', $old['conditions_it']);
        self::assertSame('Seconda versione.', $new['conditions_it']);
        self::assertSame('2', $new['min_notice_days']);
    }

    public function testTwoTabsCannotOverwriteEachOther(): void
    {
        $version = $this->settings->load()['version'];
        $this->settings->save($this->form(['conditions_it' => 'A']), $version);
        $this->expectException(StaleVersionException::class);
        $this->settings->save($this->form(['conditions_it' => 'B']), $version);
    }

    public function testTheCacheCarriesTheNewFields(): void
    {
        $this->save(['min_notice_days' => '3', 'conditions_it' => 'Condizioni', 'tourist_tax_note_en' => 'Tax note']);
        SiteSettings::forget();
        $cached = SettingsCache::read();
        self::assertNotNull($cached);
        self::assertSame('3', $cached['min_notice_days']);
        self::assertSame('Condizioni', $cached['conditions_it']);
        self::assertSame('Tax note', $cached['tourist_tax_note_en']);
        self::assertSame(3, SiteSettings::current()->minNoticeDays());
    }

    // === The confirmation e-mail (D11, D12) ============================================

    private function confirmationBody(string $locale): string
    {
        $request = $this->service->createRequest($this->requestInput('2027-06-10', '2027-06-15', ['locale' => $locale]));
        $this->service->confirmRequest($request['id']);
        $row = $this->row("SELECT * FROM {{email_outbox}} WHERE type = 'request_confirmed'");
        return (new MessageBuilder($this->db, App::current()->config))->build($row)->body;
    }

    public function testTheConfirmationCarriesTheConditionsAndTheNoteInTheGuestsLanguage(): void
    {
        $this->save([
            'conditions_it' => "Cancellazione gratuita fino a 14 giorni prima.\nCaparra del 30%.", 'conditions_en' => 'Free cancellation up to 14 days before.',
            'tourist_tax_note_it' => 'Tassa di soggiorno esclusa.', 'tourist_tax_note_en' => 'Tourist tax not included.',
        ]);

        $it = $this->confirmationBody('it');
        self::assertStringContainsString("Condizioni di cancellazione e pagamento:\nCancellazione gratuita fino a 14 giorni prima.\nCaparra del 30%.\n", $it);
        self::assertStringContainsString('Tassa di soggiorno esclusa.', $it);
        self::assertStringNotContainsString('Free cancellation', $it);
        self::assertStringEndsWith("Cordiali saluti\nAgriturismo La Volta\n", $it, 'the signature is still last');

        $this->db->exec('DELETE FROM {{bookings}}');
        $this->db->exec('DELETE FROM {{email_outbox}}');
        $this->db->exec('DELETE FROM {{booking_requests}}');
        $en = $this->confirmationBody('en');
        self::assertStringContainsString("Cancellation and payment conditions:\nFree cancellation up to 14 days before.\n", $en);
        self::assertStringContainsString('Tourist tax not included.', $en);
        self::assertStringNotContainsString('Cancellazione', $en);
    }

    public function testNothingIsAddedWhenNothingIsWritten(): void
    {
        $body = $this->confirmationBody('it');
        self::assertStringNotContainsString('Condizioni di cancellazione', $body);
        self::assertStringNotContainsString('Tassa', $body);
    }

    public function testAnEnglishGuestNeverGetsTheItalianConditions(): void
    {
        $this->save(['conditions_it' => 'Solo in italiano.']);
        $body = $this->confirmationBody('en');
        self::assertStringNotContainsString('Solo in italiano', $body);
        self::assertStringNotContainsString('conditions', mb_strtolower($body));
    }

    public function testNoCarriageReturnReachesTheEmailBody(): void
    {
        $this->save(['conditions_it' => "Riga uno\r\nRiga due"]);
        $body = $this->confirmationBody('it');
        self::assertStringContainsString("Riga uno\nRiga due", $body);
        self::assertStringNotContainsString("\r", $body);
    }
}
