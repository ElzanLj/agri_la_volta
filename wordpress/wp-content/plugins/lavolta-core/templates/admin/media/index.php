<?php
/**
 * @var list<array<string, mixed>> $rows
 * @var array{usedBytes: int, limitBytes: int, percent: int, warning: bool, full: bool, count: int} $quota
 * @var array<string, string> $values
 * @var array<string, string> $errors messages by field
 * @var array{upload_max_filesize: string, post_max_size: string, memory_limit: string, max_bytes: int, max_megapixels: float, gd: bool, webp: bool} $limits
 */

use LaVolta\Admin\Labels;
use LaVolta\Media\MediaLimits;
use LaVolta\Site\ImageSet;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;

defined('ABSPATH') || exit;

/** A labelled field with a hint and an error, both linked to the control with aria-describedby. */
$field = static function (string $name, string $label, string $hint, string $extra = '') use ($values, $errors): string {
    $id = 'f-' . $name;
    $describedBy = trim('hint-' . $name . (isset($errors[$name]) ? ' err-' . $name : ''));
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . '<input type="text" id="' . e($id) . '" name="' . e($name) . '" value="' . e(old($values, $name)) . '" ' . $extra
        . ' aria-describedby="' . e($describedBy) . '"' . (isset($errors[$name]) ? ' aria-invalid="true"' : '') . '>'
        . '<p class="hint" id="hint-' . e($name) . '">' . e($hint) . '</p>'
        . field_error($errors, $name, 'err-' . $name) . '</div>';
};
$bar = min(100, (int) $quota['percent']); // width of the progress bar
$maxMegapixels = rtrim(rtrim(number_format($limits['max_megapixels'], 1, ',', ''), '0'), ',');
$settings = '<a href="' . esc_url(AdminUrl::page('impostazioni')) . '">' . e(__('Impostazioni', 'lavolta')) . '</a>';
?>
<p><?= e(__('La libreria delle fotografie del sito. Qui le carichi e le descrivi; le foto di un appartamento si scelgono dalla sua scheda, in Sito › Appartamenti; quelle delle pagine si mettono scrivendo la pagina (Sito › Pagine), con il blocco immagine di una sezione e, nella home, anche come immagine in evidenza.', 'lavolta')) ?></p>

<?php if (!$limits['gd']) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Su questo server manca la libreria che elabora le immagini (GD): non si possono caricare foto. Chiedi a chi gestisce l\'hosting di attivarla.', 'lavolta')) ?></p>
<?php endif; ?>
<?php if ($quota['full']) : ?>
<p class="alert alert-error" role="alert"><?= sprintf(e(__('Lo spazio riservato alle foto è esaurito: per caricarne altre elimina quelle che non servono o aumenta il limite in %s.', 'lavolta')), $settings) ?></p>
<?php elseif ($quota['warning']) : ?>
<p class="alert alert-error" role="status"><?= sprintf(e(__('Hai usato il %1$d%% dello spazio riservato alle foto. Presto non potrai caricarne altre: elimina quelle che non servono o aumenta il limite in %2$s.', 'lavolta')), (int) $quota['percent'], $settings) ?></p>
<?php endif; ?>
<?php if ($errors !== []) : ?>
<div class="alert alert-error" role="alert">
    <strong><?= e(count($errors) === 1 ? __('Foto non caricata: 1 campo da correggere.', 'lavolta') : sprintf(__('Foto non caricata: %d campi da correggere.', 'lavolta'), count($errors))) ?></strong>
    <ul>
<?php foreach ($errors as $name => $message) : ?>
        <li><a href="#f-<?= e($name === 'file' ? 'photo' : $name) ?>"><?= e($message) ?></a></li>
<?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<h2><?= e(__('Spazio e limiti di questo server', 'lavolta')) ?></h2>
<dl class="details">
    <dt><?= e(__('Spazio usato dalle foto', 'lavolta')) ?></dt>
    <dd><progress max="100" value="<?= (int) $bar ?>" aria-label="<?= e(__('Spazio usato dalle foto', 'lavolta')) ?>"></progress>
        <?= e(sprintf(__('%1$s su %2$s (%3$d%%), %4$d foto', 'lavolta'), MediaLimits::formatBytes($quota['usedBytes']), MediaLimits::formatBytes($quota['limitBytes']), (int) $quota['percent'], (int) $quota['count'])) ?></dd>
    <dt><?= e(__('Peso massimo di una foto', 'lavolta')) ?></dt>
    <dd><?= e(MediaLimits::formatBytes($limits['max_bytes'])) ?> <span class="muted"><?= e(sprintf(__('(il server consente %1$s per file e %2$s per invio)', 'lavolta'), $limits['upload_max_filesize'], $limits['post_max_size'])) ?></span></dd>
    <dt><?= e(__('Dimensione massima in pixel', 'lavolta')) ?></dt>
    <dd><?= e(sprintf(__('%s megapixel', 'lavolta'), $maxMegapixels)) ?> <span class="muted"><?= e(sprintf(__('(dipende dalla memoria del server: %s)', 'lavolta'), $limits['memory_limit'])) ?></span></dd>
    <dt><?= e(__('Formati accettati', 'lavolta')) ?></dt>
    <dd>JPEG, PNG, WebP<?= $limits['webp'] ? '' : ' ' . e(__('(questo server non sa creare le versioni WebP: il sito usa solo JPEG)', 'lavolta')) ?></dd>
</dl>

<h2><?= e(__('Carica una foto', 'lavolta')) ?></h2>
<form method="post" action="<?= esc_url(AdminUrl::page('foto')) ?>" enctype="multipart/form-data" class="form-wide">
    <?= nonce_field('media_upload') ?>
    <input type="hidden" name="lavolta_form" value="media_upload">
    <div class="field">
        <label for="f-photo"><?= e(__('Fotografia', 'lavolta')) ?></label>
        <input type="file" id="f-photo" name="photo" accept="image/jpeg,image/png,image/webp" aria-describedby="hint-photo<?= isset($errors['file']) ? ' err-file' : '' ?>"<?= isset($errors['file']) ? ' aria-invalid="true"' : '' ?>>
        <p class="hint" id="hint-photo"><?= e(sprintf(__('JPEG, PNG o WebP, fino a %1$s e %2$s megapixel. Le foto dell\'iPhone in formato HEIC non si possono caricare: scegli «Più compatibile» in Impostazioni › Fotocamera › Formati. Il file originale non viene conservato sul sito: resta una copia ridotta, senza posizione GPS né dati del telefono. Tieni tu l\'originale.', 'lavolta'), MediaLimits::formatBytes($limits['max_bytes']), $maxMegapixels)) ?></p>
        <?= field_error($errors, 'file', 'err-file') ?>
    </div>
    <?= $field('alt_it', __('Descrizione della foto (italiano)', 'lavolta'), __('Da 5 a 150 caratteri. Descrivi ciò che si vede, per chi non può vederla (per esempio «Soggiorno con camino e divano»). Non vanno bene «foto», «IMG_1234» o il nome del file.', 'lavolta'), 'maxlength="150" required') ?>
    <?= $field('alt_en', __('Photo description (English)', 'lavolta'), __('Da 5 a 150 caratteri. Se lo lasci vuoto, sulle pagine inglesi si usa la descrizione italiana.', 'lavolta'), 'maxlength="150"') ?>
    <?= $field('credit', __('Credito o autore', 'lavolta'), __('Facoltativo, massimo 150 caratteri. Se lo lasci vuoto, non compare sul sito.', 'lavolta'), 'maxlength="150"') ?>
    <div class="field field-check">
        <input type="checkbox" id="f-provenance" name="provenance" value="1"<?= old($values, 'provenance') === '1' ? ' checked' : '' ?> aria-describedby="hint-provenance<?= isset($errors['provenance']) ? ' err-provenance' : '' ?>"<?= isset($errors['provenance']) ? ' aria-invalid="true"' : '' ?>>
        <label for="f-provenance"><?= e(__('Questa foto è mia, oppure ho il permesso di pubblicarla', 'lavolta')) ?></label>
        <p class="hint" id="hint-provenance"><?= e(__('Obbligatorio: non caricare foto prese da altri siti o da portali senza licenza.', 'lavolta')) ?></p>
        <?= field_error($errors, 'provenance', 'err-provenance') ?>
    </div>
    <button type="submit" class="button"<?= ($limits['gd'] && !$quota['full']) ? '' : ' disabled' ?>><?= e(__('Carica la foto', 'lavolta')) ?></button>
</form>

<h2><?= e(sprintf(__('Le foto (%d)', 'lavolta'), count($rows))) ?></h2>
<?php if ($unverified > 0) : ?>
<p class="alert alert-error" role="status"><?= e(sprintf(__('Foto con i diritti da verificare: %d. Vanno verificate (dalla loro scheda) prima di aprire il sito al pubblico.', 'lavolta'), $unverified)) ?>
    <a href="<?= esc_url(AdminUrl::page('foto', $toVerify ? [] : ['diritti' => 'da-verificare'])) ?>"><?= e($toVerify ? __('Mostra tutte', 'lavolta') : __('Mostra solo quelle', 'lavolta')) ?></a></p>
<?php endif; ?>
<?php if ($rows === []) : ?>
<p><?= e(__('Non c\'è ancora nessuna foto.', 'lavolta')) ?></p>
<?php else : ?>
<ul class="media-list">
<?php foreach ($shown as $row) : ?>
    <li>
        <div class="media-thumb"><?= ImageSet::pictureFromMedia($row, 'it', false, 'media-photo', '12rem') ?></div>
        <div class="media-info">
            <p><strong><?= e(sprintf(__('Foto n. %d', 'lavolta'), (int) $row['id'])) ?></strong> · <?= (int) $row['width'] ?>×<?= (int) $row['height'] ?> px · <?= e(MediaLimits::formatBytes((int) $row['bytes_total'])) ?> · <?= e(Labels::dateTime((string) $row['created_at'])) ?></p>
            <p><?= e((string) $row['alt_it']) ?><?= ($row['alt_en'] ?? '') === '' ? ' <span class="tag">' . e(__('manca EN', 'lavolta')) . '</span>' : '' ?><?php if ($row['rights_status'] === 'to_verify') : ?> <span class="tag"><?= e(__('diritti da verificare', 'lavolta')) ?></span><?php endif; ?></p>
<?php if (($row['credit'] ?? '') !== '') : ?>
            <p class="muted"><?= e(sprintf(__('Credito: %s', 'lavolta'), (string) $row['credit'])) ?></p>
<?php endif; ?>
            <p class="actions">
                <a class="button button-secondary" href="<?= esc_url(AdminUrl::page('foto', ['id' => (int) $row['id']])) ?>"><?= e(__('Modifica', 'lavolta')) ?></a>
                <a class="button button-secondary" href="<?= esc_url(AdminUrl::page('foto', ['id' => (int) $row['id'], 'view' => 'elimina'])) ?>"><?= e(__('Elimina', 'lavolta')) ?></a>
            </p>
            <form method="post" action="<?= esc_url(AdminUrl::page('foto', ['id' => (int) $row['id']])) ?>" class="inline-form">
                <?= nonce_field('media_regenerate', (int) $row['id']) ?>
                <input type="hidden" name="lavolta_form" value="media_regenerate">
                <button type="submit" class="button button-secondary button-small"><?= e(__('Rigenera le versioni', 'lavolta')) ?></button>
                <span class="hint"><?= e(__('Ricrea le versioni ridimensionate dal file principale (utile se mancano).', 'lavolta')) ?></span>
            </form>
        </div>
    </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>

<?php require __DIR__ . '/_videos.php'; ?>
