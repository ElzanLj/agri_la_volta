<?php
/**
 * @var array<string, mixed> $video
 * @var list<array<string, mixed>> $rows
 * @var array<string, string> $errors
 * @var ?string $notice
 */

use LaVolta\Service\VideoService;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\error_summary;
use function LaVolta\Wp\Admin\field_attrs;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\field_hint;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\row_version_field;
use function LaVolta\Wp\Admin\text_field;

defined('ABSPATH') || exit;

$action = AdminUrl::page('foto', ['video' => (int) $video['id']]);
// The form always shows the stored values (also after an error); the controls have the "v-" prefix of this page.
$values = ['label_it' => (string) $video['label_it'], 'label_en' => (string) ($video['label_en'] ?? ''), 'credit' => (string) ($video['credit'] ?? '')];
$labelHint = sprintf(__('Da %1$d a %2$d caratteri. La legge chi non può vedere il video.', 'lavolta'), VideoService::LABEL_MIN, VideoService::LABEL_MAX);
?>
<p><a href="<?= esc_url(AdminUrl::page('foto')) ?>">← <?= e(__('Foto e video', 'lavolta')) ?></a></p>
<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?></p>
<?php endif; ?>
<?= error_summary($errors, 'v-') ?>
<form method="post" action="<?= esc_url($action) ?>" class="form-wide">
    <?= nonce_field('video_update', (int) $video['id']) ?>
    <input type="hidden" name="lavolta_form" value="video_update">
    <?= row_version_field((int) $video['row_version']) ?>
    <?= text_field($values, $errors, 'label_it', __('Descrizione del video (italiano)', 'lavolta'), ['prefix' => 'v-', 'attrs' => 'maxlength="100" required', 'hint' => $labelHint, 'example' => __('La casa vista dall\'alto, d\'estate', 'lavolta')]) ?>
    <?= text_field($values, $errors, 'label_en', __('Video description (English)', 'lavolta'), ['prefix' => 'v-', 'attrs' => 'maxlength="100"', 'optional' => true, 'hint' => __('Se lo lasci vuoto, sulle pagine inglesi si usa la descrizione italiana.', 'lavolta')]) ?>
    <div class="field">
        <label for="v-poster_media_id"><?= e(__('Foto mostrata prima del video', 'lavolta')) ?></label>
        <?= field_hint('hint-poster_media_id', __('Si vede finché il video non parte.', 'lavolta')) ?>
        <select id="v-poster_media_id" name="poster_media_id" required<?= field_attrs($errors, 'poster_media_id', 'err-poster_media_id', 'hint-poster_media_id') ?>>
<?php foreach ($rows as $row) : ?>
            <option value="<?= (int) $row['id'] ?>"<?= (int) $video['poster_media_id'] === (int) $row['id'] ? ' selected' : '' ?>><?= e(sprintf(__('Foto n. %1$d: %2$s', 'lavolta'), (int) $row['id'], (string) $row['alt_it'])) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($errors, 'poster_media_id', 'err-poster_media_id') ?>
    </div>
    <?= text_field($values, $errors, 'credit', __('Credito o autore', 'lavolta'), ['prefix' => 'v-', 'attrs' => 'maxlength="150"', 'optional' => true, 'hint' => __('Massimo 150 caratteri.', 'lavolta')]) ?>
    <p class="actions"><button type="submit" class="button"><?= e(__('Salva il video', 'lavolta')) ?></button></p>
</form>
<?php if ($video['rights_status'] === 'to_verify') : ?>
<h2><?= e(__('Diritti da verificare', 'lavolta')) ?></h2>
<form method="post" action="<?= esc_url($action) ?>" class="form-wide">
    <?= nonce_field('video_verify', (int) $video['id']) ?>
    <input type="hidden" name="lavolta_form" value="video_verify">
    <div class="field field-check">
        <input type="checkbox" id="v-provenance" name="provenance" value="1"<?= field_attrs($errors, 'provenance', 'err-provenance', 'hint-provenance') ?>>
        <label for="v-provenance"><?= e(__('Questo video è mio, oppure ho il permesso di pubblicarlo', 'lavolta')) ?></label>
        <?= field_hint('hint-provenance', __('Spunta solo se è vero.', 'lavolta')) ?>
        <?= field_error($errors, 'provenance', 'err-provenance') ?>
    </div>
    <p class="actions"><button type="submit" class="button"><?= e(__('Segna il video come verificato', 'lavolta')) ?></button></p>
</form>
<?php endif; ?>
