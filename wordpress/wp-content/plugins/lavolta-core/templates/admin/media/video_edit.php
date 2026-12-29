<?php
/**
 * @var array<string, mixed> $video
 * @var list<array<string, mixed>> $rows
 * @var array<string, string> $errors
 * @var ?string $notice
 */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\row_version_field;

defined('ABSPATH') || exit;

$action = AdminUrl::page('foto', ['video' => (int) $video['id']]);
?>
<p><a href="<?= esc_url(AdminUrl::page('foto')) ?>">← <?= e(__('Foto e video', 'lavolta')) ?></a></p>
<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($errors !== []) : ?>
<div class="alert alert-error" role="alert">
    <ul>
<?php foreach ($errors as $name => $message) : ?>
        <li><a href="#v-<?= e($name) ?>"><?= e($message) ?></a></li>
<?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>
<form method="post" action="<?= esc_url($action) ?>" class="form-wide">
    <?= nonce_field('video_update', (int) $video['id']) ?>
    <input type="hidden" name="lavolta_form" value="video_update">
    <?= row_version_field((int) $video['row_version']) ?>
    <div class="field">
        <label for="v-label_it"><?= e(__('Descrizione del video (italiano)', 'lavolta')) ?></label>
        <input type="text" id="v-label_it" name="label_it" maxlength="100" required value="<?= e((string) $video['label_it']) ?>">
        <?= field_error($errors, 'label_it', 'v-err-label_it') ?>
    </div>
    <div class="field">
        <label for="v-label_en"><?= e(__('Video description (English)', 'lavolta')) ?></label>
        <input type="text" id="v-label_en" name="label_en" maxlength="100" value="<?= e((string) ($video['label_en'] ?? '')) ?>">
        <?= field_error($errors, 'label_en', 'v-err-label_en') ?>
    </div>
    <div class="field">
        <label for="v-poster_media_id"><?= e(__('Foto mostrata prima del video', 'lavolta')) ?></label>
        <select id="v-poster_media_id" name="poster_media_id" required>
<?php foreach ($rows as $row) : ?>
            <option value="<?= (int) $row['id'] ?>"<?= (int) $video['poster_media_id'] === (int) $row['id'] ? ' selected' : '' ?>><?= e(sprintf(__('Foto n. %1$d: %2$s', 'lavolta'), (int) $row['id'], (string) $row['alt_it'])) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($errors, 'poster_media_id', 'v-err-poster') ?>
    </div>
    <div class="field">
        <label for="v-credit"><?= e(__('Credito o autore', 'lavolta')) ?></label>
        <input type="text" id="v-credit" name="credit" maxlength="150" value="<?= e((string) ($video['credit'] ?? '')) ?>">
    </div>
    <button type="submit" class="button"><?= e(__('Salva', 'lavolta')) ?></button>
</form>
<?php if ($video['rights_status'] === 'to_verify') : ?>
<h2><?= e(__('Diritti da verificare', 'lavolta')) ?></h2>
<form method="post" action="<?= esc_url($action) ?>" class="form-wide">
    <?= nonce_field('video_verify', (int) $video['id']) ?>
    <input type="hidden" name="lavolta_form" value="video_verify">
    <div class="field field-check">
        <input type="checkbox" id="v-provenance" name="provenance" value="1">
        <label for="v-provenance"><?= e(__('Questo video è mio, oppure ho il permesso di pubblicarlo', 'lavolta')) ?></label>
        <?= field_error($errors, 'provenance', 'v-err-provenance') ?>
    </div>
    <button type="submit" class="button"><?= e(__('Segna come verificato', 'lavolta')) ?></button>
</form>
<?php endif; ?>
