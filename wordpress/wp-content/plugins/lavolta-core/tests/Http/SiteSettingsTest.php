<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Service\SiteSettingsService;
use LaVolta\Site\SettingsCache;
use LaVolta\Site\SiteSettings;
use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;

/** What the public site does with the settings: contacts, footer, notice, shared times and rules. */
final class SiteSettingsTest extends PublicSiteHttpTestCase
{
    public function testSavingShowsTheDetailsEverywhereOnThePublicSite(): void
    {
        $this->saveSettings([
            'phone_landline' => '+39 0524 111111', 'phone_mobile' => '+39 333 1234567', 'email' => 'info@example.test',
            'address' => "Via Esempio 1\n43000 Parma", 'whatsapp' => '333 1234567',
            'phone_hours_it' => 'tutti i giorni 9–20', 'phone_hours_en' => 'every day 9–20',
            'company_name' => 'Società Agricola di Prova', 'vat_number' => '12345678903', 'rea_number' => 'PR-123456',
            'maps_url' => 'https://maps.app.goo.gl/abc123', 'tripadvisor_url' => 'https://www.tripadvisor.it/x',
            'google_reviews_url' => 'https://g.page/r/abc', 'instagram_url' => 'https://www.instagram.com/lavolta',
            'facebook_url' => 'https://www.facebook.com/lavolta',
        ]);

        foreach (['it' => 'Cellulare', 'en' => 'Mobile'] as $locale => $mobile) {
            $contact = $this->body(self::path('contact', $locale));
            foreach (['+39 0524 111111', '+39 333 1234567', 'info@example.test', 'Via Esempio 1', '43000 Parma',
                'href="tel:+390524111111"', 'href="tel:+393331234567"', 'href="mailto:info@example.test"', 'href="https://wa.me/393331234567',
                'href="https://maps.app.goo.gl/abc123"', 'https://www.tripadvisor.it/x', 'https://www.instagram.com/lavolta', $mobile] as $text) {
                self::assertStringContainsString($text, $contact, "$locale contact page: $text");
            }
            self::assertStringContainsString($locale === 'it' ? 'tutti i giorni 9–20' : 'every day 9–20', $contact);

            // The footer of any page carries the company data and the links.
            $privacy = $this->body(self::path('privacy', $locale));
            foreach (['Società Agricola di Prova', $locale === 'it' ? 'P.IVA 12345678903' : 'VAT no. 12345678903', 'REA PR-123456', 'https://www.facebook.com/lavolta', 'rel="noopener noreferrer"'] as $text) {
                self::assertStringContainsString($text, $privacy, "$locale footer: $text");
            }
        }
    }

    public function testStructuredDataOnTheHomePageUsesTheSettingsAndOnlyFilledInFields(): void
    {
        $this->saveSettings(['phone_mobile' => '+39 333 1234567', 'email' => 'info@example.test']);

        self::assertSame(1, preg_match('#<script type="application/ld\+json">(\{"@context":"https://schema.org","@type":"LodgingBusiness".*?)</script>#s', $this->body('/'), $m));
        $data = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('+39 333 1234567', $data['telephone'], 'the mobile is used when there is no landline');
        self::assertSame('info@example.test', $data['email']);
        self::assertArrayNotHasKey('address', $data, 'an empty field is omitted');
    }

    public function testEmptyFieldsDisappearFromThePublicSiteWithoutPlaceholders(): void
    {
        $this->saveSettings([
            'phone_landline' => '+39 0524 111111', 'phone_mobile' => '+39 333 1234567', 'phone_hours_it' => 'tutti i giorni 9–20',
            'company_name' => 'Ragione di Prova', 'vat_number' => '12345678903', 'tripadvisor_url' => 'https://www.tripadvisor.it/x',
        ]);
        self::assertStringContainsString('Cellulare', $this->body('/contatti'));

        $this->saveSettings(['phone_landline' => '+39 0524 111111']);
        foreach (['/contatti', '/privacy'] as $path) {
            $body = $this->body($path);
            self::assertStringContainsString('+39 0524 111111', $body);
            foreach (['Cellulare', 'Orari del telefono', 'P.IVA', 'REA ', 'TripAdvisor', 'Ragione di Prova'] as $gone) {
                self::assertStringNotContainsString($gone, $body, "$path should not mention '$gone' any more");
            }
        }
    }

    public function testAnEmptyFreshInstallationShowsNoContactDetailsAtAll(): void
    {
        $body = $this->body('/contatti');
        self::assertStringContainsString('I recapiti saranno pubblicati', $body);
        self::assertStringNotContainsString('tel:', $body);
        self::assertStringNotContainsString('wa.me', $body);
        self::assertStringNotContainsString('class="site-notice"', $body);
    }

    public function testTextTypedByTheOwnerIsAlwaysEscaped(): void
    {
        $this->saveSettings([
            'company_name' => '<script>alert("c")</script>', 'address' => 'Via </script><script>alert(1)</script> 1',
            'phone_hours_it' => '<b>9–20</b>', 'phone_landline' => '+39 0524 111111', 'email' => 'info@example.test',
            'rea_number' => '"><img src=x onerror=alert(1)>',
        ]);
        foreach (['/', '/contatti', '/privacy', '/richiedi-disponibilita'] as $path) {
            $body = $this->body($path);
            self::assertDoesNotMatchRegularExpression('#<script(?![^>]*(?:ld\+json|/assets/site\.js\?))#', $body, $path);
            self::assertStringNotContainsString('</script><script>', $body, $path);
            self::assertStringNotContainsString('<img src=x', $body, $path);
            self::assertStringNotContainsString('<b>9–20</b>', $body, $path);
            self::assertStringContainsString('&lt;script&gt;', $body, $path);
        }
    }

    public function testTheNoticeAppearsOnEveryPageInTheRightLanguage(): void
    {
        $this->saveSettings(['notice_active' => '1', 'notice_text_it' => 'Chiusi dal 7 gennaio al 15 febbraio', 'notice_text_en' => 'Closed from 7 January to 15 February', 'notice_until' => date('Y-m-d', strtotime('+30 days'))]);

        foreach (['home', 'contact', 'privacy', 'apartments', 'request'] as $route) {
            $it = $this->body(self::path($route, 'it'));
            self::assertStringContainsString('Chiusi dal 7 gennaio al 15 febbraio', $it, "it $route");
            self::assertStringNotContainsString('Closed from', $it);
            $en = $this->body(self::path($route, 'en'));
            self::assertStringContainsString('Closed from 7 January to 15 February', $en, "en $route");
            self::assertStringNotContainsString('Chiusi dal', $en);
        }
        self::assertStringContainsString('Chiusi dal', $this->client()->get('/non-esiste')->body);

        $it = $this->body('/');
        self::assertStringContainsString('<div class="site-notice" role="region" aria-label="Avviso">', $it);
        self::assertStringNotContainsString('role="alert"', $it, 'a notice repeated on every page must not be announced as an alert');
        self::assertStringContainsString('aria-label="Notice"', $this->body('/en'));
        self::assertLessThan(strpos($it, '<header'), strpos($it, 'site-notice'), 'the notice sits above the header');
    }

    public function testTheNoticeDoesNotAppearOnEnglishPagesWithoutAnEnglishText(): void
    {
        $this->saveSettings(['notice_active' => '1', 'notice_text_it' => 'Solo in italiano']);

        self::assertStringContainsString('Solo in italiano', $this->body('/'));
        self::assertStringNotContainsString('site-notice', $this->body('/en'));
    }

    public function testTheNoticeDisappearsByItselfAfterItsLastDayEvenWithTheCache(): void
    {
        // Saved "in the past" (the service is given an old date for today), as if the last day had gone by.
        $service = new SiteSettingsService($this->db, '39', static fn (): string => '2020-01-01');
        $service->save(['notice_active' => '1', 'notice_text_it' => 'Avviso scaduto', 'notice_until' => '2020-01-02'] + array_fill_keys(SiteSettings::FIELDS, ''), $service->load()['version']);
        self::assertNotNull(SettingsCache::read(), 'the cache holds the notice');

        $body = $this->body('/contatti');
        self::assertStringNotContainsString('Avviso scaduto', $body);
        self::assertStringNotContainsString('site-notice', $body);
    }

    public function testTheNoticeTextIsShownAsTextAndTurnedOffWithTheSwitch(): void
    {
        $this->saveSettings(['notice_active' => '1', 'notice_text_it' => '<a href="https://evil.example">Clicca</a> & <b>ora</b>']);
        $body = $this->body('/');
        self::assertStringContainsString('&lt;a href=&quot;https://evil.example&quot;&gt;Clicca&lt;/a&gt; &amp; &lt;b&gt;ora&lt;/b&gt;', $body);
        self::assertStringNotContainsString('href="https://evil.example"', $body);

        $this->saveSettings(['notice_text_it' => 'Testo rimasto']); // the switch is off
        self::assertStringNotContainsString('site-notice', $this->body('/'));
    }

    public function testApartmentsUseTheSharedTimesAndRulesUnlessTheyHaveTheirOwn(): void
    {
        $this->saveSettings([
            'default_check_in_from' => '15:00', 'default_check_in_until' => '19:00', 'default_check_out_until' => '10:00',
            'house_rules_it' => 'Regole comuni: silenzio dopo le 23', 'house_rules_en' => '',
        ]);
        $own = $this->apartmentId('margherita');
        $this->db->prepare("UPDATE {{apartments}} SET check_in_from = '16:30:00', check_out_until = '11:00:00' WHERE id = ?")->execute([$own]);
        $this->db->prepare("INSERT INTO {{apartment_translations}} (apartment_id, locale, rules) VALUES (?, 'it', 'Regole di questo appartamento')")->execute([$own]);

        $shared = $this->body('/appartamenti/girasole');
        self::assertStringContainsString('Arrivo dalle 15:00 alle 19:00', $shared);
        self::assertStringContainsString('Partenza entro le 10:00', $shared);
        self::assertStringContainsString('Regole comuni: silenzio dopo le 23', $shared);

        $mine = $this->body('/appartamenti/margherita');
        self::assertStringContainsString('Arrivo dalle 16:30 alle 19:00', $mine, 'its own time wins, the empty one is shared');
        self::assertStringContainsString('Partenza entro le 11:00', $mine);
        self::assertStringContainsString('Regole di questo appartamento', $mine);
        self::assertStringNotContainsString('Regole comuni', $mine);

        $english = $this->body('/en/apartments/girasole');
        self::assertStringContainsString('15:00', $english);
        self::assertStringNotContainsString('Regole comuni', $english, 'shared rules are not shown in the wrong language');
        self::assertStringNotContainsString('apt-rules', $english);
    }

    public function testWithoutSharedValuesApartmentsShowNoTimesOrRules(): void
    {
        $body = $this->body('/appartamenti/rosa');

        self::assertStringNotContainsString('apt-times', $body);
        self::assertStringNotContainsString('apt-rules', $body);
    }

    public function testWhenTheDatabaseOfThePluginIsRefusedPagesUseTheCacheOrAShortUnavailablePage(): void
    {
        $this->saveSettings(['phone_landline' => '+39 0524 111111', 'notice_active' => '1', 'notice_text_it' => 'Avviso di prova']);
        self::assertNotNull(SettingsCache::read());
        $this->refuseTheDatabaseOfThePlugin();

        $contact = $this->body('/contatti');
        self::assertStringContainsString('+39 0524 111111', $contact);
        self::assertStringContainsString('Avviso di prova', $contact);

        foreach (['/', '/agriturismo', '/appartamenti/rosa', '/en/around-us'] as $path) {
            $response = $this->client()->get($path);
            self::assertSame(503, $response->status, $path);
            self::assertSame('120', $response->header('Retry-After'), $path);
            self::assertStringContainsString('noindex', $response->body, $path);
            self::assertStringContainsString('+39 0524 111111', $response->body, 'the contacts come from the cache');
            self::assertStringNotContainsString('application/ld+json', $response->body, $path);
        }
        $sitemap = $this->client()->get('/sitemap.xml');
        self::assertSame(503, $sitemap->status, 'an incomplete sitemap must not be kept');
        self::assertSame('120', $sitemap->header('Retry-After'));
        self::assertSame('noindex', $sitemap->header('X-Robots-Tag'));
    }
}
