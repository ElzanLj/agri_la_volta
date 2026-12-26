<?php
/**
 * @var string $month YYYY-MM
 * @var list<int> $days
 * @var list<array<string, mixed>> $apartments
 * @var array<int, array<int, array{type: string, id: int, label: string}>> $cells
 * @var string $prev
 * @var string $next
 * @var bool $invalidMonth
 */

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;

$monthNames = [
    __('gennaio', 'lavolta'), __('febbraio', 'lavolta'), __('marzo', 'lavolta'), __('aprile', 'lavolta'), __('maggio', 'lavolta'), __('giugno', 'lavolta'),
    __('luglio', 'lavolta'), __('agosto', 'lavolta'), __('settembre', 'lavolta'), __('ottobre', 'lavolta'), __('novembre', 'lavolta'), __('dicembre', 'lavolta'),
];
[$year, $mm] = explode('-', $month);
$name = $monthNames[(int) $mm - 1] . ' ' . $year;
?>
<?php if ($invalidMonth) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Mese non valido: usa il formato AAAA-MM.', 'lavolta')) ?></p>
<?php endif; ?>

<p>
    <a href="<?= admin_link('calendario', ['mese' => $prev]) ?>">← <?= e(__('mese precedente', 'lavolta')) ?></a>
    · <strong><?= e($name) ?></strong> ·
    <a href="<?= admin_link('calendario', ['mese' => $next]) ?>"><?= e(__('mese successivo', 'lavolta')) ?> →</a>
</p>
<p><?= e(__('Ogni casella è la notte che inizia in quel giorno. P = prenotato, B = bloccato, vuoto = libero.', 'lavolta')) ?></p>

<div class="table-wrap">
<table class="calendar">
    <caption class="visually-hidden"><?= e(sprintf(__('Occupazione di %s', 'lavolta'), $name)) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= e(__('Appartamento', 'lavolta')) ?></th>
<?php foreach ($days as $d) : ?>
            <th scope="col"><?= e((string) $d) ?></th>
<?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
<?php foreach ($apartments as $a) : ?>
        <tr>
            <th scope="row"><?= e($a['name']) ?></th>
<?php foreach ($days as $d) : ?>
<?php $cell = $cells[(int) $a['id']][$d] ?? null; ?>
<?php if ($cell === null) : ?>
            <td></td>
<?php elseif ($cell['type'] === 'booking') : ?>
            <td class="cell-booking"><a href="<?= admin_link('prenotazioni', ['id' => $cell['id']]) ?>" title="<?= e($cell['label']) ?>" aria-label="<?= e(sprintf(__('Prenotazione n. %1$d, %2$s', 'lavolta'), $cell['id'], $cell['label'])) ?>">P</a></td>
<?php else : ?>
            <td class="cell-block"><a href="<?= admin_link('blocchi') ?>" title="<?= e($cell['label']) ?>" aria-label="<?= e(sprintf(__('Blocco n. %d', 'lavolta'), $cell['id']) . ($cell['label'] === '' ? '' : ', ' . $cell['label'])) ?>">B</a></td>
<?php endif; ?>
<?php endforeach; ?>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
