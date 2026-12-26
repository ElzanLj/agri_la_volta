<?php
/**
 * @var \LaVolta\Repository\ListFilters $filters
 * @var list<array<string, mixed>> $rows
 * @var array{page: int, pages: int, total: int} $pagination
 * @var list<array<string, mixed>> $apartments
 * @var string $today
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\View;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;

View::part('_filters', ['page' => AdminUrl::slug('richieste'), 'filters' => $filters, 'statuses' => Labels::REQUEST_STATUSES, 'apartments' => $apartments]);
?>
<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Elenco richieste di soggiorno', 'lavolta')) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= e(__('Ricevuta', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Riferimento', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Stato', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Appartamento', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Arrivo', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Partenza', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Ospiti', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Cliente', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Totale', 'lavolta')) ?></th>
            <th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r) : ?>
        <tr>
            <td><?= e(Labels::dateTime($r['created_at'])) ?></td>
            <td><?= e($r['reference']) ?></td>
            <td><span class="badge badge-<?= e($r['status']) ?>"><?= e(Labels::requestStatus($r['status'])) ?></span><?php if ($r['status'] === 'pending' && (string) $r['check_in'] < $today) : ?> <span class="tag"><?= e(__('scaduta', 'lavolta')) ?></span><?php endif; ?></td>
            <td><?= e($r['apartment_name']) ?></td>
            <td><?= e(Labels::date($r['check_in'])) ?></td>
            <td><?= e(Labels::date($r['check_out'])) ?></td>
            <td><?= e(sprintf(__('%1$d ad. · %2$d bamb. · %3$d anim.', 'lavolta'), $r['adults'], $r['children'], $r['pets'])) ?></td>
            <td><?= e($r['first_name'] . ' ' . $r['last_name']) ?></td>
            <td><?= e($r['quoted_total_cents'] === null ? __('da confermare', 'lavolta') : Labels::money((int) $r['quoted_total_cents'])) ?></td>
            <td><a href="<?= admin_link('richieste', ['id' => (int) $r['id']]) ?>"><?= e(__('Apri', 'lavolta')) ?></a></td>
        </tr>
<?php endforeach; ?>
<?php if ($rows === []) : ?>
        <tr><td colspan="10"><?= e(__('Nessuna richiesta.', 'lavolta')) ?></td></tr>
<?php endif; ?>
    </tbody>
</table>
</div>
<?php View::part('_pagination', ['pagination' => $pagination, 'filters' => $filters, 'page' => 'richieste']); ?>
