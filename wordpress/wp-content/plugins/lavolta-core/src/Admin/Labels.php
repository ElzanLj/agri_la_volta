<?php

declare(strict_types=1);

namespace LaVolta\Admin;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use LaVolta\Domain\Money;
use LaVolta\Support\BusinessDay;

/** Italian texts of the admin for stored values. (The other labels arrive with the pages that use them.) */
final class Labels
{
    public const REQUEST_STATUSES = ['pending' => 'In attesa', 'confirmed' => 'Confermata', 'rejected' => 'Rifiutata', 'cancelled' => 'Cancellata'];
    public const BOOKING_STATUSES = ['confirmed' => 'Confermata', 'cancelled' => 'Cancellata'];
    public const ORIGINS = [
        'website' => 'Sito web', 'phone' => 'Telefono', 'email' => 'Email', 'agency' => 'Agenzia', 'novasol' => 'Novasol', 'other' => 'Altro',
    ];
    public const ENTITIES = [
        'booking_request' => 'Richiesta', 'booking' => 'Prenotazione', 'availability_block' => 'Blocco',
        'seasonal_rate' => 'Tariffa', 'pricing_rule' => 'Regola di prezzo', 'apartment' => 'Appartamento', 'admin' => 'Amministratore',
        'media' => 'Foto', 'video' => 'Video', 'contact_message' => 'Messaggio', 'amenity' => 'Servizio', 'site_settings' => 'Impostazioni',
        'page' => 'Pagina', 'page_section' => 'Sezione di pagina',
    ];

    public const APPLIES_TO = ['adult' => 'Adulto', 'child' => 'Bambino', 'pet' => 'Animale', 'stay' => 'Supplemento fisso'];
    public const BASES = ['per_night' => 'per notte', 'per_stay' => 'per soggiorno'];

    public const EMAIL_TYPES = [
        'new_request_admin' => 'Notifica al gestore', 'request_confirmed' => 'Conferma al cliente',
        'request_rejected' => 'Rifiuto al cliente', 'cancellation' => 'Cancellazione al cliente',
        'contact_admin' => 'Messaggio dal sito al gestore',
    ];
    public const EMAIL_STATUSES = ['pending' => 'In coda', 'sending' => 'In invio', 'sent' => 'Inviata', 'failed' => 'Non inviata', 'skipped' => 'Saltata'];

    public static function entity(string $s): string
    {
        return self::ENTITIES[$s] ?? $s;
    }

    public static function emailType(string $s): string
    {
        return self::EMAIL_TYPES[$s] ?? $s;
    }

    public static function emailStatus(string $s): string
    {
        return self::EMAIL_STATUSES[$s] ?? $s;
    }

    public static function requestStatus(string $s): string
    {
        return self::REQUEST_STATUSES[$s] ?? $s;
    }

    public static function bookingStatus(string $s): string
    {
        return self::BOOKING_STATUSES[$s] ?? $s;
    }

    public static function origin(string $s): string
    {
        return self::ORIGINS[$s] ?? $s;
    }

    /** "2027-06-10" => "10/06/2027" */
    public static function date(?string $ymd): string
    {
        if ($ymd === null || $ymd === '') {
            return '—';
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
        return $d === false ? $ymd : $d->format('d/m/Y');
    }

    public static function money(?int $cents): string
    {
        return $cents === null ? '—' : Money::format($cents, 'it');
    }

    /** "15:00:00" => "15:00"; nothing stored gives an empty field. */
    public static function time(?string $time): string
    {
        return $time === null || $time === '' ? '' : substr($time, 0, 5);
    }

    /**
     * A stay in one short piece: "10–15/06/2027", across months "29/07–03/08/2027", across years
     * "28/12/2026–03/01/2027". The second date is the day of departure.
     */
    public static function stayRange(string $checkIn, string $checkOut): string
    {
        $in = DateTimeImmutable::createFromFormat('!Y-m-d', $checkIn);
        $out = DateTimeImmutable::createFromFormat('!Y-m-d', $checkOut);
        if ($in === false || $out === false) {
            return $checkIn . '–' . $checkOut;
        }
        $first = match (true) {
            $in->format('Y-m') === $out->format('Y-m') => $in->format('d'),
            $in->format('Y') === $out->format('Y') => $in->format('d/m'),
            default => $in->format('d/m/Y'),
        };
        return $first . '–' . $out->format('d/m/Y');
    }

    /** "1 notte", "5 notti" between arrival and departure. */
    public static function nights(string $checkIn, string $checkOut): string
    {
        $in = DateTimeImmutable::createFromFormat('!Y-m-d', $checkIn, new DateTimeZone('UTC'));
        $out = DateTimeImmutable::createFromFormat('!Y-m-d', $checkOut, new DateTimeZone('UTC'));
        $n = $in === false || $out === false ? 0 : max(0, (int) $in->diff($out)->days);
        return $n === 1 ? '1 notte' : $n . ' notti';
    }

    /** "2 ad.", "2 ad. + 1 bamb. · 1 anim.": zeros are left out. */
    public static function people(int $adults, int $children, int $pets): string
    {
        $text = $adults . ' ad.' . ($children > 0 ? ' + ' . $children . ' bamb.' : '');
        return $pets > 0 ? $text . ' · ' . $pets . ' anim.' : $text;
    }

    /**
     * How long ago, in the farm's time: "adesso", "5 minuti fa", "3 ore fa", "ieri", "4 giorni fa"; after 30 days
     * the date. The full date and time is for the title attribute (dateTime()).
     *
     * @param DateTimeImmutable|null $now an instant (tests); the real clock by default
     */
    public static function ago(?string $utc, ?DateTimeImmutable $now = null): string
    {
        if ($utc === null || $utc === '') {
            return '—';
        }
        try {
            $then = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        } catch (Exception) {
            return $utc;
        }
        $zone = BusinessDay::timezone();
        $now = ($now ?? new DateTimeImmutable('now'))->setTimezone($zone);
        $then = $then->setTimezone($zone);
        $seconds = $now->getTimestamp() - $then->getTimestamp();
        if ($seconds < 60) {
            return 'adesso';
        }
        if ($seconds < 3600) {
            $m = intdiv($seconds, 60);
            return $m === 1 ? '1 minuto fa' : $m . ' minuti fa';
        }
        $days = (int) (new DateTimeImmutable($then->format('Y-m-d'), new DateTimeZone('UTC')))
            ->diff(new DateTimeImmutable($now->format('Y-m-d'), new DateTimeZone('UTC')))->days;
        if ($days === 0) {
            $h = intdiv($seconds, 3600);
            return $h === 1 ? '1 ora fa' : $h . ' ore fa';
        }
        if ($days === 1) {
            return 'ieri';
        }
        return $days <= 30 ? $days . ' giorni fa' : $then->format('d/m/Y');
    }

    /** UTC database timestamp => the farm's local time. */
    public static function dateTime(?string $utc): string
    {
        if ($utc === null || $utc === '') {
            return '—';
        }
        try {
            return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
                ->setTimezone(BusinessDay::timezone())
                ->format('d/m/Y H:i');
        } catch (Exception) {
            return $utc;
        }
    }
}
