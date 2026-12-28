<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpTestCase;

/** The 14 pages behind the fixed addresses cannot be moved or removed, and can be repaired. */
final class PageGuardTest extends HttpTestCase
{
    protected function tearDown(): void
    {
        $this->wp('lavolta', 'pages', 'install');
        parent::tearDown();
    }

    private function pageId(string $key, string $locale): int
    {
        return (int) $this->scalar(
            "SELECT k.post_id FROM {{_}}postmeta k JOIN {{_}}postmeta l ON l.post_id = k.post_id AND l.meta_key = '_lavolta_locale' AND l.meta_value = ?
              WHERE k.meta_key = '_lavolta_page_key' AND k.meta_value = ? ORDER BY k.post_id LIMIT 1",
            [$locale, $key],
        );
    }

    /** @return array<string, mixed> */
    private function stored(int $id): array
    {
        $statement = $this->db->prepare('SELECT post_name, post_parent, post_status, post_password FROM {{_}}posts WHERE ID = ?');
        $statement->execute([$id]);
        return (array) $statement->fetch();
    }

    /** @return array{int, string} exit code and output of "wp lavolta pages check" */
    private function check(): array
    {
        $process = proc_open(['wp', '--path=/var/www/html', 'lavolta', 'pages', 'check'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        return [proc_close($process), $output];
    }

    public function testInstallingAgainChangesNothing(): void
    {
        $before = $this->snapshot();

        self::assertStringContainsString('(modifiche: 0)', $this->wp('lavolta', 'pages', 'install'));
        self::assertSame(0, $this->check()[0]);
        self::assertDatabaseUnchanged($before, 'a second installation');
        self::assertSame(14, (int) $this->scalar("SELECT COUNT(*) FROM {{_}}postmeta WHERE meta_key = '_lavolta_page_key'"));
    }

    public function testAPageCannotBeTrashedOrDeleted(): void
    {
        $id = $this->pageId('contact', 'it');
        $before = $this->snapshot();

        $output = $this->wp('eval', "var_export([wp_trash_post($id), wp_delete_post($id, true)]);");

        self::assertStringContainsString('0 => false', $output);
        self::assertStringContainsString('1 => false', $output);
        self::assertDatabaseUnchanged($before, 'the page is still there');

        $list = $this->loggedInClient()->get('/wp-admin/edit.php?post_type=page')->body;
        self::assertStringContainsString("post.php?post=$id&amp;action=edit", $list);
        self::assertStringNotContainsString("post.php?post=$id&amp;action=trash", $list);
    }

    public function testAddressParentStatusAndPasswordCannotBeChanged(): void
    {
        foreach ([['contact', 'it'], ['farm', 'en']] as [$key, $locale]) {
            $id = $this->pageId($key, $locale);
            $before = $this->stored($id);

            $this->wp('post', 'update', (string) $id, '--post_name=altro', '--post_parent=' . $this->pageId('privacy', 'it'), '--post_status=draft', '--post_password=segreta');

            self::assertSame($before, $this->stored($id), "$key $locale");
        }
        self::assertSame(200, $this->client()->get('/contatti')->status);
        self::assertSame(200, $this->client()->get('/en/the-farm')->status);
    }

    public function testTheHomePageSettingsCannotBeChanged(): void
    {
        // WP-CLI reports that the option did not change: that is the point, so the exit code is not checked.
        $this->wp('eval', 'update_option("show_on_front", "posts"); update_option("page_on_front", ' . $this->pageId('contact', 'it') . ');');

        self::assertSame('page', trim($this->wp('option', 'get', 'show_on_front')));
        self::assertSame((string) $this->pageId('home', 'it'), trim($this->wp('option', 'get', 'page_on_front')));
    }

    public function testCheckReportsDamageAndInstallRepairsIt(): void
    {
        $contact = $this->pageId('contact', 'it');
        $around = $this->pageId('around', 'it');
        $gone = $this->pageId('privacy', 'en');
        $this->db->prepare("UPDATE {{_}}posts SET post_name = 'rotto' WHERE ID = ?")->execute([$contact]);
        $this->db->prepare("UPDATE {{_}}posts SET post_status = 'trash' WHERE ID = ?")->execute([$around]);
        $this->db->prepare('DELETE FROM {{_}}postmeta WHERE post_id = ?')->execute([$gone]);
        $this->db->prepare('DELETE FROM {{_}}posts WHERE ID = ?')->execute([$gone]);

        [$code, $output] = $this->check();
        self::assertSame(1, $code, $output);
        foreach (['contact|it', 'around|it', 'privacy|en'] as $name) {
            self::assertStringContainsString($name, $output);
        }

        $this->wp('lavolta', 'pages', 'install');

        self::assertSame(0, $this->check()[0]);
        foreach (['/contatti', '/dintorni', '/en/privacy'] as $path) {
            self::assertSame(200, $this->client()->get($path)->status, $path);
        }
        self::assertStringContainsString('class="page-section"', $this->client()->get('/en/privacy')->body, 'the page created again has its texts');
    }

    public function testOnlyTheFixedPagesHaveTheTextsForSearchEngines(): void
    {
        $admin = $this->loggedInClient();
        $ours = (int) $this->scalar("SELECT post_id FROM {{_}}postmeta WHERE meta_key = '_lavolta_page_key' AND meta_value = 'farm' ORDER BY post_id LIMIT 1");
        $other = trim($this->wp('post', 'create', '--post_type=page', '--post_status=draft', '--post_title=Altra', '--porcelain'));
        try {
            self::assertStringContainsString('lavolta_page_nonce', $admin->get("/wp-admin/post.php?post=$ours&action=edit")->body);
            self::assertStringNotContainsString('lavolta_page_nonce', $admin->get("/wp-admin/post.php?post=$other&action=edit")->body);
        } finally {
            $this->wp('post', 'delete', $other, '--force');
        }
    }
}
