<?php
/**
 * The calendar: tools, legend, the chosen nights, then the months as tables (wide screens) and as an agenda (phones).
 * Links only (GET): nothing here writes, except the short form "Chiudi queste date", a POST to the closed dates.
 *
 * @var string $month YYYY-MM, the first month shown
 * @var list<\LaVolta\Admin\CalendarMonth> $months
 * @var list<array<string, mixed>> $apartments
 * @var ?int $one the apartment chosen in the filter
 * @var array<string, int|string> $base what every link carries (month, apartment)
 * @var string $prev
 * @var string $next
 * @var list<int> $years
 * @var ?array{apartment: int, from: string, to: ?string, limit: string} $selection
 * @var string $selectionName
 * @var list<string> $departures
 * @var bool $invalidMonth
 * @var bool $invalidApartment
 */

use LaVolta\Admin\CalendarMonth;
use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Pages\CalendarPage;
use LaVolta\Wp\Admin\View;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;

$filter = $one === null ? [] : ['appartamento' => $one];
/** @param array<string, int|string> $args */
$calendarLink = static fn (array $args, string $anchor = ''): string => esc_url(AdminUrl::page('calendario', $args) . $anchor);
?>
<p class="cal-skip">
    <a class="cal-wide-only" href="#cal-mesi"><?= e(__('Salta al calendario', 'lavolta')) ?></a>
    <a class="cal-narrow-only" href="#cal-agenda"><?= e(__("Salta all'agenda", 'lavolta')) ?></a>
</p>

<?php if ($invalidMonth) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Mese non valido: ti mostro il mese corrente.', 'lavolta')) ?></p>
<?php endif; ?>
<?php if ($invalidApartment) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Appartamento non trovato: ti mostro tutti gli appartamenti.', 'lavolta')) ?></p>
<?php endif; ?>

<div class="a-page-head">
    <nav class="cal-nav" aria-label="<?= e(__('Cambia mese', 'lavolta')) ?>">
        <a href="<?= $calendarLink(['mese' => $prev] + $filter) ?>">‹ <?= e(CalendarPage::monthNames()[(int) substr($prev, 5, 2) - 1]) ?></a>
        <strong><?= e(CalendarPage::monthName($month)) ?></strong>
        <a href="<?= $calendarLink(['mese' => $next] + $filter) ?>"><?= e(CalendarPage::monthNames()[(int) substr($next, 5, 2) - 1]) ?> ›</a>
        <a href="<?= $calendarLink($filter) ?>"><?= e(__('Oggi', 'lavolta')) ?></a>
    </nav>
    <p class="actions">
        <a class="button button-secondary button-small" href="<?= admin_link('blocchi', $filter + ['mese' => $month]) ?>"><?= e(__('Date chiuse (elenco)', 'lavolta')) ?></a>
        <a class="button button-small" href="<?= admin_link('prenotazioni', ['view' => 'nuova'] + ($one === null ? [] : ['apartment_id' => $one])) ?>"><?= e(__('Nuova prenotazione manuale', 'lavolta')) ?></a>
    </p>
</div>

<form method="get" action="<?= esc_url(admin_url('admin.php')) ?>" class="form-inline cal-tools">
    <input type="hidden" name="page" value="<?= e(AdminUrl::slug('calendario')) ?>">
    <div class="field">
        <label for="cal-mm"><?= e(__('Mese', 'lavolta')) ?></label>
        <select id="cal-mm" name="mm">
<?php foreach (CalendarPage::monthNames() as $i => $name) : ?>
            <option value="<?= e(sprintf('%02d', $i + 1)) ?>"<?= (int) substr($month, 5, 2) === $i + 1 ? ' selected' : '' ?>><?= e($name) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="cal-anno"><?= e(__('Anno', 'lavolta')) ?></label>
        <select id="cal-anno" name="anno">
<?php foreach ($years as $year) : ?>
            <option value="<?= e((string) $year) ?>"<?= (int) substr($month, 0, 4) === $year ? ' selected' : '' ?>><?= e((string) $year) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="cal-apt"><?= e(__('Appartamento', 'lavolta')) ?></label>
        <select id="cal-apt" name="appartamento">
            <option value=""><?= e(__('Tutti', 'lavolta')) ?></option>
<?php foreach ($apartments as $a) : ?>
            <option value="<?= e((string) $a['id']) ?>"<?= $one === (int) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="button button-secondary"><?= e(__('Mostra il mese', 'lavolta')) ?></button>
</form>

<p class="hint" id="cal-help"><?= e(__("Ogni colonna è una notte: la «notte del 10» va dal 10 all'11, quindi il giorno di partenza resta libero. Per chiudere delle date o registrare una prenotazione, clicca la prima notte libera e poi l'ultima.", 'lavolta')) ?><?= $one === null ? ' ' . e(__('Clicca il nome di un appartamento per vedere tre mesi solo suoi.', 'lavolta')) : '' ?></p>

<ul class="cal-legend" aria-label="<?= e(__('Legenda', 'lavolta')) ?>">
    <li><span class="cal-swatch cal-booking" aria-hidden="true"></span><?= e(__('Prenotata', 'lavolta')) ?></li>
    <li><span class="cal-swatch cal-closed" aria-hidden="true"></span><?= e(__('Chiusa', 'lavolta')) ?></li>
    <li><span class="cal-swatch cal-request" aria-hidden="true"></span><?= e(__('Richiesta in attesa', 'lavolta')) ?></li>
    <li><span class="cal-swatch cal-free" aria-hidden="true"></span><?= e(__('Libera', 'lavolta')) ?></li>
    <li><span class="cal-swatch cal-today" aria-hidden="true"></span><?= e(__('Oggi', 'lavolta')) ?></li>
</ul>

<?php if ($selection !== null) : ?>
<?php
    $cancel = $calendarLink($base);
    $nights = $selection['to'] === null ? 0 : CalendarMonth::nights($selection['from'], $selection['to']);
?>
<div class="cal-choice-box" id="scelta" role="status">
<?php if ($selection['to'] === null) : ?>
    <p><strong><?= e(sprintf(__('Arrivo %1$s in %2$s.', 'lavolta'), Labels::date($selection['from']), $selectionName)) ?></strong>
        <?= e(__("Ora scegli l'ultima notte nel calendario, oppure la partenza qui sotto.", 'lavolta')) ?></p>
    <p class="actions">
        <a class="button button-small" href="<?= $calendarLink($base + ['sel_apt' => $selection['apartment'], 'sel_da' => $selection['from'], 'sel_al' => CalendarMonth::addDays($selection['from'], 1)], '#scelta') ?>"><?= e(__('Solo questa notte', 'lavolta')) ?></a>
        <a class="button button-secondary button-small" href="<?= $cancel ?>"><?= e(__('Annulla', 'lavolta')) ?></a>
    </p>
<?php if (count($departures) > 1) : ?>
    <p class="hint"><?= e(__('Partenza (il giorno di partenza resta libero):', 'lavolta')) ?></p>
    <ul class="cal-departures">
<?php foreach (array_slice($departures, 1) as $departure) : ?>
<?php $n = CalendarMonth::nights($selection['from'], $departure); ?>
        <li><a href="<?= $calendarLink($base + ['sel_apt' => $selection['apartment'], 'sel_da' => $selection['from'], 'sel_al' => $departure], '#scelta') ?>" aria-label="<?= e(sprintf(__('Partenza il %1$s, %2$d notti', 'lavolta'), CalendarPage::dayName($departure), $n)) ?>"><?= e(CalendarPage::shortDate($departure)) ?> <span class="muted">(<?= e(sprintf(_n('%d notte', '%d notti', $n, 'lavolta'), $n)) ?>)</span></a></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($departures !== [] && end($departures) < $selection['limit']) : ?>
    <p class="hint"><?= e(sprintf(__('Qui trovi le partenze fino a %d notti. Per un soggiorno più lungo clicca la sua ultima notte nel calendario, oppure scrivi le date nel modulo «Nuova prenotazione manuale» o «Chiudi le date».', 'lavolta'), CalendarMonth::DEPARTURES_SHOWN)) ?></p>
<?php endif; ?>
<?php else : ?>
    <p><strong><?= e(sprintf(_n('%1$s, dal %2$s al %3$s (%4$d notte).', '%1$s, dal %2$s al %3$s (%4$d notti).', $nights, 'lavolta'), $selectionName, Labels::date($selection['from']), Labels::date($selection['to']), $nights)) ?></strong>
        <?= e(sprintf(__('Il %s è il giorno di partenza: quella notte resta libera.', 'lavolta'), Labels::date($selection['to']))) ?></p>
    <div class="cal-choice-actions">
        <p><a class="button" href="<?= admin_link('prenotazioni', ['view' => 'nuova', 'apartment_id' => $selection['apartment'], 'check_in' => $selection['from'], 'check_out' => $selection['to']]) ?>"><?= e(__('Nuova prenotazione manuale', 'lavolta')) ?></a></p>
        <form method="post" action="<?= esc_url(AdminUrl::page('blocchi')) ?>" class="form-inline">
            <?= nonce_field('block_create') ?>
            <input type="hidden" name="lavolta_form" value="create">
            <input type="hidden" name="apartment_id" value="<?= e((string) $selection['apartment']) ?>">
            <input type="hidden" name="start_date" value="<?= e($selection['from']) ?>">
            <input type="hidden" name="end_date" value="<?= e($selection['to']) ?>">
            <input type="hidden" name="torna" value="calendario">
            <input type="hidden" name="mese" value="<?= e($month) ?>">
            <div class="field">
                <label for="cal-reason"><?= e(__('Motivo (facoltativo)', 'lavolta')) ?></label>
                <input type="text" id="cal-reason" name="reason" maxlength="255" aria-describedby="cal-reason-hint">
                <p class="hint" id="cal-reason-hint"><?= e(__('Es. «lavori», «uso personale». Niente nomi né dati di altre persone.', 'lavolta')) ?></p>
            </div>
            <button type="submit" class="button button-secondary"><?= e(__('Chiudi queste date', 'lavolta')) ?></button>
        </form>
        <p><a href="<?= $cancel ?>"><?= e(__('Annulla la scelta', 'lavolta')) ?></a></p>
    </div>
<?php endif; ?>
</div>
<?php endif; ?>

<div id="cal-mesi" class="cal-wide">
<?php foreach ($months as $m) : ?>
<?php View::part('calendar/_month', ['m' => $m, 'base' => $base, 'one' => $one]); ?>
<?php endforeach; ?>
</div>

<div id="cal-agenda" class="cal-agenda">
<?php foreach ($months as $m) : ?>
<?php View::part('calendar/_agenda', ['m' => $m, 'base' => $base]); ?>
<?php endforeach; ?>
</div>
