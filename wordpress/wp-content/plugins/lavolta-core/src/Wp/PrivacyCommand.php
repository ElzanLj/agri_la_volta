<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use LaVolta\Service\PersonalDataService;
use Throwable;
use WP_CLI;

defined('ABSPATH') || exit;

/**
 * Comandi "wp lavolta privacy …" (dati personali, SPEC §32). anonymize e purge senza --apply dicono soltanto
 * che cosa farebbero. Anonimizzare conserva appartamento e date di ogni soggiorno e toglie nome, email, telefono
 * e note; nessuna riga viene cancellata.
 */
final class PrivacyCommand
{
    /**
     * Stampa, in JSON, tutto ciò che il plugin conserva su un indirizzo email.
     *
     * ## OPTIONS
     *
     * <email>
     * : L'indirizzo della persona.
     *
     * ## EXAMPLES
     *
     *     wp lavolta privacy export nome@example.com
     *
     * @param list<string> $args
     */
    public function export(array $args): void
    {
        $email = self::email($args[0] ?? '');
        WP_CLI::line((string) wp_json_encode(self::service()->export($email), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Anonimizza richieste, prenotazioni e testi delle email di una persona.
     *
     * ## OPTIONS
     *
     * <email>
     * : L'indirizzo della persona.
     *
     * [--apply]
     * : Esegue davvero. Senza, è una simulazione.
     *
     * [--include-active]
     * : Anche le richieste in attesa di risposta e i soggiorni non ancora finiti.
     *
     * ## EXAMPLES
     *
     *     wp lavolta privacy anonymize nome@example.com
     *     wp lavolta privacy anonymize nome@example.com --apply
     *
     * @param list<string> $args
     * @param array<string, mixed> $options
     */
    public function anonymize(array $args, array $options): void
    {
        $email = self::email($args[0] ?? '');
        $apply = isset($options['apply']);
        try {
            $result = self::service()->erase($email, $apply, isset($options['include-active']));
        } catch (Throwable $e) {
            WP_CLI::error($e->getMessage());
        }
        self::report($result, $apply);
    }

    /**
     * Anonimizza i soggiorni terminati da più di un certo numero di mesi.
     *
     * ## OPTIONS
     *
     * [--months=<mesi>]
     * : Il periodo di conservazione. Predefinito: LAVOLTA_DATA_RETENTION_MONTHS; senza nessuno dei due non si fa nulla.
     *
     * [--apply]
     * : Esegue davvero. Senza, è una simulazione.
     *
     * ## EXAMPLES
     *
     *     wp lavolta privacy purge --months=24
     *
     * @param list<string> $args
     * @param array<string, mixed> $options
     */
    public function purge(array $args, array $options): void
    {
        $months = isset($options['months']) ? (string) $options['months'] : (string) Privacy::retentionMonths();
        if (preg_match('/^[1-9]\d{0,2}\z/', $months) !== 1) {
            WP_CLI::error(__('Nessun periodo di conservazione: indicare --months=<mesi> (da 1 a 999) oppure impostare LAVOLTA_DATA_RETENTION_MONTHS. Non è stato fatto nulla.', 'lavolta'));
        }
        $apply = isset($options['apply']);
        WP_CLI::log(sprintf(__('Soggiorni terminati da più di %d mesi.', 'lavolta'), (int) $months));
        try {
            $result = self::service()->purgeOlderThan((int) $months, $apply);
        } catch (Throwable $e) {
            WP_CLI::error($e->getMessage());
        }
        self::report($result, $apply);
    }

    private static function service(): PersonalDataService
    {
        return new PersonalDataService(Plugin::app()->db());
    }

    private static function email(string $value): string
    {
        if (is_email($value) === false) {
            WP_CLI::error(__('Indicare un indirizzo email valido.', 'lavolta'));
        }
        return $value;
    }

    /** @param array{requests: int, bookings: int, messages: int, emails: int, skipped: list<string>} $result */
    private static function report(array $result, bool $apply): void
    {
        WP_CLI::log(sprintf(__('Richieste: %1$d; prenotazioni: %2$d; messaggi: %3$d; testi di email: %4$d.', 'lavolta'), $result['requests'], $result['bookings'], $result['messages'], $result['emails']));
        foreach ($result['skipped'] as $line) {
            WP_CLI::log(sprintf(__('Saltata, %s.', 'lavolta'), $line));
        }
        WP_CLI::success($apply ? __('Anonimizzazione eseguita.', 'lavolta') : __('Simulazione: nessuna modifica. Aggiungere --apply per eseguire.', 'lavolta'));
    }
}
