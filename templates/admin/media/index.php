<?php
/**
 * @var list<array<string, mixed>> $rows
 * @var array{usedBytes: int, limitBytes: int, percent: int, warning: bool, full: bool, count: int} $quota
 * @var array<string, string> $values
 * @var array<string, string> $errors messages by field
 * @var array{upload_max_filesize: string, post_max_size: string, memory_limit: string, max_bytes: int, max_megapixels: float, gd: bool, webp: bool} $limits
 */

use App\Http\Admin\Labels;
use App\Media\MediaLimits;
use App\Site\ImageSet;

/** A labelled field with a hint and an error, both linked to the control with aria-describedby. */
$field = static function (string $name, string $label, string $type, string $hint, string $extra = '') use ($values, $errors): string {
    $id = 'f-' . $name;
    $describedBy = trim('hint-' . $name . (isset($errors[$name]) ? ' err-' . $name : ''));
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . '<input type="' . e($type) . '" id="' . e($id) . '" name="' . e($name) . '" value="' . e(old($values, $name)) . '" ' . $extra
        . ' aria-describedby="' . e($describedBy) . '"' . (isset($errors[$name]) ? ' aria-invalid="true"' : '') . '>'
        . '<p class="hint" id="hint-' . e($name) . '">' . e($hint) . '</p>'
        . field_error($errors, $name, 'err-' . $name) . '</div>';
};
$bar = min(100, (int) $quota['percent']); // width of the progress bar
?>
<h1>Foto</h1>
<p>La libreria delle fotografie del sito. Qui le carichi e le descrivi; collegarle agli appartamenti e alle pagine sarà possibile nelle prossime schermate.</p>

<?php if (!$limits['gd']): ?>
<p class="alert alert-error" role="alert">Su questo server manca la libreria che elabora le immagini (GD): non si possono caricare foto. Chiedi a chi gestisce l'hosting di attivarla.</p>
<?php endif; ?>
<?php if ($quota['full']): ?>
<p class="alert alert-error" role="alert">Lo spazio riservato alle foto è esaurito: per caricarne altre elimina quelle che non servono o aumenta il limite in <a href="<?= e(url('/admin/impostazioni')) ?>">Impostazioni</a>.</p>
<?php elseif ($quota['warning']): ?>
<p class="alert alert-error" role="status">Hai usato il <?= (int) $quota['percent'] ?>% dello spazio riservato alle foto. Presto non potrai caricarne altre: elimina quelle che non servono o aumenta il limite in <a href="<?= e(url('/admin/impostazioni')) ?>">Impostazioni</a>.</p>
<?php endif; ?>
<?php if ($errors !== []): ?>
<div class="alert alert-error" role="alert">
    <strong>Foto non caricata: <?= e(count($errors) === 1 ? '1 campo da correggere' : count($errors) . ' campi da correggere') ?>.</strong>
    <ul>
<?php foreach ($errors as $name => $message): ?>
        <li><a href="#f-<?= e($name === 'file' ? 'photo' : $name) ?>"><?= e($message) ?></a></li>
<?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<h2>Spazio e limiti di questo server</h2>
<dl class="details">
    <dt>Spazio usato dalle foto</dt>
    <dd><progress max="100" value="<?= (int) $bar ?>" aria-label="Spazio usato dalle foto"></progress>
        <?= e(MediaLimits::formatBytes($quota['usedBytes'])) ?> su <?= e(MediaLimits::formatBytes($quota['limitBytes'])) ?> (<?= (int) $quota['percent'] ?>%), <?= (int) $quota['count'] ?> foto</dd>
    <dt>Peso massimo di una foto</dt>
    <dd><?= e(MediaLimits::formatBytes($limits['max_bytes'])) ?> <span class="muted">(il server consente <?= e($limits['upload_max_filesize']) ?> per file e <?= e($limits['post_max_size']) ?> per invio)</span></dd>
    <dt>Dimensione massima in pixel</dt>
    <dd><?= e(rtrim(rtrim(number_format($limits['max_megapixels'], 1, ',', ''), '0'), ',')) ?> megapixel <span class="muted">(dipende dalla memoria del server: <?= e($limits['memory_limit']) ?>)</span></dd>
    <dt>Formati accettati</dt>
    <dd>JPEG, PNG, WebP<?= $limits['webp'] ? '' : ' (questo server non sa creare le versioni WebP: il sito usa solo JPEG)' ?></dd>
</dl>

<h2>Carica una foto</h2>
<form method="post" action="<?= e(url('/admin/foto')) ?>" enctype="multipart/form-data" class="form-wide">
    <?= csrf_field() ?>
    <div class="field">
        <label for="f-photo">Fotografia</label>
        <input type="file" id="f-photo" name="photo" accept="image/jpeg,image/png,image/webp" aria-describedby="hint-photo<?= isset($errors['file']) ? ' err-file' : '' ?>"<?= isset($errors['file']) ? ' aria-invalid="true"' : '' ?>>
        <p class="hint" id="hint-photo">JPEG, PNG o WebP, fino a <?= e(MediaLimits::formatBytes($limits['max_bytes'])) ?> e <?= e(rtrim(rtrim(number_format($limits['max_megapixels'], 1, ',', ''), '0'), ',')) ?> megapixel. Le foto dell'iPhone in formato HEIC non si possono caricare: scegli «Più compatibile» in Impostazioni › Fotocamera › Formati. Il file originale non viene conservato sul sito: resta una copia ridotta, senza posizione GPS né dati del telefono. Tieni tu l'originale.</p>
        <?= field_error($errors, 'file', 'err-file') ?>
    </div>
    <?= $field('alt_it', 'Descrizione della foto (italiano)', 'text', 'Da 5 a 150 caratteri. Descrivi ciò che si vede, per chi non può vederla (per esempio «Soggiorno con camino e divano»). Non vanno bene «foto», «IMG_1234» o il nome del file.', 'maxlength="150" required') ?>
    <?= $field('alt_en', 'Photo description (English)', 'text', 'Da 5 a 150 caratteri. Se lo lasci vuoto, sulle pagine inglesi si usa la descrizione italiana.', 'maxlength="150"') ?>
    <?= $field('credit', 'Credito o autore', 'text', 'Facoltativo, massimo 150 caratteri. Se lo lasci vuoto, non compare sul sito.', 'maxlength="150"') ?>
    <div class="field field-check">
        <input type="checkbox" id="f-provenance" name="provenance" value="1"<?= old($values, 'provenance') === '1' ? ' checked' : '' ?> aria-describedby="hint-provenance<?= isset($errors['provenance']) ? ' err-provenance' : '' ?>"<?= isset($errors['provenance']) ? ' aria-invalid="true"' : '' ?>>
        <label for="f-provenance">Questa foto è mia, oppure ho il permesso di pubblicarla</label>
        <p class="hint" id="hint-provenance">Obbligatorio: non caricare foto prese da altri siti o da portali senza licenza.</p>
        <?= field_error($errors, 'provenance', 'err-provenance') ?>
    </div>
    <button type="submit" class="button"<?= ($limits['gd'] && !$quota['full']) ? '' : ' disabled' ?>>Carica la foto</button>
</form>

<h2>Le foto (<?= e((string) count($rows)) ?>)</h2>
<?php if ($rows === []): ?>
<p>Non c'è ancora nessuna foto.</p>
<?php else: ?>
<ul class="media-list">
<?php foreach ($rows as $row): ?>
    <li>
        <div class="media-thumb"><?= ImageSet::pictureFromMedia($row, 'it', false, 'media-photo', '12rem') ?></div>
        <div class="media-info">
            <p><strong>Foto n. <?= (int) $row['id'] ?></strong> · <?= (int) $row['width'] ?>×<?= (int) $row['height'] ?> px · <?= e(MediaLimits::formatBytes((int) $row['bytes_total'])) ?> · <?= e(Labels::dateTime((string) $row['created_at'])) ?></p>
            <p><?= e((string) $row['alt_it']) ?><?= ($row['alt_en'] ?? '') === '' ? ' <span class="tag">manca EN</span>' : '' ?></p>
<?php if (($row['credit'] ?? '') !== ''): ?>
            <p class="muted">Credito: <?= e((string) $row['credit']) ?></p>
<?php endif; ?>
            <p class="actions">
                <a class="button button-secondary" href="<?= e(url('/admin/foto/' . (int) $row['id'])) ?>">Modifica</a>
                <a class="button button-secondary" href="<?= e(url('/admin/foto/' . (int) $row['id'] . '/elimina')) ?>">Elimina</a>
            </p>
            <form method="post" action="<?= e(url('/admin/foto/' . (int) $row['id'] . '/rigenera')) ?>" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="button button-secondary button-small">Rigenera le versioni</button>
                <span class="hint">Ricrea le versioni ridimensionate dal file principale (utile se mancano).</span>
            </form>
        </div>
    </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
