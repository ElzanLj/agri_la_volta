<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use LaVolta\Media\ImageProcessor;
use LaVolta\Repository\OutboxRepository;
use LaVolta\Service\ConsistencyChecker;
use LaVolta\Support\BusinessDay;
use LaVolta\Support\ProductionCheck;
use LaVolta\Wp\Mail\QueueRunner;
use LaVolta\Wp\Media\Library;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Site Health: is the installation ready for production, and are the data coherent? The judgement is in
 * Support/ProductionCheck; here the facts are collected and the answers are put into words. Read only, and no
 * value of a setting is ever shown, only whether it is there.
 */
final class ProductionHealth
{
    /** The checks of ProductionCheck, in the order they are listed. */
    private const CHECKS = [
        'environment', 'php', 'extensions', 'database', 'errors', 'debug_log', 'secret', 'smtp', 'mail_addresses', 'queue',
        'mail_cron', 'wp_cron', 'timezone', 'https', 'hsts', 'updates', 'file_edit', 'visitor_address',
    ];

    /** @var array<string, array{level: string, code: string, args: list<string>}>|null computed once per request */
    private static ?array $results = null;

    /**
     * @param array<string, mixed> $tests
     * @return array<string, mixed>
     */
    public static function siteHealth(array $tests): array
    {
        foreach ([...self::CHECKS, 'maintenance', 'consistency'] as $name) {
            $tests['direct']['lavolta_prod_' . $name] = [
                'label' => __('La Volta: produzione', 'lavolta'),
                'test' => static fn (): array => self::result($name),
            ];
        }
        return $tests;
    }

    /** @return array<string, mixed> the answer of one test, as Site Health wants it */
    public static function result(string $name): array
    {
        [$level, $label, $description] = match ($name) {
            'maintenance' => self::maintenance(),
            'consistency' => self::consistency(),
            default => self::production($name),
        };
        return [
            'label' => $label,
            'status' => $level,
            'badge' => ['label' => 'La Volta', 'color' => 'blue'],
            'description' => $description,
            'actions' => '',
            'test' => 'lavolta_prod_' . $name,
        ];
    }

    /** @return array{string, string, string} level, label, HTML */
    private static function production(string $name): array
    {
        self::$results ??= ProductionCheck::run(self::facts());
        $result = self::$results[$name];
        [$label, $messages] = self::words()[$name];
        $message = $result['code'] === 'ok' ? $messages['ok'] : $messages[$result['code']];
        if ($result['args'] !== [] && str_contains($message, '%')) {
            $message = vsprintf($message, $result['args']);
        }
        return [$result['level'], $label, '<p>' . esc_html($message) . '</p>'];
    }

    /** @return array<string, mixed> what ProductionCheck judges */
    private static function facts(): array
    {
        global $wpdb;
        $app = Plugin::app();
        $config = $app->config;

        try {
            $stalled = (new OutboxRepository($app->db()))->stalledCount(ProductionCheck::QUEUE_STALLED_MINUTES);
        } catch (Throwable) {
            $stalled = null;
        }
        $lastRun = (int) get_option(QueueRunner::LAST_RUN_OPTION, 0);
        $scheduled = array_keys((array) _get_cron_array());

        return [
            'environment' => $config->environment(),
            'environment_recognised' => $config->environmentIsRecognised(),
            'php_version' => PHP_VERSION,
            'extensions' => get_loaded_extensions(),
            'webp' => ImageProcessor::supportsWebp(),
            'database_version' => $wpdb->get_var('SELECT VERSION()'),
            'errors_displayed' => (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_DISPLAY') && WP_DEBUG_DISPLAY)
                || (PHP_SAPI !== 'cli' && filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN)),
            'debug_log_public' => self::debugLogPublic(),
            'secret_length' => strlen($config->string('APP_SECRET')),
            'mail_transport' => strtolower($config->string('MAIL_TRANSPORT', 'smtp')),
            'smtp_host' => $config->string('SMTP_HOST') !== '',
            'smtp_encryption' => strtolower($config->string('SMTP_ENCRYPTION', 'tls')),
            'smtp_credentials' => $config->string('SMTP_USERNAME') !== '' && $config->string('SMTP_PASSWORD') !== '',
            'mail_from' => is_email($config->string('MAIL_FROM_ADDRESS')) !== false,
            'mail_admin' => is_email($config->string('MAIL_ADMIN_ADDRESS')) !== false,
            'queue_stalled' => $stalled,
            'mail_cron_age' => $lastRun > 0 ? max(0, time() - $lastRun) : null,
            'wp_cron_late' => $scheduled === [] ? 0 : max(0, time() - (int) min($scheduled)),
            'site_timezone' => wp_timezone_string(),
            'plugin_timezone' => BusinessDay::timezone()->getName(),
            'https' => wp_parse_url(home_url(), PHP_URL_SCHEME) === 'https' && wp_parse_url(site_url(), PHP_URL_SCHEME) === 'https',
            'hsts_max_age' => $config->int('LAVOLTA_HSTS_MAX_AGE', 0),
            'updates_off' => (defined('AUTOMATIC_UPDATER_DISABLED') && AUTOMATIC_UPDATER_DISABLED)
                || (defined('WP_AUTO_UPDATE_CORE') && WP_AUTO_UPDATE_CORE === false),
            'file_edit_off' => (defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT) || (defined('DISALLOW_FILE_MODS') && DISALLOW_FILE_MODS),
            'proxy_suspected' => ProductionCheck::proxySuspected($_SERVER),
        ];
    }

    /** True when a log of PHP errors can be read from the web: WP_DEBUG_LOG inside the site, or a file left there. */
    private static function debugLogPublic(): bool
    {
        if (is_file(WP_CONTENT_DIR . '/debug.log')) {
            return true;
        }
        if (!defined('WP_DEBUG') || !WP_DEBUG || !defined('WP_DEBUG_LOG') || !WP_DEBUG_LOG) {
            return false;
        }
        $log = in_array(strtolower((string) WP_DEBUG_LOG), ['true', '1'], true) ? WP_CONTENT_DIR . '/debug.log' : (string) WP_DEBUG_LOG;
        $log = wp_normalize_path($log);
        return str_starts_with($log, wp_normalize_path(ABSPATH)) && !str_starts_with($log, wp_normalize_path(WP_CONTENT_DIR . '/lavolta-storage/'));
    }

    /** @return array{string, string, string} */
    private static function maintenance(): array
    {
        $source = dirname(__DIR__, 2) . '/dropins/maintenance.php';
        $installed = WP_CONTENT_DIR . '/maintenance.php';
        $label = __('Pagina di manutenzione', 'lavolta');
        if (is_file($installed) && hash_file('sha256', $installed) === hash_file('sha256', $source)) {
            return [ProductionCheck::GOOD, $label, '<p>' . esc_html__('Il file wp-content/maintenance.php è presente e aggiornato.', 'lavolta') . '</p>'];
        }
        return [ProductionCheck::RECOMMENDED, $label, '<p>' . esc_html__('Durante gli aggiornamenti i visitatori vedono la pagina generica di WordPress, in inglese: copiare dropins/maintenance.php del plugin in wp-content/.', 'lavolta') . '</p>'];
    }

    /** @return array{string, string, string} ids, references and dates only (see ConsistencyChecker) */
    private static function consistency(): array
    {
        $label = __('Coerenza dei dati', 'lavolta');
        try {
            $problems = [...(new ConsistencyChecker(Plugin::app()->db()))->run(), ...(new Library())->problems()];
        } catch (Throwable $e) {
            Plugin::app()->logger->warning('The consistency check could not run', ['exception' => $e]);
            return [ProductionCheck::RECOMMENDED, $label, '<p>' . esc_html__('Il controllo non è stato eseguito: il database non risponde o è da aggiornare.', 'lavolta') . '</p>'];
        }
        if ($problems === []) {
            return [ProductionCheck::GOOD, $label, '<p>' . esc_html__('Nessuna incoerenza trovata tra prenotazioni, richieste, email e foto.', 'lavolta') . '</p>'];
        }
        $html = '';
        foreach ($problems as $problem) {
            $html .= '<p>' . esc_html($problem['message']) . '</p><ul>';
            foreach (array_slice($problem['items'], 0, 10) as $item) {
                $html .= '<li>' . esc_html($item) . '</li>';
            }
            $html .= '</ul>';
        }
        $overlap = array_intersect(array_column($problems, 'code'), ['bookings_overlap', 'booking_over_block']) !== [];
        return [$overlap ? ProductionCheck::CRITICAL : ProductionCheck::RECOMMENDED, $label, $html];
    }

    /** @return array<string, array{string, array<string, string>}> check => [label, code => message] */
    private static function words(): array
    {
        return [
            'environment' => [__('Ambiente del plugin', 'lavolta'), [
                'ok' => __('LAVOLTA_ENV è "production".', 'lavolta'),
                'not_production' => __('LAVOLTA_ENV è "%s": sul sito online deve essere "production" (in wp-config.php).', 'lavolta'),
                'unrecognised' => __('LAVOLTA_ENV ha un valore non previsto e vale come "production": correggerlo in wp-config.php.', 'lavolta'),
            ]],
            'php' => [__('Versione di PHP', 'lavolta'), [
                'ok' => __('PHP %s è adatto.', 'lavolta'),
                'old' => __('PHP %s è troppo vecchio: serve almeno 8.2.', 'lavolta'),
            ]],
            'extensions' => [__('Estensioni di PHP', 'lavolta'), [
                'ok' => __('Le estensioni richieste ci sono.', 'lavolta'),
                'missing' => __('Mancano le estensioni di PHP: %s.', 'lavolta'),
                'no_webp' => __('GD non sa creare immagini WebP: le foto sono pubblicate solo in JPEG, più pesanti.', 'lavolta'),
                'no_zip' => __('Manca l\'estensione zip: servono per esportare i dati personali e per caricare il plugin.', 'lavolta'),
            ]],
            'database' => [__('Versione del database', 'lavolta'), [
                'ok' => __('%s è adatto.', 'lavolta'),
                'old' => __('%s è troppo vecchio: serve MariaDB 10.6 o MySQL 8.0.16 (le versioni precedenti ignorano i controlli sui dati).', 'lavolta'),
                'unknown' => __('Non è stato possibile leggere la versione del database.', 'lavolta'),
            ]],
            'errors' => [__('Errori a video', 'lavolta'), [
                'ok' => __('Gli errori di PHP non sono mostrati ai visitatori.', 'lavolta'),
                'displayed' => __('Gli errori di PHP sono mostrati a video: spegnere WP_DEBUG_DISPLAY e display_errors, altrimenti anche la pagina di cortesia senza database risponde in modo sbagliato.', 'lavolta'),
            ]],
            'debug_log' => [__('Registro di debug', 'lavolta'), [
                'ok' => __('Nessun registro di debug leggibile dal web.', 'lavolta'),
                'public' => __('Il registro di debug sta in una cartella pubblica: impostare WP_DEBUG_LOG su un file dentro wp-content/lavolta-storage/logs e cancellare wp-content/debug.log.', 'lavolta'),
            ]],
            'secret' => [__('Segreto dei moduli pubblici', 'lavolta'), [
                'ok' => __('LAVOLTA_SECRET è impostato.', 'lavolta'),
                'missing' => __('LAVOLTA_SECRET non è impostato: viene ricavato dalle credenziali del database. Impostare in wp-config.php una stringa casuale di almeno 32 caratteri.', 'lavolta'),
                'short' => __('LAVOLTA_SECRET è troppo corto: servono almeno 32 caratteri.', 'lavolta'),
            ]],
            'smtp' => [__('Invio delle email (SMTP)', 'lavolta'), [
                'ok' => __('Il server SMTP è configurato con la cifratura.', 'lavolta'),
                'transport' => __('LAVOLTA_MAIL_TRANSPORT non è "smtp": le email non vengono spedite.', 'lavolta'),
                'no_host' => __('LAVOLTA_SMTP_HOST non è impostato: le email restano in coda.', 'lavolta'),
                'no_encryption' => __('La connessione SMTP non è cifrata: impostare LAVOLTA_SMTP_ENCRYPTION su "tls" o "ssl".', 'lavolta'),
                'no_credentials' => __('LAVOLTA_SMTP_USERNAME o LAVOLTA_SMTP_PASSWORD mancano: quasi tutti i server di posta li richiedono.', 'lavolta'),
            ]],
            'mail_addresses' => [__('Indirizzi delle email', 'lavolta'), [
                'ok' => __('Mittente e indirizzo del gestore sono impostati.', 'lavolta'),
                'from' => __('LAVOLTA_MAIL_FROM_ADDRESS manca o non è un indirizzo valido.', 'lavolta'),
                'admin' => __('LAVOLTA_MAIL_ADMIN_ADDRESS manca o non è un indirizzo valido: le nuove richieste non vengono annunciate.', 'lavolta'),
                'both' => __('LAVOLTA_MAIL_FROM_ADDRESS e LAVOLTA_MAIL_ADMIN_ADDRESS mancano o non sono indirizzi validi.', 'lavolta'),
            ]],
            'queue' => [__('Coda delle email', 'lavolta'), [
                'ok' => __('Nessuna email è ferma in coda.', 'lavolta'),
                'stalled' => __('%s email sono ferme da oltre 30 minuti: controllare il cron e la pagina Sistema › Email.', 'lavolta'),
                'unknown' => __('Non è stato possibile leggere la coda delle email.', 'lavolta'),
            ]],
            'mail_cron' => [__('Cron delle email', 'lavolta'), [
                'ok' => __('Il cron delle email è passato nell\'ultima ora.', 'lavolta'),
                'never' => __('Il cron delle email non è mai passato: aggiungere nel pannello dell\'hosting un\'esecuzione ogni 5 minuti di bin/send-queued-mail.php.', 'lavolta'),
                'late' => __('Il cron delle email non passa da %s ore.', 'lavolta'),
            ]],
            'wp_cron' => [__('Cron di WordPress', 'lavolta'), [
                'ok' => __('Le attività programmate di WordPress sono in orario.', 'lavolta'),
                'late' => __('Le attività programmate di WordPress sono in ritardo di %s ore: se DISABLE_WP_CRON è attivo, serve il cron di sistema per wp-cron.php (aggiornamenti e pulizia dei dati esportati dipendono da questo).', 'lavolta'),
            ]],
            'timezone' => [__('Fuso orario', 'lavolta'), [
                'ok' => __('WordPress e il plugin usano lo stesso fuso orario.', 'lavolta'),
                'differs' => __('Il fuso di WordPress (%1$s) è diverso da quello del plugin (%2$s): correggerlo in Impostazioni > Generali.', 'lavolta'),
            ]],
            'https' => [__('HTTPS', 'lavolta'), [
                'ok' => __('Il sito usa https.', 'lavolta'),
                'no_https' => __('L\'indirizzo del sito non inizia con https://: accesso e richieste viaggiano in chiaro.', 'lavolta'),
            ]],
            'hsts' => [__('HSTS', 'lavolta'), [
                'ok' => __('HSTS è attivo.', 'lavolta'),
                'off' => __('HSTS è spento. Si attiva con LAVOLTA_HSTS_MAX_AGE solo quando https funziona su tutto il dominio, con e senza www: non si può ritirare prima della scadenza.', 'lavolta'),
            ]],
            'updates' => [__('Aggiornamenti automatici', 'lavolta'), [
                'ok' => __('Gli aggiornamenti automatici di WordPress non sono spenti.', 'lavolta'),
                'off' => __('Gli aggiornamenti automatici di WordPress sono spenti (AUTOMATIC_UPDATER_DISABLED o WP_AUTO_UPDATE_CORE): le correzioni di sicurezza non arrivano da sole.', 'lavolta'),
            ]],
            'file_edit' => [__('Modifica del codice dal pannello', 'lavolta'), [
                'ok' => __('La modifica dei file di temi e plugin dal pannello è disattivata.', 'lavolta'),
                'allowed' => __('Aggiungere a wp-config.php define(\'DISALLOW_FILE_EDIT\', true);', 'lavolta'),
            ]],
            'visitor_address' => [__('Indirizzo del visitatore', 'lavolta'), [
                'ok' => __('Nessun segno di un proxy davanti al sito.', 'lavolta'),
                'proxy' => __('Il sito sembra dietro un proxy: tutti i visitatori risultano con lo stesso indirizzo e i limiti di accesso e del modulo diventano comuni a tutti. Chiedere all\'hosting di attivare mod_remoteip (o l\'equivalente).', 'lavolta'),
            ]],
        ];
    }
}
