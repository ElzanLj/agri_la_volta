<?php
/**
 * @var array<string, mixed> $row
 * @var array<string, string> $values
 * @var int $version
 * @var array<string, string> $errors messages by field
 * @var ?string $notice
 * @var bool $stale
 */

use LaVolta\Site\ImageSet;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;

defined('ABSPATH') || exit;

$field = static function (string $name, string $label, string $hint, string $extra = '') use ($values, $errors): string {
    $id = 'f-' . $name;
    $describedBy = trim('hint-' . $name . (isset($errors[$name]) ? ' err-' . $name : ''));
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . '<input type="text" id="' . e($id) . '" name="' . e($name) . '" value="' . e(old($values, $name)) . '" ' . $extra
        . ' aria-describedby="' . e($describedBy) . '"' . (isset($errors[$name]) ? ' aria-invalid="true"' : '') . '>'
        . '<p class="hint" id="hint-' . e($name) . '">' . e($hint) . '</p>'
        . field_error($errors, $name, 'err-' . $name) . '</div>';
};
$focusLabels = [
    'center-center' => __('Al centro', 'lavolta'), 'left-center' => __('A sinistra', 'lavolta'), 'right-center' => __('A destra', 'lavolta'),
    'center-top' => __('In alto', 'lavolta'), 'center-bottom' => __('In basso', 'lavolta'), 'left-top' => __('In alto a sinistra', 'lavolta'),
    'right-top' => __('In alto a destra', 'lavolta'), 'left-bottom' => __('In basso a sinistra', 'lavolta'), 'right-bottom' => __('In basso a destra', 'lavolta'),
];
?>
<p><a href="<?= esc_url(AdminUrl::page('foto')) ?>">← <?= e(__('Tutte le foto', 'lavolta')) ?></a></p>

<div class="media-thumb"><?= ImageSet::pictureFromMedia($row, 'it', false, 'media-photo', '24rem') ?></div>
<p class="muted"><?= e(sprintf(__('%1$d×%2$d pixel. Il file non si può cambiare: per sostituire la foto caricane una nuova ed elimina questa.', 'lavolta'), (int) $row['width'], (int) $row['height'])) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale) : ?> <a href="<?= esc_url(AdminUrl::page('foto', ['id' => (int) $row['id']])) ?>"><?= e(__('Ricarica i valori attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []) : ?>
<div class="alert alert-error" role="alert">
    <strong><?= e(count($errors) === 1 ? __('Non salvato: 1 campo da correggere.', 'lavolta') : sprintf(__('Non salvato: %d campi da correggere.', 'lavolta'), count($errors))) ?></strong>
    <ul>
<?php foreach ($errors as $name => $message) : ?>
        <li><a href="#f-<?= e($name) ?>"><?= e($message) ?></a></li>
<?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<form method="post" action="<?= esc_url(AdminUrl::page('foto', ['id' => (int) $row['id']])) ?>" class="form-wide">
    <?= nonce_field('media_update', (int) $row['id']) ?>
    <input type="hidden" name="lavolta_form" value="media_update">
    <?= row_version_field($version) ?>
    <?= $field('alt_it', __('Descrizione della foto (italiano)', 'lavolta'), __('Da 5 a 150 caratteri. Descrivi ciò che si vede; non vanno bene «foto», «IMG_1234» o il nome del file.', 'lavolta'), 'maxlength="150" required') ?>
    <?= $field('alt_en', __('Photo description (English)', 'lavolta'), __('Da 5 a 150 caratteri. Se lo lasci vuoto, sulle pagine inglesi si usa la descrizione italiana.', 'lavolta'), 'maxlength="150"') ?>
    <?= $field('credit', __('Credito o autore', 'lavolta'), __('Facoltativo, massimo 150 caratteri. Se lo lasci vuoto, non compare sul sito.', 'lavolta'), 'maxlength="150"') ?>
    <?= $field('credit_url', __('Indirizzo della fonte', 'lavolta'), __('Facoltativo, comincia con https://. Con il credito, diventa un collegamento (lo chiedono per esempio le licenze Creative Commons).', 'lavolta'), 'maxlength="300"') ?>
    <div class="field">
        <label for="f-focus"><?= e(__('Punto d\'interesse', 'lavolta')) ?></label>
        <select id="f-focus" name="focus" aria-describedby="hint-focus">
<?php foreach ($focusLabels as $value => $label) : ?>
            <option value="<?= e($value) ?>"<?= old($values, 'focus') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
        <p class="hint" id="hint-focus"><?= e(__('La parte che deve restare visibile dove la foto viene tagliata.', 'lavolta')) ?></p>
    </div>
    <button type="submit" class="button"><?= e(__('Salva', 'lavolta')) ?></button>
</form>
<?php if ($row['rights_status'] === 'to_verify') : ?>
<h2><?= e(__('Diritti da verificare', 'lavolta')) ?></h2>
<form method="post" action="<?= esc_url(AdminUrl::page('foto', ['id' => (int) $row['id']])) ?>" class="form-wide">
    <?= nonce_field('media_verify', (int) $row['id']) ?>
    <input type="hidden" name="lavolta_form" value="media_verify">
    <div class="field field-check">
        <input type="checkbox" id="f-provenance" name="provenance" value="1">
        <label for="f-provenance"><?= e(__('Questa foto è mia, oppure ho il permesso di pubblicarla', 'lavolta')) ?></label>
        <?= field_error($errors, 'provenance', 'err-provenance') ?>
    </div>
    <button type="submit" class="button"><?= e(__('Segna come verificata', 'lavolta')) ?></button>
</form>
<?php endif; ?>
