<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use WP_Post;

defined('ABSPATH') || exit;

/**
 * The editor of the 14 fixed pages: only the schema "Sezione" (lavolta/section) and its blocks, introduction in the
 * excerpt, main photograph on the home page only, no code editor, no text formats. It is comfort for the owner: what
 * is saved is checked by BlockRules, and what is shown is read by BlockContent.
 */
final class EditorSettings
{
    public const PATTERN = 'lavolta/section';

    private const BLOCKS = ['core/group', 'core/heading', 'core/paragraph', 'core/list', 'core/list-item', 'core/image', 'core/buttons', 'core/button'];

    /** The block of the plugin each kind of section holds. */
    private const KIND_BLOCKS = ['gallery' => Blocks::PHOTOS, 'services' => Blocks::SERVICES, 'places' => Blocks::PLACES];

    public static function register(): void
    {
        add_action('init', [self::class, 'registerSchema']);
        add_action('after_setup_theme', [self::class, 'support'], 20);
        add_filter('allowed_block_types_all', [self::class, 'allowedBlocks'], 100, 2);
        add_filter('block_editor_settings_all', [self::class, 'settings'], 100, 2);
        add_action('enqueue_block_editor_assets', [self::class, 'script']);
        add_action('enqueue_block_assets', [self::class, 'style']); // inside the frame of the editor too
        // Schemas are those of the site: none is downloaded from wordpress.org.
        add_filter('should_load_remote_block_patterns', '__return_false');
    }

    /** The empty section the owner inserts. Also used by the tests. */
    public static function emptySection(): string
    {
        return '<!-- wp:group {"templateLock":"contentOnly","className":"' . BlockContent::SECTION_CLASS . '"} -->'
            . '<div class="wp-block-group ' . BlockContent::SECTION_CLASS . '">'
            . '<!-- wp:heading --><h2 class="wp-block-heading"></h2><!-- /wp:heading -->'
            . '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->'
            . '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li></li><!-- /wp:list-item --></ul><!-- /wp:list -->'
            . '<!-- wp:image --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->'
            . '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button"></a></div><!-- /wp:button --></div><!-- /wp:buttons -->'
            . '</div><!-- /wp:group -->';
    }

    public static function registerSchema(): void
    {
        add_post_type_support('page', 'excerpt'); // the introduction of a page
        register_block_pattern_category('lavolta', ['label' => __('La Volta', 'lavolta')]);
        register_block_pattern(self::PATTERN, [
            'title' => __('Sezione', 'lavolta'),
            'description' => __('Una sezione della pagina: titolo, testo, elenco, una foto e un link. Ciò che lasci vuoto non compare.', 'lavolta'),
            'categories' => ['lavolta'],
            'postTypes' => ['page'],
            'content' => self::emptySection(),
        ]);
        foreach (self::kindTitles() as $kind => [$title, $description]) {
            register_block_pattern(self::PATTERN . '-' . $kind, [
                'title' => $title,
                'description' => $description,
                'categories' => ['lavolta'],
                'postTypes' => ['page'],
                'content' => SectionMarkup::build($kind),
            ]);
        }
    }

    /** @return array<string, array{string, string}> kind => name and where it goes */
    private static function kindTitles(): array
    {
        return [
            'welcome' => [__('Home: Benvenuti', 'lavolta'), __('Titolo, parola di sfondo e testo. Solo nella home.', 'lavolta')],
            'gallery' => [__('Home: Galleria foto', 'lavolta'), __('Le foto che scorrono. Solo nella home.', 'lavolta')],
            'apartments' => [__('Home: Appartamenti', 'lavolta'), __('Titolo e testo; le schede vengono da Appartamenti. Solo nella home, una volta.', 'lavolta')],
            'services' => [__('Home: Servizi', 'lavolta'), __('Elenco dei servizi. Solo nella home.', 'lavolta')],
            'band' => [__('Home: fascia con foto', 'lavolta'), __('Occhiello, titolo, testo, link e foto a tutta larghezza.', 'lavolta')],
            'feature' => [__('Foto grande con testo', 'lavolta'), __('Nella home e nella pagina della storia (per esempio la piscina).', 'lavolta')],
            'mosaic' => [__('Home: tre riquadri', 'lavolta'), __('Tre riquadri con foto; uno mostra il cellulare delle Impostazioni.', 'lavolta')],
            'where' => [__('Contatti: Dove siamo', 'lavolta'), __('Titolo della parte con indirizzo e mappa. Solo nella pagina Contatti.', 'lavolta')],
            'places' => [__('Dintorni: luoghi', 'lavolta'), __('Foto di apertura e luoghi da vedere. Solo nella pagina Dintorni.', 'lavolta')],
        ];
    }

    public static function support(): void
    {
        remove_theme_support('core-block-patterns');
        add_theme_support('post-thumbnails', ['page']);
    }

    /**
     * @param bool|array<string> $allowed
     * @return bool|array<string>
     */
    public static function allowedBlocks($allowed, object $context)
    {
        $page = self::page($context->post ?? null);
        if ($page === null) {
            return $allowed;
        }
        $kinds = SectionKinds::PAGES[$page['key']] ?? [];
        return $kinds === [] ? [] : [...self::BLOCKS, ...array_values(array_intersect_key(self::KIND_BLOCKS, array_flip($kinds)))];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function settings(array $settings, object $context): array
    {
        if (self::page($context->post ?? null) !== null) {
            $settings['codeEditingEnabled'] = false;
            $settings['canLockBlocks'] = false;
            // No "Hide" of WordPress, which takes the block away from the editor: sections have "Nascondi sul sito".
            $settings['__experimentalFeatures']['blockVisibility']['allowEditing'] = false;
        }
        return $settings;
    }

    /** In the editor of the fixed pages only: no bold, italic or link in a text, and how the page is written. */
    public static function script(): void
    {
        $page = self::page(get_post());
        if ($page === null) {
            return;
        }
        $order = [
            'home' => __('Ordine consigliato: Benvenuti, Galleria, Appartamenti, Servizi, fascia con foto, piscina, tre riquadri. Gli schemi sono nella categoria «La Volta».', 'lavolta'),
            'around' => __('Usa lo schema «Dintorni: luoghi»: i luoghi si aggiungono con il pulsante «Aggiungi».', 'lavolta'),
            'contact' => __('Qui c\'è lo schema «Contatti: Dove siamo»: il suo titolo compare anche nella home.', 'lavolta'),
        ];
        $notes = [
            isset(SectionKinds::PAGES[$page['key']])
                ? __('Il testo della pagina si scrive a sezioni: per aggiungerne una, inserisci lo schema «Sezione». L\'introduzione è il «Riassunto» nella colonna a destra. Per nascondere una sezione selezionala e accendi «Nascondi sul sito» nella colonna a destra: qui la vedi ancora, attenuata.', 'lavolta')
                : __('Questa pagina non ha sezioni: scrivi il titolo, il «Riassunto» (è l\'introduzione) e i testi per Google in fondo.', 'lavolta'),
            ...(isset($order[$page['key']]) ? [$order[$page['key']]] : []),
            __('La descrizione letta da chi non vede la foto è quella scritta in Sito › Foto: il testo alternativo scritto qui non viene usato.', 'lavolta'),
        ];
        // The welcome guide of WordPress (about blocks and tools the owner cannot use here) is off unless the owner opens it
        // again from the menu of the editor: only the default changes, a choice the owner made is kept. It runs after
        // the editor has set its own defaults (window._wpLoadBlockEditor, defined by WordPress before the page is ready).
        $script = 'wp.domReady(function(){'
            . '(window._wpLoadBlockEditor||Promise.resolve()).then(function(){'
            . 'wp.data.dispatch("core/preferences").setDefaults("core/edit-post",{welcomeGuide:false});});'
            . 'wp.data.select("core/rich-text").getFormatTypes().forEach(function(t){wp.richText.unregisterFormatType(t.name);});'
            . (in_array($page['key'], BlockContent::HERO_PAGES, true) ? '' : 'wp.data.dispatch("core/editor").removeEditorPanel("featured-image");')
            . wp_json_encode($notes) . '.forEach(function(text,i){wp.data.dispatch("core/notices").createNotice("info",text,{id:"lavolta-"+i,isDismissible:true});});'
            . self::sectionScript()
            . '});';
        wp_register_script('lavolta-page-editor', false, ['wp-dom-ready', 'wp-data', 'wp-preferences', 'wp-rich-text', 'wp-format-library', 'wp-editor', 'wp-notices', 'wp-hooks', 'wp-compose', 'wp-element', 'wp-block-editor', 'wp-components'], false, true);
        wp_enqueue_script('lavolta-page-editor');
        wp_add_inline_script('lavolta-page-editor', $script);
    }

    /** A hidden section stays in the editor, faded and labelled. */
    public static function style(): void
    {
        if (!is_admin() || self::page(get_post()) === null) {
            return;
        }
        $label = str_replace(['\\', '"', '<', "\n"], ['\\\\', '\\"', '', ' '], __('Nascosta sul sito', 'lavolta'));
        wp_register_style('lavolta-page-editor', false, [], '1');
        wp_enqueue_style('lavolta-page-editor');
        wp_add_inline_style('lavolta-page-editor', '.lv-section.lv-hidden > :not(.block-list-appender){opacity:.5}'
            . '.lv-section.lv-hidden{outline:2px dashed #757575;outline-offset:4px}'
            . '.lv-section.lv-hidden::before{content:"' . $label . '";display:inline-block;background:#1e1e1e;color:#fff;font:600 12px/1.8 sans-serif;padding:0 8px;border-radius:2px}');
    }

    /**
     * The switch "Nascondi sul sito" of a section, and its title as its name in the list of blocks (the server writes
     * the same name when the page is saved).
     */
    private static function sectionScript(): string
    {
        $texts = wp_json_encode([
            'section' => __('Sezione', 'lavolta'),
            'hide' => __('Nascondi sul sito', 'lavolta'),
            'help' => __('La sezione resta qui nell\'editor, ma i visitatori non la vedono.', 'lavolta'),
        ]);
        return 'var T=' . $texts . ';'
            . 'var has=function(a,c){return (a.className||"").split(/\s+/).indexOf(c)>=0;};'
            . 'var Edit=wp.compose.createHigherOrderComponent(function(Block){return function(props){'
            . 'var el=wp.element.createElement,a=props.attributes;'
            . 'if(props.name!=="core/group"||!has(a,"lv-section")){return el(Block,props);}'
            . 'return el(wp.element.Fragment,null,el(Block,props),el(wp.blockEditor.InspectorControls,{group:"content"},el(wp.components.PanelBody,{title:T.section},'
            . 'el(wp.components.ToggleControl,{__nextHasNoMarginBottom:true,label:T.hide,help:T.help,checked:has(a,"lv-hidden"),onChange:function(on){'
            . 'var list=(a.className||"").split(/\s+/).filter(function(c){return c&&c!=="lv-hidden";});if(on){list.push("lv-hidden");}'
            . 'props.setAttributes({className:list.join(" ")});}}))));};},"lavoltaHideSection");'
            . 'wp.hooks.addFilter("editor.BlockEdit","lavolta/hide-section",Edit);'
            . 'var title=function(b){var h=b.innerBlocks.filter(function(i){return i.name==="core/heading";})[0];'
            . 'var html=String((h&&h.attributes.content)||"").replace(/<br[^>]*>/g," ");'
            . 'return new DOMParser().parseFromString(html,"text/html").body.textContent.replace(/\s+/g," ").trim();};'
            . 'var name=function(){wp.data.select("core/block-editor").getBlocks().forEach(function(b){'
            . 'if(b.name!=="core/group"||!has(b.attributes,"lv-section")){return;}'
            . 'var n=title(b)||T.section,m=b.attributes.metadata||{};if(m.name===n){return;}'
            . 'var d=wp.data.dispatch("core/block-editor");d.__unstableMarkNextChangeAsNotPersistent();'
            . 'd.updateBlockAttributes(b.clientId,{metadata:Object.assign({},m,{name:n})});});};'
            . 'wp.data.subscribe(name);name();';
    }

    /** @return array{key: string, locale: string, slug: string, parent: ?string, title: string}|null */
    private static function page(mixed $post): ?array
    {
        return $post instanceof WP_Post ? Pages::definitionFor($post->ID) : null;
    }
}
