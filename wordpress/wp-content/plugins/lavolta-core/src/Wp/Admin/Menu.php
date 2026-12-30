<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin;

use LaVolta\Repository\AdminQueryRepository;
use LaVolta\Support\BusinessDay;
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
use LaVolta\Wp\Admin\Pages\WordPressPage;
use LaVolta\Wp\Capability;
use LaVolta\Wp\Plugin;
use Throwable;

/**
 * The menus of the plugin: Gestione, Listino, Sito, Sistema, with the counters of what is waiting,
 * and the stylesheet, loaded on these pages only.
 */
final class Menu
{
    /** @var array<string, string> page slug => hook name returned by WordPress (it depends on translated titles) */
    private static array $hooks = [];

    private static string $pluginFile = '';

    /** @var array{requests: int, messages: int}|null|false false until it is read */
    private static array|null|false $waiting = false;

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
        $waiting = self::waiting();
        $home = new HomePage();
        self::top(__('Gestione', 'lavolta'), $home, 'dashicons-calendar-alt', 3);
        self::sub($home->slug(), $home);
        self::sub($home->slug(), new CalendarPage());
        $requests = new RequestsPage();
        self::sub($home->slug(), $requests, self::withCounter($requests->title(), $waiting['requests'] ?? 0));
        $messages = new MessagesPage();
        self::sub($home->slug(), $messages, self::withCounter($messages->title(), $waiting['messages'] ?? 0));
        self::sub($home->slug(), new BookingsPage());
        self::sub($home->slug(), new BlocksPage()); // reached from the calendar as «Date chiuse» (hidePages)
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
        self::sub($email->slug(), new WordPressPage());
    }

    /**
     * Pages reached only from another one: the password confirmation when an action needs it, the closed dates
     * from the calendar.
     */
    public static function hidePages(): void
    {
        remove_submenu_page(AdminUrl::slug(), AdminUrl::slug('conferma-password'));
        remove_submenu_page(AdminUrl::slug(), AdminUrl::slug('blocchi'));
    }

    /** True on a screen of the plugin (the id of the screen is the hook name WordPress gave the page). */
    public static function isPluginScreen(string $screenId): bool
    {
        return $screenId !== '' && in_array($screenId, self::$hooks, true);
    }

    /**
     * What is waiting for the manager, read once per request: the counters of the menu and of the bar at the top.
     * A database that does not answer shows no counter and no error: the page itself says what is wrong.
     *
     * @return array{requests: int, messages: int}|null null when it could not be read
     */
    public static function waiting(): ?array
    {
        if (self::$waiting === false) {
            self::$waiting = null;
            if (current_user_can(Capability::MANAGE)) {
                try {
                    self::$waiting = (new AdminQueryRepository(Plugin::app()->db()))->waitingCounts(BusinessDay::today());
                } catch (Throwable) {
                    self::$waiting = null;
                }
            }
        }
        return self::$waiting;
    }

    /** The title of the menu entry with the bubble WordPress uses for things to do («Richieste 2»). */
    private static function withCounter(string $title, int $count): string
    {
        if ($count <= 0) {
            return esc_html($title);
        }
        $label = sprintf(__('%d da gestire', 'lavolta'), $count);
        return esc_html($title) . ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count" aria-hidden="true">'
            . $count . '</span><span class="screen-reader-text">' . esc_html($label) . '</span></span>';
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

    /** @param ?string $menuTitle HTML, already escaped (the counter of a page); the title of the page otherwise */
    private static function sub(string $parent, Page $page, ?string $menuTitle = null): void
    {
        $hook = add_submenu_page($parent, $page->title(), $menuTitle ?? $page->title(), Capability::MANAGE, $page->slug(), [$page, 'render']);
        if ($hook !== false) {
            self::$hooks[$page->slug()] = $hook;
            add_action('load-' . $hook, [$page, 'load']);
        }
    }
}
