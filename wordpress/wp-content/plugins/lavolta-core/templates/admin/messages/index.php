<?php
/**
 * @var ?string $status "new", "handled" or null for all
 * @var list<array<string, mixed>> $rows
 * @var array{page: int, pages: int, total: int} $pagination
 */

use LaVolta\Admin\Labels;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;

$filters = [null => __('Tutti', 'lavolta'), 'new' => __('Da gestire', 'lavolta'), 'handled' => __('Gestiti', 'lavolta')];
$query = $status === null ? [] : ['status' => $status];
?>
<p><?php foreach ($filters as $value => $label) : ?>
    <a href="<?= admin_link('messaggi', (string) $value === '' ? [] : ['status' => (string) $value]) ?>"<?= (string) $value === (string) $status ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?></p>
<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Elenco dei messaggi dal sito', 'lavolta')) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= e(__('Ricevuto', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Riferimento', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Stato', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Persona', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Date', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Appartamento', 'lavolta')) ?></th>
            <th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r) : ?>
        <tr>
            <td><?= e(Labels::dateTime($r['created_at'])) ?></td>
            <td><?= e($r['reference']) ?></td>
            <td><span class="badge badge-<?= $r['status'] === 'new' ? 'pending' : 'confirmed' ?>"><?= e($r['status'] === 'new' ? __('da gestire', 'lavolta') : __('gestito', 'lavolta')) ?></span></td>
            <td><?= e($r['first_name'] . ' ' . $r['last_name']) ?></td>
            <td><?= e($r['check_in'] === null ? __('nessuna', 'lavolta') : Labels::date($r['check_in']) . ' – ' . Labels::date($r['check_out'])) ?></td>
            <td><?= e($r['apartment_name'] ?? __('non so ancora', 'lavolta')) ?></td>
            <td><a href="<?= admin_link('messaggi', ['id' => (int) $r['id']]) ?>"><?= e(__('Apri', 'lavolta')) ?></a></td>
        </tr>
<?php endforeach; ?>
<?php if ($rows === []) : ?>
        <tr><td colspan="7"><?= e(__('Nessun messaggio.', 'lavolta')) ?></td></tr>
<?php endif; ?>
    </tbody>
</table>
</div>
<p class="pagination">
    <?= e(sprintf(__('%1$d risultati · pagina %2$d di %3$d', 'lavolta'), $pagination['total'], $pagination['page'], $pagination['pages'])) ?>
<?php if ($pagination['page'] > 1) : ?>
    · <a href="<?= admin_link('messaggi', $query + ['pagina' => (string) ($pagination['page'] - 1)]) ?>"><?= e(__('precedente', 'lavolta')) ?></a>
<?php endif; ?>
<?php if ($pagination['page'] < $pagination['pages']) : ?>
    · <a href="<?= admin_link('messaggi', $query + ['pagina' => (string) ($pagination['page'] + 1)]) ?>"><?= e(__('successiva', 'lavolta')) ?></a>
<?php endif; ?>
</p>
