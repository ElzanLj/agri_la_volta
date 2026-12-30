<?php
/**
 * @var list<array<string, mixed>> $rows
 * @var list<array<string, mixed>> $apartments
 * @var array<string, string> $values
 * @var array<string, string> $errors
 * @var ?string $notice
 * @var ?int $filterApartment
 * @var ?string $filterMonth YYYY-MM
 * @var bool $invalidFilter
 * @var array{future: int, past: int, all: int} $counts
 * @var string $period "future", "past" or "tutte"
 * @var ?array{torna: string, mese: string} $back the calendar month to return to after a new block
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Pages\CalendarPage;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\error_summary;
use function LaVolta\Wp\Admin\field_attrs;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\field_hint;
use function LaVolta\Wp\Admin\nonce_field;
use function LaVolta\Wp\Admin\old;
use function LaVolta\Wp\Admin\optional_mark;

defined('ABSPATH') || exit;

$names = array_column($apartments, 'name', 'id');
$calendarArgs = ($filterMonth === null ? [] : ['mese' => $filterMonth]) + ($filterApartment === null ? [] : ['appartamento' => $filterApartment]);
?>
<p><a href="<?= admin_link('calendario', $back === null ? $calendarArgs : ['mese' => $back['mese']]) ?>">← <?= e(__('Torna al calendario', 'lavolta')) ?></a></p>
<p class="a-why"><?= e(__('Le date chiuse (blocco di disponibilità) non si possono prenotare: manutenzione, uso personale, chiusura di stagione. Non si possono chiudere notti già occupate da una prenotazione confermata. Si chiudono anche dal calendario: clic sulla prima notte e sull\'ultima.', 'lavolta')) ?></p>

<?php if ($notice !== null) : ?>
<p class="alert alert-error" role="alert"><?= e($notice) ?></p>
<?php endif; ?>
<?= error_summary($errors, '') ?>

<h2><?= e(__('Chiudi delle date', 'lavolta')) ?></h2>
<form method="post" action="<?= esc_url(AdminUrl::page('blocchi')) ?>" class="form-narrow">
    <?= nonce_field('block_create') ?>
    <input type="hidden" name="lavolta_form" value="create">
<?php if ($back !== null) : ?>
    <input type="hidden" name="torna" value="calendario">
    <input type="hidden" name="mese" value="<?= e($back['mese']) ?>">
<?php endif; ?>
    <div class="field">
        <label for="apartment_id"><?= e(__('Appartamento', 'lavolta')) ?></label>
        <?= field_hint('hint-apartment_id', __('«Tutti gli appartamenti» chiude le stesse notti in ogni appartamento visibile sul sito; se anche uno solo ha una prenotazione confermata in quelle notti, non si chiude nulla.', 'lavolta')) ?>
        <select id="apartment_id" name="apartment_id" required<?= field_attrs($errors, 'apartment_id', 'err-apartment_id', 'hint-apartment_id') ?>>
            <option value=""><?= e(__('Scegli…', 'lavolta')) ?></option>
            <option value="all"<?= old($values, 'apartment_id') === 'all' ? ' selected' : '' ?>><?= e(__('Tutti gli appartamenti (chiusura)', 'lavolta')) ?></option>
<?php foreach ($apartments as $a) : ?>
            <option value="<?= e((string) $a['id']) ?>"<?= old($values, 'apartment_id') === (string) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
        <?= field_error($errors, 'apartment_id', 'err-apartment_id') ?>
    </div>
    <div class="field">
        <label for="start_date"><?= e(__('Prima notte chiusa', 'lavolta')) ?></label>
        <?= field_hint('hint-start_date', __('La prima notte che nessuno può prenotare.', 'lavolta')) ?>
        <input type="date" id="start_date" name="start_date" value="<?= e(old($values, 'start_date')) ?>" required<?= field_attrs($errors, 'start_date', 'err-start_date', 'hint-start_date') ?>>
        <?= field_error($errors, 'start_date', 'err-start_date') ?>
    </div>
    <div class="field">
        <label for="end_date"><?= e(__('Giorno in cui si riapre', 'lavolta')) ?></label>
        <?= field_hint('hint-end_date', __('Come una partenza: dal mattino di quel giorno si può di nuovo arrivare.', 'lavolta'), __('chiuse le notti dal 10 al 13 → scrivi 14.', 'lavolta')) ?>
        <input type="date" id="end_date" name="end_date" value="<?= e(old($values, 'end_date')) ?>" required<?= field_attrs($errors, 'end_date', 'err-end_date', 'hint-end_date') ?>>
        <?= field_error($errors, 'end_date', 'err-end_date') ?>
    </div>
    <div class="field">
        <label for="reason"><?= e(__('Motivo', 'lavolta')) ?><?= optional_mark() ?></label>
        <?= field_hint('hint-reason', __('Lo vedete nel calendario e in questo elenco. Scrivi solo ciò che serve, massimo 255 caratteri. Niente nomi, dati sanitari né dati di altre persone.', 'lavolta'), __('lavori, uso personale', 'lavolta')) ?>
        <input type="text" id="reason" name="reason" maxlength="255" value="<?= e(old($values, 'reason')) ?>"<?= field_attrs($errors, 'reason', 'err-reason', 'hint-reason') ?>>
        <?= field_error($errors, 'reason', 'err-reason') ?>
    </div>
    <p class="actions"><button type="submit" class="button"><?= e(__('Chiudi le date', 'lavolta')) ?></button></p>
</form>

<h2 id="elenco"><?= e(__('Date chiuse', 'lavolta')) ?></h2>
<?php if ($invalidFilter) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Filtro non valido: ti mostro tutte le date chiuse.', 'lavolta')) ?></p>
<?php endif; ?>
<?php
$filterArgs = ($filterApartment === null ? [] : ['appartamento' => $filterApartment]) + ($filterMonth === null ? [] : ['mese' => $filterMonth]);
$views = [
    'future' => [__('Da oggi in poi', 'lavolta'), $counts['future']],
    'past' => [__('Passate', 'lavolta'), $counts['past']],
    'tutte' => [__('Tutte', 'lavolta'), $counts['all']],
];
$active = array_values(array_filter([$filterApartment === null ? '' : (string) ($names[$filterApartment] ?? ''), $filterMonth === null ? '' : CalendarPage::monthName($filterMonth)]));
?>
<nav class="a-tabs" aria-label="<?= e(__('Quali date chiuse', 'lavolta')) ?>">
<?php foreach ($views as $value => [$label, $count]) : ?>
    <a href="<?= admin_link('blocchi', ['periodo' => $value] + $filterArgs) ?>#elenco"<?= $value === $period ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="a-count">(<?= e((string) $count) ?>)</span></a>
<?php endforeach; ?>
</nav>
<details class="a-more"<?= $active !== [] ? ' open' : '' ?>>
    <summary><?= e(__('Altri filtri', 'lavolta')) ?></summary>
<?php if ($active !== []) : ?>
    <p class="a-active"><?= e(__('Filtri attivi:', 'lavolta')) ?> <strong><?= e(implode(' · ', $active)) ?></strong> · <a href="<?= admin_link('blocchi', ['periodo' => $period]) ?>#elenco"><?= e(__('Togli i filtri', 'lavolta')) ?></a></p>
<?php endif; ?>
    <form method="get" action="<?= esc_url(admin_url('admin.php')) ?>" class="form-inline">
        <input type="hidden" name="page" value="<?= e(AdminUrl::slug('blocchi')) ?>">
        <input type="hidden" name="periodo" value="<?= e($period) ?>">
        <div class="field">
            <label for="f-appartamento"><?= e(__('Appartamento', 'lavolta')) ?></label>
            <select id="f-appartamento" name="appartamento">
                <option value=""><?= e(__('Tutti', 'lavolta')) ?></option>
<?php foreach ($apartments as $a) : ?>
                <option value="<?= e((string) $a['id']) ?>"<?= $filterApartment === (int) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
            </select>
        </div>
<?php if ($filterMonth !== null) : ?>
        <input type="hidden" name="mese" value="<?= e($filterMonth) ?>">
<?php endif; ?>
        <button type="submit" class="button button-secondary"><?= e(__('Applica i filtri', 'lavolta')) ?></button>
    </form>
</details>

<?php if ($rows === []) : ?>
<p class="a-empty"><?= e($period === 'future' && $active === []
    ? __('Nessuna data chiusa da oggi in poi: tutte le notti libere sono prenotabili.', 'lavolta')
    : __('Nessuna data chiusa in questa vista.', 'lavolta')) ?></p>
<?php else : ?>
<div class="table-wrap">
<table class="a-cards">
    <caption class="visually-hidden"><?= e(__('Date chiuse', 'lavolta')) ?></caption>
    <thead>
        <tr><th scope="col"><?= e(__('Appartamento', 'lavolta')) ?></th><th scope="col"><?= e(__('Notti chiuse', 'lavolta')) ?></th><th scope="col"><?= e(__('Motivo', 'lavolta')) ?></th><th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th></tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r) : ?>
        <tr>
            <td data-label="<?= e(__('Appartamento', 'lavolta')) ?>"><?= e($r['apartment_name']) ?></td>
            <td data-label="<?= e(__('Notti chiuse', 'lavolta')) ?>" class="nowrap"><?= e(Labels::stayRange($r['start_date'], $r['end_date'])) ?> <span class="a-sub"><?= e(Labels::nights($r['start_date'], $r['end_date'])) ?>, <?= e(sprintf(__('si riapre il %s', 'lavolta'), Labels::date($r['end_date']))) ?></span></td>
            <td data-label="<?= e(__('Motivo', 'lavolta')) ?>"><?= e((string) ($r['reason'] ?? '')) ?></td>
            <td>
                <form method="post" action="<?= esc_url(AdminUrl::page('blocchi', ['id' => (int) $r['id']])) ?>">
                    <?= nonce_field('block_remove', (int) $r['id']) ?>
                    <input type="hidden" name="lavolta_form" value="remove">
                    <button type="submit" class="button button-secondary button-small" aria-label="<?= e(sprintf(__('Riapri le date di %1$s dal %2$s al %3$s', 'lavolta'), $r['apartment_name'], Labels::date($r['start_date']), Labels::date($r['end_date']))) ?>"><?= e(__('Riapri le date', 'lavolta')) ?></button>
                </form>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
