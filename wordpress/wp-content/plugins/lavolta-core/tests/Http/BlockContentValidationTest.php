<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\PageEditingHttpTestCase;

/** The rules of the pages on every way of saving: what breaks one is refused with a message in Italian and not stored. */
final class BlockContentValidationTest extends PageEditingHttpTestCase
{
    /** @return array<string, array{string, string}> */
    public static function refusedContents(): array
    {
        $s = static fn (string $title, array $parts = []): string => self::sectionBlock($title, $parts);
        $with = static fn (string $extra): string => str_replace('</div><!-- /wp:group -->', $extra . '</div><!-- /wp:group -->', $s('Titolo', ['body' => ['x']]));
        $paragraph = '<!-- wp:paragraph --><p>fuori</p><!-- /wp:paragraph -->';
        return [
            'a block outside the sections' => [$paragraph, 'dentro una sezione'],
            'a group that is not a section' => ['<!-- wp:group --><div class="wp-block-group">' . $paragraph . '</div><!-- /wp:group -->', 'dentro una sezione'],
            'plain HTML' => ['<p>testo libero</p>', 'dentro una sezione'],
            'custom HTML inside' => [$with('<!-- wp:html --><script>alert(1)</script><!-- /wp:html -->'), 'blocco non ammesso'],
            'a group inside' => [$with('<!-- wp:group --><div class="wp-block-group"></div><!-- /wp:group -->'), 'blocco non ammesso'],
            'two titles' => [$with('<!-- wp:heading --><h2 class="wp-block-heading">Due</h2><!-- /wp:heading -->'), 'più di un titolo'],
            'a level 3 title' => [str_replace(['<!-- wp:heading -->', 'h2'], ['<!-- wp:heading {"level":3} -->', 'h3'], $s('Titolo', ['body' => ['x']])), 'livello 2'],
            'two buttons' => [$s('Titolo', ['body' => ['x'], 'link' => ['https://a.test', 'A']]) === '' ? '' : str_replace('</div><!-- /wp:buttons -->', '<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link" href="https://b.test">B</a></div><!-- /wp:button --></div><!-- /wp:buttons -->', $s('Titolo', ['body' => ['x'], 'link' => ['https://a.test', 'A']])), 'Al massimo una foto e un pulsante'],
            'hidden on some screens only' => [str_replace('"className":"lv-section"', '"className":"lv-section","metadata":{"blockVisibility":{"viewport":{"mobile":false}}}', $s('Titolo', ['body' => ['x']])), 'non per singoli schermi'],
            'no title' => [$s('', ['body' => ['x']]), 'bisogno di un titolo'],
            'nothing to show' => [$s('Titolo'), 'un testo o di una foto'],
            'a proposal shown' => [$s('[DA SCRIVERE] Storia', ['body' => ['x']]), 'Il titolo contiene ancora'],
            'title too long' => [$s(str_repeat('a', 121), ['body' => ['x']]), '120 caratteri'],
            'text too long' => [$s('Titolo', ['body' => [str_repeat('a', 5001)]]), '5000 caratteri'],
            'link text too long' => [$s('Titolo', ['body' => ['x'], 'link' => ['https://a.test', str_repeat('a', 61)]]), '60 caratteri'],
            'link not https' => [$s('Titolo', ['body' => ['x'], 'link' => ['http://a.test', 'A']]), 'https://'],
            'script address' => [$s('Titolo', ['body' => ['x'], 'link' => ['javascript:alert(1)', 'A']]), 'https://'],
            'link without text' => [$s('Titolo', ['body' => ['x'], 'link' => ['https://a.test', '']]), 'sia del testo sia dell'],
            'link without address' => [$s('Titolo', ['body' => ['x'], 'link' => ['', 'A']]), 'sia del testo sia dell'],
            'a photo from elsewhere' => [$with('<!-- wp:image --><figure class="wp-block-image"><img src="https://example.test/x.jpg" alt=""/></figure><!-- /wp:image -->'), 'libreria del sito'],
            'too many sections' => [str_repeat($s('Titolo', ['body' => ['x']]), 31), 'al massimo 30 sezioni'],
        ];
    }

    /** @dataProvider refusedContents */
    public function testABrokenRuleIsRefusedAndNothingIsStored(string $content, string $expected): void
    {
        $before = $this->snapshot();
        $message = $this->refusal($this->savePage('around', ['content' => $content]));
        self::assertStringContainsString($expected, $message);
        $this->assertDatabaseUnchanged($before, 'nothing was saved');
    }

    public function testWhatIsAllowedIsSaved(): void
    {
        $empty = '<!-- wp:image --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->';
        $content = str_replace('</div><!-- /wp:group -->', $empty . '</div><!-- /wp:group -->', self::sectionBlock('Titolo', ['body' => [str_repeat('a', 5000)]]))
            . self::sectionBlock('', ['hidden' => true])
            . str_repeat(self::sectionBlock('Altra', ['list' => ['uno'], 'link' => ['https://a.test', str_repeat('z', 60)]]), 28);
        self::assertSame(200, $this->savePage('around', ['content' => $content])->status);
    }

    public function testTheHideOfWordPressUsedByHandStillHidesASection(): void
    {
        $content = self::sectionBlock('Nascosta a mano', ['body' => ['Testo da non pubblicare'], 'wpHidden' => true]) . self::sectionBlock('In vista', ['body' => ['x']]);
        self::assertSame(200, $this->savePage('around', ['content' => $content])->status);
        $body = $this->visit('/dintorni');
        self::assertStringContainsString('In vista', $body);
        self::assertStringNotContainsString('Nascosta a mano', $body);
        self::assertStringNotContainsString('da non pubblicare', $body);
    }

    public function testTheSwitchOfThePluginHidesASectionAndTheSavedSectionIsNamedAfterItsTitle(): void
    {
        $content = self::sectionBlock('[DA VERIFICARE] Terme', ['body' => ['x'], 'hidden' => true]) . self::sectionBlock('Castelli & rocche', ['body' => ['y']]);
        self::assertSame(200, $this->savePage('around', ['content' => $content])->status);
        $names = array_map(static fn (string $json): string => json_decode($json, true)['metadata']['name'], $this->groupAttributes('around'));
        self::assertSame(['[DA VERIFICARE] Terme', 'Castelli & rocche'], $names);
        self::assertStringNotContainsString('Terme', $this->visit('/dintorni'));

        // Renamed: the name follows the title at the next save.
        self::assertSame(200, $this->savePage('around', ['content' => str_replace('>[DA VERIFICARE] Terme<', '>Le terme<', $this->content('around'))])->status);
        self::assertStringContainsString('"name":"Le terme"', $this->content('around'));
    }

    /** @return list<string> the attributes of the sections as stored */
    private function groupAttributes(string $key): array
    {
        preg_match_all('/<!-- wp:group (\{.*?\}) -->/', $this->content($key), $matches);
        return $matches[1];
    }

    public function testContactAndApartmentsTakeNoSections(): void
    {
        foreach (['contact', 'apartments'] as $key) {
            $message = $this->refusal($this->savePage($key, ['content' => self::sectionBlock('Titolo', ['body' => ['x']])]));
            // The contact page has only its "Dove siamo" part; the page of the apartments has none.
            self::assertStringContainsString($key === 'contact' ? 'non è ammesso' : 'non ha sezioni', $message);
            self::assertSame('', $this->content($key));
        }
    }

    public function testTitleIntroductionAndMainPhotoHaveTheirRules(): void
    {
        $before = $this->snapshot();
        self::assertStringContainsString('120 caratteri', $this->refusal($this->savePage('around', ['title' => str_repeat('a', 121)])));
        self::assertStringContainsString('1000 caratteri', $this->refusal($this->savePage('around', ['excerpt' => str_repeat('a', 1001)])));
        self::assertStringContainsString('solo nella home', $this->refusal($this->savePage('around', ['featured_media' => 1])));
        self::assertStringContainsString('Foto non trovata', $this->refusal($this->savePage('home', ['featured_media' => 999999])));
        $this->assertDatabaseUnchanged($before, 'nothing was saved');
    }

    public function testAnotherWayOfSavingKeepsTheContentThatWasThere(): void
    {
        $before = $this->content('around');
        // The quick edit and the classic editor send post.php: the title is taken, a content breaking a rule is not.
        $id = $this->pageId('around');
        $screen = $this->admin->get("/wp-admin/post.php?post=$id&action=edit");
        $form = \LaVolta\Tests\Support\Http\Form::find($screen->body, 'post_ID');
        self::assertNotNull($form);
        $response = $this->admin->post('/wp-admin/post.php', [
            '_wpnonce' => $form->fields['_wpnonce'],
            'action' => 'editpost', 'post_ID' => (string) $id, 'post_type' => 'page', 'post_title' => 'Cosa vedere',
            'content' => '<script>alert(1)</script>', 'post_status' => 'publish',
        ]);
        self::assertSame(302, $response->status, $response->body);
        self::assertSame($before, $this->content('around'));
        self::assertSame('Cosa vedere', $this->scalar('SELECT post_title FROM {{_}}posts WHERE ID = ?', [$id]));
    }

    public function testEveryChangeIsInTheHistory(): void
    {
        $this->savePage('around', ['title' => 'Cosa vedere']);
        $this->saveMetaBox('around', ['_lavolta_meta_title' => 'Per Google'], 'en');
        self::assertSame(1, $this->countRows('audit_log', "entity_type = 'page' AND summary = 'Pagina Dintorni modificata'"));
        self::assertSame(1, $this->countRows('audit_log', "entity_type = 'page' AND summary = 'Pagina Dintorni (inglese) modificata'"));
    }

    public function testTheMetaBoxNeedsItsNonceAndTheSiteAsOrigin(): void
    {
        $this->saveMetaBox('around', ['_lavolta_meta_title' => 'Intruso'], 'it', ['Origin' => 'https://altro.example.test']);
        $this->saveMetaBox('around', ['_lavolta_meta_title' => 'Intruso', 'lavolta_page_nonce' => 'abcdef1234']);
        $this->saveMetaBox('around', ['_lavolta_meta_title' => str_repeat('a', 121)]);
        self::assertStringNotContainsString('Intruso', $this->visit('/dintorni'));
        self::assertSame(0, (int) $this->scalar("SELECT COUNT(*) FROM {{_}}postmeta WHERE meta_key = '_lavolta_meta_title' AND post_id = ?", [$this->pageId('around')]));
    }

    /** Even written by a user with "unfiltered_html", or straight into the database: none of it reaches the public. */
    public function testMarkupAndScriptsSavedInTheBlocksNeverReachThePublic(): void
    {
        $nasty = '<img src=x onerror=alert(1)><script>alert(2)</script><style>body{}</style><iframe src="https://evil.test"></iframe>';
        $content = str_replace(
            ['TITLE', 'BODY', 'ITEM', 'BUTTON'],
            [$nasty . 'Titolo', $nasty . 'Corpo &lt;b&gt;', $nasty . 'voce', $nasty . 'vai'],
            self::sectionBlock('TITLE', ['body' => ['BODY'], 'list' => ['ITEM'], 'link' => ['https://a.test/"><script>', 'BUTTON']]),
        );
        $response = $this->savePage('around', ['content' => $content, 'title' => 'Vedere <script>alert(3)</script>', 'excerpt' => '<script>alert(4)</script>Intro']);
        if ($response->status !== 200) {
            // The address with quotes is refused by the rules: store the rest as a database would hold it.
            $this->setPage('around', 'it', ['post_content' => $content, 'post_title' => 'Vedere <script>alert(3)</script>', 'post_excerpt' => '<script>alert(4)</script>Intro']);
        }
        $this->setPage('around', 'it', ['_lavolta_meta_title' => '"><script>alert(5)</script>', '_lavolta_meta_description' => '"><script>alert(6)</script>']);

        $id = $this->pageId('around');
        foreach (['/dintorni', '/?p=' . $id, '/?page_id=' . $id . '&embed=true', '/feed/', '/dintorni/feed/', '/?s=Titolo', '/sitemap.xml', '/wp-json/wp/v2/pages/' . $id] as $path) {
            $body = $this->client()->get($path)->body;
            foreach (['onerror=alert', '<script>alert', 'evil.test', '<iframe src="https://evil', '<style>body{}'] as $needle) {
                self::assertStringNotContainsString($needle, $body, "$path: $needle");
            }
        }
        $page = $this->visit('/dintorni');
        self::assertStringContainsString('Corpo &lt;b&gt;', $page, 'text written as text is shown as text');
        self::assertStringContainsString('voce', $page);
    }
}
