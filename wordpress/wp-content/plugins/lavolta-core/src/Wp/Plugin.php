<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use Closure;
use LaVolta\App;
use LaVolta\Database\Connection;
use LaVolta\Database\Migrator;
use LaVolta\Media\MediaPaths;
use LaVolta\Support\Paths;
use LaVolta\Support\Url;
use LaVolta\Wp\Admin\Menu;
use LaVolta\Wp\Admin\Simplify;
use LaVolta\Wp\Auth\Hardening;
use LaVolta\Wp\Auth\LoginGuard;
use LaVolta\Wp\Auth\PasswordRules;
use LaVolta\Wp\Auth\SessionGuard;
use LaVolta\Wp\Front\BlockRules;
use LaVolta\Wp\Front\Blocks;
use LaVolta\Wp\Front\EditorSettings;
use LaVolta\Wp\Front\PageMetaBox;
use LaVolta\Wp\Front\Head;
use LaVolta\Wp\Front\Headers;
use LaVolta\Wp\Front\Pages;
use LaVolta\Wp\Front\Redirects;
use LaVolta\Wp\Front\Resolver;
use LaVolta\Wp\Front\Rewrites;
use LaVolta\Wp\Front\SeoEndpoints;
use LaVolta\Wp\Front\Surface;
use LaVolta\Wp\Mail\Delivery;
use LaVolta\Wp\Media\Library;
use LaVolta\Wp\Media\UploadGate;
use LaVolta\Wp\Media\UploadsHtaccess;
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
        Simplify::register();
        UploadGate::register();
        Library::register();
        require_once __DIR__ . '/Front/helpers.php';
        Surface::register();
        Headers::register();
        Head::register();
        SeoEndpoints::register();
        SiteChecks::register();
        Privacy::register();
        Rewrites::register();
        Pages::register();
        Blocks::register();
        BlockRules::register();
        EditorSettings::register();
        PageMetaBox::register();
        Redirects::register();
        Resolver::register();
        add_action('init', [self::class, 'app'], 1); // the addresses of the plugin follow home_url()
        add_action('admin_init', [self::class, 'upgrade']);
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('lavolta', Cli::class);
            WP_CLI::add_command('lavolta mail:send', MailSendCommand::class);
            WP_CLI::add_command('lavolta pages', PagesCommand::class);
            WP_CLI::add_command('lavolta content', ContentCommand::class);
            // Development only: the folder is not in the package installed on the hosting.
            if (class_exists(Dev\MockupCommand::class)) {
                Dev\MockupCommand::register();
            }
            WP_CLI::add_command('lavolta import', ImportCommand::class);
            WP_CLI::add_command('lavolta privacy', PrivacyCommand::class);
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
            self::publishPhotographsInUploads();
        }
        return self::$app;
    }

    /** The variants of the photographs go to uploads/lavolta; the master stays in the private storage. */
    private static function publishPhotographsInUploads(): void
    {
        $uploads = wp_upload_dir(null, false);
        $url = $uploads['baseurl'] . '/lavolta';
        // Only the path when it is the same server: the pages then work on any name or scheme of the site.
        $server = static fn (string $address): array => [wp_parse_url($address, PHP_URL_HOST), wp_parse_url($address, PHP_URL_PORT)];
        if ($server($url) === $server(home_url())) {
            $url = (string) wp_parse_url($url, PHP_URL_PATH);
        }
        MediaPaths::useWeb($uploads['basedir'] . '/lavolta', $url);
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
        if (!UploadsHtaccess::ensure()) {
            self::app()->logger->warning('The public folder of the photographs is not writable');
        }
        update_option(self::VERSION_OPTION, (string) Migrator::latest(Paths::plugin('migrations')), false);
        self::ensurePages();
        return $ran;
    }

    /**
     * Creates the missing pages of the site and repairs the changed ones; a page just created receives its texts.
     * A failure does not stop what called it: the pages can be repaired again from Sito > Pagine.
     *
     * @return list<string>|null what was done, null when it failed
     */
    public static function ensurePages(): ?array
    {
        try {
            $done = Pages::install();
            if ($done !== []) {
                ContentConverter::run(false);
            }
            return $done;
        } catch (Throwable $e) {
            self::app()->logger->error('The pages of the site could not be prepared', ['exception' => $e]);
            return null;
        }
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
        UploadsHtaccess::ensure(); // an update of the plugin may change it without a new migration
        try {
            if (get_option(self::VERSION_OPTION) !== Migrator::latest(Paths::plugin('migrations'))) {
                self::install();
            } elseif (Pages::missing()) {
                self::ensurePages(); // an installation without a command line repairs itself
            }
            Pages::setPrivacyPage(); // sites installed before the plugin named it
            ContentConverter::runOnce(); // the texts of the tables go into the pages, once
            ContentConverter::markHiddenOnce();
            ContentSeeder::runOnce(); // the initial content of the approved mock-up, only where nobody has written
        } catch (Throwable $e) {
            self::app()->logger->error('Database upgrade failed', ['exception' => $e]);
            add_action('admin_notices', static function (): void {
                echo '<div class="notice notice-error"><p>' . esc_html__('La Volta: l\'aggiornamento del database non è riuscito. Si riprova alla prossima apertura del pannello (da riga di comando: "wp lavolta migrate"). Il motivo è nel registro in wp-content/lavolta-storage/logs.', 'lavolta') . '</p></div>';
            });
        }
    }
}
