<?php
/**
 * The settings of the site: ONE form (notice_active missing from the POST means "off", so a part saved on its own would
 * switch the notice off), divided into sections with an index and a save bar.
 *
 * @var array<string, string> $values
 * @var int $version
 * @var list<array{id: int, label: string}> $photos
 * @var array<string, string> $errors messages by field
 * @var ?string $notice
 * @var bool $stale
 */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\error_summary;
use function LaVolta\Wp\Admin\field_attrs;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\field_hint;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\optional_mark;
use function LaVolta\Wp\Admin\row_version_field;
use function LaVolta\Wp\Admin\text_field;

defined('ABSPATH') || exit;

/** An optional field (all of them are, except the Italian notice when the notice is on), with its hint and its error. */
$field = static fn (string $name, string $label, array $o = []): string => text_field($values, $errors, $name, $label, $o + ['optional' => true]);
$sections = [
    'sez-avviso' => __('Avviso', 'lavolta'),
    'sez-contatti' => __('Contatti', 'lavolta'),
    'sez-azienda' => __('Dati aziendali', 'lavolta'),
    'sez-immagini' => __('Immagini', 'lavolta'),
    'sez-link' => __('Link', 'lavolta'),
    'sez-comuni' => __('Orari e regole comuni', 'lavolta'),
    'sez-prenotazioni' => __('Prenotazioni', 'lavolta'),
    'sez-foto' => __('Spazio per le foto', 'lavolta'),
];
?>
<p class="a-why"><?= e(__('I dati che compaiono in tutto il sito e nelle email. Ogni campo dice a cosa serve e cosa succede sul sito se lo lasci vuoto. Tutte le parti si salvano insieme con «Salva le impostazioni», sempre visibile in basso; dopo il salvataggio le modifiche sono subito visibili.', 'lavolta')) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale) : ?> <a href="<?= admin_link('impostazioni') ?>"><?= e(__('Ricarica le impostazioni attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?= error_summary($errors) ?>

<nav class="a-toc" aria-label="<?= e(__('Parti delle impostazioni', 'lavolta')) ?>">
    <ol>
<?php foreach ($sections as $anchor => $label) : ?>
        <li><a href="#<?= e($anchor) ?>"><?= e($label) ?></a></li>
<?php endforeach; ?>
    </ol>
</nav>

<form method="post" action="<?= esc_url(AdminUrl::page('impostazioni')) ?>" class="form-wide" id="settings-form">
    <?= nonce_field('settings_save') ?>
    <input type="hidden" name="lavolta_form" value="settings_save">
    <?= row_version_field($version) ?>

    <fieldset id="sez-avviso">
        <legend><?= e(__('Avviso su tutte le pagine', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Una riga in cima a ogni pagina del sito, per esempio «Chiusi dal 7 gennaio al 15 febbraio». Testo semplice, senza link.', 'lavolta')) ?></p>
        <div class="field field-check">
            <input type="checkbox" id="f-notice_active" aria-describedby="hint-notice_active" name="notice_active" value="1"<?= old($values, 'notice_active') === '1' ? ' checked' : '' ?>>
            <label for="f-notice_active"><?= e(__('Mostra l\'avviso in cima a tutte le pagine', 'lavolta')) ?></label>
            <?= field_hint('hint-notice_active', __('Spunta per accendere l\'avviso; togli la spunta per spegnerlo. Il testo resta salvato.', 'lavolta')) ?>
        </div>
        <?= text_field($values, $errors, 'notice_text_it', __('Testo dell\'avviso (italiano)', 'lavolta'), ['attrs' => 'maxlength="200"', 'hint' => __('Massimo 200 caratteri. Obbligatorio se l\'avviso è acceso.', 'lavolta'), 'example' => __('Chiusi dal 7 gennaio al 15 febbraio', 'lavolta')]) ?>
        <?= $field('notice_text_en', __('Notice text (English)', 'lavolta'), ['attrs' => 'maxlength="200"', 'hint' => __('Lo stesso avviso in inglese. Massimo 200 caratteri. Se lo lasci vuoto, sulle pagine inglesi l\'avviso non compare.', 'lavolta')]) ?>
        <?= $field('notice_until', __('Visibile fino al', 'lavolta'), ['type' => 'date', 'hint' => __('L\'ultimo giorno in cui l\'avviso compare. Se lo lasci vuoto, resta visibile finché non lo spegni.', 'lavolta')]) ?>
    </fieldset>

    <fieldset id="sez-contatti">
        <legend><?= e(__('Contatti', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Compaiono sul sito per chi vuole chiamarvi o scrivervi. Se un campo resta vuoto e il tecnico ha scritto un valore di riserva nella configurazione del server, compare quello; altrimenti non compare nulla.', 'lavolta')) ?></p>
        <div class="field-row">
            <?= $field('phone_landline', __('Telefono fisso', 'lavolta'), ['type' => 'tel', 'attrs' => 'maxlength="30" autocomplete="off"', 'hint' => __('Da 6 a 20 cifre, con il prefisso.', 'lavolta'), 'example' => '+39 0123 456789']) ?>
            <?= $field('phone_mobile', __('Cellulare', 'lavolta'), ['type' => 'tel', 'attrs' => 'maxlength="30" autocomplete="off"', 'hint' => __('Da 6 a 20 cifre. Se lo lasci vuoto, non compare.', 'lavolta'), 'example' => '+39 333 1234567']) ?>
        </div>
        <?= $field('phone_hours_it', __('Orari in cui rispondete al telefono (italiano)', 'lavolta'), ['attrs' => 'maxlength="100"', 'hint' => __('Massimo 100 caratteri. Se lo lasci vuoto, accanto al telefono non compare nessun orario.', 'lavolta'), 'example' => __('tutti i giorni 9–20', 'lavolta')]) ?>
        <?= $field('phone_hours_en', __('Phone hours (English)', 'lavolta'), ['attrs' => 'maxlength="100"', 'hint' => __('Massimo 100 caratteri. Se lo lasci vuoto, sulle pagine inglesi non compare nessun orario.', 'lavolta'), 'example' => 'every day 9am–8pm']) ?>
        <div class="field-row">
            <?= $field('email', __('Email pubblica', 'lavolta'), ['type' => 'email', 'attrs' => 'maxlength="254" autocomplete="off"', 'hint' => __('L\'indirizzo mostrato ai visitatori, diverso da quello che riceve le notifiche. Massimo 254 caratteri.', 'lavolta'), 'example' => 'info@esempio.it']) ?>
            <?= $field('whatsapp', __('WhatsApp', 'lavolta'), ['type' => 'tel', 'attrs' => 'maxlength="30" autocomplete="off"', 'hint' => __('Un numero valido; senza prefisso si assume l\'Italia (+39). Se lo lasci vuoto, il pulsante WhatsApp non compare da nessuna parte.', 'lavolta'), 'example' => '+39 333 1234567']) ?>
        </div>
        <?= $field('address', __('Indirizzo', 'lavolta'), ['rows' => 3, 'attrs' => 'maxlength="300"', 'hint' => __('Massimo 300 caratteri, anche su più righe. Se lo lasci vuoto, non compare.', 'lavolta')]) ?>
    </fieldset>

    <fieldset id="sez-azienda">
        <legend><?= e(__('Dati aziendali', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Compaiono nel piè di pagina di tutte le pagine, solo se compilati. Chiedi al tuo consulente quali dati sono obbligatori sul sito.', 'lavolta')) ?></p>
        <?= $field('company_name', __('Ragione sociale', 'lavolta'), ['attrs' => 'maxlength="200"', 'hint' => __('Massimo 200 caratteri. Se lo lasci vuoto, non compare.', 'lavolta')]) ?>
        <div class="field-row">
            <?= $field('vat_number', __('Partita IVA', 'lavolta'), ['attrs' => 'maxlength="14" inputmode="numeric" autocomplete="off"', 'hint' => __('11 cifre; il sistema controlla che siano giuste. Se lo lasci vuoto, non compare.', 'lavolta')]) ?>
            <?= $field('rea_number', __('REA', 'lavolta'), ['attrs' => 'maxlength="30"', 'hint' => __('Il numero REA della Camera di commercio. Massimo 30 caratteri. Se lo lasci vuoto, non compare.', 'lavolta')]) ?>
        </div>
        <?= $field('cin_code', __('Codice identificativo nazionale (CIN)', 'lavolta'), ['attrs' => 'maxlength="30" autocomplete="off"', 'hint' => __('Il codice della struttura ricettiva, come vi è stato assegnato. Massimo 30 caratteri. Se lo lasci vuoto, non compare.', 'lavolta')]) ?>
    </fieldset>

    <fieldset id="sez-immagini">
        <legend><?= e(__('Immagini del piè di pagina e della mappa', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Le foto si caricano prima da Sito › Foto; qui si sceglie quale usare.', 'lavolta')) ?></p>
<?php foreach ([
    'footer_mark_media_id' => [__('Marchio nel piè di pagina', 'lavolta'), __('Per esempio la targa dell\'agriturismo. Se non ne scegli uno, non compare.', 'lavolta')],
    'map_media_id' => [__('Immagine della mappa', 'lavolta'), __('Se non ne scegli una, il sito mostra la mappa disegnata.', 'lavolta')],
] as $name => [$label, $hint]) : ?>
        <div class="field">
            <label for="f-<?= e($name) ?>"><?= e($label) ?><?= optional_mark() ?></label>
            <?= field_hint('hint-' . $name, $hint) ?>
            <select id="f-<?= e($name) ?>" name="<?= e($name) ?>"<?= field_attrs($errors, $name, 'err-' . $name, 'hint-' . $name) ?>>
                <option value=""><?= e(__('Nessuna', 'lavolta')) ?></option>
<?php foreach ($photos as $photo) : ?>
                <option value="<?= e((string) $photo['id']) ?>"<?= old($values, $name) === (string) $photo['id'] ? ' selected' : '' ?>><?= e($photo['label']) ?></option>
<?php endforeach; ?>
            </select>
            <?= field_error($errors, $name, 'err-' . $name) ?>
        </div>
<?php endforeach; ?>
    </fieldset>

    <fieldset id="sez-link">
        <legend><?= e(__('Link', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Solo indirizzi che iniziano con https://, senza spazi. Massimo 500 caratteri ciascuno. Un campo vuoto non mostra nessun link.', 'lavolta')) ?></p>
        <?= $field('maps_url', __('Link «Apri in Google Maps»', 'lavolta'), ['type' => 'url', 'attrs' => 'maxlength="500" autocomplete="off"', 'hint' => __('Se lo lasci vuoto, il sito costruisce il link dall\'indirizzo (se c\'è); senza indirizzo né link, il pulsante non compare.', 'lavolta'), 'example' => 'https://maps.app.goo.gl/…']) ?>
        <?= $field('tripadvisor_url', __('Recensioni TripAdvisor', 'lavolta'), ['type' => 'url', 'attrs' => 'maxlength="500" autocomplete="off"', 'hint' => __('L\'indirizzo della vostra pagina su TripAdvisor, copiato dal browser.', 'lavolta')]) ?>
        <?= $field('google_reviews_url', __('Recensioni Google', 'lavolta'), ['type' => 'url', 'attrs' => 'maxlength="500" autocomplete="off"', 'hint' => __('L\'indirizzo delle vostre recensioni su Google, copiato dal browser.', 'lavolta')]) ?>
        <?= $field('instagram_url', __('Instagram', 'lavolta'), ['type' => 'url', 'attrs' => 'maxlength="500" autocomplete="off"', 'hint' => __('L\'indirizzo del vostro profilo Instagram.', 'lavolta'), 'example' => 'https://www.instagram.com/…']) ?>
        <?= $field('facebook_url', __('Facebook', 'lavolta'), ['type' => 'url', 'attrs' => 'maxlength="500" autocomplete="off"', 'hint' => __('L\'indirizzo della vostra pagina Facebook.', 'lavolta'), 'example' => 'https://www.facebook.com/…']) ?>
    </fieldset>

    <fieldset id="sez-comuni">
        <legend><?= e(__('Valori comuni a tutti gli appartamenti', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Valgono per tutti gli appartamenti che non hanno valori propri: se un appartamento ha un suo orario o le sue regole, vince quello dell\'appartamento. Se li lasci vuoti, gli appartamenti senza valori propri non mostrano orari né regole.', 'lavolta')) ?></p>
        <div class="field-row">
            <?= $field('default_check_in_from', __('Arrivo dalle', 'lavolta'), ['type' => 'time', 'hint' => __('L\'ora da cui si può arrivare.', 'lavolta'), 'example' => '15:00']) ?>
            <?= $field('default_check_in_until', __('Arrivo entro le', 'lavolta'), ['type' => 'time', 'hint' => __('Deve venire dopo «Arrivo dalle».', 'lavolta'), 'example' => '19:00']) ?>
            <?= $field('default_check_out_until', __('Partenza entro le', 'lavolta'), ['type' => 'time', 'hint' => __('L\'ora entro cui lasciare l\'appartamento.', 'lavolta'), 'example' => '10:00']) ?>
        </div>
        <?= $field('house_rules_it', __('Regole della casa comuni (italiano)', 'lavolta'), ['rows' => 3, 'attrs' => 'maxlength="2000"', 'hint' => __('Massimo 2000 caratteri. Una riga per regola.', 'lavolta'), 'example' => __('Non si fuma negli appartamenti.', 'lavolta')]) ?>
        <?= $field('house_rules_en', __('House rules (English)', 'lavolta'), ['rows' => 3, 'attrs' => 'maxlength="2000"', 'hint' => __('Massimo 2000 caratteri. Se lo lasci vuoto, sulle pagine inglesi le regole comuni non compaiono.', 'lavolta')]) ?>
    </fieldset>

    <fieldset id="sez-prenotazioni">
        <legend><?= e(__('Prenotazioni', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Cosa vede chi chiede disponibilità dal sito.', 'lavolta')) ?></p>
        <?= $field('min_notice_days', __('Preavviso minimo per l\'arrivo (giorni)', 'lavolta'), ['type' => 'number', 'attrs' => 'min="0" max="30" inputmode="numeric"', 'hint' => __('Da 0 a 30. Con 1, chi chiede oggi può arrivare da domani; con 0 anche oggi. Se lo lasci vuoto vale 1 giorno.', 'lavolta'), 'example' => '1']) ?>
        <?= $field('conditions_it', __('Condizioni di cancellazione e pagamento (italiano)', 'lavolta'), ['rows' => 3, 'attrs' => 'maxlength="3000"', 'hint' => __('Massimo 3000 caratteri. Compaiono nel riepilogo prima dell\'invio e nell\'email di conferma. Se lo lasci vuoto, non compare nulla. Non scrivere coordinate bancarie: si comunicano a mano. Fai verificare il testo da un consulente.', 'lavolta')]) ?>
        <?= $field('conditions_en', __('Cancellation and payment conditions (English)', 'lavolta'), ['rows' => 3, 'attrs' => 'maxlength="3000"', 'hint' => __('Massimo 3000 caratteri. Se lo lasci vuoto, sulle pagine e nelle email in inglese le condizioni non compaiono (mai il testo italiano).', 'lavolta')]) ?>
        <?= $field('tourist_tax_note_it', __('Nota sulla tassa di soggiorno (italiano)', 'lavolta'), ['attrs' => 'maxlength="300"', 'hint' => __('Massimo 300 caratteri. Solo una frase, nessun calcolo. Se lo lasci vuoto, non compare nulla.', 'lavolta'), 'example' => __('tassa di soggiorno esclusa, da pagare in struttura', 'lavolta')]) ?>
        <?= $field('tourist_tax_note_en', __('Tourist tax note (English)', 'lavolta'), ['attrs' => 'maxlength="300"', 'hint' => __('Massimo 300 caratteri. Se lo lasci vuoto, sulle pagine inglesi la nota non compare.', 'lavolta')]) ?>
    </fieldset>

    <fieldset id="sez-foto">
        <legend><?= e(__('Foto', 'lavolta')) ?></legend>
        <?= $field('media_quota_mb', __('Spazio massimo per le foto (MB)', 'lavolta'), ['type' => 'number', 'attrs' => 'min="200" max="20000" inputmode="numeric"', 'hint' => __('Da 200 a 20000. Conta le foto e tutte le loro versioni. Se lo lasci vuoto vale 1500 MB (1,5 GB); a 80% compare un avviso nella pagina Foto e oltre il limite non si possono caricare altre foto.', 'lavolta'), 'example' => '1500']) ?>
    </fieldset>

    <div class="a-savebar">
        <button type="submit" class="button"><?= e(__('Salva le impostazioni', 'lavolta')) ?></button>
        <span class="hint"><?= e(__('Salva tutte le parti insieme.', 'lavolta')) ?></span>
    </div>
</form>
