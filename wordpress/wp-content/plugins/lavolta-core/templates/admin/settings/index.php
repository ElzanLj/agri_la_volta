<?php
/**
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
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;

defined('ABSPATH') || exit;

/**
 * One labelled field with its hint ("maximum N characters", what happens when it is left empty) and its error.
 * The hint and the error are both linked to the control with aria-describedby.
 */
$field = static function (string $name, string $label, string $type = 'text', string $hint = '', string $extra = '', bool $area = false) use ($values, $errors): string {
    $id = 'f-' . $name;
    $describedBy = ($hint !== '' ? 'hint-' . $name : '') . (isset($errors[$name]) ? ' err-' . $name : '');
    $attrs = ($describedBy !== '' ? ' aria-describedby="' . e(trim($describedBy)) . '"' : '') . (isset($errors[$name]) ? ' aria-invalid="true"' : '');
    $control = $area
        ? '<textarea id="' . e($id) . '" name="' . e($name) . '" rows="3" ' . $extra . $attrs . '>' . e(old($values, $name)) . '</textarea>'
        : '<input type="' . e($type) . '" id="' . e($id) . '" name="' . e($name) . '" value="' . e(old($values, $name)) . '" ' . $extra . $attrs . '>';
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>' . $control
        . ($hint !== '' ? '<p class="hint" id="hint-' . e($name) . '">' . e($hint) . '</p>' : '')
        . field_error($errors, $name, 'err-' . $name) . '</div>';
};
?>
<p><?= e(__('I dati che compaiono in tutto il sito e nelle email. Sotto ogni campo facoltativo trovi cosa succede sul sito se lo lasci vuoto. Dopo il salvataggio le modifiche sono subito visibili.', 'lavolta')) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale) : ?> <a href="<?= admin_link('impostazioni') ?>"><?= e(__('Ricarica le impostazioni attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []) : ?>
<div class="alert alert-error" role="alert">
    <strong><?= e(sprintf(_n('Non salvato: %d campo da correggere.', 'Non salvato: %d campi da correggere.', count($errors), 'lavolta'), count($errors))) ?></strong>
    <ul>
<?php foreach ($errors as $name => $message) : ?>
        <li><a href="#f-<?= e($name) ?>"><?= e($message) ?></a></li>
<?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<form method="post" action="<?= esc_url(AdminUrl::page('impostazioni')) ?>" class="form-wide">
    <?= nonce_field('settings_save') ?>
    <input type="hidden" name="lavolta_form" value="settings_save">
    <?= row_version_field($version) ?>

    <fieldset>
        <legend><?= e(__('Avviso su tutte le pagine', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Una riga in cima a ogni pagina del sito, per esempio «Chiusi dal 7 gennaio al 15 febbraio». Testo semplice, senza link.', 'lavolta')) ?></p>
        <div class="field field-check">
            <input type="checkbox" id="f-notice_active" name="notice_active" value="1"<?= old($values, 'notice_active') === '1' ? ' checked' : '' ?>>
            <label for="f-notice_active"><?= e(__('Mostra l\'avviso in cima a tutte le pagine', 'lavolta')) ?></label>
        </div>
        <?= $field('notice_text_it', __('Testo dell\'avviso (italiano)', 'lavolta'), 'text', __('Massimo 200 caratteri. Obbligatorio se l\'avviso è acceso.', 'lavolta'), 'maxlength="200"') ?>
        <?= $field('notice_text_en', __('Notice text (English)', 'lavolta'), 'text', __('Massimo 200 caratteri. Se lo lasci vuoto, sulle pagine inglesi l\'avviso non compare.', 'lavolta'), 'maxlength="200"') ?>
        <?= $field('notice_until', __('Visibile fino al', 'lavolta'), 'date', __('L\'ultimo giorno in cui l\'avviso compare. Se lo lasci vuoto, resta visibile finché non lo spegni.', 'lavolta')) ?>
    </fieldset>

    <fieldset>
        <legend><?= e(__('Contatti', 'lavolta')) ?></legend>
        <div class="field-row">
            <?= $field('phone_landline', __('Telefono fisso', 'lavolta'), 'tel', __('Da 6 a 20 cifre, con il prefisso. Se lo lasci vuoto, non compare sul sito (vale il numero di PUBLIC_PHONE in .env, se c\'è).', 'lavolta'), 'maxlength="30" autocomplete="off"') ?>
            <?= $field('phone_mobile', __('Cellulare', 'lavolta'), 'tel', __('Come sopra. Se lo lasci vuoto, non compare.', 'lavolta'), 'maxlength="30" autocomplete="off"') ?>
        </div>
        <?= $field('phone_hours_it', __('Orari in cui rispondete al telefono (italiano)', 'lavolta'), 'text', __('Massimo 100 caratteri, per esempio «tutti i giorni 9–20». Se lo lasci vuoto, accanto al telefono non compare nessun orario.', 'lavolta'), 'maxlength="100"') ?>
        <?= $field('phone_hours_en', __('Phone hours (English)', 'lavolta'), 'text', __('Massimo 100 caratteri. Se lo lasci vuoto, sulle pagine inglesi non compare nessun orario.', 'lavolta'), 'maxlength="100"') ?>
        <div class="field-row">
            <?= $field('email', __('Email pubblica', 'lavolta'), 'email', __('Massimo 254 caratteri. È l\'indirizzo mostrato ai visitatori, diverso da quello che riceve le notifiche. Se lo lasci vuoto, non compare (vale PUBLIC_EMAIL in .env, se c\'è).', 'lavolta'), 'maxlength="254" autocomplete="off"') ?>
            <?= $field('whatsapp', __('WhatsApp', 'lavolta'), 'tel', __('Un numero valido; senza prefisso si assume l\'Italia (+39). Se lo lasci vuoto, il pulsante WhatsApp non compare da nessuna parte (vale WHATSAPP_NUMBER in .env, se c\'è).', 'lavolta'), 'maxlength="30" autocomplete="off"') ?>
        </div>
        <?= $field('address', __('Indirizzo', 'lavolta'), 'text', __('Massimo 300 caratteri, anche su più righe. Se lo lasci vuoto, non compare (vale PUBLIC_ADDRESS in .env, se c\'è).', 'lavolta'), 'maxlength="300"', true) ?>
    </fieldset>

    <fieldset>
        <legend><?= e(__('Dati aziendali', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Compaiono nel piè di pagina di tutte le pagine, solo se compilati. Chiedi al tuo consulente quali dati sono obbligatori sul sito.', 'lavolta')) ?></p>
        <?= $field('company_name', __('Ragione sociale', 'lavolta'), 'text', __('Massimo 200 caratteri. Se lo lasci vuoto, non compare.', 'lavolta'), 'maxlength="200"') ?>
        <div class="field-row">
            <?= $field('vat_number', __('Partita IVA', 'lavolta'), 'text', __('11 cifre. Se lo lasci vuoto, non compare.', 'lavolta'), 'maxlength="14" inputmode="numeric" autocomplete="off"') ?>
            <?= $field('rea_number', __('REA', 'lavolta'), 'text', __('Massimo 30 caratteri. Se lo lasci vuoto, non compare.', 'lavolta'), 'maxlength="30"') ?>
        </div>
        <?= $field('cin_code', __('Codice identificativo nazionale (CIN)', 'lavolta'), 'text', __('Massimo 30 caratteri. Se lo lasci vuoto, non compare.', 'lavolta'), 'maxlength="30" autocomplete="off"') ?>
    </fieldset>

    <fieldset>
        <legend><?= e(__('Immagini del piè di pagina e della mappa', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Le foto si caricano prima da Sito › Foto.', 'lavolta')) ?></p>
<?php foreach ([
    'footer_mark_media_id' => [__('Marchio nel piè di pagina (per esempio la targa agriturismo)', 'lavolta'), __('Se non ne scegli uno, non compare.', 'lavolta')],
    'map_media_id' => [__('Immagine della mappa', 'lavolta'), __('Se non ne scegli una, il sito mostra la mappa disegnata.', 'lavolta')],
] as $name => [$label, $hint]) : ?>
        <div class="field">
            <label for="f-<?= e($name) ?>"><?= e($label) ?></label>
            <select id="f-<?= e($name) ?>" name="<?= e($name) ?>" aria-describedby="hint-<?= e($name) ?>">
                <option value=""><?= e(__('Nessuna', 'lavolta')) ?></option>
<?php foreach ($photos as $photo) : ?>
                <option value="<?= e((string) $photo['id']) ?>"<?= old($values, $name) === (string) $photo['id'] ? ' selected' : '' ?>><?= e($photo['label']) ?></option>
<?php endforeach; ?>
            </select>
            <p class="hint" id="hint-<?= e($name) ?>"><?= e($hint) ?></p>
            <?= field_error($errors, $name, 'err-' . $name) ?>
        </div>
<?php endforeach; ?>
    </fieldset>

    <fieldset>
        <legend><?= e(__('Link', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Solo indirizzi che iniziano con https://, senza spazi. Massimo 500 caratteri ciascuno. Un campo vuoto non mostra nessun link.', 'lavolta')) ?></p>
        <?= $field('maps_url', __('Link «Apri in Google Maps»', 'lavolta'), 'url', __('Se lo lasci vuoto, il sito costruisce il link dall\'indirizzo (se c\'è); senza indirizzo né link, il pulsante non compare.', 'lavolta'), 'maxlength="500" autocomplete="off"') ?>
        <?= $field('tripadvisor_url', __('Recensioni TripAdvisor', 'lavolta'), 'url', '', 'maxlength="500" autocomplete="off"') ?>
        <?= $field('google_reviews_url', __('Recensioni Google', 'lavolta'), 'url', '', 'maxlength="500" autocomplete="off"') ?>
        <?= $field('instagram_url', __('Instagram', 'lavolta'), 'url', '', 'maxlength="500" autocomplete="off"') ?>
        <?= $field('facebook_url', __('Facebook', 'lavolta'), 'url', '', 'maxlength="500" autocomplete="off"') ?>
    </fieldset>

    <fieldset>
        <legend><?= e(__('Valori comuni a tutti gli appartamenti', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Valgono per tutti gli appartamenti che non hanno valori propri: se un appartamento ha un suo orario o le sue regole, vince quello dell\'appartamento. Se li lasci vuoti, gli appartamenti senza valori propri non mostrano orari né regole.', 'lavolta')) ?></p>
        <div class="field-row">
            <?= $field('default_check_in_from', __('Arrivo dalle', 'lavolta'), 'time') ?>
            <?= $field('default_check_in_until', __('Arrivo entro le', 'lavolta'), 'time') ?>
            <?= $field('default_check_out_until', __('Partenza entro le', 'lavolta'), 'time') ?>
        </div>
        <?= $field('house_rules_it', __('Regole della casa comuni (italiano)', 'lavolta'), 'text', __('Massimo 2000 caratteri. Una riga per regola.', 'lavolta'), 'maxlength="2000"', true) ?>
        <?= $field('house_rules_en', __('House rules (English)', 'lavolta'), 'text', __('Massimo 2000 caratteri. Se lo lasci vuoto, sulle pagine inglesi le regole comuni non compaiono.', 'lavolta'), 'maxlength="2000"', true) ?>
    </fieldset>

    <fieldset>
        <legend><?= e(__('Prenotazioni', 'lavolta')) ?></legend>
        <p class="hint"><?= e(__('Cosa vede chi chiede disponibilità dal sito.', 'lavolta')) ?></p>
        <?= $field('min_notice_days', __('Preavviso minimo per l\'arrivo (giorni)', 'lavolta'), 'number', __('Da 0 a 30. Con 1, chi chiede oggi può arrivare da domani; con 0 anche oggi. Se lo lasci vuoto vale 1 giorno.', 'lavolta'), 'min="0" max="30" inputmode="numeric"') ?>
        <?= $field('conditions_it', __('Condizioni di cancellazione e pagamento (italiano)', 'lavolta'), 'text', __('Massimo 3000 caratteri. Compaiono nel riepilogo prima dell\'invio e nell\'email di conferma. Se lo lasci vuoto, non compare nulla. Non scrivere coordinate bancarie: si comunicano a mano. Fai verificare il testo da un consulente.', 'lavolta'), 'maxlength="3000"', true) ?>
        <?= $field('conditions_en', __('Cancellation and payment conditions (English)', 'lavolta'), 'text', __('Massimo 3000 caratteri. Se lo lasci vuoto, sulle pagine e nelle email in inglese le condizioni non compaiono (mai il testo italiano).', 'lavolta'), 'maxlength="3000"', true) ?>
        <?= $field('tourist_tax_note_it', __('Nota sulla tassa di soggiorno (italiano)', 'lavolta'), 'text', __('Massimo 300 caratteri. Solo una frase, nessun calcolo. Se lo lasci vuoto, non compare nulla. Esempio: tassa di soggiorno esclusa, da pagare in struttura.', 'lavolta'), 'maxlength="300"') ?>
        <?= $field('tourist_tax_note_en', __('Tourist tax note (English)', 'lavolta'), 'text', __('Massimo 300 caratteri. Se lo lasci vuoto, sulle pagine inglesi la nota non compare.', 'lavolta'), 'maxlength="300"') ?>
    </fieldset>

    <fieldset>
        <legend><?= e(__('Foto', 'lavolta')) ?></legend>
        <?= $field('media_quota_mb', __('Spazio massimo per le foto (MB)', 'lavolta'), 'number', __('Da 200 a 20000. Conta le foto e tutte le loro versioni. Se lo lasci vuoto vale 1500 MB (1,5 GB); a 80% compare un avviso nella pagina Foto e oltre il limite non si possono caricare altre foto.', 'lavolta'), 'min="200" max="20000" inputmode="numeric"') ?>
    </fieldset>

    <button type="submit" class="button"><?= e(__('Salva le impostazioni', 'lavolta')) ?></button>
</form>
