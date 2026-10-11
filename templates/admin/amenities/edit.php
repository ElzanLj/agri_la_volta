<?php
/**
 * @var array<string, mixed> $row
 * @var array<string, string> $values
 * @var int $version
 * @var array<string, string> $errors
 * @var ?string $notice
 * @var bool $stale
 */
$field = static function (string $name, string $label, string $hint) use ($values, $errors): string {
    $id = 'f-' . $name;
    $describedBy = trim('hint-' . $name . (isset($errors[$name]) ? ' err-' . $name : ''));
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . '<input type="text" id="' . e($id) . '" name="' . e($name) . '" value="' . e(old($values, $name)) . '" maxlength="60"'
        . ' aria-describedby="' . e($describedBy) . '"' . (isset($errors[$name]) ? ' aria-invalid="true"' : '') . '>'
        . '<p class="hint" id="hint-' . e($name) . '">' . e($hint) . '</p>' . field_error($errors, $name, 'err-' . $name) . '</div>';
};
?>
<h1>Servizio «<?= e((string) $row['name_it']) ?>»</h1>
<p><a href="<?= e(url('/admin/servizi')) ?>">← Tutti i servizi</a></p>

<?php if ($notice !== null): ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?><?php if ($stale): ?> <a href="<?= e(url('/admin/servizi/' . (int) $row['id'])) ?>">Ricarica i valori attuali</a>.<?php endif; ?></p>
<?php endif; ?>
<?php if ($errors !== []): ?>
<p class="alert alert-error" role="alert">Non salvato: controlla i campi evidenziati.</p>
<?php endif; ?>

<form method="post" action="<?= e(url('/admin/servizi/' . (int) $row['id'])) ?>" class="form-narrow">
    <?= csrf_field() ?>
    <?= row_version_field($version) ?>
    <?= $field('name_it', 'Nome (italiano)', 'Da 2 a 60 caratteri, diverso dagli altri servizi.') ?>
    <?= $field('name_en', 'Name (English)', 'Da 2 a 60 caratteri. Se lo lasci vuoto, sulle pagine inglesi si usa il nome italiano.') ?>
    <div class="field field-check">
        <input type="checkbox" id="f-is_active" name="is_active" value="1"<?= old($values, 'is_active') === '1' ? ' checked' : '' ?>>
        <label for="f-is_active">Attivo (compare sul sito dove è assegnato)</label>
    </div>
    <button type="submit" class="button">Salva</button>
</form>
