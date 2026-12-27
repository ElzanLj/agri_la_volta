<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use Closure;
use LaVolta\App;
use LaVolta\Database\Connection;
use LaVolta\Database\Migrator;
use LaVolta\Support\Paths;
use LaVolta\Support\Url;
use LaVolta\Wp\Admin\Menu;
use LaVolta\Wp\Auth\Hardening;
use LaVolta\Wp\Auth\LoginGuard;
use LaVolta\Wp\Auth\PasswordRules;
use LaVolta\Wp\Auth\SessionGuard;
use LaVolta\Wp\Front\Head;
use LaVolta\Wp\Front\Headers;
use LaVolta\Wp\Front\Pages;
use LaVolta\Wp\Front\Redirects;
use LaVolta\Wp\Front\Resolver;
use LaVolta\Wp\Front\Rewrites;
use LaVolta\Wp\Front\SeoEndpoints;
use LaVolta\Wp\Front\Surface;
use LaVolta\Wp\Mail\Delivery;
use RuntimeException;
use Throwable;
use WP_CLI;

/**
 * Connects the plugin to WordPress: activation, database upgrades and WP-CLI commands. Deactivation does
 * nothing on purpose (the data stay); removal is in uninstall.php.
 */
final class Plugin
{
    /** Option with the last migration applied to the database. */
    public const VERSION_OPTION = 'lavolta_db_version';

    private static ?Closure $boot = null;
    private static ?App $app = null;

    public static function register(string $pluginFile, Closure $boot): void
    {
        self::$boot = $boot;
        register_activation_hook($pluginFile, [self::class, 'activate']);
        SessionGuard::register();
        LoginGuard::register();
        Hardening::register();
        PasswordRules::register();
        Delivery::register();
        Menu::register($pluginFile);
        require_once __DIR__ . '/Front/helpers.php';
        Surface::register();
        Headers::register();
        Head::register();
        SeoEndpoints::register();
        SiteChecks::register();
        Rewrites::register();
        Pages::register();
        Redirects::register();
        Resolver::register();
        add_action('init', [self::class, 'app'], 1); // the addresses of the plugin follow home_url()
        add_action('admin_init', [self::class, 'upgrade']);
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('lavolta', Cli::class);
            WP_CLI::add_command('lavolta mail:send', MailSendCommand::class);
            WP_CLI::add_command('lavolta pages', PagesCommand::class);
        }
    }

    public static function app(): App
    {
        if (self::$app === null) {
            self::$app = (self::$boot)(null, static function () {
                global $wpdb;
                // Only on a test site: the plugin's connection is refused, the one of WordPress is not.
                $refused = self::$app?->config->environment() === 'testing' && get_option('lavolta_test_refuse_db');
                return Connection::fromWpConfig($refused ? ['127.0.0.1', 1, null] : $wpdb->parse_db_host(DB_HOST), $wpdb->prefix);
            });
            self::$app->useRequestLink(Delivery::requestUrl(...));
            // WordPress knows where the site is; APP_URL is not set there.
            Url::useBasePath((string) wp_parse_url(home_url(), PHP_URL_PATH));
        }
        return self::$app;
    }

    public static function migrator(): Migrator
    {
        return new Migrator(self::app()->db(), Paths::plugin('migrations'));
    }

    /**
     * Prepares the storage folder, applies the pending migrations and records the version.
     *
     * @return list<string> the migrations applied now
     * @throws Throwable
     */
    public static function install(): array
    {
        if (!extension_loaded('pdo_mysql')) {
            throw new RuntimeException(__('Il server non ha l\'estensione PHP pdo_mysql, necessaria al plugin.', 'lavolta'));
        }
        if (!Paths::prepareStorage()) {
            self::app()->logger->warning('The private storage folder is not writable');
        }
        $migrator = self::migrator();
        $ran = $migrator->migrate();
        Capability::install();
        update_option(self::VERSION_OPTION, (string) Migrator::latest(Paths::plugin('migrations')), false);
        return $ran;
    }

    public static function activate(): void
    {
        try {
            self::install();
            Rewrites::forget();
        } catch (Throwable $e) {
            self::app()->logger->error('Activation failed', ['exception' => $e]);
            wp_die(esc_html__('Attivazione non riuscita: il database del plugin non è stato preparato. I dettagli sono nel registro in wp-content/lavolta-storage/logs.', 'lavolta'), '', ['back_link' => true]);
        }
    }

    /** After an update of the files (which does not run the activation hook) the database follows. */
    public static function upgrade(): void
    {
        // admin_init also runs for anonymous calls to admin-ajax.php and admin-post.php.
        if (!current_user_can('activate_plugins')) {
            return;
        }
        Capability::install();
        $latest = Migrator::latest(Paths::plugin('migrations'));
        if (get_option(self::VERSION_OPTION) === $latest) {
            return;
        }
        try {
            self::install();
        } catch (Throwable $e) {
            self::app()->logger->error('Database upgrade failed', ['exception' => $e]);
            add_action('admin_notices', static function (): void {
                echo '<div class="notice notice-error"><p>' . esc_html__('La Volta: l\'aggiornamento del database non è riuscito. Eseguire "wp lavolta migrate" o consultare il registro.', 'lavolta') . '</p></div>';
            });
        }
    }
}
