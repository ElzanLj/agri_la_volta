<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Database\Connection;
use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Repository\ApartmentRepository;
use LaVolta\Site\ApartmentContent;
use LaVolta\Site\Contacts;
use LaVolta\Site\Format;
use LaVolta\Site\Locale;
use LaVolta\Site\PageContent;
use LaVolta\Site\Routes;
use LaVolta\Site\Seo;
use LaVolta\Site\SiteSettings;
use LaVolta\Support\BusinessDay;
use LaVolta\Support\WhatsApp;
use LaVolta\Wp\Plugin;
use Throwable;

defined('ABSPATH') || exit;

/**
 * What the theme shows for the current request. Everything that needs the database is read by load(), before any
 * output, so that an outage can still answer 503. The values are plain text: the templates escape them.
 */
final class ViewData
{
    public const SITE_NAME = 'Agriturismo La Volta';

    /** page key => text used when the owner has not written a title */
    private const TITLES = [
        'farm' => 'farm.title',
        'apartments' => 'apartments.title',
        'around' => 'around.title',
        'contact' => 'contact.title',
        'privacy' => 'privacy.title',
        'cookies' => 'cookies.title',
        'request' => 'request.title',
    ];

    /** @var ?array<string, mixed> */
    private static ?array $page = null;

    /** @var list<array<string, mixed>> */
    private static array $apartments = [];

    /** @var ?array<string, mixed> */
    private static ?array $apartment = null;

    /**
     * Reads what the page of this route needs. Only the contact page opens without the database (its contacts come
     * from the settings cache): every other page lets the failure through.
     *
     * @return bool false when the apartment asked for does not exist
     * @throws Throwable
     */
    public static function load(string $key, string $locale, string $slug = ''): bool
    {
        if ($key === 'contact') {
            try {
                self::$page = (new PageContent(Plugin::app()->db()))->load($key, $locale);
            } catch (Throwable $e) {
                if (!Connection::isUnavailable($e)) {
                    throw $e;
                }
                Plugin::app()->logger->warning('Database unavailable', ['exception' => $e]);
            }
            return true;
        }

        $db = Plugin::app()->db();
        if ($key === 'apartment') {
            $row = (new ApartmentRepository($db))->findPublicBySlug($slug, $locale);
            if ($row === null) {
                return false;
            }
            self::$apartment = (new ApartmentContent($db))->attach([$row], $locale)[0];
            return true;
        }
        if ($key === 'request') {
            return true; // nothing to read yet; the connection above already failed during an outage
        }
        self::$page = (new PageContent($db))->load($key, $locale);
        if ($key === 'home' || $key === 'apartments') {
            self::$apartments = (new ApartmentContent($db))->attach((new ApartmentRepository($db))->listPublic($locale), $locale);
        }
        return true;
    }

    /** @return array<string, mixed> what the owner wrote for the page (see PageContent) */
    public static function page(): array
    {
        return self::$page ?? PageContent::blank();
    }

    /** @return list<array<string, mixed>> the active apartments (home and list) */
    public static function apartments(): array
    {
        return self::$apartments;
    }

    /** @return array<string, mixed> the apartment of an apartment page */
    public static function apartment(): array
    {
        return self::$apartment ?? [];
    }

    /** True for a page that search engines may keep: it has a canonical address and no "noindex". */
    public static function isIndexable(): bool
    {
        return Resolver::status() === 200 && Resolver::route() !== null && Resolver::route() !== 'request';
    }

    /** The main heading. */
    public static function title(): string
    {
        $route = Resolver::route();
        return match (true) {
            Resolver::status() === 503 => t('unavailable.title'),
            Resolver::status() === 405 => t('error.method_title'),
            $route === null => t('error.not_found_title'),
            $route === 'apartment' => (string) (self::apartment()['name'] ?? ''),
            // The home page opens with its sentence, not with the name already in the header.
            $route === 'home' => self::page()['title'] !== '' ? self::page()['title'] : t('home.lead'),
            default => self::page()['title'] !== '' ? self::page()['title'] : t(self::TITLES[$route] ?? 'error.not_found_title'),
        };
    }

    /** The <title> of the document: "X – Agriturismo La Volta". */
    public static function documentTitle(): string
    {
        $route = Resolver::route();
        $title = self::title();
        if (Resolver::status() === 200 && $route === 'apartment') {
            $title = (string) ((self::apartment()['meta_title'] ?? '') !== '' ? self::apartment()['meta_title'] : $title);
        } elseif (Resolver::status() === 200 && $route !== null) {
            if ($route === 'home') {
                $title = self::page()['title'];
            }
            if (self::page()['meta_title'] !== '') {
                $title = self::page()['meta_title'];
            }
        }
        return Seo::pageTitle($title, self::SITE_NAME);
    }

    /**
     * Description for search engines ('' = none). Page: the one written for them, else the start of the
     * introduction, else the fixed text. Apartment: the one written, else the short one, else the start of the text.
     */
    public static function description(): string
    {
        $route = Resolver::route();
        if ($route === null || Resolver::status() !== 200) {
            return '';
        }
        if ($route === 'apartment') {
            $row = self::apartment();
            foreach (['meta_description', 'short_description'] as $field) {
                $text = trim((string) ($row[$field] ?? ''));
                if ($text !== '') {
                    return $text;
                }
            }
            return Seo::excerpt((string) ($row['description'] ?? ''));
        }
        $page = self::page();
        if ($page['meta_description'] !== '') {
            return $page['meta_description'];
        }
        $intro = Seo::excerpt($page['intro']);
        return $intro !== '' ? $intro : t($route . '.description');
    }

    /**
     * The path of this page in both languages; empty when the page does not exist.
     *
     * @return array<string, string> language => path without the installation prefix
     */
    public static function alternates(): array
    {
        $route = Resolver::route();
        if ($route === null) {
            return [];
        }
        $params = $route === 'apartment' ? ['slug' => (string) (self::apartment()['slug'] ?? '')] : [];
        if ($route === 'apartment' && $params['slug'] === '') {
            return []; // not read (503)
        }
        $paths = [];
        foreach (Locale::SUPPORTED as $locale) {
            $paths[$locale] = Routes::path($route, $locale, $params);
        }
        return $paths;
    }

    /** Where the language switch leads: the same page, else the home page of the other language. */
    public static function switchUrl(): string
    {
        $other = Locale::other(Locale::current());
        return \LaVolta\Support\Url::to(self::alternates()[$other] ?? Routes::path('home', $other));
    }

    /**
     * Home > [Apartments >] current page; empty on the home page and on the pages that are not indexed.
     *
     * @return list<array{string, ?string}> label, address (null for the current page)
     */
    public static function breadcrumbs(): array
    {
        $route = Resolver::route();
        if (!self::isIndexable() || $route === 'home') {
            return [];
        }
        $crumbs = [[t('nav.home'), lurl('home')]];
        if ($route === 'apartment') {
            $crumbs[] = [t('apartments.title'), lurl('apartments')];
        }
        $crumbs[] = [self::title(), null];
        return $crumbs;
    }

    public static function settings(): SiteSettings
    {
        return SiteSettings::current();
    }

    public static function contacts(): Contacts
    {
        return Contacts::current();
    }

    /** WhatsApp link with the message pre-filled, null without a number. */
    public static function whatsapp(?string $apartment = null): ?string
    {
        return Contacts::current()->whatsappLink(WhatsApp::businessMessage(Locale::current(), $apartment));
    }

    /** Today in the time zone of the farm (the first day the search form offers). */
    public static function today(): string
    {
        return BusinessDay::today();
    }

    /**
     * The dates and guests received from the search form of the home page, as one sentence. Null when there are no
     * valid dates: what is not valid is ignored, never shown back. Nothing is written.
     */
    public static function searchSummary(): ?string
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public search: it only reads.
        $value = static function (string $name): string {
            return isset($_GET[$name]) && is_string($_GET[$name]) ? sanitize_text_field(wp_unslash($_GET[$name])) : '';
        };
        // phpcs:enable
        try {
            $stay = StayDates::fromStrings($value('check_in'), $value('check_out'));
            $stay->assertBookableFromPublic(self::today());
        } catch (ValidationException) {
            return null;
        }
        $locale = Locale::current();
        $dates = ['in' => Format::date($stay->checkIn, $locale), 'out' => Format::date($stay->checkOut, $locale)];
        try {
            $guests = GuestCounts::from($value('adults'), $value('children') === '' ? 0 : $value('children'));
        } catch (ValidationException) {
            return t('alt.dates', $dates);
        }
        return t('flow.stay_line', $dates + ['nights' => Format::nights($stay, $locale), 'guests' => Format::guests($guests, $locale)]);
    }
}
