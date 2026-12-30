<?php
/**
 * One month as a table: a column per night, a row per apartment, then the lanes of its pending requests.
 * A booking or a run of closed dates is ONE cell (colspan) with data-nights/data-from/data-to.
 *
 * @var \LaVolta\Admin\CalendarMonth $m
 * @var array<string, int|string> $base what every link carries (month, apartment)
 * @var ?int $one the apartment chosen in the filter
 */

use LaVolta\Admin\CalendarMonth;
use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Pages\CalendarPage;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;

$monthName = CalendarPage::monthName($m->month);
/** @param array<string, int|string> $args */
$calendarLink = static fn (array $args, string $anchor = ''): string => esc_url(AdminUrl::page('calendario', $args) . $anchor);
$nightsText = static fn (int $n): string => sprintf(_n('%d notte', '%d notti', $n, 'lavolta'), $n);
$dayClasses = static function (array $info): string {
    return ($info['weekend'] ? ' cal-we' : '') . ($info['today'] ? ' cal-today' : '');
};
?>
<div class="table-wrap cal-wrap">
<table class="calendar cal-month" aria-describedby="cal-help">
    <caption><?= e($monthName) ?></caption>
    <colgroup><col class="cal-col-apt"><col span="<?= (int) $m->daysInMonth ?>"></colgroup>
    <thead>
        <tr>
            <th scope="col" class="cal-apt"><?= e(__('Appartamento', 'lavolta')) ?></th>
<?php foreach ($m->days as $info) : ?>
<?php [$initial, $weekday] = CalendarPage::weekday($info['weekday']); ?>
            <th scope="col" class="cal-day<?= e($dayClasses($info)) ?>"<?= $info['today'] ? ' aria-current="date"' : '' ?>><abbr title="<?= e($weekday) ?>"><?= e($initial) ?></abbr><span class="cal-num"><?= e((string) $info['day']) ?></span><?= $info['today'] ? '<span class="visually-hidden"> ' . e(__('oggi', 'lavolta')) . '</span>' : '' ?></th>
<?php endforeach; ?>
        </tr>
    </thead>
<?php foreach ($m->rows as $row) : ?>
<?php $apt = (string) $row['name']; ?>
    <tbody>
        <tr>
<?php if ($one === null) : ?>
            <th scope="row" class="cal-apt"><a href="<?= $calendarLink(['mese' => $m->month, 'appartamento' => $row['id']]) ?>" aria-label="<?= e(sprintf(__('%s: tre mesi solo di questo appartamento', 'lavolta'), $apt)) ?>"><?= e($apt) ?></a></th>
<?php else : ?>
            <th scope="row" class="cal-apt"><?= e($apt) ?></th>
<?php endif; ?>
<?php foreach ($row['cells'] as $cell) : ?>
<?php if ($cell['kind'] === 'booking') : ?>
<?php
    $guest = $cell['labels'][0];
    $range = sprintf(__('dal %1$s al %2$s', 'lavolta'), Labels::date($cell['from']), Labels::date($cell['to']));
    $cont = ($cell['contBefore'] ? ' cal-cont-start' : '') . ($cell['contAfter'] ? ' cal-cont-end' : '');
?>
            <td colspan="<?= (int) $cell['nights'] ?>" class="cal-bar cal-booking<?= e($cont) ?>" data-nights="<?= (int) $cell['nights'] ?>" data-from="<?= e($cell['from']) ?>" data-to="<?= e($cell['to']) ?>"><a href="<?= admin_link('prenotazioni', ['id' => $cell['ids'][0]]) ?>" title="<?= e($guest . ' · ' . $range . ' · ' . $nightsText($cell['totalNights'])) ?>" aria-label="<?= e(sprintf(__('Prenotazione n. %1$d, %2$s, %3$s, %4$s, %5$s', 'lavolta'), $cell['ids'][0], $guest, $apt, $range, $nightsText($cell['totalNights']))) ?>"><?= $cell['contBefore'] ? '◂ ' : '' ?><?= e($guest) ?> · <?= e(sprintf(__('%d n.', 'lavolta'), $cell['totalNights'])) ?><?= $cell['contAfter'] ? ' ▸' : '' ?></a></td>
<?php elseif ($cell['kind'] === 'closed') : ?>
<?php
    $reasons = implode(', ', $cell['labels']);
    $range = sprintf(__('dal %1$s al %2$s', 'lavolta'), Labels::date($cell['from']), Labels::date($cell['to']));
    $cont = ($cell['contBefore'] ? ' cal-cont-start' : '') . ($cell['contAfter'] ? ' cal-cont-end' : '');
    $text = __('Chiuso', 'lavolta') . ($reasons === '' ? '' : ': ' . $reasons);
?>
            <td colspan="<?= (int) $cell['nights'] ?>" class="cal-bar cal-closed<?= e($cont) ?>" data-nights="<?= (int) $cell['nights'] ?>" data-from="<?= e($cell['from']) ?>" data-to="<?= e($cell['to']) ?>"><a href="<?= admin_link('blocchi', ['appartamento' => $row['id'], 'mese' => $m->month]) ?>" title="<?= e($text . ' · ' . $range) ?>" aria-label="<?= e(sprintf(__('Date chiuse, %1$s, %2$s, %3$s%4$s. Apri l\'elenco per riaprirle', 'lavolta'), $apt, $range, $nightsText($cell['totalNights']), $reasons === '' ? '' : ': ' . $reasons)) ?>"><?= $cell['contBefore'] ? '◂ ' : '' ?><?= e($text) ?><?= $cell['contAfter'] ? ' ▸' : '' ?></a></td>
<?php else : ?>
<?php
    $info = $m->days[$cell['startDay'] - 1];
    $night = CalendarPage::dayName($cell['date']);
    $next = CalendarMonth::addDays($cell['date'], 1);
    $state = $cell['state'];
    $classes = 'cal-free' . $dayClasses($info) . ($cell['past'] ? ' cal-past' : '')
        . ['pick' => '', 'none' => '', 'start' => ' cal-sel-start', 'end' => ' cal-sel-end', 'selected' => ' cal-selected'][$state];
?>
            <td class="<?= e($classes) ?>"><?php if ($state === 'pick') : ?><a href="<?= $calendarLink($base + ['sel_apt' => $row['id'], 'sel_da' => $cell['date']], '#scelta') ?>" aria-label="<?= e(sprintf(__('Notte del %1$s, %2$s, libera: scegli come arrivo', 'lavolta'), $night, $apt)) ?>"></a><?php elseif ($state === 'start') : ?><a href="<?= $calendarLink($base + ['sel_apt' => $row['id'], 'sel_da' => $cell['date'], 'sel_al' => $next], '#scelta') ?>" aria-label="<?= e(sprintf(__('Notte del %1$s, %2$s: arrivo scelto. Scegli solo questa notte', 'lavolta'), $night, $apt)) ?>"><span aria-hidden="true">▸</span></a><?php elseif ($state === 'end') : ?><a href="<?= $calendarLink($base + ['sel_apt' => $row['id'], 'sel_da' => (string) $m->selection['from'], 'sel_al' => $next], '#scelta') ?>" aria-label="<?= e(sprintf(__('Notte del %1$s, %2$s: scegli come ultima notte (partenza il %3$s)', 'lavolta'), $night, $apt, CalendarPage::dayName($next))) ?>"></a><?php elseif ($state === 'selected') : ?><span class="visually-hidden"><?= e(sprintf(__('Notte del %s: scelta', 'lavolta'), $night)) ?></span><?php endif; ?></td>
<?php endif; ?>
<?php endforeach; ?>
        </tr>
<?php foreach ($row['lanes'] as $lane) : ?>
        <tr class="cal-lane">
            <th scope="row" class="cal-lane-head"><?= e(__('Richieste in attesa', 'lavolta')) ?><span class="visually-hidden"> – <?= e($apt) ?></span></th>
<?php foreach ($lane as $cell) : ?>
<?php if ($cell['kind'] === 'gap') : ?>
            <td colspan="<?= (int) $cell['nights'] ?>" class="cal-gap"></td>
<?php else : ?>
<?php
    $range = sprintf(__('dal %1$s al %2$s', 'lavolta'), Labels::date($cell['from']), Labels::date($cell['to']));
    $cont = ($cell['contBefore'] ? ' cal-cont-start' : '') . ($cell['contAfter'] ? ' cal-cont-end' : '');
?>
            <td colspan="<?= (int) $cell['nights'] ?>" class="cal-bar cal-request<?= e($cont) ?>" data-nights="<?= (int) $cell['nights'] ?>" data-from="<?= e($cell['from']) ?>" data-to="<?= e($cell['to']) ?>"><a href="<?= admin_link('richieste', ['id' => $cell['ids'][0]]) ?>" title="<?= e($cell['name'] . ' · ' . $range . ' · ' . $nightsText($cell['totalNights'])) ?>" aria-label="<?= e(sprintf(__('Richiesta in attesa %1$s, %2$s, %3$s, %4$s, %5$s', 'lavolta'), $cell['reference'], $cell['name'], $apt, $range, $nightsText($cell['totalNights']))) ?>"><?= $cell['contBefore'] ? '◂ ' : '' ?>? <?= e($cell['labels'][0]) ?><?= $cell['contAfter'] ? ' ▸' : '' ?></a></td>
<?php endif; ?>
<?php endforeach; ?>
        </tr>
<?php endforeach; ?>
    </tbody>
<?php endforeach; ?>
</table>
</div>
