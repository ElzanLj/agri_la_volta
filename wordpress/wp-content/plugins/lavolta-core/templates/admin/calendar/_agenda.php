<?php
/**
 * One month as an agenda, for phones (the table is hidden there, this list is hidden on wide screens: a screen
 * reader reads one of the two). One section per apartment, in date order.
 *
 * @var \LaVolta\Admin\CalendarMonth $m
 * @var array<string, int|string> $base what every link carries (month, apartment)
 */

use LaVolta\Admin\CalendarMonth;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Pages\CalendarPage;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;

$monthName = CalendarPage::monthName($m->month);
$nightsText = static fn (int $n): string => sprintf(_n('%d notte', '%d notti', $n, 'lavolta'), $n);
?>
<h2 class="cal-agenda-month"><?= e($monthName) ?></h2>
<?php foreach ($m->rows as $row) : ?>
<?php $apt = (string) $row['name']; $headingId = 'cal-ag-' . $m->month . '-' . (int) $row['id']; ?>
<section class="cal-agenda-apt" aria-labelledby="<?= e($headingId) ?>">
    <h3 id="<?= e($headingId) ?>"><?= e($apt) ?></h3>
    <ul class="cal-agenda-list">
<?php foreach ($row['agenda'] as $item) : ?>
<?php if ($item['kind'] === 'booking') : ?>
        <li class="cal-ag-booking"><a href="<?= admin_link('prenotazioni', ['id' => $item['ids'][0]]) ?>"><?= e(CalendarPage::range($item['from'], $item['to'])) ?> · <?= e($item['labels'][0]) ?> (<?= e($nightsText($item['nights'])) ?>)</a> · <span class="badge badge-confirmed"><?= e(__('Prenotata', 'lavolta')) ?></span></li>
<?php elseif ($item['kind'] === 'closed') : ?>
        <li class="cal-ag-closed"><a href="<?= admin_link('blocchi', ['appartamento' => $row['id'], 'mese' => $m->month]) ?>"><?= e(CalendarPage::range($item['from'], $item['to'])) ?> · <?= e(__('Chiuso', 'lavolta') . ($item['labels'] === [] ? '' : ': ' . implode(', ', $item['labels']))) ?></a></li>
<?php elseif ($item['kind'] === 'request') : ?>
        <li class="cal-ag-request"><a href="<?= admin_link('richieste', ['id' => $item['ids'][0]]) ?>"><?= e(__('Richiesta in attesa', 'lavolta')) ?>: <?= e(CalendarPage::range($item['from'], $item['to'])) ?>, <?= e($item['labels'][0]) ?></a></li>
<?php else : ?>
<?php $last = CalendarMonth::addDays($item['to'], -1); ?>
        <li class="cal-ag-free"><span><?= e(sprintf(__('Libero, notti %s', 'lavolta'), CalendarPage::range($item['from'], $last))) ?></span>
            <a class="button button-secondary button-small" href="<?= esc_url(AdminUrl::page('calendario', $base + ['sel_apt' => $row['id'], 'sel_da' => $item['from']]) . '#scelta') ?>" aria-label="<?= e(sprintf(__('Scegli %1$s come arrivo in %2$s', 'lavolta'), CalendarPage::dayName($item['from']), $apt)) ?>"><?= e(__('Scegli', 'lavolta')) ?></a></li>
<?php endif; ?>
<?php endforeach; ?>
<?php if ($row['agenda'] === []) : ?>
        <li><?= e(__('Nessuna notte libera da scegliere in questo mese.', 'lavolta')) ?></li>
<?php endif; ?>
    </ul>
</section>
<?php endforeach; ?>
