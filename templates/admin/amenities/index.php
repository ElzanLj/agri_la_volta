<?php
/**
 * @var list<array<string, mixed>> $rows
 * @var array<string, string> $values
 * @var array<string, string> $errors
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
<h1>Servizi</h1>
<p>L'elenco dei servizi che gli appartamenti possono avere (piscina, posto auto…). Un servizio compare sul sito solo se è <strong>attivo</strong> e assegnato a un appartamento: l'assegnazione si fa nella scheda di ogni appartamento. I servizi qui sotto vengono dal vecchio sito e sono tutti non attivi: attiva solo quelli veri.</p>

<?php if ($errors !== []): ?>
<p class="alert alert-error" role="alert">Servizio non aggiunto: controlla i campi evidenziati.</p>
<?php endif; ?>

<div class="table-wrap">
<table>
    <caption class="visually-hidden">Servizi</caption>
    <thead>
        <tr>
            <th scope="col">Italiano</th>
            <th scope="col">Inglese</th>
            <th scope="col">Stato</th>
            <th scope="col">Appartamenti</th>
            <th scope="col"><span class="visually-hidden">Azioni</span></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $i => $r): ?>
        <tr>
            <td><?= e((string) $r['name_it']) ?></td>
            <td><?= ($r['name_en'] ?? '') === '' ? '<span class="tag">manca EN</span>' : e((string) $r['name_en']) ?></td>
            <td><?= (int) $r['is_active'] === 1 ? 'attivo' : 'non attivo' ?></td>
            <td><?= e((string) (int) $r['apartments']) ?></td>
            <td class="actions">
                <a href="<?= e(url('/admin/servizi/' . (int) $r['id'])) ?>">Modifica</a>
<?php foreach (['su' => ['Su', $i > 0], 'giu' => ['Giù', $i < count($rows) - 1]] as $action => [$label, $enabled]): ?>
                <form method="post" action="<?= e(url('/admin/servizi/' . (int) $r['id'] . '/' . $action)) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="button button-secondary button-small"<?= $enabled ? '' : ' disabled' ?>><?= e($label) ?><span class="visually-hidden"> <?= e((string) $r['name_it']) ?></span></button>
                </form>
<?php endforeach; ?>
                <a href="<?= e(url('/admin/servizi/' . (int) $r['id'] . '/elimina')) ?>">Elimina</a>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>

<h2>Aggiungi un servizio</h2>
<form method="post" action="<?= e(url('/admin/servizi')) ?>" class="form-narrow">
    <?= csrf_field() ?>
    <?= $field('name_it', 'Nome (italiano)', 'Da 2 a 60 caratteri, diverso dagli altri servizi.') ?>
    <?= $field('name_en', 'Name (English)', 'Da 2 a 60 caratteri. Se lo lasci vuoto, sulle pagine inglesi si usa il nome italiano.') ?>
    <div class="field field-check">
        <input type="checkbox" id="f-is_active" name="is_active" value="1"<?= old($values, 'is_active') === '1' ? ' checked' : '' ?>>
        <label for="f-is_active">Attivo (compare sul sito dove è assegnato)</label>
    </div>
    <button type="submit" class="button">Aggiungi</button>
</form>
