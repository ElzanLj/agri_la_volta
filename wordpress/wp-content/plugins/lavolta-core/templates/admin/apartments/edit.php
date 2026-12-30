<?php
/**
 * One apartment: ONE form for all its details (the service replaces every field, so the form always carries all of
 * them: never split it into forms of their own), divided into sections with an index and a save bar; then the gallery,
 * whose small forms save at once.
 *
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
use LaVolta\Service\ApartmentAdminService;
use LaVolta\Service\ApartmentGalleryService;
use LaVolta\Site\ImageSet;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Menu;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\error_summary;
use function LaVolta\Wp\Admin\field_attrs;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\field_hint;
use function LaVolta\Wp\Admin\invalid_attrs;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;
use function LaVolta\Wp\Admin\text_field;

defined('ABSPATH') || exit;

$field = static fn (string $name, string $label, array $o = []): string => text_field($values, $errors, $name, $label, $o);
/** A box to tick, with what it does on the site. */
$check = static function (string $name, string $label, string $hint) use ($values): string {
    return '<div class="field field-check"><input type="checkbox" id="f-' . e($name) . '" name="' . e($name) . '" value="1"'
        . (old($values, $name) === '1' ? ' checked' : '') . ' aria-describedby="hint-' . e($name) . '">'
        . '<label for="f-' . e($name) . '">' . e($label) . '</label>' . field_hint('hint-' . $name, $hint) . '</div>';
};
$id = (int) $row['id'];
$apartmentUrl = AdminUrl::page('appartamenti', ['id' => $id]);
$photoCount = count($photos);
$galleryMax = ApartmentGalleryService::MAX_PHOTOS;
$sections = [
    'sez-generale' => __('Nome e visibilità', 'lavolta'),
    'sez-capienza' => __('Capienza', 'lavolta'),
    'sez-accesso' => __('Piano e accessibilità', 'lavolta'),
    'sez-servizi' => __('Servizi', 'lavolta'),
    'sez-orari' => __('Orari e prezzo', 'lavolta'),
    'sez-testi-it' => __('Testi in italiano', 'lavolta'),
    'sez-testi-en' => __('Testi in inglese', 'lavolta'),
    'gallery-h' => __('Foto', 'lavolta'),
];
?>
<p><a href="<?= esc_url(AdminUrl::page('appartamenti')) ?>"><?= e(__('← Tutti gli appartamenti', 'lavolta')) ?></a></p>
<p class="a-why"><?= e(__('La scheda dell\'appartamento sul sito e le regole per le richieste. Tutti i campi si salvano insieme con il pulsante «Salva l\'appartamento», sempre visibile in basso. Le foto, in fondo alla pagina, si salvano subito una alla volta.', 'lavolta')) ?></p>
<p><?= e(__('Indirizzo web (non modificabile, per non rompere i link):', 'lavolta')) ?> <code><?= e((string) $row['slug']) ?></code>.</p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale) : ?> <a href="<?= esc_url($apartmentUrl) ?>"><?= e(__('Ricarica i valori attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?= error_summary($errors, 'f-', ['amenity_ids' => 'sez-servizi']) ?>

<nav class="a-toc" aria-label="<?= e(__('Parti della scheda', 'lavolta')) ?>">
    <ol>
<?php foreach ($sections as $anchor => $label) : ?>
        <li><a href="#<?= e($anchor) ?>"><?= e($label) ?></a></li>
<?php endforeach; ?>
    </ol>
</nav>

<form method="post" action="<?= esc_url($apartmentUrl) ?>" class="form-wide" id="apartment-form">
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

    <section class="a-section" id="sez-generale" aria-labelledby="sez-generale-h">
        <h2 id="sez-generale-h"><?= e(__('Nome e visibilità', 'lavolta')) ?></h2>
        <?= $field('name', __('Nome', 'lavolta'), ['attrs' => 'maxlength="100" required', 'hint' => __('Il nome che compare sul sito e nelle email.', 'lavolta'), 'example' => 'Margherita']) ?>
        <?= $field('sort_order', __('Posizione nell\'elenco', 'lavolta'), ['attrs' => 'inputmode="numeric"', 'optional' => true, 'hint' => __('L\'ordine degli appartamenti sul sito: 1 compare per primo, poi 2 e così via. Vuoto vale 0.', 'lavolta'), 'example' => '1']) ?>
        <?= $check('is_active', __('Appartamento visibile sul sito', 'lavolta'), __('Se lo togli, l\'appartamento sparisce dal sito e nessuno può chiederlo. Le richieste e le prenotazioni che esistono già restano.', 'lavolta')) ?>
        <?= $check('accepts_online_requests', __('Si può chiedere dal sito', 'lavolta'), __('Se lo togli, il modulo di richiesta del sito non offre più questo appartamento. Prenotazioni manuali e calendario funzionano come sempre.', 'lavolta')) ?>
        <div class="field">
            <label for="f-management_mode"><?= e(__('Chi gestisce le prenotazioni', 'lavolta')) ?></label>
            <?= field_hint('hint-management_mode', __('Un promemoria per voi: il sito non lo mostra.', 'lavolta')) ?>
            <select id="f-management_mode" name="management_mode"<?= field_attrs($errors, 'management_mode', 'err-management_mode', 'hint-management_mode') ?>>
                <option value="direct"<?= old($values, 'management_mode', 'direct') === 'direct' ? ' selected' : '' ?>><?= e(__('Diretta', 'lavolta')) ?></option>
                <option value="agency"<?= old($values, 'management_mode') === 'agency' ? ' selected' : '' ?>><?= e(__('Temporaneamente tramite agenzia', 'lavolta')) ?></option>
            </select>
            <?= field_error($errors, 'management_mode', 'err-management_mode') ?>
        </div>
        <?= $field('managing_agency', __('Nome dell\'agenzia', 'lavolta'), ['attrs' => 'maxlength="100"', 'optional' => true, 'hint' => __('Solo se sopra hai scelto «tramite agenzia»: con la gestione diretta non viene salvato.', 'lavolta')]) ?>
    </section>

    <section class="a-section" id="sez-capienza" aria-labelledby="sez-capienza-h">
        <h2 id="sez-capienza-h"><?= e(__('Capienza', 'lavolta')) ?></h2>
        <p class="hint"><?= e(__('Un campo lasciato vuoto non mette nessun limite.', 'lavolta')) ?></p>
        <?= $field('max_guests', __('Ospiti massimi (adulti + bambini)', 'lavolta'), ['type' => 'number', 'attrs' => 'min="1" max="50"', 'optional' => true, 'hint' => __('Quante persone può ospitare al massimo, contando anche i bambini. Il modulo del sito non accetta richieste con più persone.', 'lavolta'), 'example' => '4']) ?>
        <?= $check('min_guests_enabled', __('Regola «numero minimo di persone» attiva', 'lavolta'), __('Se è attiva, chi chiede disponibilità dal sito per meno persone di questo numero non può inviare la richiesta per questo appartamento e vede l\'invito a contattarvi. Se la spegni, vale di nuovo «almeno 1 adulto» e il numero qui sotto resta salvato per quando la riaccendi. Le richieste e le prenotazioni che esistono già non cambiano.', 'lavolta')) ?>
        <?= $field('min_guests', __('Numero minimo di persone (adulti + bambini)', 'lavolta'), ['type' => 'number', 'attrs' => 'min="1" max="50"', 'optional' => true, 'hint' => __('Obbligatorio se la regola è attiva; non può superare gli ospiti massimi.', 'lavolta'), 'example' => '2']) ?>
        <?= $field('max_children', __('Bambini massimi', 'lavolta'), ['type' => 'number', 'attrs' => 'min="0" max="20"', 'optional' => true, 'hint' => __('Non può superare gli ospiti massimi. Se lo lasci vuoto, nessun limite.', 'lavolta')]) ?>
        <?= $field('max_pets', __('Animali massimi', 'lavolta'), ['type' => 'number', 'attrs' => 'min="0" max="20"', 'optional' => true, 'hint' => __('Scrivi 0 se gli animali non sono ammessi. Se lo lasci vuoto, nessun limite.', 'lavolta')]) ?>
        <div class="field-row">
            <?= $field('bedrooms', __('Camere', 'lavolta'), ['type' => 'number', 'attrs' => 'min="0" max="30"', 'optional' => true, 'hint' => __('Il numero di camere da letto. Compare nella scheda dell\'appartamento.', 'lavolta')]) ?>
            <?= $field('beds', __('Letti', 'lavolta'), ['type' => 'number', 'attrs' => 'min="0" max="60"', 'optional' => true, 'hint' => __('Il numero di letti (un letto matrimoniale conta 1). Compare nella scheda dell\'appartamento.', 'lavolta')]) ?>
        </div>
    </section>

    <section class="a-section" id="sez-accesso" aria-labelledby="sez-accesso-h">
        <h2 id="sez-accesso-h"><?= e(__('Piano e accessibilità', 'lavolta')) ?></h2>
        <?= $field('floor', __('Piano', 'lavolta'), ['attrs' => 'maxlength="50"', 'optional' => true, 'hint' => __('Massimo 50 caratteri. Se lo lasci vuoto, non compare sul sito.', 'lavolta'), 'example' => __('Piano terra', 'lavolta')]) ?>
        <div class="field">
            <label for="f-step_free"><?= e(__('Accessibile senza scale', 'lavolta')) ?></label>
            <?= field_hint('hint-step_free', __('È un\'affermazione sul tuo alloggio, visibile agli ospiti: scegli «Sì» solo dopo aver verificato di persona che non ci sono gradini dall\'auto all\'ingresso e dentro l\'appartamento. Se non sei sicuro lascia «Non indicato»: sul sito non compare nulla.', 'lavolta')) ?>
            <select id="f-step_free" name="step_free"<?= field_attrs($errors, 'step_free', 'err-step_free', 'hint-step_free') ?>>
                <option value=""<?= old($values, 'step_free') === '' ? ' selected' : '' ?>><?= e(__('Non indicato', 'lavolta')) ?></option>
                <option value="1"<?= old($values, 'step_free') === '1' ? ' selected' : '' ?>><?= e(__('Sì', 'lavolta')) ?></option>
                <option value="0"<?= old($values, 'step_free') === '0' ? ' selected' : '' ?>><?= e(__('No', 'lavolta')) ?></option>
            </select>
            <?= field_error($errors, 'step_free', 'err-step_free') ?>
        </div>
    </section>

    <section class="a-section" id="sez-servizi" aria-labelledby="sez-servizi-h">
        <h2 id="sez-servizi-h"><?= e(__('Servizi', 'lavolta')) ?></h2>
        <fieldset aria-describedby="hint-amenity_ids<?= isset($errors['amenity_ids']) ? ' err-amenity_ids' : '' ?>">
            <legend><?= e(__('Servizi di questo appartamento', 'lavolta')) ?></legend>
            <p class="hint" id="hint-amenity_ids"><?= e(sprintf(__('Spunta quelli che l\'appartamento offre: compaiono nella sua scheda. Al massimo %d servizi. Se non ne spunti nessuno, la sezione «Servizi» non compare. L\'elenco si gestisce in', 'lavolta'), ApartmentAdminService::MAX_AMENITIES)) ?> <a href="<?= esc_url(AdminUrl::page('servizi')) ?>"><?= e(__('Servizi', 'lavolta')) ?></a>.</p>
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
        </fieldset>
    </section>

    <section class="a-section" id="sez-orari" aria-labelledby="sez-orari-h">
        <h2 id="sez-orari-h"><?= e(__('Orari e prezzo indicativo', 'lavolta')) ?></h2>
        <p class="hint"><?= e(__('Se lasci vuoti gli orari, valgono quelli comuni di', 'lavolta')) ?> <?php if (Menu::has('impostazioni')) : ?><a href="<?= esc_url(AdminUrl::page('impostazioni')) ?>"><?= e(__('Impostazioni', 'lavolta')) ?></a><?php else : ?><?= e(__('Impostazioni', 'lavolta')) ?><?php endif; ?>.</p>
        <div class="field-row">
            <?= $field('check_in_from', __('Arrivo dalle', 'lavolta'), ['type' => 'time', 'optional' => true, 'hint' => __('L\'ora da cui gli ospiti possono arrivare.', 'lavolta'), 'example' => '15:00']) ?>
            <?= $field('check_in_until', __('Arrivo fino alle', 'lavolta'), ['type' => 'time', 'optional' => true, 'hint' => __('L\'ora entro cui arrivare.', 'lavolta'), 'example' => '19:00']) ?>
            <?= $field('check_out_until', __('Partenza entro le', 'lavolta'), ['type' => 'time', 'optional' => true, 'hint' => __('L\'ora entro cui lasciare l\'appartamento il giorno della partenza.', 'lavolta'), 'example' => '10:00']) ?>
        </div>
        <?= $field('indicative_price', __('Prezzo indicativo a notte (euro)', 'lavolta'), ['attrs' => 'inputmode="decimal"', 'optional' => true, 'hint' => __('Compare come «da … a notte» solo se l\'appartamento non ha ancora tariffe nel Listino; con le tariffe il sito mostra il prezzo più basso del listino. Non entra mai nei calcoli.', 'lavolta'), 'example' => '90']) ?>
    </section>

<?php foreach (['it' => [__('Italiano', 'lavolta'), __('Testi in italiano', 'lavolta'), 'sez-testi-it'], 'en' => [__('Inglese', 'lavolta'), __('Testi in inglese', 'lavolta'), 'sez-testi-en']] as $locale => [$name, $heading, $anchor]) : ?>
    <section class="a-section" id="<?= e($anchor) ?>" aria-labelledby="<?= e($anchor) ?>-h">
        <h2 id="<?= e($anchor) ?>-h"><?= e($heading) ?></h2>
<?php if ($locale === 'en') : ?>
        <p class="hint"><?= e(__('Per le pagine inglesi del sito. Un testo inglese lasciato vuoto non viene mai sostituito da quello italiano.', 'lavolta')) ?></p>
<?php endif; ?>
        <?= $field("short_description_{$locale}", sprintf(__('Descrizione breve per le schede (%s)', 'lavolta'), $name), ['attrs' => 'maxlength="160"', 'optional' => true, 'hint' => __('Massimo 160 caratteri, una riga. Compare nelle schede e come descrizione per Google se manca quella dedicata. Se la lasci vuota, la scheda mostra solo i dati numerici.', 'lavolta')]) ?>
        <?= $field("description_{$locale}", sprintf(__('Descrizione (%s)', 'lavolta'), $name), ['rows' => 5, 'attrs' => 'maxlength="5000"', 'optional' => true, 'hint' => __('Il testo della pagina dell\'appartamento. Massimo 5000 caratteri. Se la lasci vuota, la pagina non ha la descrizione.', 'lavolta')]) ?>
        <?= $field("rules_{$locale}", sprintf(__('Regole (%s)', 'lavolta'), $name), ['rows' => 4, 'attrs' => 'maxlength="5000"', 'optional' => true, 'hint' => __('Le regole proprie di questo appartamento. Massimo 5000 caratteri. Se le lasci vuote, valgono le regole della casa comuni di Impostazioni.', 'lavolta')]) ?>
        <?= $field("amenities_{$locale}", sprintf(__('Servizi in testo libero (%s)', 'lavolta'), $name), ['rows' => 4, 'attrs' => 'maxlength="2000"', 'optional' => true, 'hint' => __('Vecchio elenco, una voce per riga: si usa solo se non spunti nessun servizio nella parte «Servizi».', 'lavolta')]) ?>
        <?= $field("meta_title_{$locale}", sprintf(__('Titolo per i motori di ricerca (%s)', 'lavolta'), $name), ['attrs' => 'maxlength="255"', 'optional' => true, 'hint' => __('Il titolo che Google mostra nei risultati: meglio sotto i 60 caratteri.', 'lavolta'), 'example' => __('Appartamento Margherita – Agriturismo La Volta', 'lavolta')]) ?>
        <?= $field("meta_description_{$locale}", sprintf(__('Descrizione per i motori di ricerca (%s)', 'lavolta'), $name), ['attrs' => 'maxlength="300"', 'optional' => true, 'hint' => __('Le due righe sotto il titolo nei risultati di Google: meglio sotto i 155 caratteri. Se la lasci vuota si usa la descrizione breve.', 'lavolta')]) ?>
    </section>
<?php endforeach; ?>

    <div class="a-savebar">
        <button type="submit" class="button"><?= e(__('Salva l\'appartamento', 'lavolta')) ?></button>
        <span class="hint"><?= e(__('Salva tutte le parti della scheda insieme.', 'lavolta')) ?></span>
    </div>
</form>

<section aria-labelledby="gallery-h">
    <h2 id="gallery-h"><?= e(sprintf(__('Foto (%1$d di %2$d)', 'lavolta'), $photoCount, $galleryMax)) ?></h2>
    <p class="hint"><?= e(__('La prima foto è la copertina: compare nelle schede e nell\'anteprima sui social. Le foto si caricano dalla pagina', 'lavolta')) ?> <a href="<?= esc_url(AdminUrl::page('foto')) ?>"><?= e(__('Foto', 'lavolta')) ?></a>. <?= e(__('Togliere una foto da qui non la cancella dalla libreria. Se l\'appartamento non ha foto, sul sito resta il segnaposto.', 'lavolta')) ?></p>
    <p class="lv-notice"><?= e(__('I pulsanti di questa parte salvano subito la galleria e ricaricano la pagina: se hai cambiato qualcosa nella scheda qui sopra, prima premi «Salva l\'appartamento».', 'lavolta')) ?></p>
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
<?php foreach (['photo_up' => [__('Sposta prima', 'lavolta'), $i > 0], 'photo_down' => [__('Sposta dopo', 'lavolta'), $i < $photoCount - 1], 'photo_remove' => [__('Togli dalla galleria', 'lavolta'), true]] as $action => [$label, $enabled]) : ?>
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
