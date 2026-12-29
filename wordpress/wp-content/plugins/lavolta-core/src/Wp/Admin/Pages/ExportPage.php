<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use DateTimeImmutable;
use LaVolta\Admin\Labels;
use LaVolta\Domain\Money;
use LaVolta\Repository\ListFilters;
use LaVolta\Support\BusinessDay;
use LaVolta\Support\Csv;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Auth\WpReauthStore;

/**
 * CSV files of requests and bookings (SPEC §31). They hold personal data: the download is a POST with its nonce,
 * asks for the password again and is sent from load-{hook}, before any output. Text written by guests cannot
 * become a formula in a spreadsheet (see Csv).
 */
final class ExportPage extends RecordPage
{
    public function slug(): string
    {
        return AdminUrl::slug('export');
    }

    public function title(): string
    {
        return __('Esportazione dati', 'lavolta');
    }

    protected function prepare(): void
    {
        $this->screen();
    }

    protected function handlePost(): void
    {
        $this->verifyPost('export');

        $kind = Input::post('csv');
        if ($kind !== 'richieste' && $kind !== 'prenotazioni') {
            $this->screen(400, __('Scegli quale elenco scaricare.', 'lavolta'));
            return;
        }
        $filters = $kind === 'richieste'
            ? ListFilters::fromQuery(Input::postAll(), Labels::REQUEST_STATUSES)
            : ListFilters::fromQuery(Input::postAll(), Labels::BOOKING_STATUSES, withOrigin: true);
        if (!$filters->isValid()) {
            $this->screen(400, __('Filtri non validi: controlla le date e riprova.', 'lavolta'));
            return;
        }
        // After the checks of the form, before any personal data is read.
        if (!WpReauthStore::guard()->isFresh()) {
            $this->redirect(AdminUrl::confirmPassword('admin.php?page=' . $this->slug()));
        }

        $this->download($kind === 'richieste' ? $this->requestsCsv($filters) : $this->bookingsCsv($filters), $kind . '-' . BusinessDay::today() . '.csv');
    }

    private function screen(int $status = 200, ?string $notice = null): void
    {
        $this->show('export/index', $this->title(), ['apartments' => $this->queries()->apartments(), 'notice' => $notice], $status);
    }

    private function download(string $csv, string $filename): never
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
        header('Cache-Control: no-store, private, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        // The byte order mark lets Excel read the accents. The cells are neutralised by Csv, not HTML: nothing to escape.
        echo "\xEF\xBB\xBF" . $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }

    private function requestsCsv(ListFilters $filters): string
    {
        $csv = Csv::row([
            __('Riferimento', 'lavolta'), __('Stato', 'lavolta'), __('Appartamento', 'lavolta'), __('Arrivo', 'lavolta'), __('Partenza', 'lavolta'),
            __('Notti', 'lavolta'), __('Adulti', 'lavolta'), __('Bambini', 'lavolta'), __('Animali', 'lavolta'), __('Nome', 'lavolta'),
            __('Cognome', 'lavolta'), __('Email', 'lavolta'), __('Telefono', 'lavolta'), __('Note', 'lavolta'), __('Lingua', 'lavolta'),
            __('Totale (EUR)', 'lavolta'), __('Ricevuta il', 'lavolta'), __('Decisa il', 'lavolta'),
            __('Città', 'lavolta'), __('Paese', 'lavolta'), __('Età dei bambini', 'lavolta'),
        ]);
        foreach ($this->queries()->requests($filters, paginate: false) as $r) {
            $csv .= Csv::row([
                $r['reference'], Labels::requestStatus((string) $r['status']), $r['apartment_name'],
                $r['check_in'], $r['check_out'], self::nights($r), $r['adults'], $r['children'], $r['pets'],
                $r['first_name'], $r['last_name'], $r['email'], $r['phone'], $r['notes'], $r['locale'],
                self::amount($r['quoted_total_cents']), Labels::dateTime($r['created_at']), $r['decided_at'] === null ? '' : Labels::dateTime($r['decided_at']),
                $r['city'], $r['country'], $r['children_ages'],
            ]);
        }
        return $csv;
    }

    private function bookingsCsv(ListFilters $filters): string
    {
        $csv = Csv::row([
            __('N.', 'lavolta'), __('Stato', 'lavolta'), __('Origine', 'lavolta'), __('Appartamento', 'lavolta'), __('Arrivo', 'lavolta'),
            __('Partenza', 'lavolta'), __('Notti', 'lavolta'), __('Adulti', 'lavolta'), __('Bambini', 'lavolta'), __('Animali', 'lavolta'),
            __('Ospite', 'lavolta'), __('Email', 'lavolta'), __('Telefono', 'lavolta'), __('Totale (EUR)', 'lavolta'), __('Note', 'lavolta'),
            __('Richiesta', 'lavolta'), __('Creata il', 'lavolta'), __('Cancellata il', 'lavolta'), __('Motivo cancellazione', 'lavolta'),
        ]);
        foreach ($this->queries()->bookings($filters, paginate: false) as $b) {
            $csv .= Csv::row([
                $b['id'], Labels::bookingStatus((string) $b['status']), Labels::origin((string) $b['origin']), $b['apartment_name'],
                $b['check_in'], $b['check_out'], self::nights($b), $b['adults'], $b['children'], $b['pets'],
                $b['guest_name'], $b['email'], $b['phone'], self::amount($b['total_cents']), $b['notes'], $b['request_reference'],
                Labels::dateTime($b['created_at']), $b['cancelled_at'] === null ? '' : Labels::dateTime($b['cancelled_at']), $b['cancellation_reason'],
            ]);
        }
        return $csv;
    }

    /** @param array<string, mixed> $row */
    private static function nights(array $row): int
    {
        return (int) (new DateTimeImmutable((string) $row['check_in']))->diff(new DateTimeImmutable((string) $row['check_out']))->days;
    }

    private static function amount(mixed $cents): string
    {
        return $cents === null ? '' : Money::plain((int) $cents);
    }
}
