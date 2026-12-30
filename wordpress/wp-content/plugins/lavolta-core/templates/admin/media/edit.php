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
use function LaVolta\Wp\Admin\error_summary;
use function LaVolta\Wp\Admin\field_attrs;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\field_hint;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;
use function LaVolta\Wp\Admin\text_field;

defined('ABSPATH') || exit;

$field = static fn (string $name, string $label, array $o = []): string => text_field($values, $errors, $name, $label, $o);
$focusLabels = [
    'center-center' => __('Al centro', 'lavolta'), 'left-center' => __('A sinistra', 'lavolta'), 'right-center' => __('A destra', 'lavolta'),
    'center-top' => __('In alto', 'lavolta'), 'center-bottom' => __('In basso', 'lavolta'), 'left-top' => __('In alto a sinistra', 'lavolta'),
    'right-top' => __('In alto a destra', 'lavolta'), 'left-bottom' => __('In basso a sinistra', 'lavolta'), 'right-bottom' => __('In basso a destra', 'lavolta'),
];
$photoUrl = AdminUrl::page('foto', ['id' => (int) $row['id']]);
?>
<p><a href="<?= esc_url(AdminUrl::page('foto')) ?>">← <?= e(__('Tutte le foto', 'lavolta')) ?></a></p>

<div class="media-thumb"><?= ImageSet::pictureFromMedia($row, 'it', false, 'media-photo', '24rem') ?></div>
<p class="muted"><?= e(sprintf(__('%1$d×%2$d pixel. Il file non si può cambiare: per sostituire la foto caricane una nuova ed elimina questa.', 'lavolta'), (int) $row['width'], (int) $row['height'])) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale) : ?> <a href="<?= esc_url($photoUrl) ?>"><?= e(__('Ricarica i valori attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?= error_summary($errors, 'f-', ['provenance' => 'f-provenance']) ?>

<form method="post" action="<?= esc_url($photoUrl) ?>" class="form-wide">
    <?= nonce_field('media_update', (int) $row['id']) ?>
    <input type="hidden" name="lavolta_form" value="media_update">
    <?= row_version_field($version) ?>
    <?= $field('alt_it', __('Descrizione della foto (italiano)', 'lavolta'), ['attrs' => 'maxlength="150" required', 'hint' => __('Da 5 a 150 caratteri. La legge chi non vede la foto, e Google. Descrivi ciò che si vede; non vanno bene «foto», «IMG_1234» o il nome del file.', 'lavolta'), 'example' => __('Soggiorno con camino acceso', 'lavolta')]) ?>
    <?= $field('alt_en', __('Photo description (English)', 'lavolta'), ['attrs' => 'maxlength="150"', 'optional' => true, 'hint' => __('Da 5 a 150 caratteri. Se lo lasci vuoto, sulle pagine inglesi si usa la descrizione italiana.', 'lavolta'), 'example' => 'Living room with the fire lit']) ?>
    <?= $field('credit', __('Credito o autore', 'lavolta'), ['attrs' => 'maxlength="150"', 'optional' => true, 'hint' => __('Massimo 150 caratteri. Se lo lasci vuoto, non compare sul sito.', 'lavolta'), 'example' => __('Foto di Mario Rossi', 'lavolta')]) ?>
    <?= $field('credit_url', __('Indirizzo della fonte', 'lavolta'), ['attrs' => 'maxlength="300"', 'optional' => true, 'hint' => __('Comincia con https://. Con il credito, diventa un collegamento (lo chiedono per esempio le licenze Creative Commons).', 'lavolta')]) ?>
    <div class="field">
        <label for="f-focus"><?= e(__('Punto d\'interesse', 'lavolta')) ?></label>
        <?= field_hint('hint-focus', __('La parte che deve restare visibile dove la foto viene tagliata.', 'lavolta')) ?>
        <select id="f-focus" name="focus"<?= field_attrs($errors, 'focus', 'err-focus', 'hint-focus') ?>>
<?php foreach ($focusLabels as $value => $label) : ?>
            <option value="<?= e($value) ?>"<?= old($values, 'focus') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($errors, 'focus', 'err-focus') ?>
    </div>
    <p class="actions"><button type="submit" class="button"><?= e(__('Salva la foto', 'lavolta')) ?></button></p>
</form>
<?php if ($row['rights_status'] === 'to_verify') : ?>
<h2><?= e(__('Diritti da verificare', 'lavolta')) ?></h2>
<form method="post" action="<?= esc_url($photoUrl) ?>" class="form-wide">
    <?= nonce_field('media_verify', (int) $row['id']) ?>
    <input type="hidden" name="lavolta_form" value="media_verify">
    <div class="field field-check">
        <input type="checkbox" id="f-provenance" name="provenance" value="1"<?= field_attrs($errors, 'provenance', 'err-provenance', 'hint-provenance') ?>>
        <label for="f-provenance"><?= e(__('Questa foto è mia, oppure ho il permesso di pubblicarla', 'lavolta')) ?></label>
        <?= field_hint('hint-provenance', __('Spunta solo se è vero. Le foto con i diritti da verificare sono segnalate nell\'elenco delle foto.', 'lavolta')) ?>
        <?= field_error($errors, 'provenance', 'err-provenance') ?>
    </div>
    <p class="actions"><button type="submit" class="button"><?= e(__('Segna la foto come verificata', 'lavolta')) ?></button></p>
</form>
<?php endif; ?>
