<?php

declare(strict_types=1);

namespace LaVolta;

/**
 * Configuration. For each key, in this order: a PHP constant (wp-config.php), a real environment variable,
 * the .env file (tests and development only).
 *
 * The constant of a key is LAVOLTA_<key> (APP_ENV => LAVOLTA_ENV, SMTP_HOST => LAVOLTA_SMTP_HOST,
 * LAVOLTA_TIMEZONE stays LAVOLTA_TIMEZONE). DB_NAME, DB_USER and DB_PASSWORD also use the WordPress
 * constants of the same name.
 */
final class Config
{
    /** @param array<string, string> $fileValues */
    public function __construct(private array $fileValues)
    {
    }

    public static function load(string $envFile): self
    {
        return new self(is_file($envFile) ? self::parseEnvFile($envFile) : []);
    }

    public function string(string $key, string $default = ''): string
    {
        $constant = self::constantValue($key);
        if ($constant !== null && $constant !== '') {
            return $constant;
        }
        $value = getenv($key);
        if ($value === false) {
            $value = $this->fileValues[$key] ?? null;
        }
        return ($value === null || $value === '') ? $default : $value;
    }

    private static function constantValue(string $key): ?string
    {
        $name = 'LAVOLTA_' . preg_replace('/^(LAVOLTA_|APP_)/', '', $key);
        if (!defined($name)) {
            if (!in_array($key, ['DB_NAME', 'DB_USER', 'DB_PASSWORD'], true) || !defined($key)) {
                return null;
            }
            $name = $key;
        }
        $value = constant($name);
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        return is_scalar($value) ? (string) $value : null;
    }

    public function int(string $key, int $default): int
    {
        $value = $this->string($key);
        return ctype_digit($value) ? (int) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = strtolower($this->string($key));
        if ($value === '') {
            return $default;
        }
        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }

    /** The only values APP_ENV may have. */
    public const ENVIRONMENTS = ['production', 'development', 'testing'];

    /**
     * The environment in force. Anything that is not exactly one of the allowed values (a typo such as
     * "prod", a different case, stray spaces, empty) counts as production, so a mistake can never switch
     * the production protections off.
     */
    public function environment(): string
    {
        $value = $this->string('APP_ENV', 'production');
        return in_array($value, self::ENVIRONMENTS, true) ? $value : 'production';
    }

    /** False when APP_ENV is set to something that is not an allowed value (it is then treated as production). */
    public function environmentIsRecognised(): bool
    {
        return in_array($this->string('APP_ENV', 'production'), self::ENVIRONMENTS, true);
    }

    public function isProduction(): bool
    {
        return $this->environment() === 'production';
    }

    /** Debug output is never enabled in production, whatever APP_DEBUG says. */
    public function isDebug(): bool
    {
        return !$this->isProduction() && $this->bool('APP_DEBUG');
    }

    /** @return array<string, string> */
    private static function parseEnvFile(string $file): array
    {
        $values = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            $quote = $value[0] ?? '';
            if (($quote === '"' || $quote === "'") && str_ends_with($value, $quote) && strlen($value) > 1) {
                $value = substr($value, 1, -1);
            } else {
                // Unquoted values may carry a trailing " # comment".
                $value = trim((string) preg_replace('/\s+#.*$/', '', $value));
            }
            $values[$key] = $value;
        }
        return $values;
    }
}
