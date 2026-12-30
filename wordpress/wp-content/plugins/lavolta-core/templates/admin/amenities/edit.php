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
use function LaVolta\Wp\Admin\error_summary;
use function LaVolta\Wp\Admin\field_hint;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\row_version_field;
use function LaVolta\Wp\Admin\text_field;

defined('ABSPATH') || exit;

$id = (int) $row['id'];
$amenityUrl = AdminUrl::page('servizi', ['id' => $id]);
?>
<p><a href="<?= esc_url(AdminUrl::page('servizi')) ?>"><?= e(__('← Tutti i servizi', 'lavolta')) ?></a></p>
<p class="a-why"><?= e(__('Il nome di un servizio così come compare nella scheda degli appartamenti che lo hanno spuntato.', 'lavolta')) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale) : ?> <a href="<?= esc_url($amenityUrl) ?>"><?= e(__('Ricarica i valori attuali', 'lavolta')) ?></a>.<?php endif; ?></p>
<?php endif; ?>
<?= error_summary($errors) ?>

<form method="post" action="<?= esc_url($amenityUrl) ?>" class="form-narrow">
    <?= nonce_field('amenity_update', $id) ?>
    <input type="hidden" name="lavolta_form" value="amenity_update">
    <?= row_version_field($version) ?>
    <?= text_field($values, $errors, 'name_it', __('Nome (italiano)', 'lavolta'), ['attrs' => 'maxlength="60"', 'hint' => __('Da 2 a 60 caratteri, diverso dagli altri servizi.', 'lavolta'), 'example' => __('Piscina', 'lavolta')]) ?>
    <?= text_field($values, $errors, 'name_en', __('Name (English)', 'lavolta'), ['attrs' => 'maxlength="60"', 'optional' => true, 'hint' => __('Da 2 a 60 caratteri. Se lo lasci vuoto, sulle pagine inglesi si usa il nome italiano.', 'lavolta'), 'example' => 'Swimming pool']) ?>
    <div class="field field-check">
        <input type="checkbox" id="f-is_active" name="is_active" value="1"<?= old($values, 'is_active') === '1' ? ' checked' : '' ?> aria-describedby="hint-is_active">
        <label for="f-is_active"><?= e(__('Attivo (compare sul sito dove è assegnato)', 'lavolta')) ?></label>
        <?= field_hint('hint-is_active', __('Se lo togli, il servizio resta spuntato negli appartamenti ma sul sito non compare.', 'lavolta')) ?>
    </div>
    <p class="actions"><button type="submit" class="button"><?= e(__('Salva il servizio', 'lavolta')) ?></button></p>
</form>
