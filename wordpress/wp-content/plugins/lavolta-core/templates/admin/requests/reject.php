<?php
/**
 * Confirmation before rejecting a request. Nothing is written by this screen.
 *
 * @var array<string, mixed> $row
 * @var array{to: string, subject: string, body: string}|null $preview
 * @var string|null $previewProblem
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;

$id = (int) $row['id'];
$nights = (int) (new DateTimeImmutable((string) $row['check_in']))->diff(new DateTimeImmutable((string) $row['check_out']))->days;
?>
<p><a href="<?= admin_link('richieste', ['id' => $id]) ?>">← <?= e(__('Torna alla richiesta', 'lavolta')) ?></a></p>

<p class="lv-notice" role="note"><?= e(__('Stai per rifiutare questa richiesta. Il cliente riceverà subito l\'email qui sotto e la decisione non si può annullare.', 'lavolta')) ?></p>

<h2><?= e(__('Riepilogo', 'lavolta')) ?></h2>
<dl class="details">
    <dt><?= e(__('Cliente', 'lavolta')) ?></dt>
    <dd><?= e($row['first_name'] . ' ' . $row['last_name']) ?></dd>
    <dt><?= e(__('Appartamento', 'lavolta')) ?></dt>
    <dd><?= e($row['apartment_name']) ?></dd>
    <dt><?= e(__('Soggiorno', 'lavolta')) ?></dt>
    <dd><?= e(Labels::date($row['check_in'])) ?> → <?= e(Labels::date($row['check_out'])) ?> (<?= e(sprintf(__('%d notti', 'lavolta'), $nights)) ?>)</dd>
    <dt><?= e(__('Ospiti', 'lavolta')) ?></dt>
    <dd><?= e(sprintf(__('%1$d adulti, %2$d bambini, %3$d animali', 'lavolta'), $row['adults'], $row['children'], $row['pets'])) ?></dd>
</dl>

<h2><?= e(__('Email che riceverà il cliente', 'lavolta')) ?></h2>
<?php if ($preview === null) : ?>
<p><?= e((string) $previewProblem) ?></p>
<?php else : ?>
<dl class="details">
    <dt><?= e(__('A', 'lavolta')) ?></dt>
    <dd><?= e($preview['to']) ?></dd>
    <dt><?= e(__('Oggetto', 'lavolta')) ?></dt>
    <dd><?= e($preview['subject']) ?></dd>
</dl>
<pre class="mail-preview"><?= e($preview['body']) ?></pre>
<?php endif; ?>

<div class="decision-reject">
    <form method="post" action="<?= esc_url(AdminUrl::page('richieste', ['id' => $id, 'view' => 'rifiuta'])) ?>">
        <?= nonce_field('request_reject', $id) ?>
        <input type="hidden" name="lavolta_form" value="reject">
        <input type="hidden" name="conferma" value="1">
        <button type="submit" class="button button-danger"><?= e(__('Rifiuta e avvisa l\'ospite', 'lavolta')) ?></button>
    </form>
    <p><a class="button button-secondary" href="<?= admin_link('richieste', ['id' => $id]) ?>"><?= e(__('Torna indietro', 'lavolta')) ?></a></p>
</div>
