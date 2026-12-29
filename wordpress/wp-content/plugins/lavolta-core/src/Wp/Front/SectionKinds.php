<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Site\Locale;
use LaVolta\Site\Routes;
use LaVolta\Support\SafeUrl;

/**
 * The kinds of section of the fixed pages: which page takes which, and what a link may point to. A section is a
 * top-level "core/group" with the classes "lv-section lv-kind-<kind>" ("section" when it has no kind class).
 */
final class SectionKinds
{
    public const PLAIN = 'section';

    public const ALL = ['welcome', 'gallery', 'apartments', 'services', 'band', 'feature', 'mosaic', 'where', 'places', self::PLAIN];

    /** page key => kinds it takes; a page not listed takes no section */
    public const PAGES = [
        'home' => ['welcome', 'gallery', 'apartments', 'services', 'band', 'feature', 'mosaic', self::PLAIN],
        'farm' => [self::PLAIN, 'feature'],
        'around' => ['places', self::PLAIN],
        'contact' => ['where'],
        'privacy' => [self::PLAIN],
        'cookies' => [self::PLAIN],
    ];

    public const MAX_TILES = 3;
    public const MAX_PHOTOS = 20;
    public const MAX_SERVICES = 30;
    public const MAX_PLACES = 20;
    public const KICKER_MAX = 60;
    public const NOTE_MAX = 160;
    public const SERVICE_NAME_MAX = 60;
    public const SERVICE_TEXT_MAX = 200;
    public const PLACE_NAME_MAX = 40;
    public const PLACE_WHERE_MAX = 80;
    public const PLACE_ACTIVITY_MAX = 80;
    public const PLACE_TEXT_MAX = 400;
    public const PLACE_MINUTES_MAX = 240;
    public const PLACE_KM_MAX = 100;

    /** The kind of a section from the classes of its group: the unknown ones are returned as written. */
    public static function of(string $classes): string
    {
        foreach (preg_split('/\s+/', $classes) ?: [] as $class) {
            if (str_starts_with($class, 'lv-kind-')) {
                return substr($class, 8);
            }
        }
        return self::PLAIN;
    }

    /** A link of the owner: an https address, or the path of a page of the site. Never "tel:" or anything else. */
    public static function isLink(string $url): bool
    {
        return SafeUrl::isValidHttps($url) || self::isSitePath($url);
    }

    public static function isSitePath(string $url): bool
    {
        foreach (Routes::PATHS as $route => $paths) {
            foreach (Locale::SUPPORTED as $locale) {
                if ($route !== 'apartment' && ($paths[$locale] ?? null) === $url) {
                    return true;
                }
            }
        }
        return false;
    }
}
