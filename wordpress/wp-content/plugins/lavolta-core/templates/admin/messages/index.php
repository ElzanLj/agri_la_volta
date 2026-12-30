<?php
/**
 * @var \LaVolta\Repository\ListFilters $filters
 * @var list<array<string, mixed>> $rows
 * @var array{page: int, pages: int, total: int} $pagination
 * @var array<string, int> $counts status => rows
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\View;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;

View::part('_filters', [
    'page' => AdminUrl::slug('messaggi'),
    'filters' => $filters,
    'tabsLabel' => __('Quali messaggi', 'lavolta'),
    'tabs' => [
        ['label' => __('Nuovi', 'lavolta'), 'count' => $counts['new'] ?? 0, 'args' => ['stato' => 'new']],
        ['label' => __('Gestiti', 'lavolta'), 'count' => $counts['handled'] ?? 0, 'args' => ['stato' => 'handled']],
        ['label' => __('Tutti', 'lavolta'), 'count' => array_sum($counts), 'args' => ['stato' => 'tutte']],
    ],
    'withPeriod' => false,
]);
?>
<?php if ($rows === []) : ?>
<p class="a-empty"><?= e(!$filters->isValid() ? __('Nessun messaggio: correggi i filtri.', 'lavolta') : ($filters->status === 'new'
    ? __('Nessun messaggio da leggere. I messaggi scritti con il modulo «Scriveteci» del sito arrivano qui e per email.', 'lavolta')
    : __('Nessun messaggio in questa vista.', 'lavolta'))) ?></p>
<?php else : ?>
<div class="table-wrap">
<table class="a-cards a-rows">
    <caption class="visually-hidden"><?= e(__('Elenco dei messaggi dal sito', 'lavolta')) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= e(__('Stato', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Persona', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Date chieste', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Appartamento', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Ricevuto', 'lavolta')) ?></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r) : ?>
        <tr>
            <td data-label="<?= e(__('Stato', 'lavolta')) ?>"><?php if ($r['status'] === 'new') : ?><span class="badge badge-new"><?= e(__('Nuovo', 'lavolta')) ?></span><?php else : ?><span class="badge badge-confirmed"><?= e(__('Gestito', 'lavolta')) ?></span><?php endif; ?></td>
            <td data-label="<?= e(__('Persona', 'lavolta')) ?>"><a class="a-row-link" href="<?= admin_link('messaggi', ['id' => (int) $r['id']]) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a> <span class="a-sub"><?= e($r['reference']) ?></span></td>
            <td data-label="<?= e(__('Date chieste', 'lavolta')) ?>" class="nowrap"><?= e($r['check_in'] === null || $r['check_out'] === null ? __('nessuna', 'lavolta') : Labels::stayRange($r['check_in'], $r['check_out'])) ?></td>
            <td data-label="<?= e(__('Appartamento', 'lavolta')) ?>"><?= e($r['apartment_name'] ?? __('non so ancora', 'lavolta')) ?></td>
            <td data-label="<?= e(__('Ricevuto', 'lavolta')) ?>" class="nowrap"><span title="<?= e(Labels::dateTime($r['created_at'])) ?>"><?= e(Labels::ago($r['created_at'])) ?></span></td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<?php View::part('_pagination', ['pagination' => $pagination, 'filters' => $filters, 'page' => 'messaggi']); ?>
