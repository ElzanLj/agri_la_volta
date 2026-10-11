<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\Support\HttpTestCase;

/** Prompt 22b over real HTTP: the admin uses admin.css only, the public site is unchanged, nothing external is requested. */
final class AdminStyleHttpTest extends HttpTestCase
{
    /** @return list<string> */
    private function adminPaths(): array
    {
        return ['/admin', '/admin/richieste', '/admin/prenotazioni', '/admin/prenotazioni/nuova', '/admin/calendario', '/admin/blocchi', '/admin/appartamenti', '/admin/foto', '/admin/servizi',
            '/admin/pagine', '/admin/pagine/around', '/admin/listino', '/admin/impostazioni', '/admin/email', '/admin/storico', '/admin/export', '/admin/account'];
    }

    public function testEverySignedInAdminPageUsesTheAdminStylesheetOnly(): void
    {
        $client = $this->loggedInClient();
        foreach ($this->adminPaths() as $path) {
            $response = $client->get($path);
            self::assertSame(200, $response->status, $path);
            self::assertStringContainsString('/assets/css/admin.css', $response->body, $path);
            self::assertStringNotContainsString('/assets/css/site.css', $response->body, $path);
            self::assertStringNotContainsString('<script', $response->body, $path);
            self::assertSame(0, preg_match('~(?:src|href)="https?://~i', $response->body), "$path requests an external address");
            self::assertStringContainsString('class="skip-link"', $response->body, $path);
            self::assertSame(1, preg_match_all('/<main\b/', $response->body), $path);
            self::assertSame(1, preg_match_all('/aria-current="page"/', $response->body), "$path marks exactly one menu entry as current");
        }
    }

    public function testTheCurrentMenuEntryFollowsThePage(): void
    {
        $client = $this->loggedInClient();
        $cases = ['/admin' => 'Home', '/admin/prenotazioni' => 'Prenotazioni', '/admin/prenotazioni/nuova' => 'Prenotazioni', '/admin/pagine/around' => 'Pagine'];
        foreach ($cases as $path => $label) {
            self::assertMatchesRegularExpression('#<a href="[^"]*" aria-current="page">' . $label . '</a>#', $client->get($path)->body, $path);
        }
    }

    public function testTheLoginPageIsASingleCardWithoutTheMenu(): void
    {
        $response = $this->client()->get('/admin/login');
        self::assertSame(200, $response->status);
        self::assertStringContainsString('/assets/css/admin.css', $response->body);
        self::assertStringNotContainsString('/assets/css/site.css', $response->body);
        self::assertStringContainsString('class="admin a-login"', $response->body);
        self::assertStringNotContainsString('a-nav', $response->body);
        self::assertStringContainsString('name="password"', $response->body);
        self::assertStringContainsString('id="main"', $response->body);
    }

    public function testErrorPagesOfTheAdminUseTheSameStyle(): void
    {
        $response = $this->client()->get('/admin/pagina-che-non-esiste');
        self::assertContains($response->status, [303, 401, 404]);
        if ($response->status !== 303) {
            self::assertStringContainsString('/assets/css/admin.css', $response->body);
        }
    }

    public function testThePublicSiteIsUntouched(): void
    {
        $client = $this->client();
        foreach (['/', '/en', '/agriturismo', '/appartamenti', '/dintorni', '/contatti', '/privacy', '/cookie'] as $path) {
            $response = $client->get($path);
            self::assertSame(200, $response->status, $path);
            self::assertStringContainsString('/assets/css/site.css', $response->body, $path);
            self::assertStringNotContainsString('admin.css', $response->body, $path);
        }
    }

    public function testBothStylesheetsAreServedAndDoNotLoadAnythingElse(): void
    {
        $client = $this->client();
        $admin = $client->get('/assets/css/admin.css');
        self::assertSame(200, $admin->status);
        self::assertStringContainsString('text/css', (string) $admin->header('content-type'));
        self::assertLessThan(24_000, strlen($admin->body));
        self::assertStringNotContainsString('url(', $admin->body);
        $public = $client->get('/assets/css/site.css');
        self::assertSame(200, $public->status);
        self::assertStringNotContainsString('admin-nav', $public->body);
    }
}
