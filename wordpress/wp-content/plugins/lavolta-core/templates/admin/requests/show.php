<?php
/**
 * @var array<string, mixed> $row
 * @var array<string, mixed>|null $booking
 * @var array{lines: list<array{label: string, detail: string, amount: string}>, total: ?string, note: ?string}|null $summary
 * @var array{quoted: ?int, current: ?int}|null $priceCheck the price list of today differs from the quote the guest saw
 * @var bool $expired pending, and the arrival day has passed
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
<p><a href="<?= admin_link('richieste') ?>">← <?= e(__('Tutte le richieste', 'lavolta')) ?></a></p>

<dl class="details">
    <dt><?= e(__('Stato', 'lavolta')) ?></dt>
    <dd><span class="badge badge-<?= e($row['status']) ?>"><?= e(Labels::requestStatus($row['status'])) ?></span></dd>
    <dt><?= e(__('Appartamento', 'lavolta')) ?></dt>
    <dd><?= e($row['apartment_name']) ?></dd>
    <dt><?= e(__('Soggiorno', 'lavolta')) ?></dt>
    <dd><?= e(Labels::date($row['check_in'])) ?> → <?= e(Labels::date($row['check_out'])) ?> (<?= e(sprintf(__('%d notti', 'lavolta'), $nights)) ?>)</dd>
    <dt><?= e(__('Ospiti', 'lavolta')) ?></dt>
    <dd><?= e(sprintf(__('%1$d adulti, %2$d bambini, %3$d animali', 'lavolta'), $row['adults'], $row['children'], $row['pets'])) ?></dd>
    <dt><?= e(__('Cliente', 'lavolta')) ?></dt>
    <dd><?= e($row['first_name'] . ' ' . $row['last_name']) ?></dd>
    <dt><?= e(__('Email', 'lavolta')) ?></dt>
    <dd><?= e($row['email']) ?></dd>
    <dt><?= e(__('Telefono', 'lavolta')) ?></dt>
    <dd><?= e($row['phone']) ?></dd>
<?php foreach ([__('Città', 'lavolta') => $row['city'], __('Paese', 'lavolta') => $row['country'], __('Età dei bambini', 'lavolta') => $row['children_ages']] as $label => $value) : ?>
<?php if (($value ?? '') !== '') : ?>
    <dt><?= e($label) ?></dt>
    <dd><?= e($value) ?></dd>
<?php endif; ?>
<?php endforeach; ?>
    <dt>WhatsApp</dt>
    <dd><?php if ($whatsapp !== null) : ?><a href="<?= esc_url($whatsapp) ?>" target="_blank" rel="noopener noreferrer"><?= e(__('Scrivi al cliente su WhatsApp', 'lavolta')) ?></a> <?= e(__('(il testo è modificabile prima dell\'invio)', 'lavolta')) ?><?php else : ?><?= e(__('numero non utilizzabile per WhatsApp', 'lavolta')) ?><?php endif; ?></dd>
    <dt><?= e(__('Lingua', 'lavolta')) ?></dt>
    <dd><?= e($row['locale']) ?></dd>
    <dt><?= e(__('Note del cliente', 'lavolta')) ?></dt>
    <dd><?= $row['notes'] === null || $row['notes'] === '' ? '—' : nl2br(e($row['notes'])) ?></dd>
    <dt><?= e(__('Ricevuta il', 'lavolta')) ?></dt>
    <dd><?= e(Labels::dateTime($row['created_at'])) ?> · <?= e(__('consenso privacy:', 'lavolta')) ?> <?= e(Labels::dateTime($row['privacy_accepted_at'])) ?></dd>
    <dt><?= e(__('Decisa il', 'lavolta')) ?></dt>
    <dd><?= e(Labels::dateTime($row['decided_at'])) ?></dd>
<?php if ($booking !== null) : ?>
    <dt><?= e(__('Prenotazione', 'lavolta')) ?></dt>
    <dd><a href="<?= admin_link('prenotazioni', ['id' => (int) $booking['id']]) ?>"><?= e(sprintf(__('n. %d', 'lavolta'), $booking['id'])) ?></a> (<?= e(Labels::bookingStatus($booking['status'])) ?>)</dd>
<?php endif; ?>
</dl>

<h2><?= e(__('Prezzo calcolato dal server', 'lavolta')) ?></h2>
<?php if ($summary === null) : ?>
<p><?= e(__('Nessun dettaglio disponibile.', 'lavolta')) ?></p>
<?php else : ?>
<div class="table-wrap">
<table>
    <caption class="visually-hidden"><?= e(__('Dettaglio del prezzo', 'lavolta')) ?></caption>
    <thead><tr><th scope="col"><?= e(__('Voce', 'lavolta')) ?></th><th scope="col"><?= e(__('Calcolo', 'lavolta')) ?></th><th scope="col"><?= e(__('Importo', 'lavolta')) ?></th></tr></thead>
    <tbody>
<?php foreach ($summary['lines'] as $line) : ?>
        <tr><td><?= e($line['label']) ?></td><td><?= e($line['detail']) ?></td><td><?= e($line['amount']) ?></td></tr>
<?php endforeach; ?>
<?php if ($summary['lines'] === []) : ?>
        <tr><td colspan="3"><?= e(__('Nessuna voce calcolata.', 'lavolta')) ?></td></tr>
<?php endif; ?>
    </tbody>
    <tfoot>
        <tr><th scope="row" colspan="2"><?= e(__('Totale', 'lavolta')) ?></th><td><?= e($summary['total'] ?? __('da confermare', 'lavolta')) ?></td></tr>
    </tfoot>
</table>
</div>
<?php if ($summary['note'] !== null) : ?>
<p><?= e(__('Il listino non copre tutte le notti:', 'lavolta')) ?> <strong><?= e($summary['note']) ?></strong>.</p>
<?php endif; ?>
<?php endif; ?>

<?php if ($priceCheck !== null) : ?>
<p class="lv-notice" role="note"><strong><?= e(__('Il listino è cambiato.', 'lavolta')) ?></strong> <?= e(sprintf(
    __('Al cliente è stato preventivato %1$s; con il listino di oggi il totale sarebbe %2$s. Confermando, la prenotazione prende il prezzo preventivato: è quello che il cliente ha visto. Se vuoi un altro importo, cambialo dopo dalla prenotazione o parlane con il cliente.', 'lavolta'),
    $priceCheck['quoted'] === null ? __('da confermare', 'lavolta') : Labels::money($priceCheck['quoted']),
    $priceCheck['current'] === null ? __('da confermare (il listino non copre tutte le notti)', 'lavolta') : Labels::money($priceCheck['current']),
)) ?></p>
<?php endif; ?>

<?php if ($expired || $row['status'] === 'pending') : ?>
<h2><?= e(__('Decisione', 'lavolta')) ?></h2>
<?php if ($expired) : ?>
<p class="alert alert-error" role="alert"><span class="tag"><?= e(__('scaduta', 'lavolta')) ?></span> <?= e(__('La data di arrivo di questa richiesta è già passata: non si può più confermare. Puoi solo rifiutarla.', 'lavolta')) ?></p>
<h3 class="decision-reject"><?= e(__('Rifiuta la richiesta', 'lavolta')) ?></h3>
<?php else : ?>
<p><?= e(__('Confermare crea la prenotazione e occupa le date; il sistema ricontrolla la disponibilità al momento della conferma. Alla decisione il cliente riceve un\'email (se l\'invio fallisce la decisione resta comunque salvata).', 'lavolta')) ?></p>
<form method="post" action="<?= esc_url(AdminUrl::page('richieste', ['id' => $id])) ?>">
    <?= nonce_field('request_confirm', $id) ?>
    <input type="hidden" name="lavolta_form" value="confirm">
    <button type="submit" class="button"><?= e(__('Conferma la richiesta', 'lavolta')) ?></button>
</form>

<h3 class="decision-reject"><?= e(__('Non puoi accettare questa richiesta?', 'lavolta')) ?></h3>
<?php endif; ?>
<p><?= e(__('Il rifiuto avvisa il cliente con un\'email. Prima di procedere vedrai il riepilogo e il testo del messaggio.', 'lavolta')) ?></p>
<p><a class="button button-danger" href="<?= admin_link('richieste', ['id' => $id, 'view' => 'rifiuta']) ?>"><?= e(__('Rifiuta la richiesta…', 'lavolta')) ?></a></p>
<?php endif; ?>

<?php View::part('_email_status', ['emails' => $emails]); ?>
