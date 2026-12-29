<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\Form;
use LaVolta\Tests\Support\Http\PageEditingHttpTestCase;

/** An installation without a command line: the pages are created by the activation, the admin and a button. */
final class PagesSelfInstallTest extends PageEditingHttpTestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        // A page that was recreated has a new id: nothing of the old one is left behind, and all 14 are there again.
        $this->db->exec('DELETE m FROM {{_}}postmeta m LEFT JOIN {{_}}posts p ON p.ID = m.post_id WHERE p.ID IS NULL');
        $this->wp('lavolta', 'pages', 'install');
    }

    private function marked(): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM {{_}}postmeta m JOIN {{_}}posts p ON p.ID = m.post_id WHERE m.meta_key = '_lavolta_page_key' AND p.post_status = 'publish'");
    }

    /** Removes a page from the database, as a botched restore would: the plugin refuses to do it by itself. */
    private function lose(string $key, string $locale): void
    {
        $id = $this->pageId($key, $locale);
        $this->db->prepare('DELETE FROM {{_}}posts WHERE ID = ?')->execute([$id]);
        $this->db->prepare('DELETE FROM {{_}}postmeta WHERE post_id = ?')->execute([$id]);
    }

    public function testTheNextVisitOfTheAdminCreatesAMissingPageWithItsTexts(): void
    {
        $content = (string) $this->scalar('SELECT post_content FROM {{_}}posts WHERE ID = ?', [$this->pageId('around', 'it')]);
        $this->lose('around', 'it');
        self::assertSame(13, $this->marked());

        self::assertSame(200, $this->admin->get(self::adminPath('lavolta'))->status);

        self::assertSame(14, $this->marked());
        $created = (string) $this->scalar("SELECT p.post_content FROM {{_}}posts p JOIN {{_}}postmeta k ON k.post_id = p.ID AND k.meta_key = '_lavolta_page_key' AND k.meta_value = 'around'
            JOIN {{_}}postmeta l ON l.post_id = p.ID AND l.meta_key = '_lavolta_locale' AND l.meta_value = 'it'");
        self::assertNotSame('', $created, 'the new page has its texts');
        self::assertSame(substr_count($content, '<!-- wp:group'), substr_count($created, '<!-- wp:group'));
    }

    public function testActivatingThePluginCreatesThePages(): void
    {
        $this->lose('cookies', 'en');

        $this->wp('plugin', 'deactivate', 'lavolta-core');
        $this->wp('plugin', 'activate', 'lavolta-core');

        self::assertSame(14, $this->marked());
    }

    public function testTheButtonRepairsAChangedPage(): void
    {
        $id = $this->pageId('contact', 'it');
        $this->db->prepare("UPDATE {{_}}posts SET post_name = 'altro', post_status = 'draft' WHERE ID = ?")->execute([$id]);

        $overview = $this->admin->get(self::adminPath('lavolta-pagine'));
        self::assertStringContainsString('Ripara le pagine', $overview->body);
        self::assertStringContainsString('contact|it', $overview->body);
        $form = Form::find($overview->body, '_lavolta_nonce');
        self::assertNotNull($form);

        self::assertSame(303, $this->submit($this->admin, $form, [])->status);

        self::assertSame('publish', $this->scalar('SELECT post_status FROM {{_}}posts WHERE ID = ?', [$id]));
        self::assertNotSame('altro', $this->scalar('SELECT post_name FROM {{_}}posts WHERE ID = ?', [$id]));
        $after = $this->admin->get(self::adminPath('lavolta-pagine'))->body;
        self::assertStringContainsString('Pagine riparate', $after);
        self::assertStringNotContainsString('Ripara le pagine', $after);
    }

    public function testTheButtonNeedsItsNonceAndTheManager(): void
    {
        $id = $this->pageId('contact', 'it');
        $this->db->prepare("UPDATE {{_}}posts SET post_status = 'draft' WHERE ID = ?")->execute([$id]);
        $path = self::adminPath('lavolta-pagine');

        self::assertSame(403, $this->admin->post($path, ['_lavolta_nonce' => 'nope'])->status);
        self::assertSame(403, $this->editorClient()->post($path, [])->status);
        self::assertSame('draft', $this->scalar('SELECT post_status FROM {{_}}posts WHERE ID = ?', [$id]));
    }
}
