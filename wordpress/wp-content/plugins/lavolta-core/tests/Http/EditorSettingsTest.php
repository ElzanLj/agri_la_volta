<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\PageEditingHttpTestCase;

/** What the editor of the fixed pages offers. What may be stored is in BlockContentValidationTest. */
final class EditorSettingsTest extends PageEditingHttpTestCase
{
    private function editScreen(string $key): string
    {
        $response = $this->admin->get('/wp-admin/post.php?action=edit&post=' . $this->pageId($key));
        self::assertSame(200, $response->status);
        return $response->body;
    }

    public function testTheSectionSchemaIsTheOnlyOneRegisteredByThePlugin(): void
    {
        $response = $this->admin->get('/wp-json/wp/v2/block-patterns/patterns', ['X-WP-Nonce' => $this->restNonce($this->admin)]);
        self::assertSame(200, $response->status, $response->body);
        $patterns = [];
        foreach (json_decode($response->body, true) as $pattern) {
            $patterns[$pattern['name']] = $pattern;
        }
        self::assertArrayHasKey('lavolta/section', $patterns);
        self::assertStringContainsString('"templateLock":"contentOnly"', $patterns['lavolta/section']['content']);
        foreach (array_keys($patterns) as $name) {
            self::assertStringStartsNotWith('core/', $name, 'no schema of WordPress or of wordpress.org');
        }
    }

    public function testTheEditorOfASectionPageAllowsOnlyTheBlocksOfASection(): void
    {
        $screen = $this->editScreen('around');
        // The blocks of a section, and the one of the plugin for the kind this page has (the places of "Dintorni").
        self::assertStringContainsString('"allowedBlockTypes":["core/group","core/heading","core/paragraph","core/list","core/list-item","core/image","core/buttons","core/button","lavolta/places"]', $screen);
        self::assertStringContainsString('"codeEditingEnabled":false', $screen);
        self::assertStringContainsString('"canLockBlocks":false', $screen);
        self::assertStringContainsString('unregisterFormatType', $screen);
        self::assertStringContainsString('removeEditorPanel("featured-image")', $screen);
        self::assertStringContainsString('name="lavolta_page_nonce"', $screen);
        self::assertStringNotContainsString('dalla fase 6', $screen);
        self::assertStringContainsString('lavolta/hide-section', $screen);
        self::assertStringContainsString('"Nascondi sul sito"', $screen);
        self::assertStringContainsString('.lv-section.lv-hidden', $screen);
        self::assertStringContainsString('"allowEditing":false', $screen);
    }

    public function testContactAndApartmentsHaveNoBlocksAndTheHomeHasTheMainPhoto(): void
    {
        self::assertStringContainsString('"allowedBlockTypes":[]', $this->editScreen('apartments'));
        self::assertStringContainsString('"allowedBlockTypes":["core/group","core/heading","core/paragraph","core/list","core/list-item","core/image","core/buttons","core/button"]', $this->editScreen('contact'), 'only the "Dove siamo" part');
        $home = $this->editScreen('home');
        self::assertStringNotContainsString('removeEditorPanel("featured-image")', $home);
        self::assertStringContainsString('name="_lavolta_heading"', $home);
        self::assertStringContainsString('name="_lavolta_draft"', $this->editScreen('privacy'));
        self::assertStringNotContainsString('name="_lavolta_draft"', $home);
    }

    public function testTheWelcomeGuideIsOffByDefaultAndTheTextsForGoogleAreExplained(): void
    {
        $home = $this->editScreen('home');
        // Only the starting value: if the owner opens the guide again from the menu, her choice is kept.
        self::assertStringContainsString('setDefaults("core/edit-post",{welcomeGuide:false})', $home);
        // Every field of the box under the editor says what it is for, and the explanation is linked to it.
        foreach (['_lavolta_meta_title', '_lavolta_meta_description', '_lavolta_heading'] as $name) {
            self::assertStringContainsString('id="' . $name . '-hint"', $home, $name);
            self::assertMatchesRegularExpression('/name="' . $name . '"[^>]*aria-describedby="' . $name . '-hint"/', $home, $name);
        }
        self::assertStringContainsString('(facoltativo)', $home);
    }
}
