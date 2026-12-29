<?php

declare(strict_types=1);

namespace LaVolta\Site;

use LaVolta\App;
use PDO;
use Throwable;

/**
 * The global site settings edited in Admin > Impostazioni (table site_settings, one row).
 *
 * Only PUBLIC data lives here, which is why the whole object can be copied to the cache file
 * (SettingsCache). Every value is a trimmed string; "" means "not filled in" and the public pages omit it.
 * Nothing is ever invented: a fresh installation has every field empty.
 */
final class SiteSettings
{
    /** Columns of site_settings that are public settings (id, row_version and updated_at are technical). */
    public const FIELDS = [
        'phone_landline', 'phone_mobile', 'email', 'address', 'whatsapp', 'phone_hours_it', 'phone_hours_en',
        'company_name', 'vat_number', 'rea_number',
        'maps_url', 'tripadvisor_url', 'google_reviews_url', 'instagram_url', 'facebook_url',
        'notice_active', 'notice_text_it', 'notice_text_en', 'notice_until',
        'default_check_in_from', 'default_check_in_until', 'default_check_out_until',
        'house_rules_it', 'house_rules_en',
        // Space for the photo library, in MB (prompt 19). A plain number: not secret, kept with the other settings.
        'media_quota_mb',
        // Booking (prompt 23): notice before the arrival, conditions and a tourist-tax note shown to the guest.
        'min_notice_days', 'conditions_it', 'conditions_en', 'tourist_tax_note_it', 'tourist_tax_note_en',
        // Fase WP 8: national identification code of the accommodation; footer mark and map picture (ids of the photo library).
        'cin_code', 'footer_mark_media_id', 'map_media_id',
    ];

    /** Days of notice between today and the arrival when the owner has not chosen (prompt 23, D7 = B). */
    public const DEFAULT_NOTICE_DAYS = 1;

    private const TIME_FIELDS = ['default_check_in_from', 'default_check_in_until', 'default_check_out_until'];

    private static ?self $current = null;

    /** @param array<string, string> $values */
    private function __construct(private array $values)
    {
    }

    public static function empty(): self
    {
        return self::fromArray([]);
    }

    /** Builds the settings from a database row or from the cache; unknown keys are ignored, every value is normalised. @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $raw = $data[$field] ?? null;
            $value = is_scalar($raw) ? trim((string) $raw) : '';
            if (in_array($field, self::TIME_FIELDS, true) && $value !== '') {
                $value = substr($value, 0, 5); // "15:00:00" -> "15:00"
            }
            if ($field === 'notice_until' && $value !== '') {
                $value = substr($value, 0, 10);
            }
            if ($field === 'notice_active') {
                $value = in_array($value, ['1', 'true'], true) ? '1' : '0';
            }
            $values[$field] = $value;
        }
        return new self($values);
    }

    /** @throws \PDOException when the table cannot be read */
    public static function fromDatabase(PDO $db): self
    {
        $row = $db->query('SELECT * FROM {{site_settings}} WHERE id = 1')->fetch();
        return is_array($row) ? self::fromArray($row) : self::empty();
    }

    /**
     * The settings of this request: from the cache file; if that is missing, from the database (and the
     * cache is rebuilt); if the database does not answer either, empty (the pages then use the environment
     * fallbacks of Contacts). Never throws.
     */
    public static function current(): self
    {
        if (self::$current !== null) {
            return self::$current;
        }
        $cached = SettingsCache::read();
        if ($cached !== null) {
            return self::$current = self::fromArray($cached);
        }
        try {
            $settings = self::fromDatabase(App::current()->db());
        } catch (Throwable $e) {
            App::current()->logger->warning('Site settings unavailable: the pages use the environment fallbacks', ['exception' => $e]);
            return self::$current = self::empty();
        }
        SettingsCache::write($settings->toArray()); // best effort: a failed write only means the next request reads the database
        return self::$current = $settings;
    }

    /** Forgets the copy kept for this request (after a save, and between tests). */
    public static function forget(): void
    {
        self::$current = null;
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return $this->values;
    }

    /** The value of a field, "" when not filled in. */
    public function get(string $field): string
    {
        return $this->values[$field] ?? '';
    }

    public function phoneHours(string $locale): string
    {
        return $this->get($locale === 'en' ? 'phone_hours_en' : 'phone_hours_it');
    }

    /** Shared house rules in this language; "" when missing (a long text is never shown in the wrong language). */
    public function houseRules(string $locale): string
    {
        return $this->get($locale === 'en' ? 'house_rules_en' : 'house_rules_it');
    }

    /** Days of notice the farm needs before an arrival; empty = DEFAULT_NOTICE_DAYS, 0 = none. */
    public function minNoticeDays(): int
    {
        $value = $this->get('min_notice_days');
        return preg_match('/^\d{1,2}\z/', $value) === 1 ? (int) $value : self::DEFAULT_NOTICE_DAYS;
    }

    /** Cancellation and payment conditions in this language; "" when missing (never the other language). */
    public function conditions(string $locale): string
    {
        return $this->get($locale === 'en' ? 'conditions_en' : 'conditions_it');
    }

    /** The note about the tourist tax in this language; "" when missing. */
    public function touristTaxNote(string $locale): string
    {
        return $this->get($locale === 'en' ? 'tourist_tax_note_en' : 'tourist_tax_note_it');
    }

    /** Shared time as "HH:MM", or null. */
    public function time(string $field): ?string
    {
        $value = $this->get($field);
        return $value === '' ? null : $value;
    }

    /**
     * The text of the site-wide notice for this language, or null when nothing must be shown: it is off,
     * it has no text in this language (an English page never shows the Italian text), or its last day has
     * passed. The date is compared on every request, so a cached copy cannot keep an expired notice alive.
     */
    public function notice(string $locale, ?string $today = null): ?string
    {
        if ($this->get('notice_active') !== '1') {
            return null;
        }
        $until = $this->get('notice_until');
        if ($until !== '' && $until < ($today ?? \LaVolta\Support\BusinessDay::today())) {
            return null;
        }
        $text = $this->get($locale === 'en' ? 'notice_text_en' : 'notice_text_it');
        return $text === '' ? null : $text;
    }

    /** True when at least one company detail is filled in. */
    public function hasCompanyDetails(): bool
    {
        return $this->get('company_name') !== '' || $this->get('vat_number') !== '' || $this->get('rea_number') !== '';
    }

    /**
     * Links to the review pages and the social profiles that are filled in, as [translation key suffix => url].
     *
     * @return array<string, string>
     */
    public function externalLinks(): array
    {
        $links = [];
        foreach (['tripadvisor' => 'tripadvisor_url', 'google_reviews' => 'google_reviews_url', 'instagram' => 'instagram_url', 'facebook' => 'facebook_url'] as $key => $field) {
            if ($this->get($field) !== '') {
                $links[$key] = $this->get($field);
            }
        }
        return $links;
    }
}
