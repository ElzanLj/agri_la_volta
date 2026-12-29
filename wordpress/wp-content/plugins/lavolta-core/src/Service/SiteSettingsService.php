<?php

declare(strict_types=1);

namespace LaVolta\Service;

use LaVolta\Database\RowVersion;
use LaVolta\Database\TransactionRunner;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\ValidationException;
use LaVolta\Site\SettingsCache;
use LaVolta\Site\SiteSettings;
use LaVolta\Support\AuditLog;
use LaVolta\Support\SafeUrl;
use LaVolta\Support\VatNumber;
use LaVolta\Support\WhatsApp;
use DateTimeImmutable;
use PDO;

/**
 * Reads and saves the global site settings (table site_settings, a single row). The limits and formats
 * are the ones of docs/CAMPI_CONTENUTI.md ("Impostazioni"). Every change is written to the history with the
 * old and new values, and the public cache file (storage/cache/settings.php) is rewritten after the save.
 *
 * Nothing here is personal data of a guest: these are the business's own public details.
 */
final class SiteSettingsService
{
    /** Single-line text fields => maximum characters. */
    public const TEXT_LIMITS = [
        'phone_hours_it' => 100, 'phone_hours_en' => 100,
        'company_name' => 200, 'rea_number' => 30, 'cin_code' => 30,
        'notice_text_it' => 200, 'notice_text_en' => 200,
        'tourist_tax_note_it' => 300, 'tourist_tax_note_en' => 300,
    ];
    /** Multi-line text fields => maximum characters. */
    public const LONG_TEXT_LIMITS = ['address' => 300, 'house_rules_it' => 2000, 'house_rules_en' => 2000, 'conditions_it' => 3000, 'conditions_en' => 3000];
    public const MAX_NOTICE_DAYS = 30;
    /** Two letters, two digits and at least 11 more letters or digits (spaces allowed between groups): the shape of an international bank account number. */
    public const BANK_ACCOUNT_PATTERN = '/\b[A-Za-z]{2}\d{2}(?:[ \-]?[A-Za-z0-9]{4}){2,7}(?:[ \-]?[A-Za-z0-9]{1,3})?\b/';
    public const URL_FIELDS = ['maps_url', 'tripadvisor_url', 'google_reviews_url', 'instagram_url', 'facebook_url'];
    public const PHONE_FIELDS = ['phone_landline', 'phone_mobile'];
    /** Fields that hold the id of a photograph of the library. */
    public const MEDIA_FIELDS = ['footer_mark_media_id', 'map_media_id'];
    public const TIME_FIELDS = ['default_check_in_from', 'default_check_in_until', 'default_check_out_until'];
    public const EMAIL_MAX = 254;
    public const PHONE_MIN_DIGITS = 6;
    public const PHONE_MAX_DIGITS = 20;

    private TransactionRunner $tx;
    private AuditLog $audit;

    public function __construct(private PDO $db, private string $defaultCountryCode = '39', private ?\Closure $today = null)
    {
        $this->tx = new TransactionRunner($db);
        $this->audit = new AuditLog($db);
    }

    /**
     * The settings as stored, for the form: the values and the version of the row.
     *
     * @return array{values: array<string, string>, version: int}
     */
    public function load(): array
    {
        $row = $this->db->query('SELECT * FROM {{site_settings}} WHERE id = 1')->fetch();
        if (!is_array($row)) {
            throw new \RuntimeException('The site settings row is missing: run php bin/migrate.php.');
        }
        return ['values' => SiteSettings::fromArray($row)->toArray(), 'version' => (int) $row['row_version']];
    }

    /**
     * @param array<string, mixed> $input one entry per field of SiteSettings::FIELDS (the checkbox notice_active as "1"/"0")
     * @return array{changed: bool, cacheWritten: bool}
     * @throws ValidationException|StaleVersionException|BusyException
     */
    public function save(array $input, int $expectedVersion): array
    {
        $new = $this->validate($input);

        $changed = $this->tx->run(function () use ($new, $expectedVersion): bool {
            $row = $this->db->query('SELECT * FROM {{site_settings}} WHERE id = 1 FOR UPDATE')->fetch();
            if (!is_array($row)) {
                throw new \RuntimeException('The site settings row is missing: run php bin/migrate.php.');
            }
            if ((int) $row['row_version'] !== $expectedVersion) {
                throw new StaleVersionException();
            }

            $old = SiteSettings::fromArray($row)->toArray();
            $oldValues = [];
            $newValues = [];
            foreach ($new as $field => $value) {
                if ($old[$field] !== $value) {
                    $oldValues[$field] = $old[$field];
                    $newValues[$field] = $value;
                }
            }
            if ($newValues === []) {
                return false; // nothing to save: no new version, no history entry
            }

            RowVersion::update($this->db, 'site_settings', 'id', 1, $this->databaseValues($new), $expectedVersion);
            $this->audit->record('site_settings', 1, 'updated', 'Impostazioni del sito modificate', $oldValues, $newValues);
            return true;
        });

        SiteSettings::forget();
        $cacheWritten = true;
        if ($changed) {
            $cacheWritten = $this->rewriteCache();
        }
        return ['changed' => $changed, 'cacheWritten' => $cacheWritten];
    }

    /** Rebuilds the public cache file from the database. If that fails the old copy is removed: never a stale one. */
    public function rewriteCache(): bool
    {
        try {
            $settings = SiteSettings::fromDatabase($this->db);
            if (SettingsCache::write($settings->toArray())) {
                return true;
            }
        } catch (\Throwable) {
            // handled below
        }
        SettingsCache::delete();
        return false;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string> every field of SiteSettings::FIELDS, normalised ("" = empty)
     * @throws ValidationException
     */
    public function validate(array $input): array
    {
        $errors = [];
        $values = [];
        $text = static function (string $field) use ($input): string {
            $raw = is_string($input[$field] ?? null) ? $input[$field] : '';
            return trim(str_replace("\r\n", "\n", $raw));
        };
        $singleLine = static fn (string $value): string => trim((string) preg_replace('/\s*\n\s*/', ' ', $value));

        foreach (self::PHONE_FIELDS as $field) {
            $value = $singleLine($text($field));
            $digits = strlen((string) preg_replace('/\D/', '', $value));
            if ($value !== '' && (mb_strlen($value) > 30 || preg_match('/^\+?[0-9 ()\-.\/]+\z/', $value) !== 1
                || $digits < self::PHONE_MIN_DIGITS || $digits > self::PHONE_MAX_DIGITS)) {
                $errors[$field] = 'invalid_phone_number';
            }
            $values[$field] = $value;
        }

        $email = $singleLine($text('email'));
        if ($email !== '' && (strlen($email) > self::EMAIL_MAX || preg_match('/\s/', $email) === 1 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $errors['email'] = 'invalid_email';
        }
        $values['email'] = $email;

        $whatsapp = $singleLine($text('whatsapp'));
        if ($whatsapp !== '' && (mb_strlen($whatsapp) > 30 || WhatsApp::normalize($whatsapp, $this->defaultCountryCode) === null)) {
            $errors['whatsapp'] = 'invalid_whatsapp';
        }
        $values['whatsapp'] = $whatsapp;

        foreach (self::TEXT_LIMITS as $field => $max) {
            $value = $singleLine($text($field));
            if (mb_strlen($value) > $max) {
                $errors[$field] = 'text_too_long';
            }
            $values[$field] = $value;
        }
        foreach (self::LONG_TEXT_LIMITS as $field => $max) {
            $value = (string) preg_replace('/[ \t]*\n[ \t]*/', "\n", $text($field));
            if (mb_strlen($value) > $max) {
                $errors[$field] = 'text_too_long';
            }
            $values[$field] = $value;
        }

        // Conditions may say HOW to pay, never give bank details: they are sent by hand (prompt 23, D11; the project keeps no bank details anywhere).
        foreach (['conditions_it', 'conditions_en'] as $field) {
            if (!isset($errors[$field]) && preg_match(self::BANK_ACCOUNT_PATTERN, $values[$field]) === 1) {
                $errors[$field] = 'no_bank_details';
            }
        }

        $vat = (string) preg_replace('/\s+/', '', $text('vat_number'));
        if ($vat !== '') {
            if (!VatNumber::hasValidLength($vat)) {
                $errors['vat_number'] = 'invalid_vat_length';
            } elseif (!VatNumber::hasValidCheckDigit($vat)) {
                $errors['vat_number'] = 'invalid_vat_checksum';
            }
        }
        $values['vat_number'] = $vat;

        foreach (self::MEDIA_FIELDS as $field) {
            $value = $text($field);
            $values[$field] = '';
            if ($value === '' || $value === '0') {
                continue;
            }
            if (preg_match('/^[1-9]\d{0,9}\z/', $value) !== 1 || !$this->mediaExists((int) $value)) {
                $errors[$field] = 'media_not_found';
                continue;
            }
            $values[$field] = $value;
        }

        foreach (self::URL_FIELDS as $field) {
            $value = $text($field);
            if ($value !== '' && !SafeUrl::isValidHttps($value)) {
                $errors[$field] = 'invalid_url';
            }
            $values[$field] = $value;
        }

        foreach (self::TIME_FIELDS as $field) {
            $value = $text($field);
            if ($value === '') {
                $values[$field] = '';
            } elseif (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:00)?\z/', $value, $m) === 1) {
                $values[$field] = $m[1] . ':' . $m[2];
            } else {
                $values[$field] = '';
                $errors[$field] = 'invalid_time';
            }
        }
        if (!isset($errors['default_check_in_from']) && !isset($errors['default_check_in_until'])
            && $values['default_check_in_from'] !== '' && $values['default_check_in_until'] !== ''
            && $values['default_check_in_from'] >= $values['default_check_in_until']) {
            $errors['default_check_in_until'] = 'check_in_order';
        }

        $quota = $singleLine($text('media_quota_mb'));
        if ($quota !== '' && (preg_match('/^\d{3,5}\z/', $quota) !== 1 || (int) $quota < 200 || (int) $quota > 20000)) {
            $errors['media_quota_mb'] = 'invalid_media_quota';
        }
        $values['media_quota_mb'] = $quota === '' ? '' : (string) (int) $quota;

        $notice = $singleLine($text('min_notice_days'));
        if ($notice !== '' && (preg_match('/^\d{1,2}\z/', $notice) !== 1 || (int) $notice > self::MAX_NOTICE_DAYS)) {
            $errors['min_notice_days'] = 'invalid_min_notice';
        }
        $values['min_notice_days'] = $notice === '' ? '' : (string) (int) $notice;

        $active = filter_var($input['notice_active'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $values['notice_active'] = $active ? '1' : '0';
        $until = $text('notice_until');
        if ($until !== '') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $until);
            if ($date === false || $date->format('Y-m-d') !== $until) {
                $errors['notice_until'] = 'invalid_date';
            } elseif ($active && $until < $this->today()) {
                $errors['notice_until'] = 'notice_ended';
            }
        }
        $values['notice_until'] = $until;
        if ($active && $values['notice_text_it'] === '') {
            $errors['notice_text_it'] = 'notice_text_required';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        // Same order and keys as SiteSettings::FIELDS.
        return array_merge(array_fill_keys(SiteSettings::FIELDS, ''), $values);
    }

    /** @param array<string, string> $values @return array<string, scalar|null> NULL for empty values; times with seconds */
    private function databaseValues(array $values): array
    {
        $db = [];
        foreach ($values as $field => $value) {
            if ($field === 'notice_active') {
                $db[$field] = (int) $value;
            } elseif (in_array($field, self::TIME_FIELDS, true)) {
                $db[$field] = $value === '' ? null : $value . ':00';
            } else {
                $db[$field] = $value === '' ? null : $value;
            }
        }
        return $db;
    }

    private function mediaExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM {{media}} WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetchColumn() !== false;
    }

    private function today(): string
    {
        return $this->today !== null ? ($this->today)() : \LaVolta\Support\BusinessDay::today();
    }
}
