<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin;

use LaVolta\Wp\Capability;
use WP_Admin_Bar;
use WP_Screen;

defined('ABSPATH') || exit;

/**
 * A simpler WordPress for the owner (decision D1 of phase WP 9): the screens he does not need leave the menu and
 * the bar at the top, the Dashboard opens Gestione › Oggi, "Add page" (whose pages would answer 404) leads to
 * Sito › Pagine. Only menus, bar items and notices are hidden: no capability is taken away and every screen
 * still opens from its address and from Sistema › WordPress, where a switch brings the full menu back
 * (user meta FULL_META = '1'). A user without lavolta_manage sees WordPress as it is. The login form is the
 * farm's for everybody.
 */
final class Simplify
{
    /** User meta: '1' when the owner asked for the full menu of WordPress. */
    public const FULL_META = 'lavolta_wp_full';

    /** Menus of WordPress that leave the side bar; each one is linked from Sistema › WordPress or from a page of the plugin. */
    private const HIDDEN_MENUS = [
        'index.php', 'edit.php?post_type=page', 'upload.php', 'themes.php', 'plugins.php', 'users.php', 'tools.php', 'options-general.php',
    ];

    /** Items of the bar at the top that lead where the owner has nothing to do. */
    private const HIDDEN_BAR_ITEMS = ['wp-logo', 'new-content', 'comments', 'updates'];

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'hideMenus'], 999);
        add_action('load-index.php', [self::class, 'leaveDashboard']);
        add_action('load-post-new.php', [self::class, 'noNewPage']);
        add_action('load-edit.php', [self::class, 'simplerPageList']);
        add_action('load-upload.php', [self::class, 'photosNotice']);
        add_action('load-profile.php', [self::class, 'simplerProfile']);
        add_action('current_screen', [self::class, 'quietPluginScreens']);
        add_action('admin_bar_menu', [self::class, 'adminBar'], 999);

        add_filter('login_headerurl', static fn (): string => home_url('/'));
        add_filter('login_headertext', static fn (): string => esc_html(get_bloginfo('name')));
        add_filter('login_display_language_dropdown', '__return_false');
    }

    /** True for the owner with the simple menu (the default). */
    public static function active(): bool
    {
        $userId = get_current_user_id();
        return $userId > 0 && current_user_can(Capability::MANAGE) && !self::fullMenu($userId);
    }

    public static function fullMenu(int $userId): bool
    {
        return get_user_meta($userId, self::FULL_META, true) === '1';
    }

    public static function hideMenus(): void
    {
        if (!self::active()) {
            return;
        }
        foreach (self::HIDDEN_MENUS as $menu) {
            remove_menu_page($menu);
        }
    }

    /** The Dashboard of WordPress has nothing for the farm: Gestione › Oggi does. */
    public static function leaveDashboard(): void
    {
        if (self::active()) {
            wp_safe_redirect(AdminUrl::page(), 302);
            exit;
        }
    }

    /** A new page would answer 404 (the site has fixed pages): nothing is created, Sito › Pagine says why. */
    public static function noNewPage(): void
    {
        global $typenow;
        if ($typenow !== 'page' || !self::active()) {
            return;
        }
        Flash::warning(__('Le pagine del sito sono fisse: non se ne aggiungono di nuove. Qui sotto trovi tutte le pagine, ognuna con il suo pulsante per modificarla.', 'lavolta'));
        wp_safe_redirect(AdminUrl::page('pagine'), 302);
        exit;
    }

    /**
     * The list of pages stays reachable (the back button of the editor leads there) but only to open a page:
     * no "Add", no quick edit, no bulk actions, no views, and a line that points to Sito › Pagine.
     */
    public static function simplerPageList(): void
    {
        global $typenow;
        if ($typenow !== 'page' || !self::active()) {
            return;
        }
        add_filter('views_edit-page', static fn (): array => []);
        add_filter('bulk_actions-edit-page', static fn (): array => []);
        add_filter('page_row_actions', static function (array $actions): array {
            unset($actions['inline hide-if-no-js'], $actions['inline']);
            return $actions;
        });
        // The button "Add" of this screen asks for create_posts of the type: only here, only while the screen is
        // printed, it asks for a capability nobody has. The capabilities of the user do not change, and
        // post-new.php is redirected anyway (noNewPage).
        add_action('in_admin_header', static function (): void {
            $type = get_post_type_object('page');
            if ($type !== null) {
                $type->cap->create_posts = 'do_not_allow';
            }
        });
        self::notice(
            __('Le pagine del sito sono fisse: si aprono e si modificano da %s, dove trovi anche cosa manca in ognuna.', 'lavolta'),
            __('Sito › Pagine', 'lavolta'),
            AdminUrl::page('pagine'),
        );
    }

    public static function photosNotice(): void
    {
        if (!self::active()) {
            return;
        }
        self::notice(
            __('Le foto del sito si caricano e si sistemano da %s (testo per chi non vede, appartamento, ordine). Questa libreria serve all\'editor delle pagine per scegliere le immagini.', 'lavolta'),
            __('Sito › Foto', 'lavolta'),
            AdminUrl::page('foto'),
        );
    }

    /** The colours of the panel are not something to choose by mistake. */
    public static function simplerProfile(): void
    {
        if (self::active()) {
            remove_action('admin_color_scheme_picker', 'admin_color_scheme_picker');
        }
    }

    /** On the pages of the plugin: no reminders of WordPress updates, an empty footer. */
    public static function quietPluginScreens(WP_Screen $screen): void
    {
        if (!self::active() || !Menu::isPluginScreen($screen->id)) {
            return;
        }
        // Not remove_all_actions: the notice of a failed database upgrade (Plugin::upgrade) must stay.
        remove_action('admin_notices', 'update_nag', 3);
        remove_action('admin_notices', 'maintenance_nag', 10);
        add_filter('admin_footer_text', '__return_empty_string', 99);
        add_filter('update_footer', '__return_empty_string', 99);
    }

    public static function adminBar(WP_Admin_Bar $bar): void
    {
        if (!is_admin() || !self::active()) {
            return;
        }
        foreach (self::HIDDEN_BAR_ITEMS as $id) {
            $bar->remove_node($id);
        }
        $requests = Menu::waiting()['requests'] ?? 0;
        if ($requests > 0) {
            $bar->add_node([
                'id' => 'lavolta-requests',
                'title' => esc_html(sprintf(__('Richieste da gestire: %d', 'lavolta'), $requests)),
                'href' => AdminUrl::page('richieste'),
            ]);
        }
    }

    /** One line at the top of a screen of WordPress, with a link to the page of the plugin that does the job. */
    private static function notice(string $sentence, string $linkText, string $url): void
    {
        add_action('admin_notices', static function () use ($sentence, $linkText, $url): void {
            $link = '<a href="' . esc_url($url) . '">' . esc_html($linkText) . '</a>';
            echo '<div class="notice notice-info"><p>' . sprintf(esc_html($sentence), $link) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        });
    }
}
