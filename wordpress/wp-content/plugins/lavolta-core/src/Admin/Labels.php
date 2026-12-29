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
