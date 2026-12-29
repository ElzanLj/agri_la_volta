<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use LaVolta\Admin\Labels;
use LaVolta\Service\PersonalDataService;
use Throwable;

defined('ABSPATH') || exit;

/**
 * SPEC §32 with the tools of WordPress (Strumenti > Esporta / Cancella dati personali) on PersonalDataService:
 * the export lists what is held about an e-mail address, the eraser ANONYMISES it (nothing is ever deleted: the
 * dates of a stay stay occupied), and keeps what is still needed (requests to answer, stays not over). The daily
 * clean-up of old stays runs only when the retention period is configured: the period is the owner's decision.
 */
final class Privacy
{
    public const RETENTION_EVENT = 'lavolta_retention';
    private const ID = 'lavolta';

    public static function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'erasers']);
        add_action('init', [self::class, 'schedule']);
        add_action(self::RETENTION_EVENT, [self::class, 'purge']);
    }

    /**
     * @param array<string, mixed> $exporters
     * @return array<string, mixed>
     */
    public static function exporters(array $exporters): array
    {
        $exporters[self::ID] = [
            'exporter_friendly_name' => __('Richieste, prenotazioni ed email (La Volta)', 'lavolta'),
            'callback' => [self::class, 'export'],
        ];
        return $exporters;
    }

    /**
     * @param array<string, mixed> $erasers
     * @return array<string, mixed>
     */
    public static function erasers(array $erasers): array
    {
        $erasers[self::ID] = [
            'eraser_friendly_name' => __('Richieste, prenotazioni ed email (La Volta)', 'lavolta'),
            'callback' => [self::class, 'erase'],
        ];
        return $erasers;
    }

    /**
     * Everything at once: the data of one person are a handful of rows. The values are escaped here: WordPress puts
     * them in the HTML of the file it sends.
     *
     * @return array{data: list<array<string, mixed>>, done: bool}
     */
    public static function export(string $email, int $page = 1): array
    {
        if (!current_user_can(Capability::MANAGE)) {
            return ['data' => [], 'done' => true];
        }
        $found = (new PersonalDataService(Plugin::app()->db()))->export(trim($email));

        $data = [];
        foreach ([
            'requests' => __('Richieste di soggiorno', 'lavolta'),
            'bookings' => __('Prenotazioni', 'lavolta'),
            'messages' => __('Messaggi dal sito', 'lavolta'),
            'emails' => __('Email del sito', 'lavolta'),
        ] as $group => $label) {
            foreach ($found[$group] as $row) {
                $items = [];
                foreach (self::fields($group, $row) as $name => $value) {
                    if ($value !== null && $value !== '') {
                        $items[] = ['name' => $name, 'value' => esc_html((string) $value)];
                    }
                }
                $data[] = ['group_id' => 'lavolta-' . $group, 'group_label' => $label, 'item_id' => 'lavolta-' . $group . '-' . $row['id'], 'data' => $items];
            }
        }
        return ['data' => $data, 'done' => true];
    }

    /** @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool} */
    public static function erase(string $email, int $page = 1): array
    {
        $answer = ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        if (!current_user_can(Capability::MANAGE)) {
            return $answer;
        }
        try {
            $result = (new PersonalDataService(Plugin::app()->db()))->erase(trim($email), true);
        } catch (Throwable $e) {
            Plugin::app()->logger->error('Personal data could not be anonymised', ['exception' => $e]);
            $answer['items_retained'] = true;
            $answer['messages'][] = esc_html__('La Volta: i dati non sono stati anonimizzati perché il database non ha risposto. Ripetere la cancellazione.', 'lavolta');
            return $answer;
        }
        $answer['items_removed'] = $result['requests'] + $result['bookings'] + $result['messages'] + $result['emails'] > 0;
        $answer['items_retained'] = $result['skipped'] !== [];
        foreach ($result['skipped'] as $line) {
            $answer['messages'][] = esc_html(sprintf(__('La Volta, dati conservati: %s.', 'lavolta'), $line));
        }
        return $answer;
    }

    /** Puts the daily event in place when a period is configured, and takes it away when it is not. */
    public static function schedule(): void
    {
        $next = wp_next_scheduled(self::RETENTION_EVENT);
        if (self::retentionMonths() > 0) {
            if ($next === false) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::RETENTION_EVENT);
            }
        } elseif ($next !== false) {
            wp_clear_scheduled_hook(self::RETENTION_EVENT);
        }
    }

    public static function purge(): void
    {
        $months = self::retentionMonths();
        if ($months < 1) {
            return;
        }
        try {
            $result = (new PersonalDataService(Plugin::app()->db()))->purgeOlderThan($months, true);
            Plugin::app()->logger->info('Retention clean-up', ['requests' => $result['requests'], 'bookings' => $result['bookings'], 'messages' => $result['messages'], 'emails' => $result['emails']]);
        } catch (Throwable $e) {
            Plugin::app()->logger->error('Retention clean-up failed', ['exception' => $e]);
        }
    }

    /** 0 when nobody has decided a period (LAVOLTA_DATA_RETENTION_MONTHS). */
    public static function retentionMonths(): int
    {
        return max(0, Plugin::app()->config->int('DATA_RETENTION_MONTHS', 0));
    }

    /**
     * @param array<string, mixed> $row of PersonalDataService::export()
     * @return array<string, mixed> label => value, readable
     */
    private static function fields(string $group, array $row): array
    {
        $money = static fn (mixed $cents): string => $cents === null ? '' : Labels::money((int) $cents);
        $when = static fn (mixed $utc): string => $utc === null ? '' : Labels::dateTime((string) $utc);
        $stay = static fn (): array => [
            __('Appartamento', 'lavolta') => $row['apartment'],
            __('Arrivo', 'lavolta') => Labels::date((string) $row['check_in']),
            __('Partenza', 'lavolta') => Labels::date((string) $row['check_out']),
            __('Adulti', 'lavolta') => (string) $row['adults'],
            __('Bambini', 'lavolta') => (string) $row['children'],
            __('Animali', 'lavolta') => (string) $row['pets'],
        ];

        return match ($group) {
            'requests' => [__('Riferimento', 'lavolta') => $row['reference']] + $stay() + [
                __('Nome', 'lavolta') => $row['first_name'],
                __('Cognome', 'lavolta') => $row['last_name'],
                __('Email', 'lavolta') => $row['email'],
                __('Telefono', 'lavolta') => $row['phone'],
                __('Città', 'lavolta') => $row['city'],
                __('Paese', 'lavolta') => $row['country'],
                __('Età dei bambini', 'lavolta') => $row['children_ages'],
                __('Note', 'lavolta') => $row['notes'],
                __('Lingua', 'lavolta') => $row['locale'],
                __('Prezzo indicato', 'lavolta') => $money($row['quoted_total_cents']),
                __('Stato', 'lavolta') => Labels::requestStatus((string) $row['status']),
                __('Consenso privacy', 'lavolta') => $when($row['privacy_accepted_at']),
                __('Decisa il', 'lavolta') => $when($row['decided_at']),
                __('Ricevuta il', 'lavolta') => $when($row['created_at']),
            ],
            'bookings' => [__('Numero', 'lavolta') => (string) $row['id']] + $stay() + [
                __('Origine', 'lavolta') => Labels::origin((string) $row['origin']),
                __('Stato', 'lavolta') => Labels::bookingStatus((string) $row['status']),
                __('Nome dell\'ospite', 'lavolta') => $row['guest_name'],
                __('Email', 'lavolta') => $row['email'],
                __('Telefono', 'lavolta') => $row['phone'],
                __('Totale', 'lavolta') => $money($row['total_cents']),
                __('Note', 'lavolta') => $row['notes'],
                __('Cancellata il', 'lavolta') => $when($row['cancelled_at']),
                __('Motivo della cancellazione', 'lavolta') => $row['cancellation_reason'],
                __('Inserita il', 'lavolta') => $when($row['created_at']),
            ],
            'messages' => [
                __('Riferimento', 'lavolta') => $row['reference'],
                __('Nome', 'lavolta') => $row['first_name'],
                __('Cognome', 'lavolta') => $row['last_name'],
                __('Email', 'lavolta') => $row['email'],
                __('Telefono', 'lavolta') => $row['phone'],
                __('Città', 'lavolta') => $row['city'],
                __('Paese', 'lavolta') => $row['country'],
                __('Arrivo', 'lavolta') => $row['check_in'] === null ? '' : Labels::date((string) $row['check_in']),
                __('Partenza', 'lavolta') => $row['check_out'] === null ? '' : Labels::date((string) $row['check_out']),
                __('Adulti', 'lavolta') => (string) $row['adults'],
                __('Bambini', 'lavolta') => (string) $row['children'],
                __('Animali', 'lavolta') => (string) $row['pets'],
                __('Età dei bambini', 'lavolta') => $row['children_ages'],
                __('Appartamento', 'lavolta') => $row['apartment'],
                __('Messaggio', 'lavolta') => $row['message'],
                __('Lingua', 'lavolta') => $row['locale'],
                __('Consenso privacy', 'lavolta') => $when($row['privacy_accepted_at']),
                __('Ricevuto il', 'lavolta') => $when($row['created_at']),
            ],
            default => [
                __('Tipo', 'lavolta') => Labels::emailType((string) $row['type']),
                __('Stato', 'lavolta') => Labels::emailStatus((string) $row['status']),
                __('Oggetto', 'lavolta') => $row['subject'],
                __('Testo', 'lavolta') => $row['body'],
                __('Inviata il', 'lavolta') => $when($row['sent_at']),
                __('Creata il', 'lavolta') => $when($row['created_at']),
            ],
        };
    }
}
