<?php
/**
 * @var array<string, mixed> $page
 * @var string $label
 * @var ?array<string, mixed> $section null for a new section
 * @var array<string, string> $values
 * @var int $version
 * @var array<string, string> $errors
 * @var ?string $notice
 * @var bool $stale
 * @var list<array<string, mixed>> $media
 */
$key = (string) $page['page_key'];
$pageUrl = '/admin/pagine/' . $key;
$action = $section === null ? $pageUrl . '/sezioni' : $pageUrl . '/sezioni/' . (int) $section['id'];

$field = static function (string $name, string $label, string $hint, int $rows = 0, int $max = 0) use ($values, $errors): string {
    $id = 'f-' . $name;
    $describedBy = trim('hint-' . $name . (isset($errors[$name]) ? ' err-' . $name : ''));
    $invalid = isset($errors[$name]) ? ' aria-invalid="true"' : '';
    $control = $rows > 0
        ? '<textarea id="' . e($id) . '" name="' . e($name) . '" rows="' . $rows . '" aria-describedby="' . e($describedBy) . '"' . $invalid . '>' . e(old($values, $name)) . '</textarea>'
        : '<input type="text" id="' . e($id) . '" name="' . e($name) . '" value="' . e(old($values, $name)) . '" maxlength="' . $max . '" aria-describedby="' . e($describedBy) . '"' . $invalid . '>';
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>' . $control
        . '<p class="hint" id="hint-' . e($name) . '">' . e($hint) . '</p>' . field_error($errors, $name, 'err-' . $name) . '</div>';
};
$textHint = 'Massimo 5000 caratteri. Riga vuota = nuovo paragrafo; le righe che iniziano con «- » diventano un elenco. Niente HTML: se scrivi <b>così</b>, sul sito si vede così com\'è.';
?>
<h1><?= $section === null ? 'Nuova sezione' : 'Modifica la sezione' ?> · <?= e($label) ?></h1>
<p><a href="<?= e(url($pageUrl)) ?>">← Torna alla pagina «<?= e($label) ?>»</a></p>

<?php if ($notice !== null): ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale && $section !== null): ?> <a href="<?= e(url($action)) ?>">Ricarica i valori attuali</a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []): ?>
<p class="alert alert-error" role="alert">Non salvato: controlla i campi evidenziati.</p>
<?php endif; ?>

<form method="post" action="<?= e(url($action)) ?>" class="form-narrow">
    <?= csrf_field() ?>
<?php if ($section !== null): ?>
    <?= row_version_field($version) ?>
<?php endif; ?>

    <h2>Italiano</h2>
    <?= $field('title_it', 'Titolo', 'Massimo 120 caratteri. Obbligatorio se la sezione è visibile.', 0, 120) ?>
    <?= $field('body_it', 'Testo', $textHint, 8) ?>
    <?= $field('link_text_it', 'Testo del link', 'Massimo 60 caratteri, per esempio «Sito delle terme». Va compilato insieme all\'indirizzo: se lasci vuoti entrambi, nessun link.', 0, 60) ?>

    <h2>English</h2>
    <?= $field('title_en', 'Title', 'Massimo 120 caratteri. Se per un campo italiano compilato manca quello inglese, la sezione non compare sulla pagina inglese.', 0, 120) ?>
    <?= $field('body_en', 'Text', $textHint, 8) ?>
    <?= $field('link_text_en', 'Link text', 'Massimo 60 caratteri. Serve solo se c\'è il link.', 0, 60) ?>

    <h2>Link, foto e visibilità</h2>
    <?= $field('link_url', 'Indirizzo del link', 'Deve iniziare con https:// (massimo 500 caratteri). Il link si apre in una nuova scheda. Se lo lasci vuoto, nessun link.', 0, 500) ?>
    <div class="field">
        <label for="f-media_id">Foto (facoltativa)</label>
        <select id="f-media_id" name="media_id" aria-describedby="hint-media_id<?= isset($errors['media_id']) ? ' err-media_id' : '' ?>"<?= isset($errors['media_id']) ? ' aria-invalid="true"' : '' ?>>
            <option value="">Nessuna foto</option>
<?php foreach ($media as $m): ?>
            <option value="<?= (int) $m['id'] ?>"<?= old($values, 'media_id') === (string) (int) $m['id'] ? ' selected' : '' ?>>Foto n. <?= (int) $m['id'] ?> · <?= e((string) $m['alt_it']) ?></option>
<?php endforeach; ?>
        </select>
        <p class="hint" id="hint-media_id">Al massimo una foto per sezione (per più foto, più sezioni). Le foto si caricano dalla pagina <a href="<?= e(url('/admin/foto')) ?>">Foto</a>.</p>
        <?= field_error($errors, 'media_id', 'err-media_id') ?>
    </div>
    <div class="field field-check">
        <input type="checkbox" id="f-is_visible" name="is_visible" value="1"<?= old($values, 'is_visible') === '1' ? ' checked' : '' ?>>
        <label for="f-is_visible">Visibile sul sito (serve un titolo e un testo o una foto)</label>
    </div>
    <button type="submit" class="button"><?= $section === null ? 'Aggiungi la sezione' : 'Salva la sezione' ?></button>
</form>
