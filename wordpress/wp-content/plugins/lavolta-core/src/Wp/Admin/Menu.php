<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin;

use LaVolta\Support\Paths;
use LaVolta\Wp\Admin\Pages\AccessPage;
use LaVolta\Wp\Admin\Pages\AmenitiesPage;
use LaVolta\Wp\Admin\Pages\ApartmentsPage;
use LaVolta\Wp\Admin\Pages\AuditPage;
use LaVolta\Wp\Admin\Pages\BlocksPage;
use LaVolta\Wp\Admin\Pages\BookingsPage;
use LaVolta\Wp\Admin\Pages\CalendarPage;
use LaVolta\Wp\Admin\Pages\ConfirmPasswordPage;
use LaVolta\Wp\Admin\Pages\EmailPage;
use LaVolta\Wp\Admin\Pages\ExportPage;
use LaVolta\Wp\Admin\Pages\HomePage;
use LaVolta\Wp\Admin\Pages\MediaPage;
use LaVolta\Wp\Admin\Pages\MessagesPage;
use LaVolta\Wp\Admin\Pages\PagesOverviewPage;
use LaVolta\Wp\Admin\Pages\PricingPage;
use LaVolta\Wp\Admin\Pages\RequestsPage;
use LaVolta\Wp\Admin\Pages\SettingsPage;
use LaVolta\Wp\Admin\Pages\SimulatorPage;
use LaVolta\Wp\Capability;

/**
 * The menus of the plugin: Gestione, Listino, Sito, Sistema (the last three appear as their pages arrive),
 * and the stylesheet, loaded on these pages only.
 */
final class Menu
{
    /** @var array<string, string> page slug => hook name returned by WordPress (it depends on translated titles) */
    private static array $hooks = [];

    private static string $pluginFile = '';

    public static function register(string $pluginFile): void
    {
        self::$pluginFile = $pluginFile;
        add_action('admin_menu', [self::class, 'build']);
        // Not at admin_menu (not even at priority 999): WordPress checks the access to a page after that hook and
        // refuses one that is no longer in the menu. This comes after the check and the load hook, and before the
        // command palette (priority 10) and the menu are built from the list.
        add_action('admin_enqueue_scripts', [self::class, 'hidePages'], 1);
        add_action('admin_enqueue_scripts', [self::class, 'styles']);
    }

    /** True when the page exists: screens link only to pages that are there. */
    public static function has(string $page): bool
    {
        return isset(self::$hooks[AdminUrl::slug($page)]);
    }

    public static function build(): void
    {
        $home = new HomePage();
        self::top(__('Gestione', 'lavolta'), $home, 'dashicons-calendar-alt', 3);
        self::sub($home->slug(), $home);
        self::sub($home->slug(), new RequestsPage());
        self::sub($home->slug(), new MessagesPage());
        self::sub($home->slug(), new BookingsPage());
        self::sub($home->slug(), new CalendarPage());
        self::sub($home->slug(), new BlocksPage());
        self::sub($home->slug(), new ConfirmPasswordPage());

        $pricing = new PricingPage();
        self::top(__('Listino', 'lavolta'), $pricing, 'dashicons-money-alt', 3.1);
        self::sub($pricing->slug(), $pricing);
        self::sub($pricing->slug(), new SimulatorPage());

        $apartments = new ApartmentsPage();
        self::top(__('Sito', 'lavolta'), $apartments, 'dashicons-admin-home', 3.2);
        self::sub($apartments->slug(), $apartments);
        self::sub($apartments->slug(), new AmenitiesPage());
        self::sub($apartments->slug(), new PagesOverviewPage());
        self::sub($apartments->slug(), new MediaPage());
        self::sub($apartments->slug(), new SettingsPage());

        $email = new EmailPage();
        self::top(__('Sistema', 'lavolta'), $email, 'dashicons-admin-network', 4);
        self::sub($email->slug(), $email);
        self::sub($email->slug(), new AuditPage());
        self::sub($email->slug(), new ExportPage());
        self::sub($email->slug(), new AccessPage());
    }

    /** The password confirmation is reached only when an action needs it. */
    public static function hidePages(): void
    {
        remove_submenu_page(AdminUrl::slug(), AdminUrl::slug('conferma-password'));
    }

    public static function styles(string $hook): void
    {
        if (!in_array($hook, self::$hooks, true)) {
            return;
        }
        wp_enqueue_style(
            'lavolta-admin',
            plugins_url('assets/admin.css', self::$pluginFile),
            [],
            (string) filemtime(Paths::plugin('assets/admin.css')),
        );
    }

    private static function top(string $menuTitle, Page $page, string $icon, int|float $position): void
    {
        $hook = add_menu_page($page->title(), $menuTitle, Capability::MANAGE, $page->slug(), [$page, 'render'], $icon, $position);
        self::$hooks[$page->slug()] = $hook;
    }

    private static function sub(string $parent, Page $page): void
    {
        $hook = add_submenu_page($parent, $page->title(), $page->title(), Capability::MANAGE, $page->slug(), [$page, 'render']);
        if ($hook !== false) {
            self::$hooks[$page->slug()] = $hook;
            add_action('load-' . $hook, [$page, 'load']);
        }
    }
}
