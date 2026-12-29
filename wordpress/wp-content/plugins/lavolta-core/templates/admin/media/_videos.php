<?php
/**
 * The videos of the site, under the photographs.
 *
 * @var list<array<string, mixed>> $videos
 * @var list<array<string, mixed>> $rows the photographs, to choose the one shown before the video
 * @var array<string, string> $videoValues
 * @var array<string, string> $videoErrors
 * @var int $videoMaxBytes
 */

use LaVolta\Media\MediaLimits;
use LaVolta\Media\Mp4Inspector;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;

defined('ABSPATH') || exit;
?>
<h2 id="video"><?= e(__('Video', 'lavolta')) ?></h2>
<p><?= e(sprintf(__('MP4 (H.264), fino a %1$s, %2$d secondi e Full HD. Posizione GPS e dati della ripresa vengono tolti. Il video di sfondo e quello completo della home si scelgono scrivendo la home, nel riquadro sotto l\'editor.', 'lavolta'), MediaLimits::formatBytes($videoMaxBytes), Mp4Inspector::MAX_SECONDS)) ?></p>
<?php if ($videoErrors !== []) : ?>
<div class="alert alert-error" role="alert">
    <strong><?= e(__('Video non caricato.', 'lavolta')) ?></strong>
    <ul>
<?php foreach ($videoErrors as $name => $message) : ?>
        <li><a href="#v-<?= e($name) ?>"><?= e($message) ?></a></li>
<?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>
<?php if ($rows === []) : ?>
<p class="notice"><?= e(__('Prima carica almeno una foto: ogni video ne ha una che si vede prima di avviarlo e al suo posto.', 'lavolta')) ?></p>
<?php else : ?>
<form method="post" action="<?= esc_url(AdminUrl::page('foto')) ?>" enctype="multipart/form-data" class="form-wide">
    <?= nonce_field('video_upload') ?>
    <input type="hidden" name="lavolta_form" value="video_upload">
    <div class="field">
        <label for="v-file"><?= e(__('File del video', 'lavolta')) ?></label>
        <input type="file" id="v-file" name="video" accept="video/mp4">
        <?= field_error($videoErrors, 'file', 'v-err-file') ?>
    </div>
    <div class="field">
        <label for="v-label_it"><?= e(__('Descrizione del video (italiano)', 'lavolta')) ?></label>
        <input type="text" id="v-label_it" name="label_it" maxlength="100" required value="<?= e(old($videoValues, 'label_it')) ?>">
        <?= field_error($videoErrors, 'label_it', 'v-err-label_it') ?>
    </div>
    <div class="field">
        <label for="v-label_en"><?= e(__('Video description (English)', 'lavolta')) ?></label>
        <input type="text" id="v-label_en" name="label_en" maxlength="100" value="<?= e(old($videoValues, 'label_en')) ?>">
        <?= field_error($videoErrors, 'label_en', 'v-err-label_en') ?>
    </div>
    <div class="field">
        <label for="v-poster_media_id"><?= e(__('Foto mostrata prima del video', 'lavolta')) ?></label>
        <select id="v-poster_media_id" name="poster_media_id" required>
            <option value=""><?= e(__('Scegli una foto', 'lavolta')) ?></option>
<?php foreach ($rows as $row) : ?>
            <option value="<?= (int) $row['id'] ?>"<?= old($videoValues, 'poster_media_id') === (string) (int) $row['id'] ? ' selected' : '' ?>><?= e(sprintf(__('Foto n. %1$d: %2$s', 'lavolta'), (int) $row['id'], (string) $row['alt_it'])) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($videoErrors, 'poster_media_id', 'v-err-poster') ?>
    </div>
    <div class="field">
        <label for="v-credit"><?= e(__('Credito o autore', 'lavolta')) ?></label>
        <input type="text" id="v-credit" name="credit" maxlength="150" value="<?= e(old($videoValues, 'credit')) ?>">
        <?= field_error($videoErrors, 'credit', 'v-err-credit') ?>
    </div>
    <div class="field field-check">
        <input type="checkbox" id="v-provenance" name="provenance" value="1"<?= old($videoValues, 'provenance') === '1' ? ' checked' : '' ?>>
        <label for="v-provenance"><?= e(__('Questo video è mio, oppure ho il permesso di pubblicarlo', 'lavolta')) ?></label>
        <?= field_error($videoErrors, 'provenance', 'v-err-provenance') ?>
    </div>
    <button type="submit" class="button"><?= e(__('Carica il video', 'lavolta')) ?></button>
</form>
<?php endif; ?>
<?php if ($videos !== []) : ?>
<ul class="media-list">
<?php foreach ($videos as $video) : ?>
    <li>
        <div class="media-info">
            <p><strong><?= e(sprintf(__('Video n. %d', 'lavolta'), (int) $video['id'])) ?></strong> · <?= (int) $video['width'] ?>×<?= (int) $video['height'] ?> px · <?= (int) ceil((int) $video['duration_ms'] / 1000) ?> s · <?= e(MediaLimits::formatBytes((int) $video['bytes'])) ?><?php if ($video['rights_status'] === 'to_verify') : ?> <span class="tag"><?= e(__('diritti da verificare', 'lavolta')) ?></span><?php endif; ?></p>
            <p><?= e((string) $video['label_it']) ?></p>
            <p class="actions">
                <a class="button button-secondary" href="<?= esc_url(AdminUrl::page('foto', ['video' => (int) $video['id']])) ?>"><?= e(__('Modifica', 'lavolta')) ?></a>
                <a class="button button-secondary" href="<?= esc_url(AdminUrl::page('foto', ['video' => (int) $video['id'], 'view' => 'elimina'])) ?>"><?= e(__('Elimina', 'lavolta')) ?></a>
            </p>
        </div>
    </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
