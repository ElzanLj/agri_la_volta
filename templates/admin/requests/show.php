<?php
/**
 * @var array<string, mixed> $row
 * @var array<string, mixed>|null $booking
 * @var array{lines: list<array{label: string, detail: string, amount: string}>, total: ?string, note: ?string}|null $summary
 * @var array{quoted: ?int, current: ?int}|null $priceCheck the price list of today differs from the quote the guest saw
 * @var bool $expired pending, and the arrival day has passed
 */

use App\Http\Admin\Labels;

$nights = (int) (new DateTimeImmutable((string) $row['check_in']))->diff(new DateTimeImmutable((string) $row['check_out']))->days;
?>
<h1>Richiesta <?= e($row['reference']) ?></h1>
<p><a href="<?= e(url('/admin/richieste')) ?>">← Tutte le richieste</a></p>

<dl class="details">
    <dt>Stato</dt>
    <dd><span class="badge badge-<?= e($row['status']) ?>"><?= e(Labels::requestStatus($row['status'])) ?></span></dd>
    <dt>Appartamento</dt>
    <dd><?= e($row['apartment_name']) ?></dd>
    <dt>Soggiorno</dt>
    <dd><?= e(Labels::date($row['check_in'])) ?> → <?= e(Labels::date($row['check_out'])) ?> (<?= e((string) $nights) ?> notti)</dd>
    <dt>Ospiti</dt>
    <dd><?= e((string) $row['adults']) ?> adulti, <?= e((string) $row['children']) ?> bambini, <?= e((string) $row['pets']) ?> animali</dd>
    <dt>Cliente</dt>
    <dd><?= e($row['first_name'] . ' ' . $row['last_name']) ?></dd>
    <dt>Email</dt>
    <dd><?= e($row['email']) ?></dd>
    <dt>Telefono</dt>
    <dd><?= e($row['phone']) ?></dd>
    <dt>WhatsApp</dt>
    <dd><?php if ($whatsapp !== null): ?><a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer">Scrivi al cliente su WhatsApp</a> (il testo è modificabile prima dell'invio)<?php else: ?>numero non utilizzabile per WhatsApp<?php endif; ?></dd>
    <dt>Lingua</dt>
    <dd><?= e($row['locale']) ?></dd>
    <dt>Note del cliente</dt>
    <dd><?= $row['notes'] === null || $row['notes'] === '' ? '—' : nl2br(e($row['notes'])) ?></dd>
    <dt>Ricevuta il</dt>
    <dd><?= e(Labels::dateTime($row['created_at'])) ?> · consenso privacy: <?= e(Labels::dateTime($row['privacy_accepted_at'])) ?></dd>
    <dt>Decisa il</dt>
    <dd><?= e(Labels::dateTime($row['decided_at'])) ?></dd>
<?php if ($booking !== null): ?>
    <dt>Prenotazione</dt>
    <dd><a href="<?= e(url('/admin/prenotazioni/' . $booking['id'])) ?>">n. <?= e((string) $booking['id']) ?></a> (<?= e(Labels::bookingStatus($booking['status'])) ?>)</dd>
<?php endif; ?>
</dl>

<h2>Prezzo calcolato dal server</h2>
<?php if ($summary === null): ?>
<p>Nessun dettaglio disponibile.</p>
<?php else: ?>
<div class="table-wrap">
<table>
    <caption class="visually-hidden">Dettaglio del prezzo</caption>
    <thead><tr><th scope="col">Voce</th><th scope="col">Calcolo</th><th scope="col">Importo</th></tr></thead>
    <tbody>
<?php foreach ($summary['lines'] as $line): ?>
        <tr><td><?= e($line['label']) ?></td><td><?= e($line['detail']) ?></td><td><?= e($line['amount']) ?></td></tr>
<?php endforeach; ?>
<?php if ($summary['lines'] === []): ?>
        <tr><td colspan="3">Nessuna voce calcolata.</td></tr>
<?php endif; ?>
    </tbody>
    <tfoot>
        <tr><th scope="row" colspan="2">Totale</th><td><?= e($summary['total'] ?? 'da confermare') ?></td></tr>
    </tfoot>
</table>
</div>
<?php if ($summary['note'] !== null): ?>
<p>Il listino non copre tutte le notti: <strong><?= e($summary['note']) ?></strong>.</p>
<?php endif; ?>
<?php endif; ?>

<?php if ($priceCheck !== null): ?>
<p class="notice" role="note"><strong>Il listino è cambiato.</strong> Al cliente è stato preventivato <strong><?= e($priceCheck['quoted'] === null ? 'da confermare' : Labels::money($priceCheck['quoted'])) ?></strong>; con il listino di oggi il totale sarebbe <strong><?= e($priceCheck['current'] === null ? 'da confermare (il listino non copre tutte le notti)' : Labels::money($priceCheck['current'])) ?></strong>. Confermando, la prenotazione prende il prezzo preventivato: è quello che il cliente ha visto. Se vuoi un altro importo, cambialo dopo dalla prenotazione o parlane con il cliente.</p>
<?php endif; ?>

<?php if ($expired): ?>
<h2>Decisione</h2>
<p class="alert alert-error" role="alert"><span class="tag">scaduta</span> La data di arrivo di questa richiesta è già passata: non si può più confermare. Puoi solo rifiutarla.</p>
<h3 class="decision-reject">Rifiuta la richiesta</h3>
<p>Il rifiuto avvisa il cliente con un'email. Prima di procedere vedrai il riepilogo e il testo del messaggio.</p>
<p><a class="button button-danger" href="<?= e(url('/admin/richieste/' . $row['id'] . '/rifiuta')) ?>">Rifiuta la richiesta…</a></p>
<?php elseif ($row['status'] === 'pending'): ?>
<h2>Decisione</h2>
<p>Confermare crea la prenotazione e occupa le date; il sistema ricontrolla la disponibilità al momento della conferma. Alla decisione il cliente riceve un'email (se l'invio fallisce la decisione resta comunque salvata).</p>
<form method="post" action="<?= e(url('/admin/richieste/' . $row['id'] . '/conferma')) ?>">
    <?= csrf_field() ?>
    <button type="submit" class="button">Conferma richiesta</button>
</form>

<h3 class="decision-reject">Non puoi accettare questa richiesta?</h3>
<p>Il rifiuto avvisa il cliente con un'email. Prima di procedere vedrai il riepilogo e il testo del messaggio.</p>
<p><a class="button button-danger" href="<?= e(url('/admin/richieste/' . $row['id'] . '/rifiuta')) ?>">Rifiuta la richiesta…</a></p>
<?php endif; ?>

<?= \App\Http\View::capture('admin/_email_status', ['emails' => $emails]) ?>
