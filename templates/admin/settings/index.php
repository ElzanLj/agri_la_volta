<?php
/**
 * @var array<string, string> $values
 * @var int $version
 * @var array<string, string> $errors messages by field
 * @var ?string $notice
 * @var bool $stale
 */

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
<h1>Impostazioni</h1>
<p>I dati che compaiono in tutto il sito e nelle email. Sotto ogni campo facoltativo trovi cosa succede sul sito se lo lasci vuoto. Dopo il salvataggio le modifiche sono subito visibili.</p>

<?php if ($notice !== null): ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale): ?> <a href="<?= e(url('/admin/impostazioni')) ?>">Ricarica le impostazioni attuali</a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []): ?>
<div class="alert alert-error" role="alert">
    <strong>Non salvato: <?= e(count($errors) === 1 ? '1 campo da correggere' : count($errors) . ' campi da correggere') ?>.</strong>
    <ul>
<?php foreach ($errors as $name => $message): ?>
        <li><a href="#f-<?= e($name) ?>"><?= e($message) ?></a></li>
<?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<form method="post" action="<?= e(url('/admin/impostazioni')) ?>" class="form-wide">
    <?= csrf_field() ?>
    <?= row_version_field($version) ?>

    <fieldset>
        <legend>Avviso su tutte le pagine</legend>
        <p class="hint">Una riga in cima a ogni pagina del sito, per esempio «Chiusi dal 7 gennaio al 15 febbraio». Testo semplice, senza link.</p>
        <div class="field field-check">
            <input type="checkbox" id="f-notice_active" name="notice_active" value="1"<?= old($values, 'notice_active') === '1' ? ' checked' : '' ?>>
            <label for="f-notice_active">Mostra l'avviso in cima a tutte le pagine</label>
        </div>
        <?= $field('notice_text_it', 'Testo dell\'avviso (italiano)', 'text', 'Massimo 200 caratteri. Obbligatorio se l\'avviso è acceso.', 'maxlength="200"') ?>
        <?= $field('notice_text_en', 'Notice text (English)', 'text', 'Massimo 200 caratteri. Se lo lasci vuoto, sulle pagine inglesi l\'avviso non compare.', 'maxlength="200"') ?>
        <?= $field('notice_until', 'Visibile fino al', 'date', 'L\'ultimo giorno in cui l\'avviso compare. Se lo lasci vuoto, resta visibile finché non lo spegni.') ?>
    </fieldset>

    <fieldset>
        <legend>Contatti</legend>
        <div class="field-row">
            <?= $field('phone_landline', 'Telefono fisso', 'tel', 'Da 6 a 20 cifre, con il prefisso. Se lo lasci vuoto, non compare sul sito (vale il numero di PUBLIC_PHONE in .env, se c\'è).', 'maxlength="30" autocomplete="off"') ?>
            <?= $field('phone_mobile', 'Cellulare', 'tel', 'Come sopra. Se lo lasci vuoto, non compare.', 'maxlength="30" autocomplete="off"') ?>
        </div>
        <?= $field('phone_hours_it', 'Orari in cui rispondete al telefono (italiano)', 'text', 'Massimo 100 caratteri, per esempio «tutti i giorni 9–20». Se lo lasci vuoto, accanto al telefono non compare nessun orario.', 'maxlength="100"') ?>
        <?= $field('phone_hours_en', 'Phone hours (English)', 'text', 'Massimo 100 caratteri. Se lo lasci vuoto, sulle pagine inglesi non compare nessun orario.', 'maxlength="100"') ?>
        <div class="field-row">
            <?= $field('email', 'Email pubblica', 'email', 'Massimo 254 caratteri. È l\'indirizzo mostrato ai visitatori, diverso da quello che riceve le notifiche. Se lo lasci vuoto, non compare (vale PUBLIC_EMAIL in .env, se c\'è).', 'maxlength="254" autocomplete="off"') ?>
            <?= $field('whatsapp', 'WhatsApp', 'tel', 'Un numero valido; senza prefisso si assume l\'Italia (+39). Se lo lasci vuoto, il pulsante WhatsApp non compare da nessuna parte (vale WHATSAPP_NUMBER in .env, se c\'è).', 'maxlength="30" autocomplete="off"') ?>
        </div>
        <?= $field('address', 'Indirizzo', 'text', 'Massimo 300 caratteri, anche su più righe. Se lo lasci vuoto, non compare (vale PUBLIC_ADDRESS in .env, se c\'è).', 'maxlength="300"', true) ?>
    </fieldset>

    <fieldset>
        <legend>Dati aziendali</legend>
        <p class="hint">Compaiono nel piè di pagina di tutte le pagine, solo se compilati. Chiedi al tuo consulente quali dati sono obbligatori sul sito.</p>
        <?= $field('company_name', 'Ragione sociale', 'text', 'Massimo 200 caratteri. Se lo lasci vuoto, non compare.', 'maxlength="200"') ?>
        <div class="field-row">
            <?= $field('vat_number', 'Partita IVA', 'text', '11 cifre. Se lo lasci vuoto, non compare.', 'maxlength="14" inputmode="numeric" autocomplete="off"') ?>
            <?= $field('rea_number', 'REA', 'text', 'Massimo 30 caratteri. Se lo lasci vuoto, non compare.', 'maxlength="30"') ?>
        </div>
    </fieldset>

    <fieldset>
        <legend>Link</legend>
        <p class="hint">Solo indirizzi che iniziano con https://, senza spazi. Massimo 500 caratteri ciascuno. Un campo vuoto non mostra nessun link.</p>
        <?= $field('maps_url', 'Link «Apri in Google Maps»', 'url', 'Se lo lasci vuoto, il sito costruisce il link dall\'indirizzo (se c\'è); senza indirizzo né link, il pulsante non compare.', 'maxlength="500" autocomplete="off"') ?>
        <?= $field('tripadvisor_url', 'Recensioni TripAdvisor', 'url', '', 'maxlength="500" autocomplete="off"') ?>
        <?= $field('google_reviews_url', 'Recensioni Google', 'url', '', 'maxlength="500" autocomplete="off"') ?>
        <?= $field('instagram_url', 'Instagram', 'url', '', 'maxlength="500" autocomplete="off"') ?>
        <?= $field('facebook_url', 'Facebook', 'url', '', 'maxlength="500" autocomplete="off"') ?>
    </fieldset>

    <fieldset>
        <legend>Valori comuni a tutti gli appartamenti</legend>
        <p class="hint">Valgono per tutti gli appartamenti che non hanno valori propri: se un appartamento ha un suo orario o le sue regole, vince quello dell'appartamento. Se li lasci vuoti, gli appartamenti senza valori propri non mostrano orari né regole.</p>
        <div class="field-row">
            <?= $field('default_check_in_from', 'Arrivo dalle', 'time') ?>
            <?= $field('default_check_in_until', 'Arrivo entro le', 'time') ?>
            <?= $field('default_check_out_until', 'Partenza entro le', 'time') ?>
        </div>
        <?= $field('house_rules_it', 'Regole della casa comuni (italiano)', 'text', 'Massimo 2000 caratteri. Una riga per regola.', 'maxlength="2000"', true) ?>
        <?= $field('house_rules_en', 'House rules (English)', 'text', 'Massimo 2000 caratteri. Se lo lasci vuoto, sulle pagine inglesi le regole comuni non compaiono.', 'maxlength="2000"', true) ?>
    </fieldset>

    <fieldset>
        <legend>Prenotazioni</legend>
        <p class="hint">Cosa vede chi chiede disponibilità dal sito.</p>
        <?= $field('min_notice_days', 'Preavviso minimo per l\'arrivo (giorni)', 'number', 'Da 0 a 30. Con 1, chi chiede oggi può arrivare da domani; con 0 anche oggi. Se lo lasci vuoto vale 1 giorno.', 'min="0" max="30" inputmode="numeric"') ?>
        <?= $field('conditions_it', 'Condizioni di cancellazione e pagamento (italiano)', 'text', 'Massimo 3000 caratteri. Compaiono nel riepilogo prima dell\'invio e nell\'email di conferma. Se lo lasci vuoto, non compare nulla. Non scrivere coordinate bancarie: si comunicano a mano. Fai verificare il testo da un consulente.', 'maxlength="3000"', true) ?>
        <?= $field('conditions_en', 'Cancellation and payment conditions (English)', 'text', 'Massimo 3000 caratteri. Se lo lasci vuoto, sulle pagine e nelle email in inglese le condizioni non compaiono (mai il testo italiano).', 'maxlength="3000"', true) ?>
        <?= $field('tourist_tax_note_it', 'Nota sulla tassa di soggiorno (italiano)', 'text', 'Massimo 300 caratteri. Solo una frase, nessun calcolo. Se lo lasci vuoto, non compare nulla. Esempio: tassa di soggiorno esclusa, da pagare in struttura.', 'maxlength="300"') ?>
        <?= $field('tourist_tax_note_en', 'Tourist tax note (English)', 'text', 'Massimo 300 caratteri. Se lo lasci vuoto, sulle pagine inglesi la nota non compare.', 'maxlength="300"') ?>
    </fieldset>

    <fieldset>
        <legend>Foto</legend>
        <?= $field('media_quota_mb', 'Spazio massimo per le foto (MB)', 'number', 'Da 200 a 20000. Conta le foto e tutte le loro versioni. Se lo lasci vuoto vale 1500 MB (1,5 GB); a 80% compare un avviso nella pagina Foto e oltre il limite non si possono caricare altre foto.', 'min="200" max="20000" inputmode="numeric"') ?>
    </fieldset>

    <button type="submit" class="button">Salva le impostazioni</button>
</form>
