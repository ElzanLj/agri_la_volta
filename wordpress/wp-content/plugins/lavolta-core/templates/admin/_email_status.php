<?php
/**
 * Messages queued for a request or booking. The retry button appears with the page of the e-mail queue, which
 * handles it (POST lavolta_form=retry, nonce "email_retry" + id of the message).
 *
 * @var list<array<string, mixed>> $emails
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Menu;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;
?>
<h2><?= e(__('Email', 'lavolta')) ?></h2>
<?php if ($emails === []) : ?>
<p><?= e(__('Nessuna email collegata.', 'lavolta')) ?></p>
<?php else : ?>
<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Stato delle email', 'lavolta')) ?></caption>
    <thead>
        <tr><th scope="col"><?= e(__('Messaggio', 'lavolta')) ?></th><th scope="col"><?= e(__('Stato', 'lavolta')) ?></th><th scope="col"><?= e(__('Tentativi', 'lavolta')) ?></th><th scope="col"><?= e(__('Dettaglio', 'lavolta')) ?></th><th scope="col"><span class="visually-hidden"><?= e(__('Azioni', 'lavolta')) ?></span></th></tr>
    </thead>
    <tbody>
<?php foreach ($emails as $m) : ?>
        <tr>
            <td><?= e(Labels::emailType($m['type'])) ?></td>
            <td><span class="badge badge-<?= e($m['status']) ?>"><?= e(Labels::emailStatus($m['status'])) ?></span></td>
            <td><?= e((string) $m['attempts']) ?></td>
            <td><?= e((string) ($m['error_message'] ?? '')) ?><?= $m['sent_at'] !== null ? e(sprintf(__('Inviata il %s', 'lavolta'), Labels::dateTime($m['sent_at']))) : '' ?></td>
            <td>
<?php if (Menu::has('email') && in_array($m['status'], ['failed', 'pending', 'sending'], true)) : ?>
                <form method="post" action="<?= esc_url(AdminUrl::page('email', ['id' => (int) $m['id']])) ?>">
                    <?= nonce_field('email_retry', (int) $m['id']) ?>
                    <input type="hidden" name="lavolta_form" value="retry">
                    <button type="submit" class="button button-secondary"><?= e(__('Riprova l\'invio', 'lavolta')) ?></button>
                </form>
<?php endif; ?>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
