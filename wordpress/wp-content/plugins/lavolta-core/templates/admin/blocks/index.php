<?php
/**
 * @var list<array<string, mixed>> $rows
 * @var list<array<string, mixed>> $apartments
 * @var array<string, string> $values
 * @var array<string, string> $errors
 * @var ?string $notice
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\invalid_attrs;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;

defined('ABSPATH') || exit;
?>
<p><?= e(__('Un blocco chiude alcune date di un appartamento (manutenzione, uso privato…). Non si può creare su date già occupate da una prenotazione confermata.', 'lavolta')) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?></p>
<?php endif; ?>

<h2><?= e(__('Nuovo blocco', 'lavolta')) ?></h2>
<form method="post" action="<?= esc_url(AdminUrl::page('blocchi')) ?>" class="form-narrow">
    <?= nonce_field('block_create') ?>
    <input type="hidden" name="lavolta_form" value="create">
    <div class="field">
        <label for="apartment_id"><?= e(__('Appartamento', 'lavolta')) ?></label>
        <select id="apartment_id" name="apartment_id" required<?= invalid_attrs($errors, 'apartment_id', 'err-apartment_id') ?>>
            <option value=""><?= e(__('Scegli…', 'lavolta')) ?></option>
            <option value="all"<?= old($values, 'apartment_id') === 'all' ? ' selected' : '' ?>><?= e(__('Tutti gli appartamenti (chiusura)', 'lavolta')) ?></option>
<?php foreach ($apartments as $a) : ?>
            <option value="<?= e((string) $a['id']) ?>"<?= old($values, 'apartment_id') === (string) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($errors, 'apartment_id', 'err-apartment_id') ?>
    </div>
    <div class="field">
        <label for="start_date"><?= e(__('Dal (primo giorno chiuso)', 'lavolta')) ?></label>
        <input type="date" id="start_date" name="start_date" value="<?= e(old($values, 'start_date')) ?>" required<?= invalid_attrs($errors, 'start_date', 'err-start_date') ?>>
        <?= field_error($errors, 'start_date', 'err-start_date') ?>
    </div>
    <div class="field">
        <label for="end_date"><?= e(__('Al (giorno in cui si riapre, escluso)', 'lavolta')) ?></label>
        <input type="date" id="end_date" name="end_date" value="<?= e(old($values, 'end_date')) ?>" required<?= invalid_attrs($errors, 'end_date', 'err-end_date') ?>>
        <?= field_error($errors, 'end_date', 'err-end_date') ?>
    </div>
    <div class="field">
        <label for="reason"><?= e(__('Motivo (facoltativo)', 'lavolta')) ?></label>
        <input type="text" id="reason" name="reason" maxlength="255" value="<?= e(old($values, 'reason')) ?>"<?= invalid_attrs($errors, 'reason', 'err-reason') ?>>
        <p class="hint"><?= e(__('Scrivi solo ciò che serve (es. "lavori", "uso personale"). Niente nomi, dati sanitari né dati di altre persone.', 'lavolta')) ?></p>
        <?= field_error($errors, 'reason', 'err-reason') ?>
    </div>
    <button type="submit" class="button"><?= e(__('Crea blocco', 'lavolta')) ?></button>
</form>

<h2><?= e(__('Blocchi esistenti', 'lavolta')) ?></h2>
<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Blocchi di disponibilità', 'lavolta')) ?></caption>
    <thead>
        <tr><th scope="col"><?= e(__('N.', 'lavolta')) ?></th><th scope="col"><?= e(__('Appartamento', 'lavolta')) ?></th><th scope="col"><?= e(__('Dal', 'lavolta')) ?></th><th scope="col"><?= e(__('Al (escluso)', 'lavolta')) ?></th><th scope="col"><?= e(__('Motivo', 'lavolta')) ?></th><th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th></tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r) : ?>
        <tr>
            <td><?= e((string) $r['id']) ?></td>
            <td><?= e($r['apartment_name']) ?></td>
            <td><?= e(Labels::date($r['start_date'])) ?></td>
            <td><?= e(Labels::date($r['end_date'])) ?></td>
            <td><?= e((string) ($r['reason'] ?? '')) ?></td>
            <td>
                <form method="post" action="<?= esc_url(AdminUrl::page('blocchi', ['id' => (int) $r['id']])) ?>">
                    <?= nonce_field('block_remove', (int) $r['id']) ?>
                    <input type="hidden" name="lavolta_form" value="remove">
                    <button type="submit" class="button button-secondary"><?= e(__('Rimuovi', 'lavolta')) ?></button>
                </form>
            </td>
        </tr>
<?php endforeach; ?>
<?php if ($rows === []) : ?>
        <tr><td colspan="6"><?= e(__('Nessun blocco.', 'lavolta')) ?></td></tr>
<?php endif; ?>
    </tbody>
</table>
</div>
