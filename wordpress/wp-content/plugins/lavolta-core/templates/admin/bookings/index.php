<?php
/**
 * @var \LaVolta\Repository\ListFilters $filters
 * @var list<array<string, mixed>> $rows
 * @var array{page: int, pages: int, total: int} $pagination
 * @var ?array{future: int, past: int, cancelled: int, all: int} $counts
 * @var list<array<string, mixed>> $apartments
 * @var string $today
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\View;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;
?>
<div class="a-page-head">
    <p class="hint"><?= e(__('Le prenotazioni confermate tengono le date occupate. Le richieste dal sito diventano prenotazioni quando le confermi.', 'lavolta')) ?></p>
    <a class="button" href="<?= admin_link('prenotazioni', ['view' => 'nuova']) ?>"><?= e(__('Nuova prenotazione manuale', 'lavolta')) ?></a>
</div>
<?php View::part('_filters', [
    'page' => AdminUrl::slug('prenotazioni'),
    'filters' => $filters,
    'tabsLabel' => __('Quali prenotazioni', 'lavolta'),
    'tabs' => [
        ['label' => __('In arrivo e in corso', 'lavolta'), 'count' => $counts['future'] ?? null, 'args' => ['stato' => 'confirmed', 'periodo' => 'future']],
        ['label' => __('Passate', 'lavolta'), 'count' => $counts['past'] ?? null, 'args' => ['stato' => 'confirmed', 'periodo' => 'past']],
        ['label' => __('Cancellate', 'lavolta'), 'count' => $counts['cancelled'] ?? null, 'args' => ['stato' => 'cancelled']],
        ['label' => __('Tutte', 'lavolta'), 'count' => $counts['all'] ?? null, 'args' => ['stato' => 'tutte']],
    ],
    'apartments' => $apartments,
    'withOrigin' => true,
]); ?>
<?php if ($rows === []) : ?>
<p class="a-empty"><?= e(!$filters->isValid() ? __('Nessuna prenotazione: correggi i filtri.', 'lavolta') : ($filters->period === 'future' && $filters->otherParams() === []
    ? __('Nessun ospite in arrivo o in casa. Le prenotazioni nascono dalle richieste confermate o da «Nuova prenotazione manuale».', 'lavolta')
    : __('Nessuna prenotazione in questa vista.', 'lavolta'))) ?></p>
<?php else : ?>
<div class="table-wrap">
<table class="a-cards a-rows">
    <caption class="visually-hidden"><?= e(__('Elenco prenotazioni', 'lavolta')) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= e(__('Stato', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Ospite', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Appartamento', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Soggiorno', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Persone', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Totale', 'lavolta')) ?></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r) : ?>
<?php $inHouse = $r['status'] === 'confirmed' && (string) $r['check_in'] <= $today && (string) $r['check_out'] > $today; ?>
        <tr>
            <td data-label="<?= e(__('Stato', 'lavolta')) ?>"><?php if ($inHouse) : ?><span class="badge badge-waiting"><?= e(__('In casa', 'lavolta')) ?></span><?php else : ?><span class="badge badge-<?= e($r['status']) ?>"><?= e(Labels::bookingStatus($r['status'])) ?></span><?php endif; ?></td>
            <td data-label="<?= e(__('Ospite', 'lavolta')) ?>"><a class="a-row-link" href="<?= admin_link('prenotazioni', ['id' => (int) $r['id']]) ?>"><?= e($r['guest_name']) ?></a> <span class="a-sub"><?= e(sprintf(__('n. %1$d · %2$s', 'lavolta'), (int) $r['id'], Labels::origin($r['origin']))) ?></span></td>
            <td data-label="<?= e(__('Appartamento', 'lavolta')) ?>"><?= e($r['apartment_name']) ?></td>
            <td data-label="<?= e(__('Soggiorno', 'lavolta')) ?>" class="nowrap"><?= e(Labels::stayRange($r['check_in'], $r['check_out'])) ?> <span class="a-sub"><?= e(Labels::nights($r['check_in'], $r['check_out'])) ?></span></td>
            <td data-label="<?= e(__('Persone', 'lavolta')) ?>"><?= e(Labels::people((int) $r['adults'], (int) $r['children'], (int) $r['pets'])) ?></td>
            <td data-label="<?= e(__('Totale', 'lavolta')) ?>" class="nowrap"><?= e(Labels::money($r['total_cents'] === null ? null : (int) $r['total_cents'])) ?></td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<?php View::part('_pagination', ['pagination' => $pagination, 'filters' => $filters, 'page' => 'prenotazioni']); ?>
