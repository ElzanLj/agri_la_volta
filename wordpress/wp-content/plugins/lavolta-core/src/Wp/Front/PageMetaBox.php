<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Security\OriginCheck;
use LaVolta\Service\PageAdminService;
use LaVolta\Service\VideoService;
use LaVolta\Wp\Media\HomeVideos;
use LaVolta\Wp\Capability;
use LaVolta\Wp\Plugin;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * Under the editor of the fixed pages: title and description for search engines, "Bozza" on the legal pages, and the
 * main heading of the home page (whose WordPress title "Home" is never shown).
 */
final class PageMetaBox
{
    private const NONCE_FIELD = 'lavolta_page_nonce';

    public static function register(): void
    {
        add_action('add_meta_boxes_page', [self::class, 'add']);
        add_action('save_post_page', [self::class, 'save']);
    }

    public static function add(WP_Post $post): void
    {
        if (Pages::definitionFor($post->ID) !== null && current_user_can(Capability::MANAGE)) {
            add_meta_box('lavolta-page', __('Testi per Google e bozza', 'lavolta'), [self::class, 'render'], 'page', 'normal', 'high');
        }
    }

    public static function render(WP_Post $post): void
    {
        $page = Pages::definitionFor($post->ID);
        if ($page === null) {
            return;
        }
        echo '<input type="hidden" name="' . esc_attr(self::NONCE_FIELD) . '" value="' . esc_attr(wp_create_nonce(self::action($post->ID))) . '">';
        echo '<p>' . e(__('Tutti i campi qui sotto sono facoltativi e si salvano con il pulsante «Salva» della pagina.', 'lavolta')) . '</p>';
        if ($page['key'] === 'home') {
            self::field($post->ID, BlockContent::META_KICKER, __('Occhiello sopra il titolo', 'lavolta'), SectionKinds::KICKER_MAX, __('La parola piccola sopra il titolo in apertura della home. Se lo lasci vuoto, non compare.', 'lavolta'), __('Agriturismo', 'lavolta'));
            self::field($post->ID, BlockContent::META_HEADING, __('Titolo in alto nella home', 'lavolta'), PageAdminService::TITLE_MAX, __('Il titolo «Home» qui sopra non compare sul sito: in apertura compare questo. Se lo lasci vuoto, il sito usa il titolo di prima.', 'lavolta'));
        } else {
            echo '<p>' . e(__('Il titolo in alto è il titolo della pagina: se lo lasci vuoto, il sito usa il titolo di prima.', 'lavolta')) . '</p>';
        }
        if ($page['key'] === 'home') {
            self::videoFields($post->ID);
        }
        self::field($post->ID, BlockContent::META_TITLE, __('Titolo per Google', 'lavolta'), PageAdminService::META_TITLE_MAX, sprintf(__('Il titolo che Google mostra nei risultati. Consigliati al massimo %d caratteri. Se lo lasci vuoto, si usa il titolo della pagina.', 'lavolta'), PageAdminService::META_TITLE_ADVISED));
        self::field($post->ID, BlockContent::META_DESCRIPTION, __('Descrizione per Google', 'lavolta'), PageAdminService::META_DESCRIPTION_MAX, sprintf(__('Le righe sotto il titolo nei risultati di Google. Consigliati al massimo %d caratteri. Se la lasci vuota, si usa l\'inizio del «Riassunto».', 'lavolta'), PageAdminService::META_DESCRIPTION_ADVISED));
        if (in_array($page['key'], PageAdminService::DRAFT_PAGES, true)) {
            $draft = BlockContent::META_DRAFT;
            echo '<p><label><input type="checkbox" name="' . esc_attr($draft) . '" value="1"' . (BlockContent::isDraft($post->ID, $page['key']) ? ' checked' : '') . ' aria-describedby="' . esc_attr($draft) . '-hint"> '
                . e(__('Bozza: mostra sul sito l\'avviso che il testo va ancora verificato', 'lavolta')) . '</label><br>'
                . '<span class="description" id="' . esc_attr($draft) . '-hint">' . e(__('Togli la spunta solo quando il testo è stato verificato dal titolare o da un consulente.', 'lavolta')) . '</span></p>';
        }
    }

    /** Label (with «(facoltativo)»), explanation and example, then the field: the same order as in the pages of the plugin. */
    private static function field(int $id, string $name, string $label, int $max, string $hint, string $example = ''): void
    {
        echo '<p><label for="' . esc_attr($name) . '"><strong>' . e($label) . '</strong> ' . e(__('(facoltativo)', 'lavolta')) . '</label><br>'
            . '<span class="description" id="' . esc_attr($name) . '-hint">' . e($hint)
            . ($example !== '' ? ' ' . e(sprintf(__('Esempio: %s', 'lavolta'), $example)) : '') . '</span><br>'
            . '<input type="text" class="large-text" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" maxlength="' . (int) $max . '"'
            . ' value="' . e((string) get_post_meta($id, $name, true)) . '" aria-describedby="' . esc_attr($name) . '-hint"></p>';
    }

    private static function videoFields(int $id): void
    {
        try {
            $videos = (new VideoService(Plugin::app()->db()))->all();
        } catch (\Throwable $e) {
            Plugin::app()->logger->warning('Videos not listed', ['exception' => $e]);
            return;
        }
        $fields = [
            HomeVideos::META_BACKGROUND => [__('Video di sfondo in apertura', 'lavolta'), __('Gira muto dietro il titolo, solo sui computer.', 'lavolta')],
            HomeVideos::META_FULL => [__('Video completo del pulsante «Guarda il video»', 'lavolta'), __('Se non ne scegli uno, il pulsante non compare.', 'lavolta')],
        ];
        foreach ($fields as $name => [$label, $hint]) {
            $current = (int) get_post_meta($id, $name, true);
            echo '<p><label for="' . esc_attr($name) . '"><strong>' . e($label) . '</strong> ' . e(__('(facoltativo)', 'lavolta')) . '</label><br>'
                . '<span class="description" id="' . esc_attr($name) . '-hint">' . e($hint) . ' ' . e(__('I video si caricano da Sito › Foto.', 'lavolta')) . '</span><br>'
                . '<select id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" aria-describedby="' . esc_attr($name) . '-hint">'
                . '<option value="">' . e(__('Nessun video', 'lavolta')) . '</option>';
            foreach ($videos as $video) {
                echo '<option value="' . (int) $video['id'] . '"' . ($current === (int) $video['id'] ? ' selected' : '') . '>'
                    . e(sprintf(__('Video n. %1$d: %2$s', 'lavolta'), (int) $video['id'], (string) $video['label_it'])) . '</option>';
            }
            echo '</select></p>';
        }
    }

    private static function action(int $id): string
    {
        return 'lavolta_page_meta_' . $id;
    }

    /** The meta box is sent by the editor as a POST of its own, to post.php. */
    public static function save(int $id): void
    {
        $page = Pages::definitionFor($id);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below, read from the body only
        $nonce = isset($_POST[self::NONCE_FIELD]) && is_string($_POST[self::NONCE_FIELD]) ? sanitize_key(wp_unslash($_POST[self::NONCE_FIELD])) : '';
        if ($page === null || $nonce === '' || !current_user_can(Capability::MANAGE) || !current_user_can('edit_post', $id)) {
            return;
        }
        if (!wp_verify_nonce($nonce, self::action($id))
            || !OriginCheck::allowed((string) wp_unslash($_SERVER['HTTP_ORIGIN'] ?? ''), (string) wp_unslash($_SERVER['HTTP_REFERER'] ?? ''), admin_url())) {
            Plugin::app()->logger->warning('CSRF check failed');
            return;
        }
        $fields = [BlockContent::META_TITLE => PageAdminService::META_TITLE_MAX, BlockContent::META_DESCRIPTION => PageAdminService::META_DESCRIPTION_MAX];
        if ($page['key'] === 'home') {
            $fields[BlockContent::META_HEADING] = PageAdminService::TITLE_MAX;
            $fields[BlockContent::META_KICKER] = SectionKinds::KICKER_MAX;
        }
        foreach ($fields as $name => $max) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- plain text, escaped on output
            $value = isset($_POST[$name]) && is_string($_POST[$name]) ? wp_unslash($_POST[$name]) : null;
            if ($value === null) {
                continue;
            }
            // Plain text, kept as written ("<" included): it is encoded wherever it is printed.
            $value = trim((string) preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', wp_check_invalid_utf8($value)));
            if (mb_strlen($value) <= $max && $value !== (string) get_post_meta($id, $name, true)) {
                update_post_meta($id, $name, wp_slash($value));
            }
        }
        if ($page['key'] === 'home') {
            foreach ([HomeVideos::META_BACKGROUND, HomeVideos::META_FULL] as $name) {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above
                $value = isset($_POST[$name]) && is_string($_POST[$name]) ? (int) $_POST[$name] : null;
                if ($value === null) {
                    continue;
                }
                if ($value === 0) {
                    delete_post_meta($id, $name);
                } elseif ((new VideoService(Plugin::app()->db()))->find($value) !== null) {
                    update_post_meta($id, $name, (string) $value);
                }
            }
        }
        if (in_array($page['key'], PageAdminService::DRAFT_PAGES, true)) {
            $draft = !empty($_POST[BlockContent::META_DRAFT]); // phpcs:ignore WordPress.Security.NonceVerification.Missing
            if ($draft !== BlockContent::isDraft($id, $page['key'])) {
                update_post_meta($id, BlockContent::META_DRAFT, $draft ? '1' : '0');
            }
        }
    }
}
