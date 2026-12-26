<?php
/**
 * @var \LaVolta\Repository\ListFilters $filters
 * @var list<array<string, mixed>> $rows
 * @var array{page: int, pages: int, total: int} $pagination
 * @var list<array<string, mixed>> $apartments
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\View;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;
?>
<p><a class="button" href="<?= admin_link('prenotazioni', ['view' => 'nuova']) ?>"><?= e(__('Nuova prenotazione manuale', 'lavolta')) ?></a></p>
<?php View::part('_filters', ['page' => AdminUrl::slug('prenotazioni'), 'filters' => $filters, 'statuses' => Labels::BOOKING_STATUSES, 'apartments' => $apartments, 'withOrigin' => true]); ?>
<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Elenco prenotazioni', 'lavolta')) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= e(__('N.', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Stato', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Origine', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Appartamento', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Arrivo', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Partenza', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Ospite', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Totale', 'lavolta')) ?></th>
            <th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r) : ?>
        <tr>
            <td><?= e((string) $r['id']) ?></td>
            <td><span class="badge badge-<?= e($r['status']) ?>"><?= e(Labels::bookingStatus($r['status'])) ?></span></td>
            <td><?= e(Labels::origin($r['origin'])) ?></td>
            <td><?= e($r['apartment_name']) ?></td>
            <td><?= e(Labels::date($r['check_in'])) ?></td>
            <td><?= e(Labels::date($r['check_out'])) ?></td>
            <td><?= e($r['guest_name']) ?></td>
            <td><?= e(Labels::money($r['total_cents'] === null ? null : (int) $r['total_cents'])) ?></td>
            <td><a href="<?= admin_link('prenotazioni', ['id' => (int) $r['id']]) ?>"><?= e(__('Apri', 'lavolta')) ?></a></td>
        </tr>
<?php endforeach; ?>
<?php if ($rows === []) : ?>
        <tr><td colspan="9"><?= e(__('Nessuna prenotazione.', 'lavolta')) ?></td></tr>
<?php endif; ?>
    </tbody>
</table>
</div>
<?php View::part('_pagination', ['pagination' => $pagination, 'filters' => $filters, 'page' => 'prenotazioni']); ?>
