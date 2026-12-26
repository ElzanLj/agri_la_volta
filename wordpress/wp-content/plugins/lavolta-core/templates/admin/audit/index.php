<?php
/**
 * @var \LaVolta\Repository\ListFilters $filters
 * @var list<array<string, mixed>> $rows
 * @var array{page: int, pages: int, total: int} $pagination
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\View;

use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;

$pretty = static function (?string $json): string {
    if ($json === null || $json === '') {
        return '—';
    }
    $data = json_decode($json, true);
    return is_array($data) ? (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $json;
};
?>
<p><?= e(__('Cosa è cambiato nel sistema, con data e ora. Sola lettura.', 'lavolta')) ?></p>

<?php View::part('_filters', ['page' => AdminUrl::slug('storico'), 'filters' => $filters, 'entities' => Labels::ENTITIES, 'withPeriod' => false]); ?>

<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Storico modifiche', 'lavolta')) ?></caption>
    <thead>
        <tr><th scope="col"><?= e(__('Quando', 'lavolta')) ?></th><th scope="col"><?= e(__('Tipo', 'lavolta')) ?></th><th scope="col"><?= e(__('N.', 'lavolta')) ?></th><th scope="col"><?= e(__('Azione', 'lavolta')) ?></th><th scope="col"><?= e(__('Riepilogo', 'lavolta')) ?></th><th scope="col"><?= e(__('Valori', 'lavolta')) ?></th></tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r) : ?>
        <tr>
            <td><?= e(Labels::dateTime($r['created_at'])) ?></td>
            <td><?= e(Labels::entity($r['entity_type'])) ?></td>
            <td><?= e((string) ($r['entity_id'] ?? '')) ?></td>
            <td><?= e($r['action']) ?></td>
            <td><?= e((string) ($r['summary'] ?? '')) ?></td>
            <td>
<?php if ($r['old_values'] !== null || $r['new_values'] !== null) : ?>
                <details>
                    <summary><?= e(__('Mostra', 'lavolta')) ?></summary>
                    <p><?= e(__('Prima:', 'lavolta')) ?></p><pre><?= e($pretty($r['old_values'])) ?></pre>
                    <p><?= e(__('Dopo:', 'lavolta')) ?></p><pre><?= e($pretty($r['new_values'])) ?></pre>
                </details>
<?php endif; ?>
            </td>
        </tr>
<?php endforeach; ?>
<?php if ($rows === []) : ?>
        <tr><td colspan="6"><?= e(__('Nessuna voce.', 'lavolta')) ?></td></tr>
<?php endif; ?>
    </tbody>
</table>
</div>
<?php View::part('_pagination', ['pagination' => $pagination, 'filters' => $filters, 'page' => 'storico']); ?>
