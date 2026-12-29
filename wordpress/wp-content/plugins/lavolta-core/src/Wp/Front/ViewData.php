<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Database\Connection;
use LaVolta\Media\MediaPaths;
use LaVolta\Service\MediaService;
use LaVolta\Service\VideoService;
use LaVolta\Site\ImageSet;
use LaVolta\Wp\Media\HomeVideos;
use LaVolta\Repository\ApartmentRepository;
use LaVolta\Repository\PricingRepository;
use LaVolta\Site\ApartmentContent;
use LaVolta\Site\Contacts;
use LaVolta\Site\Locale;
use LaVolta\Site\PageContent;
use LaVolta\Site\Routes;
use LaVolta\Site\Seo;
use LaVolta\Site\SiteSettings;
use LaVolta\Support\BusinessDay;
use LaVolta\Support\WhatsApp;
use LaVolta\Wp\Plugin;
use PDO;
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
        'request.apartments' => 'request.title',
        'request.details' => 'request.title',
        'request.summary' => 'request.title',
        'request.submit' => 'request.title',
        'request.received' => 'flow.received.title',
        'contact.submit' => 'contact.write',
        'contact.received' => 'enquiry.sent.title',
    ];

    /** @var ?array<string, mixed> */
    private static ?array $page = null;

    /** @var list<array<string, mixed>> */
    private static array $apartments = [];

    /** @var ?array<string, mixed> the section "Dove siamo" of the contact page */
    private static ?array $where = null;

    /** @var ?array<string, mixed> */
    private static ?array $apartment = null;

    /** @var ?array<string, mixed> the contact page: heading and words of "Scriveteci" */
    private static ?array $contact = null;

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
                self::$page = self::pageContent(Plugin::app()->db(), $key, $locale);
                self::$where = self::whereSection(self::$page);
                self::$contact = self::$page;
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
            self::$apartment = self::withPrices($db, (new ApartmentContent($db))->attach([$row], $locale))[0];
            return true;
        }
        if (RequestFlow::handles($key)) {
            self::$contact = self::pageContent($db, 'contact', $locale);
            return true;
        }
        self::$page = self::pageContent($db, $key, $locale);
        if ($key === 'home' || $key === 'apartments') {
            self::$apartments = self::withPrices($db, (new ApartmentContent($db))->attach((new ApartmentRepository($db))->listPublic($locale), $locale));
        }
        if ($key === 'home') {
            // Written once, on the contact page, and shown here too.
            self::$contact = self::pageContent($db, 'contact', $locale);
            self::$where = self::whereSection(self::$contact);
        }
        return true;
    }

    /**
     * @param array<string, mixed> $content of a page
     * @return ?array<string, mixed>
     */
    private static function whereSection(array $content): ?array
    {
        foreach ($content['sections'] as $section) {
            if (($section['kind'] ?? '') === 'where') {
                return $section;
            }
        }
        return null;
    }

    /**
     * Adds "price_cents": the lowest price per night of the price list from today, null when there is none.
     *
     * @param list<array<string, mixed>> $apartments
     * @return list<array<string, mixed>>
     */
    private static function withPrices(PDO $db, array $apartments): array
    {
        $prices = (new PricingRepository($db))->minFutureNightly(BusinessDay::today());
        foreach ($apartments as $i => $apartment) {
            $apartments[$i]['price_cents'] = $prices[(int) $apartment['id']] ?? null;
        }
        return $apartments;
    }

    /**
     * The part "Scriveteci": the words of the contact page and the form. Null while the database of the plugin does
     * not answer (nothing could be saved).
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @return ?array{title: string, intro: string, form: array<string, mixed>}
     */
    public static function enquiry(array $values = [], array $errors = [], string $action = 'contact.submit', bool $offerMessage = false): ?array
    {
        if (self::$contact === null) {
            return null;
        }
        return [
            'title' => self::$contact['title'] !== '' ? self::$contact['title'] : t('contact.write'),
            'intro' => self::$contact['intro'],
            'form' => Enquiry::form(Plugin::app()->db(), $values, $errors, $action, $offerMessage),
        ];
    }

    /** @return ?array<string, mixed> the section "Dove siamo" (home and contact page) */
    public static function where(): ?array
    {
        return self::$where;
    }

    /** @return array<string, mixed> the content of a fixed page, from its blocks */
    private static function pageContent(PDO $db, string $key, string $locale): array
    {
        // On a test site only: the reader of the tables, to compare the pages before and after the conversion.
        if (Plugin::app()->config->environment() === 'testing' && get_option('lavolta_test_read_tables')) {
            return (new PageContent($db))->load($key, $locale);
        }
        return (new BlockContent($db))->load($key, $locale);
    }

    /** @return array<string, mixed> what the owner wrote for the page (see BlockContent) */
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
        return Resolver::status() === 200 && Resolver::route() !== null && !RequestFlow::handles(Resolver::route());
    }

    /** The main heading. */
    public static function title(): string
    {
        $route = Resolver::route();
        return match (true) {
            Resolver::status() === 503 => t('unavailable.title'),
            Resolver::status() === 405 => t('error.method_title'),
            RequestFlow::titleKey() !== null => t(RequestFlow::titleKey()),
            $route === null => t('error.not_found_title'),
            $route === 'apartment' => (string) (self::apartment()['name'] ?? ''),
            // The home page opens with its sentence, not with the name already in the header.
            $route === 'home' => self::page()['title'] !== '' ? self::page()['title'] : self::SITE_NAME,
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
        // The steps after the first one have no description.
        if ($route === null || Resolver::status() !== 200 || (RequestFlow::handles($route) && $route !== 'request')) {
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
     * The path of this page in both languages; empty when the page does not exist. From any step of the request it
     * is the first step, with the dates and guests only: nothing personal ever goes into an address.
     *
     * @return array<string, string> language => path without the installation prefix
     */
    public static function alternates(): array
    {
        $route = Resolver::route();
        if ($route === null) {
            return [];
        }
        $query = '';
        if (str_starts_with($route, 'contact.')) {
            $route = 'contact';
        } elseif (RequestFlow::handles($route)) {
            $route = 'request';
            $search = PublicInput::search();
            $query = $search === [] ? '' : '?' . http_build_query($search);
        }
        $params = $route === 'apartment' ? ['slug' => (string) (self::apartment()['slug'] ?? '')] : [];
        if ($route === 'apartment' && $params['slug'] === '') {
            return []; // not read (503)
        }
        $paths = [];
        foreach (Locale::SUPPORTED as $locale) {
            $paths[$locale] = Routes::path($route, $locale, $params) . $query;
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

    /** Licence of the data of the drawn map: a link the visitor may follow, nothing is loaded from there. */
    public const MAP_CREDIT_URL = 'https://www.openstreetmap.org/copyright';

    /**
     * The kinds of the sections the home page shows: the menu links to a part of it only when it is there. Read from
     * the page of WordPress alone, so that it also works while the database of the plugin does not answer.
     *
     * @return list<string>
     */
    public static function homeKinds(): array
    {
        $ids = Pages::ids();
        $post = get_post($ids['home|' . Locale::current()] ?? 0);
        return $post instanceof \WP_Post ? array_column(BlockContent::visible(BlockContent::sections($post->post_content), 'home'), 'kind') : [];
    }

    /**
     * A photograph of the library chosen in the settings (mark of the footer, picture of the map); null without one,
     * or while the database of the plugin does not answer.
     *
     * @return ?array<string, mixed>
     */
    public static function settingPhoto(string $field): ?array
    {
        $id = (int) SiteSettings::current()->get($field);
        if ($id < 1) {
            return null;
        }
        try {
            $row = (new MediaService(Plugin::app()->db()))->find($id);
        } catch (Throwable $e) {
            Plugin::app()->logger->warning('Photograph of the settings not read', ['exception' => $e]);
            return null;
        }
        return $row !== null && MediaPaths::hasFiles($row) ? $row : null;
    }

    /**
     * The videos chosen for the home page: background and full, each with its address, description and the photograph
     * shown before it. Empty without a choice or while the database of the plugin does not answer.
     *
     * @return array{background?: array<string, mixed>, full?: array<string, mixed>}
     */
    public static function homeVideos(): array
    {
        $page = Pages::ids()['home|' . Locale::current()] ?? 0;
        $videos = [];
        try {
            $service = new VideoService(Plugin::app()->db());
            foreach (['background' => HomeVideos::META_BACKGROUND, 'full' => HomeVideos::META_FULL] as $role => $meta) {
                $row = $service->find((int) get_post_meta($page, $meta, true));
                if ($row === null || !is_file(VideoService::file((string) $row['file_key']))) {
                    continue;
                }
                $poster = (new MediaService(Plugin::app()->db()))->find((int) $row['poster_media_id']);
                $videos[$role] = [
                    'url' => MediaPaths::videoUrlPath((string) $row['file_key']),
                    'label' => Locale::current() === 'en' && (string) $row['label_en'] !== '' ? (string) $row['label_en'] : (string) $row['label_it'],
                    'poster' => $poster !== null && MediaPaths::hasFiles($poster) ? ImageSet::largestUrl($poster) : '',
                ];
            }
        } catch (Throwable $e) {
            Plugin::app()->logger->warning('Videos of the home page not read', ['exception' => $e]);
        }
        return $videos;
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
}
