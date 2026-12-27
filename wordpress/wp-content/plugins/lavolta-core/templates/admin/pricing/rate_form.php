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

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\invalid_attrs;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;

defined('ABSPATH') || exit;

$apartmentId = old($values, 'apartment_id');
$action = $id === null
    ? AdminUrl::page('listino', ['view' => 'nuova-tariffa', 'appartamento' => $apartmentId])
    : AdminUrl::page('listino', ['view' => 'tariffa', 'id' => $id]);
?>
<p><a href="<?= esc_url(AdminUrl::page('listino', ['appartamento' => $apartmentId])) ?>"><?= e(__('← Listino', 'lavolta')) ?></a></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale && $id !== null) : ?> <a href="<?= esc_url($action) ?>"><?= e(__('Ricarica i valori attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Controlla i campi evidenziati.', 'lavolta')) ?></p>
<?php endif; ?>

<form method="post" action="<?= esc_url($action) ?>" class="form-narrow">
    <?= $id === null ? nonce_field('rate_create') : nonce_field('rate_update', $id) ?>
    <input type="hidden" name="lavolta_form" value="<?= $id === null ? 'rate_create' : 'rate_update' ?>">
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

<?php if ($id === null) : ?>
    <div class="field">
        <label for="apartment_id"><?= e(__('Appartamento', 'lavolta')) ?></label>
        <select id="apartment_id" name="apartment_id" required<?= invalid_attrs($errors, 'apartment_id', 'err-apartment_id') ?>>
<?php foreach ($apartments as $a) : ?>
            <option value="<?= e((string) $a['id']) ?>"<?= $apartmentId === (string) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($errors, 'apartment_id', 'err-apartment_id') ?>
    </div>
<?php else : ?>
    <input type="hidden" name="apartment_id" value="<?= e($apartmentId) ?>">
<?php endif; ?>

    <div class="field">
        <label for="label_it"><?= e(__('Nome del periodo (italiano)', 'lavolta')) ?></label>
        <input type="text" id="label_it" name="label_it" maxlength="100" value="<?= e(old($values, 'label_it')) ?>" required<?= invalid_attrs($errors, 'label_it', 'err-label_it') ?>>
        <?= field_error($errors, 'label_it', 'err-label_it') ?>
    </div>
    <div class="field">
        <label for="label_en"><?= e(__('Nome del periodo (inglese, facoltativo)', 'lavolta')) ?></label>
        <input type="text" id="label_en" name="label_en" maxlength="100" value="<?= e(old($values, 'label_en')) ?>"<?= invalid_attrs($errors, 'label_en', 'err-label_en') ?>>
        <?= field_error($errors, 'label_en', 'err-label_en') ?>
    </div>
    <div class="field">
        <label for="start_date"><?= e(__('Dal (primo giorno)', 'lavolta')) ?></label>
        <input type="date" id="start_date" name="start_date" value="<?= e(old($values, 'start_date')) ?>" required<?= invalid_attrs($errors, 'start_date', 'err-start_date') ?>>
        <?= field_error($errors, 'start_date', 'err-start_date') ?>
    </div>
    <div class="field">
        <label for="end_date"><?= e(__('Al (primo giorno escluso)', 'lavolta')) ?></label>
        <input type="date" id="end_date" name="end_date" value="<?= e(old($values, 'end_date')) ?>" required<?= invalid_attrs($errors, 'end_date', 'err-end_date') ?>>
        <?= field_error($errors, 'end_date', 'err-end_date') ?>
    </div>
    <div class="field">
        <label for="nightly_rate"><?= e(__('Prezzo a notte in euro (può essere 0 se si prezza solo a persona)', 'lavolta')) ?></label>
        <input type="text" id="nightly_rate" name="nightly_rate" inputmode="decimal" value="<?= e(old($values, 'nightly_rate')) ?>" required<?= invalid_attrs($errors, 'nightly_rate', 'err-nightly_rate') ?>>
        <?= field_error($errors, 'nightly_rate', 'err-nightly_rate') ?>
    </div>
    <div class="field">
        <label for="min_nights"><?= e(__('Soggiorno minimo in notti (facoltativo; vale per chi arriva in questo periodo)', 'lavolta')) ?></label>
        <input type="number" id="min_nights" name="min_nights" min="1" max="60" value="<?= e(old($values, 'min_nights')) ?>"<?= invalid_attrs($errors, 'min_nights', 'err-min_nights') ?>>
        <?= field_error($errors, 'min_nights', 'err-min_nights') ?>
    </div>
    <div class="field">
        <label><input type="checkbox" name="is_active" value="1"<?= old($values, 'is_active') === '1' ? ' checked' : '' ?>> <?= e(__('Tariffa attiva', 'lavolta')) ?></label>
    </div>

    <button type="submit" class="button"><?= e(__('Salva', 'lavolta')) ?></button>
</form>
