<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Request;
use App\Http\Response;
use App\Repository\ApartmentRepository;
use App\Site\ApartmentContent;
use App\Site\PageContent;

/** Informational pages: the content comes from content/<lang>.php and from the apartments table. */
final class SiteController extends SitePage
{
    public function home(Request $request, string $locale): Response
    {
        $page = $this->pageContent('home', $locale);
        $pageTitle = $page['title'] !== '' ? $page['title'] : 'Agriturismo La Volta';
        return $this->render('home', $locale, 'home', [
            'title' => $page['meta_title'] !== '' ? $page['meta_title'] : $pageTitle,
            'description' => $this->pageDescription($page, 'home.description', $locale),
            'ogImage' => $page['hero'] === null ? null : ApartmentContent::coverPath(['photos' => [$page['hero']]]), // only with a usable photograph
            'apartments' => $this->listWithContent($locale),
            'page' => $page,
            'pageTitle' => $pageTitle,
            'lead' => $page['intro'] !== '' ? $page['intro'] : \App\Site\Text::get('home.lead', $locale),
            'crumbLabel' => $pageTitle,
        ]);
    }

    public function farm(Request $request, string $locale): Response
    {
        return $this->staticPage('farm', 'farm', $locale);
    }

    public function around(Request $request, string $locale): Response
    {
        return $this->staticPage('around', 'around', $locale);
    }

    public function contact(Request $request, string $locale): Response
    {
        return $this->staticPage('contact', 'contact', $locale);
    }

    public function privacy(Request $request, string $locale): Response
    {
        return $this->staticPage('privacy', 'privacy', $locale);
    }

    public function cookies(Request $request, string $locale): Response
    {
        return $this->staticPage('cookies', 'cookies', $locale);
    }

    public function apartments(Request $request, string $locale): Response
    {
        $page = $this->pageContent('apartments', $locale);
        $pageTitle = $page['title'] !== '' ? $page['title'] : \App\Site\Text::get('apartments.title', $locale);
        return $this->render('apartments', $locale, 'apartments', [
            'title' => $page['meta_title'] !== '' ? $page['meta_title'] : $pageTitle,
            'description' => $this->pageDescription($page, 'apartments.description', $locale),
            'apartments' => $this->listWithContent($locale),
            'page' => $page,
            'pageTitle' => $pageTitle,
            'crumbLabel' => $pageTitle,
        ]);
    }

    /** @param array<string, string> $params */
    public function apartment(Request $request, string $locale, array $params): Response
    {
        $row = (new ApartmentRepository($this->app->db()))->findPublicBySlug((string) ($params['slug'] ?? ''), $locale);
        if ($row === null) {
            return $this->notFound($locale);
        }
        $row = (new ApartmentContent($this->app->db()))->attach([$row], $locale)[0];
        // Description for search engines: the one written for them, else the short description, else the start of the description.
        $description = trim((string) ($row['meta_description'] ?? ''));
        if ($description === '') {
            $description = trim((string) ($row['short_description'] ?? ''));
        }
        if ($description === '') {
            $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($row['description'] ?? '')));
            $description = mb_strlen($text) > 155 ? rtrim(mb_substr($text, 0, 154)) . '…' : $text;
        }
        $cover = ApartmentContent::coverPath($row);
        return $this->render('apartment', $locale, 'apartment', [
            'title' => (string) (($row['meta_title'] ?? '') !== '' ? $row['meta_title'] : $row['name']),
            'description' => $description,
            'ogImage' => $cover, // only when the apartment has a usable photograph
            'apartment' => $row,
            'crumbLabel' => (string) $row['name'],
            'structuredData' => [$this->apartmentStructuredData($row, $locale)],
        ], ['slug' => (string) $row['slug']]);
    }

    /**
     * schema.org Apartment with ONLY what the admin has entered: nothing is invented, and there are
     * no prices, ratings or addresses here.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function apartmentStructuredData(array $row, string $locale): array
    {
        $base = rtrim($this->app->config->string('APP_URL'), '/');
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Apartment',
            'name' => (string) $row['name'],
            'url' => $base . \App\Site\Routes::path('apartment', $locale, ['slug' => (string) $row['slug']]),
            'inLanguage' => $locale,
        ];
        if ((string) ($row['description'] ?? '') !== '') {
            $data['description'] = (string) $row['description'];
        }
        if ($row['max_guests'] !== null) {
            $data['occupancy'] = ['@type' => 'QuantitativeValue', 'maxValue' => (int) $row['max_guests']];
        }
        if ($row['bedrooms'] !== null) {
            $data['numberOfBedrooms'] = (int) $row['bedrooms'];
        }
        if ($cover = ApartmentContent::coverPath($row)) {
            $data['image'] = rtrim($this->app->config->string('APP_URL'), '/') . $cover;
        }
        $amenities = $row['amenity_names'] !== [] ? $row['amenity_names'] : \App\Site\Amenities::lines($row['amenities'] ?? null);
        if ($amenities !== []) {
            $data['amenityFeature'] = array_map(static fn (string $name): array => ['@type' => 'LocationFeatureSpecification', 'name' => $name, 'value' => true], $amenities);
        }
        return $data;
    }

    /** @return list<array<string, mixed>> the active apartments with their photos and amenities (two extra queries in total) */
    private function listWithContent(string $locale): array
    {
        $db = $this->app->db();
        return (new ApartmentContent($db))->attach((new ApartmentRepository($db))->listPublic($locale), $locale);
    }

    private function staticPage(string $template, string $key, string $locale): Response
    {
        $page = $this->pageContent($key, $locale);
        $pageTitle = $page['title'] !== '' ? $page['title'] : \App\Site\Text::get($key . '.title', $locale);
        return $this->render($template, $locale, $key, [
            'title' => $page['meta_title'] !== '' ? $page['meta_title'] : $pageTitle,
            'description' => $this->pageDescription($page, $key . '.description', $locale),
            'page' => $page,
            'pageTitle' => $pageTitle,
            'crumbLabel' => $pageTitle,
        ]);
    }

    /**
     * What the owner wrote for a page. While the database does not answer, the CONTACT page still opens with the texts of
     * content/<lang>.php (its contacts come from the settings cache, and a phone number is what a visitor needs most during
     * an outage); every other page lets the failure through and the visitor gets the short 503 page (a page that may hold the
     * owner's sections must not be answered with a placeholder that search engines would keep).
     *
     * @return array<string, mixed>
     */
    private function pageContent(string $key, string $locale): array
    {
        try {
            return (new PageContent($this->app->db()))->load($key, $locale);
        } catch (\PDOException $e) {
            if ($key === 'contact' && \App\Database\Connection::isUnavailable($e)) {
                return PageContent::blank();
            }
            throw $e;
        }
    }

    /**
     * Description for search engines: the one written for them, else the start of the introduction, else the text of
     * content/<lang>.php. Sections are NOT used (a hidden section must never reach the meta tags).
     *
     * @param array<string, mixed> $page
     */
    private function pageDescription(array $page, string $fallbackKey, string $locale): string
    {
        if ($page['meta_description'] !== '') {
            return $page['meta_description'];
        }
        $intro = trim((string) preg_replace('/\s+/u', ' ', (string) $page['intro']));
        if ($intro !== '') {
            return mb_strlen($intro) > 155 ? rtrim(mb_substr($intro, 0, 154)) . '…' : $intro;
        }
        return \App\Site\Text::get($fallbackKey, $locale);
    }
}
