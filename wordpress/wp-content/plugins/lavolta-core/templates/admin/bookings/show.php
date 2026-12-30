<?php
/**
 * @var array<string, mixed> $row
 * @var list<array<string, mixed>> $emails
 * @var ?string $whatsapp
 */

use LaVolta\Admin\Labels;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\View;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\nonce_field;

defined('ABSPATH') || exit;

$id = (int) $row['id'];
$nights = (int) (new DateTimeImmutable((string) $row['check_in']))->diff(new DateTimeImmutable((string) $row['check_out']))->days;
?>
<p><a href="<?= admin_link('prenotazioni') ?>">← <?= e(__('Tutte le prenotazioni', 'lavolta')) ?></a></p>

<dl class="details">
    <dt><?= e(__('Stato', 'lavolta')) ?></dt>
    <dd><span class="badge badge-<?= e($row['status']) ?>"><?= e(Labels::bookingStatus($row['status'])) ?></span></dd>
    <dt><?= e(__('Origine', 'lavolta')) ?></dt>
    <dd><?= e(Labels::origin($row['origin'])) ?><?php if ($row['request_reference'] !== null) : ?> · <?= e(__('richiesta', 'lavolta')) ?> <a href="<?= admin_link('richieste', ['id' => (int) $row['booking_request_id']]) ?>"><?= e($row['request_reference']) ?></a><?php endif; ?></dd>
    <dt><?= e(__('Appartamento', 'lavolta')) ?></dt>
    <dd><?= e($row['apartment_name']) ?></dd>
    <dt><?= e(__('Soggiorno', 'lavolta')) ?></dt>
    <dd><?= e(Labels::date($row['check_in'])) ?> → <?= e(Labels::date($row['check_out'])) ?> (<?= e(sprintf(__('%d notti', 'lavolta'), $nights)) ?>)</dd>
    <dt><?= e(__('Ospiti', 'lavolta')) ?></dt>
    <dd><?= e(sprintf(__('%1$d adulti, %2$d bambini, %3$d animali', 'lavolta'), $row['adults'], $row['children'], $row['pets'])) ?></dd>
    <dt><?= e(__('Ospite', 'lavolta')) ?></dt>
    <dd><?= e($row['guest_name']) ?></dd>
    <dt><?= e(__('Email', 'lavolta')) ?></dt>
    <dd><?= e((string) ($row['email'] ?? '—')) ?></dd>
    <dt><?= e(__('Telefono', 'lavolta')) ?></dt>
    <dd><?= e((string) ($row['phone'] ?? '—')) ?></dd>
    <dt>WhatsApp</dt>
    <dd><?php if ($whatsapp !== null) : ?><a href="<?= esc_url($whatsapp) ?>" target="_blank" rel="noopener noreferrer"><?= e(__('Scrivi all\'ospite su WhatsApp', 'lavolta')) ?></a> <?= e(__('(il testo è modificabile prima dell\'invio)', 'lavolta')) ?><?php else : ?><?= e(__('numero non utilizzabile per WhatsApp', 'lavolta')) ?><?php endif; ?></dd>
    <dt><?= e(__('Totale', 'lavolta')) ?></dt>
    <dd><?= e(Labels::money($row['total_cents'] === null ? null : (int) $row['total_cents'])) ?></dd>
    <dt><?= e(__('Note', 'lavolta')) ?></dt>
    <dd><?= $row['notes'] === null || $row['notes'] === '' ? '—' : nl2br(e($row['notes'])) ?></dd>
    <dt><?= e(__('Creata il', 'lavolta')) ?></dt>
    <dd><?= e(Labels::dateTime($row['created_at'])) ?></dd>
<?php if ($row['modified_at'] !== null) : ?>
    <dt><?= e(__('Modificata il', 'lavolta')) ?></dt>
    <dd><?= e(Labels::dateTime($row['modified_at'])) ?> <span class="tag"><?= e(__('modificata', 'lavolta')) ?></span></dd>
<?php endif; ?>
<?php if ($row['status'] === 'cancelled') : ?>
    <dt><?= e(__('Cancellata il', 'lavolta')) ?></dt>
    <dd><?= e(Labels::dateTime($row['cancelled_at'])) ?></dd>
    <dt><?= e(__('Motivo', 'lavolta')) ?></dt>
    <dd><?= $row['cancellation_reason'] === null ? '—' : nl2br(e($row['cancellation_reason'])) ?></dd>
<?php endif; ?>
</dl>

<?php if ($row['status'] === 'confirmed') : ?>
<p><a class="button" href="<?= admin_link('prenotazioni', ['id' => $id, 'view' => 'modifica']) ?>"><?= e(__('Modifica la prenotazione', 'lavolta')) ?></a> <span class="hint"><?= e(__('date, ospiti, totale, note: la disponibilità viene ricontrollata.', 'lavolta')) ?></span></p>
<p><a class="button button-secondary" href="<?= admin_link('prenotazioni', ['id' => $id, 'view' => 'cancella']) ?>"><?= e(__('Cancella la prenotazione…', 'lavolta')) ?></a></p>
<?php endif; ?>
<?php if ($row['status'] === 'cancelled') : ?>
<h2><?= e(__('Cancellata per errore?', 'lavolta')) ?></h2>
<p><?= e(__('Puoi ripristinarla solo se le sue date sono ancora libere: il sistema lo ricontrolla. Se la prenotazione veniva da una richiesta del sito, anche la richiesta torna «confermata». Nessuna email parte da sola.', 'lavolta')) ?></p>
<form method="post" action="<?= esc_url(AdminUrl::page('prenotazioni', ['id' => $id])) ?>">
    <?= nonce_field('booking_restore', $id) ?>
    <input type="hidden" name="lavolta_form" value="restore">
    <button type="submit" class="button button-secondary"><?= e(__('Ripristina la prenotazione', 'lavolta')) ?></button>
</form>
<p><a class="button" href="<?= admin_link('prenotazioni', ['id' => $id, 'view' => 'bozza']) ?>"><?= e(__('Prepara l\'email di cancellazione…', 'lavolta')) ?></a> <?= e(__('(non viene inviata automaticamente)', 'lavolta')) ?></p>
<?php endif; ?>

<?php View::part('_email_status', ['emails' => $emails]); ?>
