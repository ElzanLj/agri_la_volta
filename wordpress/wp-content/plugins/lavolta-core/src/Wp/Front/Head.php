<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Site\Amenities;
use LaVolta\Site\ApartmentContent;
use LaVolta\Site\Locale;

defined('ABSPATH') || exit;

/**
 * Title, description, canonical, hreflang, "noindex", social preview and structured data of the public pages: they
 * do not depend on the theme. With "blog_public" off WordPress itself adds "noindex" to every page.
 */
final class Head
{
    public static function register(): void
    {
        add_filter('pre_get_document_title', [self::class, 'title']);
        add_filter('wp_robots', [self::class, 'robots']);
        add_action('wp_head', [self::class, 'tags'], 2);
    }

    /** True once the Resolver has decided what this address answers. */
    private static function resolved(): bool
    {
        return Resolver::route() !== null || Resolver::status() !== 200;
    }

    /** WordPress prints what this filter returns as it is: it is escaped here. */
    public static function title(string $title): string
    {
        return self::resolved() ? e(ViewData::documentTitle()) : $title;
    }

    /**
     * @param array<string, mixed> $robots
     * @return array<string, mixed>
     */
    public static function robots(array $robots): array
    {
        if (self::resolved() && !ViewData::isIndexable()) {
            $robots['noindex'] = true;
        }
        return $robots;
    }

    public static function tags(): void
    {
        if (!self::resolved()) {
            return;
        }
        $description = ViewData::description();
        if ($description !== '') {
            echo '<meta name="description" content="' . e($description) . '">' . "\n";
        }
        $base = untrailingslashit(home_url());
        $alternates = ViewData::isIndexable() ? ViewData::alternates() : [];
        $canonical = $alternates === [] ? null : $base . $alternates[Locale::current()];
        if ($canonical !== null) {
            echo '<link rel="canonical" href="' . e($canonical) . '">' . "\n";
            foreach ($alternates + ['x-default' => $alternates['it']] as $language => $path) {
                echo '<link rel="alternate" hreflang="' . e($language) . '" href="' . e($base . $path) . '">' . "\n";
            }
        }
        self::social($description, $canonical);
        self::structuredData($canonical);
    }

    /** Open Graph. "og:image" only on a page that has a registered photograph (cover of the apartment, main one of the home). */
    private static function social(string $description, ?string $canonical): void
    {
        $english = Locale::current() === 'en';
        $properties = [
            'og:type' => 'website',
            'og:site_name' => ViewData::SITE_NAME,
            'og:title' => ViewData::documentTitle(),
            'og:description' => $description,
            'og:url' => (string) $canonical,
            'og:locale' => $english ? 'en_GB' : 'it_IT',
            'og:locale:alternate' => $english ? 'it_IT' : 'en_GB',
        ];
        foreach ($properties as $property => $content) {
            if ($content !== '') {
                echo '<meta property="' . e($property) . '" content="' . e($content) . '">' . "\n";
            }
        }
        $image = self::image();
        if ($image !== null) {
            echo '<meta property="og:image" content="' . e($image['url']) . '">' . "\n";
            echo '<meta property="og:image:width" content="' . $image['width'] . '">' . "\n";
            echo '<meta property="og:image:height" content="' . $image['height'] . '">' . "\n";
        }
        echo '<meta name="twitter:card" content="' . ($image === null ? 'summary' : 'summary_large_image') . '">' . "\n";
    }

    /**
     * The photograph that stands for this page, with its complete address; null when it has none.
     *
     * @return ?array{url: string, width: int, height: int}
     */
    private static function image(): ?array
    {
        $route = Resolver::route();
        if (($route !== 'apartment' && $route !== 'home') || Resolver::status() !== 200) {
            return null;
        }
        $hero = $route === 'home' ? ViewData::page()['hero'] : null;
        $cover = ApartmentContent::cover($route === 'apartment' ? ViewData::apartment() : ['photos' => $hero === null ? [] : [$hero]]);
        if ($cover === null) {
            return null;
        }
        // MediaPaths gives a path on this server; a complete address only if "uploads" is served by another one.
        $url = str_starts_with($cover['path'], '/') ? self::origin() . $cover['path'] : $cover['path'];
        return ['url' => $url, 'width' => $cover['width'], 'height' => $cover['height']];
    }

    /** Scheme and host of the site, without the folder it is installed in. */
    private static function origin(): string
    {
        $home = untrailingslashit(home_url());
        return substr($home, 0, strlen($home) - strlen((string) wp_parse_url($home, PHP_URL_PATH)));
    }

    /** JSON-LD built only from what is on the page or what the owner has entered: nothing is invented. */
    private static function structuredData(?string $canonical): void
    {
        $blocks = [];
        $crumbs = ViewData::breadcrumbs();
        if ($crumbs !== []) {
            // The addresses of the breadcrumb start with the folder of the site: only the host is missing.
            $origin = self::origin();
            $items = [];
            foreach ($crumbs as $i => [$label, $href]) {
                $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $label] + ($href !== null ? ['item' => $origin . $href] : []);
            }
            $blocks[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
        }
        if ($canonical !== null && Resolver::route() === 'home') {
            $contacts = ViewData::contacts();
            if ($contacts->hasPhone() || $contacts->email !== '' || $contacts->address !== '') {
                $blocks[] = ['@type' => 'LodgingBusiness', 'name' => ViewData::SITE_NAME, 'url' => $canonical] + array_filter([
                    'telephone' => $contacts->primaryPhone(),
                    'email' => $contacts->email,
                    'address' => $contacts->address,
                ], static fn (string $value): bool => $value !== '');
            }
        }
        if ($canonical !== null && Resolver::route() === 'apartment') {
            $blocks[] = self::apartment(ViewData::apartment(), $canonical);
        }
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        foreach ($blocks as $block) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with "<", ">", "&" and quotes encoded
            echo '<script type="application/ld+json">' . wp_json_encode(['@context' => 'https://schema.org'] + $block, $flags) . "</script>\n";
        }
    }

    /**
     * schema.org Apartment: no price, rating or address; the photograph only when the apartment has one.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function apartment(array $row, string $url): array
    {
        $data = ['@type' => 'Apartment', 'name' => (string) $row['name'], 'url' => $url, 'inLanguage' => Locale::current()];
        $image = self::image();
        if ($image !== null) {
            $data['image'] = $image['url'];
        }
        if ((string) ($row['description'] ?? '') !== '') {
            $data['description'] = (string) $row['description'];
        }
        if ($row['max_guests'] !== null) {
            $data['occupancy'] = ['@type' => 'QuantitativeValue', 'maxValue' => (int) $row['max_guests']];
        }
        if ($row['bedrooms'] !== null) {
            $data['numberOfBedrooms'] = (int) $row['bedrooms'];
        }
        // As on the page: the catalogue, else the old free-text list.
        $amenities = ($row['amenity_names'] ?? []) !== [] ? $row['amenity_names'] : Amenities::lines($row['amenities'] ?? null);
        if ($amenities !== []) {
            $data['amenityFeature'] = array_map(static fn (string $name): array => ['@type' => 'LocationFeatureSpecification', 'name' => $name, 'value' => true], $amenities);
        }
        return $data;
    }
}
