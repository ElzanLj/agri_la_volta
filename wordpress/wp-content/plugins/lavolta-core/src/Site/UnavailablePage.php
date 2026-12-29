<?php

declare(strict_types=1);

namespace LaVolta\Site;

use LaVolta\Config;
use LaVolta\Http\SecurityHeaders;

/**
 * The "we will be back soon" answer given while WordPress itself has no database (dropins/db-error.php). Nothing
 * of WordPress and no connection is used: fixed texts, and the contacts from the settings cache (read as text).
 */
final class UnavailablePage
{
    /** The only style of the page: it needs no file, and the policy allows exactly this text by its hash. */
    private const STYLE = 'body{margin:0;padding:3rem 1.25rem;background:#f2f1ed;color:#1f2822;font:1.0625rem/1.65 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;text-align:center}'
        . 'h1{font-family:Georgia,"Times New Roman",serif;color:#1f2822}ul{list-style:none;padding:0}a{color:#3f5a43}';

    /** Seconds after which a visitor is invited to come back. */
    public const RETRY_AFTER = 120;

    /** @param string $scriptName SCRIPT_NAME, whose folder is the one the site is installed in */
    public static function locale(string $requestUri, string $scriptName): string
    {
        $path = explode('?', $requestUri, 2)[0];
        $base = rtrim(str_replace('\\', '/', dirname($scriptName)), '/.');
        if ($base !== '' && str_starts_with($path, $base . '/')) {
            $path = substr($path, strlen($base));
        }
        return Locale::fromPath($path);
    }

    /** @return array<string, string> the status (503) is set by the caller */
    public static function headers(Config $config, bool $https): array
    {
        $headers = SecurityHeaders::all($config, $https);
        $headers['Content-Security-Policy'] = str_replace("style-src 'self'", "style-src 'self' 'sha256-" . base64_encode(hash('sha256', self::STYLE, true)) . "'", $headers['Content-Security-Policy']);
        return $headers + [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Retry-After' => (string) self::RETRY_AFTER,
            'Cache-Control' => 'no-store, max-age=0',
            'X-Robots-Tag' => 'noindex',
        ];
    }

    public static function contacts(Config $config, string $locale): Contacts
    {
        return Contacts::fromSettings(SiteSettings::fromArray(SettingsCache::read() ?? []), $config, $locale);
    }

    public static function html(string $locale, Contacts $contacts): string
    {
        $t = static fn (string $key): string => self::e(Text::get($key, $locale));
        $title = $t('unavailable.title');

        $items = '';
        foreach ([['contact.phone', $contacts->phone, $contacts->phoneHref()], ['contact.mobile', $contacts->mobile, $contacts->mobileHref()],
            ['contact.email', $contacts->email, $contacts->email === '' ? null : 'mailto:' . $contacts->email]] as [$label, $value, $href]) {
            if ($value !== '') {
                $items .= '<li>' . $t($label) . ': ' . ($href === null ? self::e($value) : '<a href="' . self::e($href) . '">' . self::e($value) . '</a>') . "</li>\n";
            }
        }

        return "<!doctype html>\n<html lang=\"" . self::e($locale) . "\">\n<head>\n<meta charset=\"utf-8\">\n"
            . "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n<meta name=\"robots\" content=\"noindex\">\n"
            . "<title>$title – Agriturismo La Volta</title>\n"
            . '<style>' . self::STYLE . "</style>\n"
            . "</head>\n<body>\n<main>\n<h1>$title</h1>\n<p>" . $t('unavailable.message') . "</p>\n"
            . ($items === '' ? '' : '<p>' . $t('unavailable.contacts') . "</p>\n<ul>\n" . $items . "</ul>\n")
            . "</main>\n</body>\n</html>\n";
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
