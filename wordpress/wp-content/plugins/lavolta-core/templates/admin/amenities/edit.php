<?php
/**
 * @var array<string, mixed> $row
 * @var array<string, string> $values
 * @var int $version
 * @var array<string, string> $errors
 * @var ?string $notice
 * @var bool $stale
 */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;

defined('ABSPATH') || exit;

$field = static function (string $name, string $label, string $hint) use ($values, $errors): string {
    $id = 'f-' . $name;
    $describedBy = trim('hint-' . $name . (isset($errors[$name]) ? ' err-' . $name : ''));
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . '<input type="text" id="' . e($id) . '" name="' . e($name) . '" value="' . e(old($values, $name)) . '" maxlength="60"'
        . ' aria-describedby="' . e($describedBy) . '"' . (isset($errors[$name]) ? ' aria-invalid="true"' : '') . '>'
        . '<p class="hint" id="hint-' . e($name) . '">' . e($hint) . '</p>' . field_error($errors, $name, 'err-' . $name) . '</div>';
};
$id = (int) $row['id'];
$amenityUrl = AdminUrl::page('servizi', ['id' => $id]);
?>
<p><a href="<?= esc_url(AdminUrl::page('servizi')) ?>"><?= e(__('← Tutti i servizi', 'lavolta')) ?></a></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale) : ?> <a href="<?= esc_url($amenityUrl) ?>"><?= e(__('Ricarica i valori attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Non salvato: controlla i campi evidenziati.', 'lavolta')) ?></p>
<?php endif; ?>

<form method="post" action="<?= esc_url($amenityUrl) ?>" class="form-narrow">
    <?= nonce_field('amenity_update', $id) ?>
    <input type="hidden" name="lavolta_form" value="amenity_update">
    <?= row_version_field($version) ?>
    <?= $field('name_it', __('Nome (italiano)', 'lavolta'), __('Da 2 a 60 caratteri, diverso dagli altri servizi.', 'lavolta')) ?>
    <?= $field('name_en', __('Name (English)', 'lavolta'), __('Da 2 a 60 caratteri. Se lo lasci vuoto, sulle pagine inglesi si usa il nome italiano.', 'lavolta')) ?>
    <div class="field field-check">
        <input type="checkbox" id="f-is_active" name="is_active" value="1"<?= old($values, 'is_active') === '1' ? ' checked' : '' ?>>
        <label for="f-is_active"><?= e(__('Attivo (compare sul sito dove è assegnato)', 'lavolta')) ?></label>
    </div>
    <button type="submit" class="button"><?= e(__('Salva', 'lavolta')) ?></button>
</form>
