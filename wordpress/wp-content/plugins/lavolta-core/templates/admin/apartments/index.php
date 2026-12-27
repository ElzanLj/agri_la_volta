<?php
/** @var list<array<string, mixed>> $rows */

use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;
?>
<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Elenco appartamenti', 'lavolta')) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= e(__('Nome', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Indirizzo web', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Attivo', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Richieste online', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Gestione', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Capienza', 'lavolta')) ?></th>
            <th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $r) : ?>
        <tr>
            <td><?= e((string) $r['name']) ?></td>
            <td><?= e((string) $r['slug']) ?></td>
            <td><?= e((int) $r['is_active'] === 1 ? __('sì', 'lavolta') : __('no', 'lavolta')) ?></td>
            <td><?= e((int) $r['accepts_online_requests'] === 1 ? __('sì', 'lavolta') : __('no', 'lavolta')) ?></td>
            <td><?= e($r['management_mode'] === 'agency' ? __('agenzia', 'lavolta') . ($r['managing_agency'] ? ' (' . $r['managing_agency'] . ')' : '') : __('diretta', 'lavolta')) ?></td>
            <td><?= e($r['max_guests'] === null ? __('da indicare', 'lavolta') : (string) $r['max_guests']) ?></td>
            <td><a href="<?= esc_url(AdminUrl::page('appartamenti', ['id' => (int) $r['id']])) ?>"><?= e(__('Modifica', 'lavolta')) ?></a></td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
