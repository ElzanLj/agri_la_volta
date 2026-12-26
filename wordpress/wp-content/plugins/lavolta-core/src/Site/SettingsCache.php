<?php

declare(strict_types=1);

namespace LaVolta\Site;

use LaVolta\Support\Paths;
use Throwable;

/**
 * File copy of the PUBLIC site settings (cache/settings.php in the private storage), so the public pages can show the
 * contact details even when the database does not answer (docs/CMS_DESIGN.md section 6).
 *
 * - It holds only public data (never a password, a secret or a guest's data): see SiteSettings::FIELDS.
 * - It is rewritten after every save of the settings, atomically (temporary file + rename), so a reader
 *   sees the old file or the new one, never half of it.
 * - A change made directly in the database (phpMyAdmin) is NOT seen until the next save from the admin
 *   area: this is the documented behaviour. Deleting the file makes it be rebuilt from the database.
 *
 * Format: one line "<?php exit; ?>" followed by JSON. The file is READ as text, never included: no code in it
 * can ever run, and PHP's opcache (which can keep serving an old copy of an included file) is not involved.
 * If the file were ever requested through the web server and executed as PHP, it would print nothing.
 */
final class SettingsCache
{
    public const VERSION = 1;

    private const HEADER = "<?php exit; ?>\n";

    public static function path(): string
    {
        return Paths::storage('cache/settings.php');
    }

    /** @return array<string, mixed>|null the stored settings, or null when the file is missing or unusable */
    public static function read(): ?array
    {
        $file = self::path();
        if (!is_file($file)) {
            return null;
        }
        try {
            $contents = @file_get_contents($file);
            if (!is_string($contents) || !str_starts_with($contents, self::HEADER)) {
                return null;
            }
            $data = json_decode(substr($contents, strlen(self::HEADER)), true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null; // a damaged file is treated as missing: the database is read instead
        }
        if (!is_array($data) || ($data['version'] ?? null) !== self::VERSION || !is_array($data['settings'] ?? null)) {
            return null;
        }
        return $data['settings'];
    }

    /** @param array<string, mixed> $settings public settings only. @return bool false when the file could not be written */
    public static function write(array $settings): bool
    {
        $file = self::path();
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }

        $temporary = $dir . '/.settings-' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            $json = json_encode(['version' => self::VERSION, 'settings' => $settings], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR); // HEX_TAG: no "<?" ever appears after the first line
            if (@file_put_contents($temporary, self::HEADER . $json . "\n", LOCK_EX) === false) {
                @unlink($temporary);
                return false;
            }
            if (!@rename($temporary, $file)) {
                @unlink($temporary);
                return false;
            }
        } catch (Throwable) {
            @unlink($temporary);
            return false;
        }
        return true;
    }

    /** Removes the file (an old copy must never outlive a failed rewrite). */
    public static function delete(): void
    {
        try {
            if (is_file(self::path())) {
                @unlink(self::path());
            }
        } catch (Throwable) {
            // nothing else can be done here
        }
    }
}
