<?php

declare(strict_types=1);

namespace LaVolta\Admin;

use LaVolta\Domain\ConflictException;

/** Italian texts for the validation and state codes raised by the services. */
final class ErrorMessages
{
    private const MESSAGES = [
        // dates and stays
        'invalid_date' => 'Data non valida.',
        'check_out_not_after_check_in' => 'La data di partenza deve essere successiva a quella di arrivo.',
        'end_not_after_start' => 'La data finale deve essere successiva a quella iniziale.',
        'stay_too_long' => 'Il periodo è troppo lungo.',
        'check_in_in_past' => 'La data di arrivo è nel passato.',
        'check_in_too_far' => 'La data di arrivo è troppo lontana.',
        // guests and people
        'invalid_adults' => 'Numero di adulti non valido (almeno 1).',
        'invalid_children' => 'Numero di bambini non valido.',
        'invalid_pets' => 'Numero di animali non valido.',
        'over_capacity' => 'Supera la capienza dell\'appartamento.',
        'below_min_guests' => 'Sono meno delle persone minime previste per questo appartamento.',
        'min_guests_required' => 'Con la regola attiva serve il numero minimo di persone.',
        'min_over_capacity' => 'Il numero minimo di persone non può superare gli ospiti massimi.',
        'check_in_too_soon' => 'La data di arrivo è troppo vicina rispetto al preavviso richiesto.',
        'invalid_origin' => 'Origine non valida.',
        'invalid_guest_name' => 'Indica il nome dell\'ospite (massimo 200 caratteri).',
        'invalid_email' => 'Indirizzo email non valido.',
        'invalid_phone' => 'Numero di telefono non valido.',
        'notes_too_long' => 'Le note sono troppo lunghe (massimo 2000 caratteri).',
        'invalid_total' => 'Importo totale non valido.',
        'reason_too_long' => 'Il testo è troppo lungo.',
        'invalid_apartment' => 'Appartamento non valido.',
        // pricing
        'overlaps_existing_period' => 'Si sovrappone a un altro periodo attivo dello stesso appartamento.',
        'invalid_label' => 'Etichetta non valida (da 1 a 100 caratteri).',
        'invalid_amount' => 'Importo non valido (es. 80 oppure 80,50).',
        'invalid_min_nights' => 'Soggiorno minimo non valido (da 1 a 60 notti).',
        'invalid_applies_to' => 'Tipo di voce non valido.',
        'invalid_charge_basis' => 'Modalità di addebito non valida.',
        'invalid_free_units' => 'Quantità gratuita non valida.',
        'free_units_not_allowed_for_stay' => 'Un supplemento fisso non può avere quantità gratuite.',
        'invalid_sort_order' => 'Ordine non valido (da -1000 a 1000).',
        // apartments
        'invalid_name' => 'Nome non valido (da 1 a 100 caratteri).',
        'invalid_management_mode' => 'Modalità di gestione non valida.',
        'invalid_agency' => 'Nome agenzia troppo lungo.',
        'invalid_number' => 'Numero non valido.',
        'invalid_time' => 'Orario non valido (HH:MM).',
        'text_too_long' => 'Testo troppo lungo.',
        'invalid_amenities' => 'Servizi non validi: al massimo 30 voci, una per riga, ciascuna di massimo 100 caratteri.',
        // site settings
        'invalid_phone_number' => 'Numero non valido: servono da 6 a 20 cifre, con un eventuale + iniziale (per esempio +39 0521 123456).',
        'invalid_whatsapp' => 'Numero WhatsApp non valido: scrivilo con il prefisso, per esempio +39 333 1234567.',
        'invalid_vat_length' => 'La Partita IVA deve avere 11 cifre.',
        'invalid_vat_checksum' => 'Controlla le cifre: questa Partita IVA non risulta valida.',
        'invalid_url' => 'Indirizzo non valido: deve iniziare con https:// e non contenere spazi.',
        'check_in_order' => '«Arrivo dalle» deve essere prima di «Arrivo entro le».',
        'notice_text_required' => 'Scrivi il testo dell\'avviso in italiano, oppure spegni l\'avviso.',
        'notice_ended' => 'La data di fine è già passata: scegli una data da oggi in poi, oppure spegni l\'avviso.',
        // apartment content (prompt 20)
        'children_over_capacity' => 'I bambini massimi non possono superare la capienza massima.',
        'invalid_floor' => 'Piano troppo lungo (massimo 50 caratteri).',
        'invalid_step_free' => 'Scelta non valida.',
        'unknown_amenity' => 'Servizio non valido.',
        'too_many_amenities' => 'Massimo 30 servizi per appartamento.',
        'invalid_amenity_name' => 'Nome non valido (da 2 a 60 caratteri).',
        'amenity_name_taken' => 'Esiste già un servizio con questo nome.',
        'gallery_full' => 'La galleria ha già 20 foto: toglierne una prima di aggiungerne altre.',
        'photo_already_in_gallery' => 'Questa foto è già nella galleria.',
        'media_not_found' => 'Foto non trovata nella libreria.',
        'photo_not_found' => 'Foto non trovata in questa galleria.',
        'amenity_not_found' => 'Servizio non trovato.',
        // photos
        'alt_required' => 'Descrivi la foto in italiano: serve a chi non la vede (per esempio «Soggiorno con camino e divano»).',
        'alt_length' => 'La descrizione deve avere da 5 a 150 caratteri.',
        'alt_generic' => 'Scrivi una descrizione vera di ciò che si vede, non il nome del file né una parola come «foto» o «IMG_1234».',
        'credit_length' => 'Il credito può avere al massimo 150 caratteri.',
        'credit_url_invalid' => 'L\'indirizzo della fonte deve cominciare con https://.',
        'focus_invalid' => 'Scegli uno dei punti d\'interesse dell\'elenco.',
        'provenance_required' => 'Conferma che la foto è tua o che hai il permesso di pubblicarla.',
        'invalid_media_quota' => 'Spazio per le foto non valido: da 200 a 20000 MB.',
        'no_bank_details' => 'Non scrivere coordinate bancarie (numero di conto): si comunicano a mano. Descrivi solo le condizioni.',
        'invalid_min_notice' => 'Preavviso non valido: un numero intero da 0 a 30 giorni.',
        // pages and sections (prompt 21)
        'title_too_long' => 'Il titolo può avere al massimo 120 caratteri.',
        'intro_too_long' => 'L\'introduzione può avere al massimo 1000 caratteri.',
        'meta_title_too_long' => 'Il titolo per Google può avere al massimo 120 caratteri.',
        'meta_description_too_long' => 'La descrizione per Google può avere al massimo 300 caratteri.',
        'body_too_long' => 'Il testo può avere al massimo 5000 caratteri.',
        'link_text_too_long' => 'Il testo del link può avere al massimo 60 caratteri.',
        'invalid_text' => 'Testo non valido.',
        'section_title_required' => 'Una sezione visibile ha bisogno di un titolo in italiano (oppure nascondila).',
        'section_proposal' => 'Il titolo contiene ancora «[DA VERIFICARE]» o «[DA SCRIVERE]»: controlla o scrivi il testo, togli la scritta dal titolo e poi mostra la sezione.',
        'section_content_required' => 'Una sezione visibile ha bisogno di un testo in italiano o di una foto (oppure nascondila).',
        'link_incomplete' => 'Il link ha bisogno sia del testo sia dell\'indirizzo: compila entrambi o lasciali vuoti.',
        'sections_full' => 'Questa pagina ha già 30 sezioni, il massimo: eliminane una prima di aggiungerne altre.',
        'section_not_found' => 'Sezione non trovata in questa pagina.',
        'page_not_found' => 'Pagina non trovata.',
        'page_no_sections' => 'Questa pagina non ha sezioni.',
        // states
        'request_not_found' => 'Richiesta non trovata.',
        'request_not_pending' => 'La richiesta è già stata gestita.',
        'request_expired' => 'La data di arrivo di questa richiesta è già passata: non si può confermare. Puoi solo rifiutarla.',
        'booking_not_found' => 'Prenotazione non trovata.',
        'booking_not_confirmed' => 'La prenotazione non è confermata (forse è già stata cancellata).',
        'booking_not_cancelled' => 'La prenotazione non è cancellata: non c\'è nulla da ripristinare (forse è già stata ripristinata).',
        'block_not_found' => 'Blocco non trovato.',
        'apartment_not_found' => 'Appartamento non trovato.',
        'rate_not_found' => 'Tariffa non trovata.',
        'choose_rates' => 'Scegli almeno un periodo da copiare.',
        'choose_apartments' => 'Scegli almeno un appartamento su cui copiare (al massimo 30).',
        'invalid_years' => 'Numero di anni non valido.',
        'rule_not_found' => 'Regola non trovata.',
    ];

    /** Warnings (WarningsException): said, never blocking; the admin ticks "save anyway". */
    private const WARNINGS = [
        'below_min_guests' => 'Sono meno delle persone minime previste per questo appartamento ({min}). È un\'eccezione: puoi salvare comunque.',
        'amount_zero' => 'L\'importo è 0 euro: questa voce non addebiterà nulla. Se è voluto (per esempio si prezza solo a persona), conferma.',
        'amount_very_high' => 'L\'importo supera i 1.000 euro: controlla di non aver sbagliato la virgola. Se è giusto, conferma.',
    ];

    /** @param array<string, mixed> $context values for the {placeholders} of the message */
    public static function warning(string $code, array $context = []): string
    {
        $text = self::WARNINGS[$code] ?? self::forCode($code);
        foreach ($context as $name => $value) {
            if (is_scalar($value)) {
                $text = str_replace('{' . $name . '}', (string) $value, $text);
            }
        }
        return $text;
    }

    public static function forCode(string $code): string
    {
        return self::MESSAGES[$code] ?? 'Valore non valido.';
    }

    /**
     * @param array<string, string> $errors field => code
     * @return array<string, string> field => Italian message
     */
    public static function forFields(array $errors): array
    {
        return array_map(self::forCode(...), $errors);
    }

    public static function conflict(ConflictException $e): string
    {
        $parts = [];
        foreach ($e->conflicts() as $c) {
            $what = (isset($c['apartment_name']) ? $c['apartment_name'] . ': ' : '') . ($c['type'] === 'booking' ? 'prenotazione n. ' . $c['id'] : 'blocco n. ' . $c['id']);
            $parts[] = $what . ' dal ' . Labels::date($c['start_date']) . ' al ' . Labels::date($c['end_date']);
        }
        return 'Le date non sono disponibili: ' . implode('; ', $parts) . '.';
    }
}
