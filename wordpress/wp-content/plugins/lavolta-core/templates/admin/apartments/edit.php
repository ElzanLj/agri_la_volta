<?php
/**
 * @var array<string, mixed> $row
 * @var array<string, string> $values
 * @var list<string> $selected ids of the amenities that are ticked
 * @var int $version
 * @var array<string, string> $errors
 * @var ?string $notice
 * @var bool $stale
 * @var list<array<string, mixed>>|null $affected requests and bookings the change touches, awaiting confirmation
 * @var list<array<string, mixed>> $catalogue the amenities
 * @var list<array<string, mixed>> $photos the gallery, in order (entry_id and the media columns)
 * @var list<array<string, mixed>> $available photographs of the library not yet in the gallery
 */

use LaVolta\Admin\Labels;
use LaVolta\Service\ApartmentGalleryService;
use LaVolta\Site\ImageSet;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Menu;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\invalid_attrs;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;

defined('ABSPATH') || exit;

/** Renders a labelled text/number input with its error message. */
$input = static function (string $field, string $label, string $type = 'text', string $extra = '', string $hint = '') use ($values, $errors): string {
    $id = 'f-' . $field;
    $describedBy = trim(($hint !== '' ? 'hint-' . $field : '') . (isset($errors[$field]) ? ' err-' . $field : ''));
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . '<input type="' . e($type) . '" id="' . e($id) . '" name="' . e($field) . '" value="' . e(old($values, $field)) . '" ' . $extra
        . ($describedBy !== '' ? ' aria-describedby="' . e($describedBy) . '"' : '') . (isset($errors[$field]) ? ' aria-invalid="true"' : '') . '>'
        . ($hint !== '' ? '<p class="hint" id="hint-' . e($field) . '">' . e($hint) . '</p>' : '')
        . field_error($errors, $field, 'err-' . $field) . '</div>';
};
$area = static function (string $field, string $label, int $max) use ($values, $errors): string {
    $id = 'f-' . $field;
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . '<textarea id="' . e($id) . '" name="' . e($field) . '" rows="4" maxlength="' . $max . '"' . invalid_attrs($errors, $field, 'err-' . $field) . '>'
        . e(old($values, $field)) . '</textarea>' . field_error($errors, $field, 'err-' . $field) . '</div>';
};
$id = (int) $row['id'];
$apartmentUrl = AdminUrl::page('appartamenti', ['id' => $id]);
$photoCount = count($photos);
$galleryMax = ApartmentGalleryService::MAX_PHOTOS;
?>
<p><a href="<?= esc_url(AdminUrl::page('appartamenti')) ?>"><?= e(__('← Tutti gli appartamenti', 'lavolta')) ?></a></p>
<p><?= e(__('Indirizzo web (non modificabile, per non rompere i link):', 'lavolta')) ?> <code><?= e((string) $row['slug']) ?></code>.</p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale) : ?> <a href="<?= esc_url($apartmentUrl) ?>"><?= e(__('Ricarica i valori attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Controlla i campi evidenziati.', 'lavolta')) ?></p>
<?php endif; ?>

<section aria-labelledby="gallery-h">
    <h2 id="gallery-h"><?= e(sprintf(__('Foto (%1$d di %2$d)', 'lavolta'), $photoCount, $galleryMax)) ?></h2>
    <p class="hint"><?= e(__('La prima foto è la copertina: compare nelle schede e nell\'anteprima sui social. Le foto si caricano dalla pagina', 'lavolta')) ?> <a href="<?= esc_url(AdminUrl::page('foto')) ?>"><?= e(__('Foto', 'lavolta')) ?></a>. <?= e(__('Togliere una foto da qui non la cancella dalla libreria. Se l\'appartamento non ha foto, sul sito resta il segnaposto.', 'lavolta')) ?></p>
<?php if ($photos === []) : ?>
    <p><?= e(__('Nessuna foto in questa galleria.', 'lavolta')) ?></p>
<?php else : ?>
    <ol class="media-list">
<?php foreach ($photos as $i => $photo) : ?>
        <li>
            <div class="media-thumb"><?= ImageSet::pictureFromMedia($photo, 'it', false, 'media-photo', '12rem') ?></div>
            <div class="media-info">
                <p><strong><?= e($i === 0 ? __('Copertina', 'lavolta') : sprintf(__('Foto %d', 'lavolta'), $i + 1)) ?></strong> · <?= e(sprintf(__('foto n. %d', 'lavolta'), (int) $photo['id'])) ?></p>
                <p><?= e((string) $photo['alt_it']) ?><?= ($photo['alt_en'] ?? '') === '' ? ' <span class="tag">' . e(__('manca EN', 'lavolta')) . '</span>' : '' ?></p>
                <div class="actions">
<?php foreach (['photo_up' => [__('Su', 'lavolta'), $i > 0], 'photo_down' => [__('Giù', 'lavolta'), $i < $photoCount - 1], 'photo_remove' => [__('Togli', 'lavolta'), true]] as $action => [$label, $enabled]) : ?>
                    <form method="post" action="<?= esc_url($apartmentUrl) ?>" class="inline-form">
                        <?= nonce_field($action, $id) ?>
                        <input type="hidden" name="lavolta_form" value="<?= e($action) ?>">
                        <input type="hidden" name="entry_id" value="<?= (int) $photo['entry_id'] ?>">
                        <button type="submit" class="button button-secondary button-small"<?= $enabled ? '' : ' disabled' ?>><?= e($label) ?><span class="visually-hidden"> <?= e(sprintf(__('la foto n. %d', 'lavolta'), (int) $photo['id'])) ?></span></button>
                    </form>
<?php endforeach; ?>
                </div>
            </div>
        </li>
<?php endforeach; ?>
    </ol>
<?php endif; ?>
    <?= field_error($errors, 'media_id', 'err-media_id') ?>
<?php if ($photoCount >= $galleryMax) : ?>
    <p class="notice"><?= e(sprintf(__('La galleria ha già %d foto, il massimo: toglierne una per aggiungerne altre.', 'lavolta'), $galleryMax)) ?></p>
<?php elseif ($available === []) : ?>
    <p class="hint"><?= e(__('Non ci sono altre foto nella libreria da aggiungere.', 'lavolta')) ?> <a href="<?= esc_url(AdminUrl::page('foto')) ?>"><?= e(__('Carica una foto', 'lavolta')) ?></a>.</p>
<?php else : ?>
    <form method="post" action="<?= esc_url($apartmentUrl) ?>" class="form-narrow">
        <?= nonce_field('photo_add', $id) ?>
        <input type="hidden" name="lavolta_form" value="photo_add">
        <div class="field">
            <label for="f-media_id"><?= e(__('Aggiungi una foto dalla libreria', 'lavolta')) ?></label>
            <select id="f-media_id" name="media_id"<?= invalid_attrs($errors, 'media_id', 'err-media_id') ?>>
<?php foreach ($available as $photo) : ?>
                <option value="<?= (int) $photo['id'] ?>"><?= e(sprintf(__('n. %1$d — %2$s', 'lavolta'), (int) $photo['id'], (string) $photo['alt_it'])) ?></option>
<?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="button button-secondary"><?= e(__('Aggiungi alla galleria', 'lavolta')) ?></button>
    </form>
<?php endif; ?>
</section>

<form method="post" action="<?= esc_url($apartmentUrl) ?>" class="form-narrow">
    <?= nonce_field('apartment_update', $id) ?>
    <input type="hidden" name="lavolta_form" value="apartment_update">
    <?= row_version_field($version) ?>

<?php if ($affected !== null && $affected !== []) : ?>
    <div class="alert alert-error" role="alert" id="consequences">
        <p><strong><?= e(__('Attenzione: questa modifica tocca richieste e prenotazioni che esistono già.', 'lavolta')) ?></strong> <?= e(__('Non è stato salvato nulla. Elenco (non viene cambiato nulla di ciò che è elencato):', 'lavolta')) ?></p>
        <ul>
<?php foreach ($affected as $item) : ?>
            <li><?= e(sprintf(
                /* translators: 1: "Prenotazione" or "Richiesta", 2: its number, 3: arrival, 4: departure, 5: number of people, 6: "persona" or "persone", 7: the reasons */
                __('%1$s %2$s — dal %3$s al %4$s, %5$d %6$s (%7$s)', 'lavolta'),
                $item['type'] === 'booking' ? __('Prenotazione', 'lavolta') : __('Richiesta', 'lavolta'),
                (string) $item['ref'],
                Labels::date((string) $item['check_in']),
                Labels::date((string) $item['check_out']),
                (int) $item['guests'],
                (int) $item['guests'] === 1 ? __('persona', 'lavolta') : __('persone', 'lavolta'),
                implode('; ', $item['reasons']),
            )) ?></li>
<?php endforeach; ?>
        </ul>
        <div class="field field-check">
            <input type="checkbox" id="f-confirm_consequences" name="confirm_consequences" value="1">
            <label for="f-confirm_consequences"><?= e(__('Ho capito, salva comunque', 'lavolta')) ?></label>
        </div>
    </div>
<?php endif; ?>

    <?= $input('name', __('Nome', 'lavolta'), 'text', 'maxlength="100" required', __('Il nome che compare sul sito e nelle email, per esempio «Margherita».', 'lavolta')) ?>
    <?= $input('sort_order', __('Ordine di visualizzazione', 'lavolta'), 'text', 'inputmode="numeric"', __('La posizione nell\'elenco degli appartamenti sul sito: 1 compare per primo, poi 2 e così via.', 'lavolta')) ?>

    <div class="field">
        <label><input type="checkbox" name="is_active" value="1"<?= old($values, 'is_active') === '1' ? ' checked' : '' ?>> <?= e(__('Appartamento attivo (visibile sul sito)', 'lavolta')) ?></label>
    </div>
    <div class="field">
        <label><input type="checkbox" name="accepts_online_requests" value="1"<?= old($values, 'accepts_online_requests') === '1' ? ' checked' : '' ?>> <?= e(__('Accetta richieste dal sito', 'lavolta')) ?></label>
    </div>

    <div class="field">
        <label for="f-management_mode"><?= e(__('Gestione', 'lavolta')) ?></label>
        <select id="f-management_mode" name="management_mode"<?= invalid_attrs($errors, 'management_mode', 'err-management_mode') ?>>
            <option value="direct"<?= old($values, 'management_mode', 'direct') === 'direct' ? ' selected' : '' ?>><?= e(__('Diretta', 'lavolta')) ?></option>
            <option value="agency"<?= old($values, 'management_mode') === 'agency' ? ' selected' : '' ?>><?= e(__('Temporaneamente tramite agenzia', 'lavolta')) ?></option>
        </select>
        <?= field_error($errors, 'management_mode', 'err-management_mode') ?>
    </div>
    <?= $input('managing_agency', __('Agenzia (solo se gestito da agenzia)', 'lavolta'), 'text', 'maxlength="100"', __('Il nome dell\'agenzia che gestisce le prenotazioni di questo appartamento. Lascialo vuoto se lo gestite voi.', 'lavolta')) ?>

    <h2><?= e(__('Capienza e dotazioni', 'lavolta')) ?></h2>
    <p><?= e(__('Lasciare vuoto = non configurato (nessun limite applicato).', 'lavolta')) ?></p>
    <?= $input('max_guests', __('Ospiti massimi (adulti + bambini)', 'lavolta'), 'number', 'min="1" max="50"', __('Quante persone può ospitare al massimo, contando anche i bambini. Il modulo del sito non accetta richieste con più persone.', 'lavolta')) ?>
    <div class="field field-check">
        <input type="checkbox" id="f-min_guests_enabled" name="min_guests_enabled" value="1"<?= old($values, 'min_guests_enabled') === '1' ? ' checked' : '' ?> aria-describedby="hint-min_guests_enabled">
        <label for="f-min_guests_enabled"><?= e(__('Regola «numero minimo di persone» attiva', 'lavolta')) ?></label>
        <p class="hint" id="hint-min_guests_enabled"><?= e(__('Se è attiva, chi chiede disponibilità dal sito per meno persone di questo numero non può inviare la richiesta per questo appartamento e vede l\'invito a contattarvi. Se la spegni, vale di nuovo «almeno 1 adulto» e il numero qui sotto resta salvato per quando la riaccendi. Le richieste e le prenotazioni che esistono già non cambiano.', 'lavolta')) ?></p>
    </div>
    <?= $input('min_guests', __('Numero minimo di persone (adulti + bambini)', 'lavolta'), 'number', 'min="1" max="50"', __('Obbligatorio se la regola è attiva; non può superare gli ospiti massimi. Esempio: 2.', 'lavolta')) ?>
    <?= $input('max_children', __('Bambini massimi', 'lavolta'), 'number', 'min="0" max="20"', __('Non può superare gli ospiti massimi. Se lo lasci vuoto, nessun limite.', 'lavolta')) ?>
    <?= $input('max_pets', __('Animali massimi', 'lavolta'), 'number', 'min="0" max="20"', __('Scrivi 0 se gli animali non sono ammessi. Se lo lasci vuoto, nessun limite.', 'lavolta')) ?>
    <?= $input('bedrooms', __('Camere', 'lavolta'), 'number', 'min="0" max="30"', __('Il numero di camere da letto. Compare nella scheda dell\'appartamento.', 'lavolta')) ?>
    <?= $input('beds', __('Letti', 'lavolta'), 'number', 'min="0" max="60"', __('Il numero di letti (un letto matrimoniale conta 1). Compare nella scheda dell\'appartamento.', 'lavolta')) ?>

    <h2><?= e(__('Piano e accessibilità', 'lavolta')) ?></h2>
    <?= $input('floor', __('Piano', 'lavolta'), 'text', 'maxlength="50"', __('Per esempio «Piano terra» o «Primo piano». Massimo 50 caratteri. Se lo lasci vuoto, non compare sul sito.', 'lavolta')) ?>
    <div class="field">
        <label for="f-step_free"><?= e(__('Accessibile senza scale', 'lavolta')) ?></label>
        <select id="f-step_free" name="step_free" aria-describedby="hint-step_free<?= isset($errors['step_free']) ? ' err-step_free' : '' ?>"<?= isset($errors['step_free']) ? ' aria-invalid="true"' : '' ?>>
            <option value=""<?= old($values, 'step_free') === '' ? ' selected' : '' ?>><?= e(__('Non indicato', 'lavolta')) ?></option>
            <option value="1"<?= old($values, 'step_free') === '1' ? ' selected' : '' ?>><?= e(__('Sì', 'lavolta')) ?></option>
            <option value="0"<?= old($values, 'step_free') === '0' ? ' selected' : '' ?>><?= e(__('No', 'lavolta')) ?></option>
        </select>
        <p class="hint" id="hint-step_free"><?= e(__('È un\'affermazione sul tuo alloggio, visibile agli ospiti: scegli «Sì» solo dopo aver verificato di persona che non ci sono gradini dall\'auto all\'ingresso e dentro l\'appartamento. Se non sei sicuro lascia «Non indicato»: sul sito non compare nulla.', 'lavolta')) ?></p>
        <?= field_error($errors, 'step_free', 'err-step_free') ?>
    </div>

    <h2><?= e(__('Servizi', 'lavolta')) ?></h2>
    <fieldset>
        <legend><?= e(__('Servizi di questo appartamento', 'lavolta')) ?></legend>
<?php if ($catalogue === []) : ?>
        <p><?= e(__('Il catalogo dei servizi è vuoto.', 'lavolta')) ?> <a href="<?= esc_url(AdminUrl::page('servizi')) ?>"><?= e(__('Aggiungi i servizi', 'lavolta')) ?></a>.</p>
<?php else : ?>
<?php foreach ($catalogue as $amenity) : ?>
        <div class="field field-check">
            <input type="checkbox" id="f-amenity-<?= (int) $amenity['id'] ?>" name="amenity_ids[]" value="<?= (int) $amenity['id'] ?>"<?= in_array((string) (int) $amenity['id'], $selected, true) ? ' checked' : '' ?>>
            <label for="f-amenity-<?= (int) $amenity['id'] ?>"><?= e((string) $amenity['name_it']) ?><?= (int) $amenity['is_active'] === 1 ? '' : ' ' . e(__('(non attivo: non compare sul sito)', 'lavolta')) ?></label>
        </div>
<?php endforeach; ?>
<?php endif; ?>
        <?= field_error($errors, 'amenity_ids', 'err-amenity_ids') ?>
        <p class="hint"><?= e(__('Al massimo 30 servizi. Se non ne spunti nessuno, la sezione «Servizi» non compare. L\'elenco si gestisce in', 'lavolta')) ?> <a href="<?= esc_url(AdminUrl::page('servizi')) ?>"><?= e(__('Servizi', 'lavolta')) ?></a>.</p>
    </fieldset>

    <h2><?= e(__('Orari e prezzo indicativo', 'lavolta')) ?></h2>
    <p class="hint"><?= e(__('Se lasci vuoti gli orari, valgono quelli comuni di', 'lavolta')) ?> <?php if (Menu::has('impostazioni')) : ?><a href="<?= esc_url(AdminUrl::page('impostazioni')) ?>"><?= e(__('Impostazioni', 'lavolta')) ?></a><?php else : ?><?= e(__('Impostazioni', 'lavolta')) ?><?php endif; ?>.</p>
    <?= $input('check_in_from', __('Arrivo dalle', 'lavolta'), 'time', '', __('L\'ora da cui gli ospiti possono arrivare, per esempio 15:00.', 'lavolta')) ?>
    <?= $input('check_in_until', __('Arrivo fino alle', 'lavolta'), 'time', '', __('L\'ora entro cui arrivare, per esempio 19:00.', 'lavolta')) ?>
    <?= $input('check_out_until', __('Partenza entro le', 'lavolta'), 'time', '', __('L\'ora entro cui lasciare l\'appartamento il giorno della partenza, per esempio 10:00.', 'lavolta')) ?>
    <?= $input('indicative_price', __('Prezzo indicativo a notte (euro)', 'lavolta'), 'text', 'inputmode="decimal"', __('Compare come «da … a notte» solo se l\'appartamento non ha ancora tariffe nel Listino; con le tariffe il sito mostra il prezzo più basso del listino. Non entra mai nei calcoli.', 'lavolta')) ?>

<?php foreach (['it' => [__('Italiano', 'lavolta'), __('Testi in italiano', 'lavolta')], 'en' => [__('Inglese', 'lavolta'), __('Testi in inglese', 'lavolta')]] as $locale => [$name, $heading]) : ?>
    <h2><?= e($heading) ?></h2>
    <?= $input("short_description_{$locale}", sprintf(__('Descrizione breve per le schede (%s)', 'lavolta'), $name), 'text', 'maxlength="160"', __('Massimo 160 caratteri, una riga. Compare nelle schede e come descrizione per Google se manca quella dedicata. Se la lasci vuota, la scheda mostra solo i dati numerici.', 'lavolta')) ?>
    <?= $area("description_{$locale}", sprintf(__('Descrizione (%s)', 'lavolta'), $name), 5000) ?>
    <?= $area("rules_{$locale}", sprintf(__('Regole (%s)', 'lavolta'), $name), 5000) ?>
    <?= $area("amenities_{$locale}", sprintf(__('Servizi in testo libero (%s) — vecchio elenco, una voce per riga: si usa solo se non spunti nessun servizio sopra', 'lavolta'), $name), 2000) ?>
    <?= $input("meta_title_{$locale}", sprintf(__('Titolo per i motori di ricerca (%s)', 'lavolta'), $name), 'text', 'maxlength="255"', __('Facoltativo. Il titolo che Google mostra nei risultati: meglio sotto i 60 caratteri, per esempio «Appartamento Margherita – Agriturismo La Volta».', 'lavolta')) ?>
    <?= $input("meta_description_{$locale}", sprintf(__('Descrizione per i motori di ricerca (%s)', 'lavolta'), $name), 'text', 'maxlength="300"', __('Facoltativo. Le due righe sotto il titolo nei risultati di Google: meglio sotto i 155 caratteri. Se la lasci vuota si usa la descrizione breve.', 'lavolta')) ?>
<?php endforeach; ?>

    <button type="submit" class="button"><?= e(__('Salva', 'lavolta')) ?></button>
</form>
