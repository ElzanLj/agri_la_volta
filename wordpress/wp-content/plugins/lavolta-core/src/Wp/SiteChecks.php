<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use LaVolta\Service\MediaService;
use LaVolta\Wp\Front\Pages;
use LaVolta\Wp\Media\HomeVideos;
use LaVolta\Wp\Media\UploadsHtaccess;

defined('ABSPATH') || exit;

/**
 * What the public site needs from the installation. Shown in Site Health and by "wp lavolta doctor"; nothing
 * is changed. What only matters on the live server is in ProductionHealth (Site Health only).
 */
final class SiteChecks
{
    public static function register(): void
    {
        add_filter('site_status_tests', [self::class, 'siteHealth']);
        add_filter('site_status_tests', [ProductionHealth::class, 'siteHealth']);
    }

    /** The drop-in shipped with the plugin and the place WordPress reads it from. */
    private static function dropin(): array
    {
        return [dirname(__DIR__, 2) . '/dropins/db-error.php', WP_CONTENT_DIR . '/db-error.php'];
    }

    /** @return array<string, array{label: string, ok: bool, critical: bool, message: string}> */
    public static function all(): array
    {
        $rules = get_option('rewrite_rules');
        $pages = Pages::check();
        [$source, $installed] = self::dropin();
        $present = is_file($installed);
        $updated = $present && hash_file('sha256', $installed) === hash_file('sha256', $source);

        // Visible to visitors: open to search engines, or declared as the production site. Plugin::app() also sets the folder of the photographs.
        $exposed = (string) get_option('blog_public') === '1' || Plugin::app()->config->string('APP_ENV') === 'production';

        return [
            'uploads' => self::check(
                __('Cartella delle foto', 'lavolta'),
                UploadsHtaccess::isCurrent(),
                __('Il file .htaccess che protegge uploads/lavolta è presente e aggiornato.', 'lavolta'),
                __('Il file .htaccess che protegge uploads/lavolta manca o è diverso. Il plugin lo riscrive alla prima apertura del pannello da parte di un amministratore (o con "wp lavolta migrate"): se l\'avviso resta, la cartella non è scrivibile.', 'lavolta'),
            ),
            'permalinks' => self::check(
                __('Indirizzi del sito', 'lavolta'),
                is_array($rules) && isset($rules['^sitemap\.xml$']),
                __('Gli indirizzi fissi del sito sono registrati.', 'lavolta'),
                __('Le regole degli indirizzi non sono registrate: salvare di nuovo Impostazioni > Permalink, senza cambiare nulla (o "wp rewrite flush").', 'lavolta'),
            ),
            'pages' => self::check(
                __('Pagine del sito e pagina iniziale', 'lavolta'),
                $pages === [],
                __('Le 14 pagine e la pagina iniziale sono a posto.', 'lavolta'),
                /* translators: %s: list of problems */
                sprintf(__('Le pagine del sito vanno riparate: pulsante «Ripara le pagine» in Sito › Pagine (o "wp lavolta pages install"). %s', 'lavolta'), implode(' ', $pages)),
            ),
            'theme' => self::check(
                __('Tema del sito', 'lavolta'),
                get_stylesheet() === 'lavolta',
                __('Il tema La Volta è attivo.', 'lavolta'),
                __('Il tema La Volta non è attivo: il sito pubblico non si presenta come deve.', 'lavolta'),
            ),
            'dropin' => self::check(
                __('Pagina di cortesia senza database', 'lavolta'),
                $updated,
                __('Il file wp-content/db-error.php è presente e aggiornato.', 'lavolta'),
                $present
                    ? __('Il file wp-content/db-error.php è diverso da quello del plugin: copiare di nuovo dropins/db-error.php.', 'lavolta')
                    : __('Manca il file wp-content/db-error.php: copiare dropins/db-error.php del plugin.', 'lavolta'),
            ),
            'rights' => self::check(
                __('Diritti di foto e video', 'lavolta'),
                !$exposed || self::unverifiedInUse() === 0,
                __('Nessuna foto o video con i diritti da verificare è esposta al pubblico.', 'lavolta'),
                __('Sul sito pubblico ci sono foto o video con i diritti «da verificare»: controllarli in Sito › Foto prima di lasciare il sito visibile.', 'lavolta'),
            ),
            'indexing' => self::check(
                __('Visibilità ai motori di ricerca', 'lavolta'),
                (string) get_option('blog_public') === '1',
                __('Il sito può essere indicizzato.', 'lavolta'),
                __('Il sito chiede ai motori di ricerca di non indicizzarlo (Impostazioni > Lettura). Va bene solo prima del lancio.', 'lavolta'),
                false,
            ),
        ];
    }

    /** Photographs and videos still "da verificare" that a visitor can see (a photograph only kept in the library cannot). */
    private static function unverifiedInUse(): int
    {
        try {
            $db = Plugin::app()->db();
            $media = new MediaService($db);
            $count = 0;
            foreach ($db->query("SELECT id FROM {{media}} WHERE rights_status = 'to_verify' LIMIT 500")->fetchAll() as $row) {
                $count += $media->usages((int) $row['id']) !== [] ? 1 : 0;
            }
            foreach ($db->query("SELECT id FROM {{videos}} WHERE rights_status = 'to_verify' LIMIT 100")->fetchAll() as $row) {
                $count += HomeVideos::usages((int) $row['id']) !== [] ? 1 : 0;
            }
            return $count;
        } catch (\Throwable $e) {
            Plugin::app()->logger->warning('Rights of the photographs not checked', ['exception' => $e]);
            return 0;
        }
    }

    /** @return array{label: string, ok: bool, critical: bool, message: string} */
    private static function check(string $label, bool $ok, string $good, string $bad, bool $critical = true): array
    {
        return ['label' => $label, 'ok' => $ok, 'critical' => $critical, 'message' => $ok ? $good : $bad];
    }

    /**
     * @param array<string, mixed> $tests
     * @return array<string, mixed>
     */
    public static function siteHealth(array $tests): array
    {
        foreach (['uploads', 'permalinks', 'pages', 'theme', 'dropin', 'rights', 'indexing'] as $name) {
            $tests['direct']['lavolta_' . $name] = [
                'label' => __('La Volta: sito pubblico', 'lavolta'),
                'test' => static fn (): array => self::siteHealthResult($name),
            ];
        }
        return $tests;
    }

    /** @return array<string, mixed> */
    private static function siteHealthResult(string $name): array
    {
        $check = self::all()[$name];
        return [
            'label' => $check['label'],
            'status' => $check['ok'] ? 'good' : ($check['critical'] ? 'critical' : 'recommended'),
            'badge' => ['label' => 'La Volta', 'color' => 'blue'],
            'description' => '<p>' . esc_html($check['message']) . '</p>',
            'actions' => '',
            'test' => 'lavolta_' . $name,
        ];
    }
}
