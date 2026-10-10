<?php
/**
 * @var array<string, mixed> $row
 * @var array<string, string> $values
 * @var int $version
 * @var array<string, string> $errors messages by field
 * @var ?string $notice
 * @var bool $stale
 */

use App\Site\ImageSet;

$field = static function (string $name, string $label, string $hint, string $extra = '') use ($values, $errors): string {
    $id = 'f-' . $name;
    $describedBy = trim('hint-' . $name . (isset($errors[$name]) ? ' err-' . $name : ''));
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . '<input type="text" id="' . e($id) . '" name="' . e($name) . '" value="' . e(old($values, $name)) . '" ' . $extra
        . ' aria-describedby="' . e($describedBy) . '"' . (isset($errors[$name]) ? ' aria-invalid="true"' : '') . '>'
        . '<p class="hint" id="hint-' . e($name) . '">' . e($hint) . '</p>'
        . field_error($errors, $name, 'err-' . $name) . '</div>';
};
?>
<h1>Foto n. <?= (int) $row['id'] ?></h1>
<p><a href="<?= e(url('/admin/foto')) ?>">← Tutte le foto</a></p>

<div class="media-thumb"><?= ImageSet::pictureFromMedia($row, 'it', false, 'media-photo', '24rem') ?></div>
<p class="muted"><?= (int) $row['width'] ?>×<?= (int) $row['height'] ?> pixel. Il file non si può cambiare: per sostituire la foto caricane una nuova ed elimina questa.</p>

<?php if ($notice !== null): ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale): ?> <a href="<?= e(url('/admin/foto/' . (int) $row['id'])) ?>">Ricarica i valori attuali</a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []): ?>
<div class="alert alert-error" role="alert">
    <strong>Non salvato: <?= e(count($errors) === 1 ? '1 campo da correggere' : count($errors) . ' campi da correggere') ?>.</strong>
    <ul>
<?php foreach ($errors as $name => $message): ?>
        <li><a href="#f-<?= e($name) ?>"><?= e($message) ?></a></li>
<?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<form method="post" action="<?= e(url('/admin/foto/' . (int) $row['id'])) ?>" class="form-wide">
    <?= csrf_field() ?>
    <?= row_version_field($version) ?>
    <?= $field('alt_it', 'Descrizione della foto (italiano)', 'Da 5 a 150 caratteri. Descrivi ciò che si vede; non vanno bene «foto», «IMG_1234» o il nome del file.', 'maxlength="150" required') ?>
    <?= $field('alt_en', 'Photo description (English)', 'Da 5 a 150 caratteri. Se lo lasci vuoto, sulle pagine inglesi si usa la descrizione italiana.', 'maxlength="150"') ?>
    <?= $field('credit', 'Credito o autore', 'Facoltativo, massimo 150 caratteri. Se lo lasci vuoto, non compare sul sito.', 'maxlength="150"') ?>
    <button type="submit" class="button">Salva</button>
</form>
