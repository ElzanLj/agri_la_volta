<?php
/**
 * @var list<array<string, mixed>> $rows
 * @var array<string, string> $values
 * @var array<string, string> $errors
 */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;

defined('ABSPATH') || exit;

$field = static function (string $name, string $label, string $hint) use ($values, $errors): string {
    $id = 'f-' . $name;
    $describedBy = trim('hint-' . $name . (isset($errors[$name]) ? ' err-' . $name : ''));
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . '<input type="text" id="' . e($id) . '" name="' . e($name) . '" value="' . e(old($values, $name)) . '" maxlength="60"'
        . ' aria-describedby="' . e($describedBy) . '"' . (isset($errors[$name]) ? ' aria-invalid="true"' : '') . '>'
        . '<p class="hint" id="hint-' . e($name) . '">' . e($hint) . '</p>' . field_error($errors, $name, 'err-' . $name) . '</div>';
};
?>
<p><?= sprintf(
    /* translators: %s: the word "attivo", in bold */
    e(__('L\'elenco dei servizi che gli appartamenti possono avere (piscina, posto auto…). Un servizio compare sul sito solo se è %s e assegnato a un appartamento: l\'assegnazione si fa nella scheda di ogni appartamento. I servizi qui sotto vengono dal vecchio sito e sono tutti non attivi: attiva solo quelli veri.', 'lavolta')),
    '<strong>' . e(__('attivo', 'lavolta')) . '</strong>',
) ?></p>

<?php if ($errors !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Servizio non aggiunto: controlla i campi evidenziati.', 'lavolta')) ?></p>
<?php endif; ?>

<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Servizi', 'lavolta')) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= e(__('Italiano', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Inglese', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Stato', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Appartamenti', 'lavolta')) ?></th>
            <th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $i => $r) : ?>
        <tr>
            <td><?= e((string) $r['name_it']) ?></td>
            <td><?= ($r['name_en'] ?? '') === '' ? '<span class="tag">' . e(__('manca EN', 'lavolta')) . '</span>' : e((string) $r['name_en']) ?></td>
            <td><?= e((int) $r['is_active'] === 1 ? __('attivo', 'lavolta') : __('non attivo', 'lavolta')) ?></td>
            <td><?= e((string) (int) $r['apartments']) ?></td>
            <td class="actions">
                <a href="<?= esc_url(AdminUrl::page('servizi', ['id' => (int) $r['id']])) ?>"><?= e(__('Modifica', 'lavolta')) ?></a>
<?php foreach (['amenity_up' => [__('Su', 'lavolta'), $i > 0], 'amenity_down' => [__('Giù', 'lavolta'), $i < count($rows) - 1]] as $action => [$label, $enabled]) : ?>
                <form method="post" action="<?= esc_url(AdminUrl::page('servizi', ['id' => (int) $r['id']])) ?>" class="inline-form">
                    <?= nonce_field($action, (int) $r['id']) ?>
                    <input type="hidden" name="lavolta_form" value="<?= e($action) ?>">
                    <button type="submit" class="button button-secondary button-small"<?= $enabled ? '' : ' disabled' ?>><?= e($label) ?><span class="visually-hidden"> <?= e((string) $r['name_it']) ?></span></button>
                </form>
<?php endforeach; ?>
                <a href="<?= esc_url(AdminUrl::page('servizi', ['id' => (int) $r['id'], 'view' => 'elimina'])) ?>"><?= e(__('Elimina', 'lavolta')) ?></a>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>

<h2><?= e(__('Aggiungi un servizio', 'lavolta')) ?></h2>
<form method="post" action="<?= esc_url(AdminUrl::page('servizi')) ?>" class="form-narrow">
    <?= nonce_field('amenity_create') ?>
    <input type="hidden" name="lavolta_form" value="amenity_create">
    <?= $field('name_it', __('Nome (italiano)', 'lavolta'), __('Da 2 a 60 caratteri, diverso dagli altri servizi.', 'lavolta')) ?>
    <?= $field('name_en', __('Name (English)', 'lavolta'), __('Da 2 a 60 caratteri. Se lo lasci vuoto, sulle pagine inglesi si usa il nome italiano.', 'lavolta')) ?>
    <div class="field field-check">
        <input type="checkbox" id="f-is_active" name="is_active" value="1"<?= old($values, 'is_active') === '1' ? ' checked' : '' ?>>
        <label for="f-is_active"><?= e(__('Attivo (compare sul sito dove è assegnato)', 'lavolta')) ?></label>
    </div>
    <button type="submit" class="button"><?= e(__('Aggiungi', 'lavolta')) ?></button>
</form>
