<?php
/**
 * @var \LaVolta\Repository\ListFilters $filters
 * @var list<array<string, mixed>> $rows
 * @var array{page: int, pages: int, total: int} $pagination
 * @var array<string, int> $counts
 * @var string $transport
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\View;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;
?>
<p><?= e(__('Le email vengono salvate in coda insieme alla modifica che le genera e inviate subito dopo. Se l\'invio fallisce la richiesta o la prenotazione restano comunque salvate: qui puoi vedere cosa è successo e riprovare.', 'lavolta')) ?></p>

<?php if ($transport === 'log') : ?>
<p class="alert alert-error" role="status"><?= e(__('Modalità di sviluppo (LAVOLTA_MAIL_TRANSPORT=log): i messaggi vengono scritti nella cartella privata del plugin e non spediti.', 'lavolta')) ?></p>
<?php endif; ?>

<p>
<?php foreach (Labels::EMAIL_STATUSES as $status => $label) : ?>
    <a href="<?= admin_link('email', ['stato' => $status]) ?>"><?= e($label . ': ' . ($counts[$status] ?? 0)) ?></a><?= $status !== 'skipped' ? ' · ' : '' ?>
<?php endforeach; ?>
</p>

<?php View::part('_filters', ['page' => AdminUrl::slug('email'), 'filters' => $filters, 'statuses' => Labels::EMAIL_STATUSES, 'withPeriod' => false]); ?>

<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Coda email', 'lavolta')) ?></caption>
    <thead>
        <tr>
            <th scope="col"><?= e(__('N.', 'lavolta')) ?></th><th scope="col"><?= e(__('Creata', 'lavolta')) ?></th><th scope="col"><?= e(__('Messaggio', 'lavolta')) ?></th><th scope="col"><?= e(__('Collegata a', 'lavolta')) ?></th>
            <th scope="col"><?= e(__('Stato', 'lavolta')) ?></th><th scope="col"><?= e(__('Tentativi', 'lavolta')) ?></th><th scope="col"><?= e(__('Dettaglio', 'lavolta')) ?></th><th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($rows as $m) : ?>
        <tr>
            <td><?= e((string) $m['id']) ?></td>
            <td><?= e(Labels::dateTime($m['created_at'])) ?></td>
            <td><?= e(Labels::emailType($m['type'])) ?></td>
            <td>
<?php if ($m['booking_request_id'] !== null) : ?>
                <a href="<?= admin_link('richieste', ['id' => (int) $m['booking_request_id']]) ?>"><?= e(sprintf(__('richiesta %d', 'lavolta'), $m['booking_request_id'])) ?></a>
<?php endif; ?>
<?php if ($m['contact_message_id'] !== null) : ?>
                <a href="<?= admin_link('messaggi', ['id' => (int) $m['contact_message_id']]) ?>"><?= e(sprintf(__('messaggio %d', 'lavolta'), $m['contact_message_id'])) ?></a>
<?php endif; ?>
<?php if ($m['booking_id'] !== null) : ?>
                <a href="<?= admin_link('prenotazioni', ['id' => (int) $m['booking_id']]) ?>"><?= e(sprintf(__('prenotazione %d', 'lavolta'), $m['booking_id'])) ?></a>
<?php endif; ?>
            </td>
            <td><span class="badge badge-<?= e($m['status']) ?>"><?= e(Labels::emailStatus($m['status'])) ?></span></td>
            <td><?= e((string) $m['attempts']) ?></td>
            <td>
                <?= e((string) ($m['error_message'] ?? '')) ?>
<?php if ($m['next_attempt_at'] !== null && $m['status'] === 'failed') : ?>
                <br><?= e(sprintf(__('Prossimo tentativo automatico: %s', 'lavolta'), Labels::dateTime($m['next_attempt_at']))) ?>
<?php endif; ?>
            </td>
            <td>
<?php if (in_array($m['status'], ['failed', 'pending', 'sending'], true)) : ?>
                <form method="post" action="<?= esc_url(AdminUrl::page('email', ['id' => (int) $m['id']])) ?>">
                    <?= nonce_field('email_retry', (int) $m['id']) ?>
                    <input type="hidden" name="lavolta_form" value="retry">
                    <button type="submit" class="button button-secondary"><?= e(__('Riprova invio', 'lavolta')) ?></button>
                </form>
<?php endif; ?>
            </td>
        </tr>
<?php endforeach; ?>
<?php if ($rows === []) : ?>
        <tr><td colspan="8"><?= e(__('Nessuna email.', 'lavolta')) ?></td></tr>
<?php endif; ?>
    </tbody>
</table>
</div>
<?php View::part('_pagination', ['pagination' => $pagination, 'filters' => $filters, 'page' => 'email']); ?>
