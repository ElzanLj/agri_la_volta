<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

use LaVolta\Site\Routes;

/**
 * The 14 pages of the test site written straight into the database, with blocks built here as the editor saves them.
 * The pages (texts, meta, photograph) are kept before a test and put back after it.
 */
trait PageFixtures
{
    private const PAGE_META = "'_lavolta_meta_title', '_lavolta_meta_description', '_lavolta_draft', '_lavolta_heading', '_lavolta_kicker', '_lavolta_seed_hash', '_lavolta_content_version', '_thumbnail_id'";

    /** @var list<array<string, mixed>> */
    private array $keptPosts = [];
    /** @var list<array<string, mixed>> */
    private array $keptMeta = [];

    protected function keepPages(): void
    {
        $ids = implode(',', $this->pageIds());
        $this->keptPosts = $this->db->query("SELECT ID, post_title, post_content, post_excerpt, post_modified, post_modified_gmt FROM {{_}}posts WHERE ID IN ($ids)")->fetchAll();
        $this->keptMeta = $this->db->query("SELECT post_id, meta_key, meta_value FROM {{_}}postmeta WHERE post_id IN ($ids) AND meta_key IN (" . self::PAGE_META . ')')->fetchAll();
    }

    protected function restorePages(): void
    {
        $ids = implode(',', $this->pageIds());
        foreach ($this->keptPosts as $p) {
            $this->db->prepare('UPDATE {{_}}posts SET post_title = ?, post_content = ?, post_excerpt = ?, post_modified = ?, post_modified_gmt = ? WHERE ID = ?')
                ->execute([$p['post_title'], $p['post_content'], $p['post_excerpt'], $p['post_modified'], $p['post_modified_gmt'], $p['ID']]);
        }
        $this->db->exec("DELETE FROM {{_}}postmeta WHERE post_id IN ($ids) AND meta_key IN (" . self::PAGE_META . ')');
        foreach ($this->keptMeta as $m) {
            $this->db->prepare('INSERT INTO {{_}}postmeta (post_id, meta_key, meta_value) VALUES (?, ?, ?)')->execute([$m['post_id'], $m['meta_key'], $m['meta_value']]);
        }
        $this->db->exec("DELETE FROM {{_}}posts WHERE post_type = 'revision' AND post_parent IN ($ids)");
        $this->db->exec("DELETE FROM {{_}}options WHERE option_name = 'lavolta_test_read_tables'");
        $this->db->exec("INSERT INTO {{_}}options (option_name, option_value, autoload) VALUES ('lavolta_sections_hidden_mark', '1', 'yes') ON DUPLICATE KEY UPDATE option_value = '1'");
        $this->db->exec("INSERT INTO {{_}}options (option_name, option_value, autoload) VALUES ('lavolta_content_converted', '1', 'yes') ON DUPLICATE KEY UPDATE option_value = '1'");
        $this->db->exec("INSERT INTO {{_}}options (option_name, option_value, autoload) VALUES ('lavolta_content_seeded', '1', 'yes') ON DUPLICATE KEY UPDATE option_value = '1'");
    }

    /** @return array<string, int> "key|locale" => id */
    protected function pageIds(): array
    {
        $rows = $this->db->query("SELECT k.post_id, CONCAT(k.meta_value, '|', l.meta_value) AS name FROM {{_}}postmeta k
            JOIN {{_}}postmeta l ON l.post_id = k.post_id AND l.meta_key = '_lavolta_locale' WHERE k.meta_key = '_lavolta_page_key' ORDER BY k.post_id DESC")->fetchAll();
        $ids = [];
        foreach ($rows as $row) {
            $ids[$row['name']] = (int) $row['post_id'];
        }
        return $ids;
    }

    protected function pageId(string $key, string $locale = 'it'): int
    {
        return $this->pageIds()["$key|$locale"];
    }

    /** Every page as when it was created, with nothing written by the owner; still marked as copied. */
    protected function emptyPages(): void
    {
        $ids = implode(',', $this->pageIds());
        $this->db->exec("UPDATE {{_}}posts SET post_content = '', post_excerpt = '' WHERE ID IN ($ids)");
        $this->db->exec("DELETE FROM {{_}}postmeta WHERE post_id IN ($ids) AND meta_key IN (" . self::PAGE_META . ')');
        foreach ($this->pageIds() as $id) {
            $this->db->prepare("INSERT INTO {{_}}postmeta (post_id, meta_key, meta_value) VALUES (?, '_lavolta_content_version', '1')")->execute([$id]);
        }
        $titles = [
            'it' => ['home' => 'Home', 'farm' => 'L’agriturismo', 'apartments' => 'Appartamenti', 'around' => 'Dintorni', 'contact' => 'Contatti', 'privacy' => 'Informativa sulla privacy', 'cookies' => 'Cookie'],
            'en' => ['home' => 'Home', 'farm' => 'The farm', 'apartments' => 'Apartments', 'around' => 'Around us', 'contact' => 'Contact', 'privacy' => 'Privacy notice', 'cookies' => 'Cookies'],
        ];
        foreach (['it', 'en'] as $locale) {
            $texts = require dirname(__DIR__, 3) . "/content/$locale.php";
            foreach ($titles[$locale] as $key => $unused) {
                $this->setPage($key, $locale, ['post_title' => $texts[$key === 'home' ? 'nav.home' : "$key.title"]]);
            }
        }
    }

    /** As emptyPages(), and waiting for the conversion of the tables. */
    protected function unconvertPages(): void
    {
        $this->emptyPages();
        $this->db->exec("DELETE FROM {{_}}postmeta WHERE meta_key = '_lavolta_content_version'");
        $this->db->exec("DELETE FROM {{_}}options WHERE option_name = 'lavolta_content_converted'");
    }

    /** @param array<string, string> $fields post_title, post_excerpt, post_content; anything else is a meta key */
    protected function setPage(string $key, string $locale, array $fields): void
    {
        $id = $this->pageId($key, $locale);
        foreach ($fields as $name => $value) {
            if (str_starts_with($name, 'post_')) {
                $this->db->prepare("UPDATE {{_}}posts SET `$name` = ? WHERE ID = ?")->execute([$value, $id]);
                continue;
            }
            $this->db->prepare('DELETE FROM {{_}}postmeta WHERE post_id = ? AND meta_key = ?')->execute([$id, $name]);
            $this->db->prepare('INSERT INTO {{_}}postmeta (post_id, meta_key, meta_value) VALUES (?, ?, ?)')->execute([$id, $name, $value]);
        }
    }

    /**
     * One section as the editor saves it. Texts are plain (they are encoded here).
     *
     * @param array{body?: list<string>, list?: list<string>, image?: int, link?: array{string, string}, hidden?: bool, wpHidden?: bool} $parts
     */
    protected static function sectionBlock(string $title, array $parts = []): string
    {
        $h = static fn (string $text): string => str_replace("\n", '<br>', htmlspecialchars($text, ENT_NOQUOTES));
        $html = '<!-- wp:heading --><h2 class="wp-block-heading">' . $h($title) . '</h2><!-- /wp:heading -->';
        foreach ($parts['body'] ?? [] as $paragraph) {
            $html .= '<!-- wp:paragraph --><p>' . $h($paragraph) . '</p><!-- /wp:paragraph -->';
        }
        if (($parts['list'] ?? []) !== []) {
            $html .= '<!-- wp:list --><ul class="wp-block-list">';
            foreach ($parts['list'] as $item) {
                $html .= '<!-- wp:list-item --><li>' . $h($item) . '</li><!-- /wp:list-item -->';
            }
            $html .= '</ul><!-- /wp:list -->';
        }
        if (($parts['image'] ?? 0) > 0) {
            $html .= '<!-- wp:image {"id":' . $parts['image'] . '} --><figure class="wp-block-image"><img src="x.jpg" alt="Alt scritto nel blocco"/></figure><!-- /wp:image -->';
        }
        if (isset($parts['link'])) {
            $html .= '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="'
                . htmlspecialchars($parts['link'][0], ENT_QUOTES) . '">' . $h($parts['link'][1]) . '</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
        }
        $class = 'lv-section' . (empty($parts['hidden']) ? '' : ' lv-hidden'); // the switch of the plugin
        $meta = empty($parts['wpHidden']) ? '' : ',"metadata":{"blockVisibility":false}'; // the "Hide" of WordPress
        return '<!-- wp:group {"templateLock":"contentOnly","className":"' . $class . '"' . $meta . '} --><div class="wp-block-group ' . $class . '">' . $html . '</div><!-- /wp:group -->';
    }

    /** The attachment the upload made for a photograph. */
    protected function attachmentOf(int $media): int
    {
        return (int) $this->scalar('SELECT attachment_id FROM {{media}} WHERE id = ?', [$media]);
    }

    /** @return list<string> the 14 public addresses */
    protected static function publicPagePaths(): array
    {
        $paths = [];
        foreach (['home', 'farm', 'apartments', 'around', 'contact', 'privacy', 'cookies'] as $key) {
            foreach (['it', 'en'] as $locale) {
                $paths[] = Routes::path($key, $locale);
            }
        }
        return $paths;
    }
}
