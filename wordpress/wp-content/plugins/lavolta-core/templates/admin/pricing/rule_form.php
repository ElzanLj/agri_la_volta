<?php
/**
 * @var ?int $id
 * @var array<string, string> $values
 * @var array<string, string> $errors
 * @var ?string $notice
 * @var list<array<string, mixed>> $apartments
 * @var int $version the row_version the form was opened on (editing)
 * @var bool $stale somebody else saved this record meanwhile
 * @var array<string, string> $warnings by field: unusual but allowed (the box "save anyway")
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;

defined('ABSPATH') || exit;

// Each field is described by its hint, and by its error when there is one.
$attrs = static function (string $field) use ($errors): string {
    return ' aria-describedby="hint-' . e($field) . (isset($errors[$field]) ? ' err-' . e($field) : '') . '"'
        . (isset($errors[$field]) ? ' aria-invalid="true"' : '');
};

$apartmentId = old($values, 'apartment_id');
$back = AdminUrl::page('listino', $apartmentId === '' ? [] : ['appartamento' => $apartmentId]);
$action = $id === null
    ? AdminUrl::page('listino', ['view' => 'nuova-regola'] + ($apartmentId === '' ? [] : ['appartamento' => $apartmentId]))
    : AdminUrl::page('listino', ['view' => 'regola', 'id' => $id]);
?>
<p><a href="<?= esc_url($back) ?>"><?= e(__('← Listino', 'lavolta')) ?></a></p>
<details class="a-guide" open>
    <summary><?= e(__('Cos\'è una regola aggiuntiva', 'lavolta')) ?></summary>
    <p><?= e(__('Aggiunge un importo al prezzo delle notti. Alcuni esempi:', 'lavolta')) ?></p>
    <ul>
        <li><?= e(__('Adulto in più: Adulto, per notte, 20 euro, 2 già inclusi → dal terzo adulto si pagano 20 euro a notte.', 'lavolta')) ?></li>
        <li><?= e(__('Bambino: Bambino, per notte, 10 euro, 1 già incluso → il primo bambino non paga.', 'lavolta')) ?></li>
        <li><?= e(__('Animale: Animale, per soggiorno, 15 euro, 0 inclusi → 15 euro una volta per animale.', 'lavolta')) ?></li>
        <li><?= e(__('Pulizia finale: Supplemento fisso, per soggiorno, 40 euro, 0 inclusi.', 'lavolta')) ?></li>
    </ul>
    <p><?= e(__('Gli importi qui sono solo esempi: scrivi i vostri.', 'lavolta')) ?></p>
</details>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale && $id !== null) : ?> <a href="<?= esc_url($action) ?>"><?= e(__('Ricarica i valori attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Controlla i campi evidenziati.', 'lavolta')) ?></p>
<?php endif; ?>

<form method="post" action="<?= esc_url($action) ?>" class="form-narrow">
    <?= $id === null ? nonce_field('rule_create') : nonce_field('rule_update', $id) ?>
    <input type="hidden" name="lavolta_form" value="<?= $id === null ? 'rule_create' : 'rule_update' ?>">
<?php if ($id !== null) : ?>
    <?= row_version_field($version) ?>
<?php endif; ?>
<?php if ($warnings !== []) : ?>
    <div class="lv-notice" role="alert" id="warnings">
        <p><strong><?= e(__('Attenzione, non è stato salvato nulla.', 'lavolta')) ?></strong></p>
        <ul>
<?php foreach ($warnings as $message) : ?>
            <li><?= e($message) ?></li>
<?php endforeach; ?>
        </ul>
        <div class="field field-check">
            <input type="checkbox" id="confirm_warnings" name="confirm_warnings" value="1">
            <label for="confirm_warnings"><?= e(__('Ho controllato, salva comunque', 'lavolta')) ?></label>
        </div>
    </div>
<?php endif; ?>

    <div class="field">
        <label for="apartment_id"><?= e(__('Appartamento', 'lavolta')) ?></label>
        <select id="apartment_id" name="apartment_id"<?= $attrs('apartment_id') ?>>
            <option value=""><?= e(__('Tutti gli appartamenti', 'lavolta')) ?></option>
<?php foreach ($apartments as $a) : ?>
            <option value="<?= e((string) $a['id']) ?>"<?= $apartmentId === (string) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
        <p class="hint" id="hint-apartment_id"><?= e(__('Scegli «Tutti gli appartamenti» se la regola vale ovunque, altrimenti l\'appartamento a cui si applica.', 'lavolta')) ?></p>
        <?= field_error($errors, 'apartment_id', 'err-apartment_id') ?>
    </div>

    <div class="field">
        <label for="applies_to"><?= e(__('A chi o a cosa si applica', 'lavolta')) ?></label>
        <select id="applies_to" name="applies_to" required<?= $attrs('applies_to') ?>>
<?php foreach (Labels::APPLIES_TO as $value => $label) : ?>
            <option value="<?= e($value) ?>"<?= old($values, 'applies_to') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
        <p class="hint" id="hint-applies_to"><?= e(__('Adulto, Bambino o Animale: l\'importo si paga per ognuno oltre quelli già inclusi. Supplemento fisso: un importo uguale per tutta la prenotazione, per esempio la pulizia finale.', 'lavolta')) ?></p>
        <?= field_error($errors, 'applies_to', 'err-applies_to') ?>
    </div>
    <div class="field">
        <label for="charge_basis"><?= e(__('Come si paga', 'lavolta')) ?></label>
        <select id="charge_basis" name="charge_basis" required<?= $attrs('charge_basis') ?>>
<?php foreach (Labels::BASES as $value => $label) : ?>
            <option value="<?= e($value) ?>"<?= old($values, 'charge_basis') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
        <p class="hint" id="hint-charge_basis"><?= e(__('«per notte»: l\'importo si moltiplica per le notti del soggiorno. «per soggiorno»: si paga una volta sola.', 'lavolta')) ?></p>
        <?= field_error($errors, 'charge_basis', 'err-charge_basis') ?>
    </div>
    <div class="field">
        <label for="amount"><?= e(__('Importo (euro)', 'lavolta')) ?></label>
        <input type="text" id="amount" name="amount" inputmode="decimal" value="<?= e(old($values, 'amount')) ?>" required<?= $attrs('amount') ?>>
        <p class="hint" id="hint-amount"><?= e(__('Quanto si paga per ogni persona o animale in più (o per il supplemento), per esempio 15 oppure 12,50.', 'lavolta')) ?></p>
        <?= field_error($errors, 'amount', 'err-amount') ?>
    </div>
    <div class="field">
        <label for="free_units"><?= e(__('Quantità già incluse nel prezzo', 'lavolta')) ?></label>
        <input type="number" id="free_units" name="free_units" min="0" max="20" value="<?= e(old($values, 'free_units', '0')) ?>"<?= $attrs('free_units') ?>>
        <p class="hint" id="hint-free_units"><?= e(__('Quanti ne sono già compresi nel prezzo a notte e non pagano. Esempio: se il prezzo a notte vale per 2 adulti scrivi 2, così si paga solo dal terzo adulto. Per un supplemento fisso lascia 0.', 'lavolta')) ?></p>
        <?= field_error($errors, 'free_units', 'err-free_units') ?>
    </div>
    <div class="field">
        <label for="valid_from"><?= e(__('Valida dal (facoltativo)', 'lavolta')) ?></label>
        <input type="date" id="valid_from" name="valid_from" value="<?= e(old($values, 'valid_from')) ?>"<?= $attrs('valid_from') ?>>
        <p class="hint" id="hint-valid_from"><?= e(__('Lascia vuote le due date se la regola vale tutto l\'anno.', 'lavolta')) ?></p>
        <?= field_error($errors, 'valid_from', 'err-valid_from') ?>
    </div>
    <div class="field">
        <label for="valid_to"><?= e(__('Valida fino al (escluso, facoltativo)', 'lavolta')) ?></label>
        <input type="date" id="valid_to" name="valid_to" value="<?= e(old($values, 'valid_to')) ?>"<?= $attrs('valid_to') ?>>
        <p class="hint" id="hint-valid_to"><?= e(__('Il giorno dopo l\'ultimo in cui la regola vale.', 'lavolta')) ?></p>
        <?= field_error($errors, 'valid_to', 'err-valid_to') ?>
    </div>
    <div class="field">
        <label for="label_it"><?= e(__('Nome della voce (italiano)', 'lavolta')) ?></label>
        <input type="text" id="label_it" name="label_it" maxlength="100" value="<?= e(old($values, 'label_it')) ?>" required<?= $attrs('label_it') ?>>
        <p class="hint" id="hint-label_it"><?= e(__('Il nome che il cliente vede nel riepilogo del prezzo, per esempio «Adulto in più» o «Pulizia finale».', 'lavolta')) ?></p>
        <?= field_error($errors, 'label_it', 'err-label_it') ?>
    </div>
    <div class="field">
        <label for="label_en"><?= e(__('Nome della voce (inglese, facoltativo)', 'lavolta')) ?></label>
        <input type="text" id="label_en" name="label_en" maxlength="100" value="<?= e(old($values, 'label_en')) ?>"<?= $attrs('label_en') ?>>
        <p class="hint" id="hint-label_en"><?= e(__('Lo stesso nome in inglese, per i clienti delle pagine inglesi.', 'lavolta')) ?></p>
        <?= field_error($errors, 'label_en', 'err-label_en') ?>
    </div>
    <div class="field">
        <label for="sort_order"><?= e(__('Ordine nel riepilogo', 'lavolta')) ?></label>
        <input type="text" id="sort_order" name="sort_order" inputmode="numeric" value="<?= e(old($values, 'sort_order', '0')) ?>"<?= $attrs('sort_order') ?>>
        <p class="hint" id="hint-sort_order"><?= e(__('La posizione della voce nel riepilogo: i numeri più bassi vengono prima. Se non ti interessa lascia 0.', 'lavolta')) ?></p>
        <?= field_error($errors, 'sort_order', 'err-sort_order') ?>
    </div>
    <div class="field field-check">
        <input type="checkbox" id="is_active" name="is_active" value="1" aria-describedby="hint-is_active"<?= old($values, 'is_active') === '1' ? ' checked' : '' ?>>
        <label for="is_active"><?= e(__('Regola attiva', 'lavolta')) ?></label>
        <p class="hint" id="hint-is_active"><?= e(__('Se la togli, la regola resta salvata ma non si aggiunge ai prezzi.', 'lavolta')) ?></p>
    </div>

    <button type="submit" class="button"><?= e(__('Salva', 'lavolta')) ?></button>
</form>
