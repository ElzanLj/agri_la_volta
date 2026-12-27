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
use function LaVolta\Wp\Admin\invalid_attrs;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;

defined('ABSPATH') || exit;

$apartmentId = old($values, 'apartment_id');
$back = AdminUrl::page('listino', $apartmentId === '' ? [] : ['appartamento' => $apartmentId]);
$action = $id === null
    ? AdminUrl::page('listino', ['view' => 'nuova-regola'] + ($apartmentId === '' ? [] : ['appartamento' => $apartmentId]))
    : AdminUrl::page('listino', ['view' => 'regola', 'id' => $id]);
?>
<p><a href="<?= esc_url($back) ?>"><?= e(__('← Listino', 'lavolta')) ?></a></p>
<p><?= e(__('Esempi: «adulto oltre i 2 inclusi, per notte»; «bambino oltre il primo gratuito, per notte»; «animale, per soggiorno»; «pulizia finale» (supplemento fisso, per soggiorno).', 'lavolta')) ?></p>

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
        <select id="apartment_id" name="apartment_id"<?= invalid_attrs($errors, 'apartment_id', 'err-apartment_id') ?>>
            <option value=""><?= e(__('Tutti gli appartamenti', 'lavolta')) ?></option>
<?php foreach ($apartments as $a) : ?>
            <option value="<?= e((string) $a['id']) ?>"<?= $apartmentId === (string) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($errors, 'apartment_id', 'err-apartment_id') ?>
    </div>

    <div class="field">
        <label for="applies_to"><?= e(__('Voce', 'lavolta')) ?></label>
        <select id="applies_to" name="applies_to" required<?= invalid_attrs($errors, 'applies_to', 'err-applies_to') ?>>
<?php foreach (Labels::APPLIES_TO as $value => $label) : ?>
            <option value="<?= e($value) ?>"<?= old($values, 'applies_to') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($errors, 'applies_to', 'err-applies_to') ?>
    </div>
    <div class="field">
        <label for="charge_basis"><?= e(__('Si paga', 'lavolta')) ?></label>
        <select id="charge_basis" name="charge_basis" required<?= invalid_attrs($errors, 'charge_basis', 'err-charge_basis') ?>>
<?php foreach (Labels::BASES as $value => $label) : ?>
            <option value="<?= e($value) ?>"<?= old($values, 'charge_basis') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($errors, 'charge_basis', 'err-charge_basis') ?>
    </div>
    <div class="field">
        <label for="amount"><?= e(__('Importo in euro (per ogni unità addebitata)', 'lavolta')) ?></label>
        <input type="text" id="amount" name="amount" inputmode="decimal" value="<?= e(old($values, 'amount')) ?>" required<?= invalid_attrs($errors, 'amount', 'err-amount') ?>>
        <?= field_error($errors, 'amount', 'err-amount') ?>
    </div>
    <div class="field">
        <label for="free_units"><?= e(__('Quantità gratuite (es. adulti già inclusi nel prezzo base); 0 per i supplementi fissi', 'lavolta')) ?></label>
        <input type="number" id="free_units" name="free_units" min="0" max="20" value="<?= e(old($values, 'free_units', '0')) ?>"<?= invalid_attrs($errors, 'free_units', 'err-free_units') ?>>
        <?= field_error($errors, 'free_units', 'err-free_units') ?>
    </div>
    <div class="field">
        <label for="valid_from"><?= e(__('Valida dal (facoltativo)', 'lavolta')) ?></label>
        <input type="date" id="valid_from" name="valid_from" value="<?= e(old($values, 'valid_from')) ?>"<?= invalid_attrs($errors, 'valid_from', 'err-valid_from') ?>>
        <?= field_error($errors, 'valid_from', 'err-valid_from') ?>
    </div>
    <div class="field">
        <label for="valid_to"><?= e(__('Valida fino al (escluso, facoltativo)', 'lavolta')) ?></label>
        <input type="date" id="valid_to" name="valid_to" value="<?= e(old($values, 'valid_to')) ?>"<?= invalid_attrs($errors, 'valid_to', 'err-valid_to') ?>>
        <?= field_error($errors, 'valid_to', 'err-valid_to') ?>
    </div>
    <div class="field">
        <label for="label_it"><?= e(__('Nome della voce (italiano)', 'lavolta')) ?></label>
        <input type="text" id="label_it" name="label_it" maxlength="100" value="<?= e(old($values, 'label_it')) ?>" required<?= invalid_attrs($errors, 'label_it', 'err-label_it') ?>>
        <?= field_error($errors, 'label_it', 'err-label_it') ?>
    </div>
    <div class="field">
        <label for="label_en"><?= e(__('Nome della voce (inglese, facoltativo)', 'lavolta')) ?></label>
        <input type="text" id="label_en" name="label_en" maxlength="100" value="<?= e(old($values, 'label_en')) ?>"<?= invalid_attrs($errors, 'label_en', 'err-label_en') ?>>
        <?= field_error($errors, 'label_en', 'err-label_en') ?>
    </div>
    <div class="field">
        <label for="sort_order"><?= e(__('Ordine nel riepilogo', 'lavolta')) ?></label>
        <input type="text" id="sort_order" name="sort_order" inputmode="numeric" value="<?= e(old($values, 'sort_order', '0')) ?>"<?= invalid_attrs($errors, 'sort_order', 'err-sort_order') ?>>
        <?= field_error($errors, 'sort_order', 'err-sort_order') ?>
    </div>
    <div class="field">
        <label><input type="checkbox" name="is_active" value="1"<?= old($values, 'is_active') === '1' ? ' checked' : '' ?>> <?= e(__('Regola attiva', 'lavolta')) ?></label>
    </div>

    <button type="submit" class="button"><?= e(__('Salva', 'lavolta')) ?></button>
</form>
