<?php
/**
 * @var \LaVolta\Repository\ListFilters $filters
 * @var list<array<string, mixed>> $rows
 * @var array{page: int, pages: int, total: int} $pagination
 * @var array<string, int> $counts status => rows, with the other filters
 * @var list<array<string, mixed>> $apartments
 * @var string $today
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\View;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;

$valid = $filters->isValid();
$count = static fn (?string $status): ?int => $valid ? ($status === null ? array_sum($counts) : ($counts[$status] ?? 0)) : null;
View::part('_filters', [
    'page' => AdminUrl::slug('richieste'),
    'filters' => $filters,
    'tabsLabel' => __('Quali richieste', 'lavolta'),
    'tabs' => [
        ['label' => __('Da gestire', 'lavolta'), 'count' => $count('pending'), 'args' => ['stato' => 'pending']],
        ['label' => __('Confermate', 'lavolta'), 'count' => $count('confirmed'), 'args' => ['stato' => 'confirmed']],
        ['label' => __('Rifiutate', 'lavolta'), 'count' => $count('rejected'), 'args' => ['stato' => 'rejected']],
        ['label' => __('Cancellate', 'lavolta'), 'count' => $count('cancelled'), 'args' => ['stato' => 'cancelled']],
        ['label' => __('Tutte', 'lavolta'), 'count' => $count(null), 'args' => ['stato' => 'tutte']],
    ],
    'apartments' => $apartments,
]);
?>
<?php if ($rows === []) : ?>
<p class="a-empty"><?= e(!$valid ? __('Nessuna richiesta: correggi i filtri.', 'lavolta') : ($filters->status === 'pending' && $filters->otherParams() === []
    ? __('Nessuna richiesta da gestire. Le nuove richieste arrivano anche per email.', 'lavolta')
    : __('Nessuna richiesta in questa vista.', 'lavolta'))) ?></p>
<?php else : ?>
<div class="table-wrap">
<table class="a-cards a-rows">
    <caption class="visually-hidden"><?= e(__('Elenco richieste di soggiorno', 'lavolta')) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= e(__('Stato', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Cliente', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Appartamento', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Soggiorno', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Persone', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Totale', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Ricevuta', 'lavolta')) ?></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r) : ?>
<?php $expired = $r['status'] === 'pending' && (string) $r['check_in'] < $today; ?>
        <tr>
            <td data-label="<?= e(__('Stato', 'lavolta')) ?>"><?php if ($expired) : ?><span class="badge badge-expired"><?= e(__('Scaduta', 'lavolta')) ?></span><?php else : ?><span class="badge badge-<?= e($r['status']) ?>"><?= e(Labels::requestStatus($r['status'])) ?></span><?php endif; ?></td>
            <td data-label="<?= e(__('Cliente', 'lavolta')) ?>"><a class="a-row-link" href="<?= admin_link('richieste', ['id' => (int) $r['id']]) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a> <span class="a-sub" data-ref="<?= e($r['reference']) ?>"><?= e($r['reference']) ?></span></td>
            <td data-label="<?= e(__('Appartamento', 'lavolta')) ?>"><?= e($r['apartment_name']) ?></td>
            <td data-label="<?= e(__('Soggiorno', 'lavolta')) ?>" class="nowrap"><?= e(Labels::stayRange($r['check_in'], $r['check_out'])) ?> <span class="a-sub"><?= e(Labels::nights($r['check_in'], $r['check_out'])) ?></span></td>
            <td data-label="<?= e(__('Persone', 'lavolta')) ?>"><?= e(Labels::people((int) $r['adults'], (int) $r['children'], (int) $r['pets'])) ?></td>
            <td data-label="<?= e(__('Totale', 'lavolta')) ?>"><?= e($r['quoted_total_cents'] === null ? __('da confermare', 'lavolta') : Labels::money((int) $r['quoted_total_cents'])) ?></td>
            <td data-label="<?= e(__('Ricevuta', 'lavolta')) ?>" class="nowrap"><span title="<?= e(Labels::dateTime($r['created_at'])) ?>"><?= e(Labels::ago($r['created_at'])) ?></span></td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<?php View::part('_pagination', ['pagination' => $pagination, 'filters' => $filters, 'page' => 'richieste']); ?>
