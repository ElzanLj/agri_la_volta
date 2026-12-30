<?php
/**
 * «Oggi»: warnings, requests to answer, new messages, arrivals and departures of the week, tonight, quick actions,
 * a few figures. Links only: nothing on this page writes (no POST form).
 *
 * @var string $today YYYY-MM-DD, the farm's date
 * @var array{requests: int, messages: int} $waiting
 * @var list<array<string, mixed>> $requests pending, arrival not passed, the nearest first
 * @var int $expired pending requests whose arrival has passed
 * @var list<array<string, mixed>> $messages the newest new ones
 * @var list<array<string, mixed>> $movements arrivals and departures in the next days
 * @var list<string> $days the days of $movements, today first
 * @var list<array{id: int, name: string, booking_id: ?int, guest_name: ?string, closed: bool}> $tonight
 * @var array{upcoming: int, blocks: int} $future
 * @var int $failedMail
 * @var int $stalledMail
 * @var int $failedLogins failed admin logins in the last 24 hours
 */

use LaVolta\Admin\Labels;
use LaVolta\Support\ProductionCheck;
use LaVolta\Wp\Admin\Menu;
use LaVolta\Wp\Admin\Pages\CalendarPage;

use function LaVolta\Wp\Admin\admin_link;
use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;

/** "Oggi, martedì 29 dicembre", "Domani, …", "giovedì 31 dicembre". */
$dayTitle = static function (string $day, int $index): string {
    $name = CalendarPage::weekday((int) (new DateTimeImmutable($day))->format('N'))[1] . ' ' . CalendarPage::dayName($day);
    return match ($index) {
        0 => sprintf(__('Oggi, %s', 'lavolta'), $name),
        1 => sprintf(__('Domani, %s', 'lavolta'), $name),
        default => ucfirst($name),
    };
};
$byDay = [];
foreach ($movements as $m) {
    $byDay[(string) $m['day']][] = $m;
}
$occupied = count(array_filter($tonight, static fn (array $a): bool => $a['booking_id'] !== null));
$closed = count(array_filter($tonight, static fn (array $a): bool => $a['booking_id'] === null && $a['closed']));
$phoneLink = static fn (string $phone): string => esc_url('tel:' . preg_replace('/[^\d+]/', '', $phone));
?>
<?php if ($failedMail > 0) : ?>
<p class="lv-notice"><a href="<?= admin_link('email', ['stato' => 'failed']) ?>"><?= e(sprintf(_n('%d email non inviata', '%d email non inviate', $failedMail, 'lavolta'), $failedMail)) ?></a>: <?= e(__('apri la pagina Email per vedere il motivo e riprovare.', 'lavolta')) ?></p>
<?php endif; ?>
<?php if ($stalledMail > 0) : ?>
<p class="lv-notice"><a href="<?= admin_link('email') ?>"><?= e(sprintf(_n('%d email ferma in coda', '%d email ferme in coda', $stalledMail, 'lavolta'), $stalledMail)) ?></a>: <?= e(sprintf(__('aspettano da più di %d minuti. Se succede di nuovo, avvisa il tecnico.', 'lavolta'), ProductionCheck::QUEUE_STALLED_MINUTES)) ?></p>
<?php endif; ?>
<?php if ($expired > 0) : ?>
<p class="lv-notice"><a href="<?= admin_link('richieste', ['stato' => 'pending']) ?>"><?= e(sprintf(_n('%d richiesta scaduta da chiudere', '%d richieste scadute da chiudere', $expired, 'lavolta'), $expired)) ?></a>: <?= e(__("l'arrivo è già passato, si possono solo rifiutare.", 'lavolta')) ?></p>
<?php endif; ?>
<?php if ($failedLogins >= 10) : ?>
<p class="lv-notice"><?= e(sprintf(__('%d accessi falliti nelle ultime 24 ore. Ci sono stati molti tentativi di accesso falliti: se non sei stato tu, cambia la password.', 'lavolta'), $failedLogins)) ?> <a href="<?= admin_link('accesso') ?>"><?= e(__('Vai ad Accesso', 'lavolta')) ?></a></p>
<?php endif; ?>

<div class="a-today">
<section class="a-card" aria-labelledby="oggi-richieste">
    <h2 id="oggi-richieste"><?= e(__('Da fare: richieste in attesa', 'lavolta')) ?></h2>
<?php if ($requests === []) : ?>
    <p class="a-empty"><?= e(__('Nessuna richiesta da gestire. Le nuove richieste arrivano anche per email.', 'lavolta')) ?></p>
<?php else : ?>
    <ul class="a-today-list">
<?php foreach ($requests as $r) : ?>
<?php $name = $r['first_name'] . ' ' . $r['last_name']; ?>
        <li>
            <p><a class="a-row-link" href="<?= admin_link('richieste', ['id' => (int) $r['id']]) ?>"><?= e($name) ?></a> · <?= e($r['apartment_name']) ?></p>
            <p class="a-sub"><?= e(implode(' · ', [
                Labels::stayRange($r['check_in'], $r['check_out']) . ' (' . Labels::nights($r['check_in'], $r['check_out']) . ')',
                Labels::people((int) $r['adults'], (int) $r['children'], (int) $r['pets']),
                $r['quoted_total_cents'] === null ? __('totale da confermare', 'lavolta') : Labels::money((int) $r['quoted_total_cents']),
            ])) ?> · <span title="<?= e(Labels::dateTime($r['created_at'])) ?>"><?= e(sprintf(__('ricevuta %s', 'lavolta'), Labels::ago($r['created_at']))) ?></span></p>
<?php if ((string) $r['phone'] !== '' || (string) $r['email'] !== '') : ?>
            <p class="a-contact">
<?php if ((string) $r['phone'] !== '') : ?>
                <a href="<?= $phoneLink((string) $r['phone']) ?>" aria-label="<?= e(sprintf(__('Chiama %1$s, %2$s', 'lavolta'), $name, $r['phone'])) ?>"><?= e(__('Chiama', 'lavolta')) ?></a>
<?php endif; ?>
<?php if ((string) $r['email'] !== '') : ?>
                <a href="<?= esc_url('mailto:' . $r['email']) ?>" aria-label="<?= e(sprintf(__('Scrivi a %1$s, %2$s', 'lavolta'), $name, $r['email'])) ?>"><?= e(__('Email', 'lavolta')) ?></a>
<?php endif; ?>
            </p>
<?php endif; ?>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
    <p><a href="<?= admin_link('richieste') ?>"><?= e(sprintf(__('Vedi tutte le richieste da gestire (%d)', 'lavolta'), $waiting['requests'] + $expired)) ?></a></p>
</section>

<section class="a-card" aria-labelledby="oggi-messaggi">
    <h2 id="oggi-messaggi"><?= e(__('Messaggi nuovi', 'lavolta')) ?></h2>
<?php if ($messages === []) : ?>
    <p class="a-empty"><?= e(__('Nessun messaggio da leggere.', 'lavolta')) ?></p>
<?php else : ?>
    <ul class="a-today-list">
<?php foreach ($messages as $m) : ?>
<?php
    $text = trim((string) $m['message']);
    $excerpt = mb_strlen($text) > 90 ? rtrim(mb_substr($text, 0, 90)) . '…' : $text;
?>
        <li>
            <p><a class="a-row-link" href="<?= admin_link('messaggi', ['id' => (int) $m['id']]) ?>"><?= e($m['first_name'] . ' ' . $m['last_name']) ?></a> · <span class="a-sub" title="<?= e(Labels::dateTime($m['created_at'])) ?>"><?= e(Labels::ago($m['created_at'])) ?></span></p>
            <p class="a-sub"><?= e($excerpt === '' ? __('(nessun testo: chiede delle date)', 'lavolta') : $excerpt) ?></p>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
    <p><a href="<?= admin_link('messaggi') ?>"><?= e(sprintf(__('Vedi tutti i messaggi nuovi (%d)', 'lavolta'), $waiting['messages'])) ?></a></p>
</section>

<section class="a-card" aria-labelledby="oggi-movimenti">
    <h2 id="oggi-movimenti"><?= e(__('Arrivi e partenze', 'lavolta')) ?></h2>
<?php if ($movements === []) : ?>
    <p class="a-empty"><?= e(__('Nessun arrivo né partenza nei prossimi 7 giorni.', 'lavolta')) ?></p>
<?php else : ?>
<?php foreach ($days as $i => $day) : ?>
<?php if (isset($byDay[$day])) : ?>
    <h3><?= e($dayTitle($day, $i)) ?></h3>
    <ul class="a-today-list" data-day="<?= e($day) ?>">
<?php foreach ($byDay[$day] as $m) : ?>
        <li>
            <p><?php if ($m['kind'] === 'arrival') : ?><span class="badge badge-confirmed"><?= e(__('Arriva', 'lavolta')) ?></span><?php else : ?><span class="badge badge-skipped"><?= e(__('Parte', 'lavolta')) ?></span><?php endif; ?>
                <a class="a-row-link" href="<?= admin_link('prenotazioni', ['id' => (int) $m['id']]) ?>"><?= e($m['guest_name']) ?></a> · <?= e($m['apartment_name']) ?></p>
            <p class="a-sub"><?= e(Labels::people((int) $m['adults'], (int) $m['children'], (int) $m['pets']) . ' · ' . Labels::nights($m['check_in'], $m['check_out']) . ' · ' . Labels::stayRange($m['check_in'], $m['check_out'])) ?></p>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php endforeach; ?>
<?php endif; ?>
</section>

<section class="a-card" aria-labelledby="oggi-stanotte">
    <h2 id="oggi-stanotte"><?= e(__('Stanotte', 'lavolta')) ?></h2>
    <p><strong><?= e(sprintf(_n('%1$d appartamento occupato su %2$d', '%1$d appartamenti occupati su %2$d', $occupied, 'lavolta'), $occupied, count($tonight))) ?></strong><?php if ($closed > 0) : ?> · <?= e(sprintf(_n('%d chiuso', '%d chiusi', $closed, 'lavolta'), $closed)) ?><?php endif; ?></p>
    <ul>
<?php foreach ($tonight as $a) : ?>
        <li><?= e($a['name']) ?>: <?php if ($a['booking_id'] !== null) : ?><a href="<?= admin_link('prenotazioni', ['id' => $a['booking_id']]) ?>"><?= e((string) $a['guest_name']) ?></a><?php elseif ($a['closed']) : ?><?= e(__('chiuso', 'lavolta')) ?><?php else : ?><span class="muted"><?= e(__('libero', 'lavolta')) ?></span><?php endif; ?></li>
<?php endforeach; ?>
    </ul>
    <p><a href="<?= admin_link('calendario', ['mese' => substr($today, 0, 7)]) ?>"><?= e(__('Apri il calendario del mese', 'lavolta')) ?></a></p>
</section>
</div>

<h2><?= e(__('Azioni rapide', 'lavolta')) ?></h2>
<p class="actions">
    <a class="button" href="<?= admin_link('prenotazioni', ['view' => 'nuova']) ?>"><?= e(__('Nuova prenotazione manuale', 'lavolta')) ?></a>
    <a class="button button-secondary" href="<?= admin_link('blocchi') ?>"><?= e(__('Chiudi delle date', 'lavolta')) ?></a>
    <a class="button button-secondary" href="<?= admin_link('calendario') ?>"><?= e(__('Apri il calendario', 'lavolta')) ?></a>
<?php if (Menu::has('simulatore')) : ?>
    <a class="button button-secondary" href="<?= admin_link('simulatore') ?>"><?= e(__('Prova un prezzo', 'lavolta')) ?></a>
<?php endif; ?>
</p>

<p class="hint a-figures">
    <a href="<?= admin_link('prenotazioni') ?>"><?= e(sprintf(__('Prenotazioni in arrivo e in corso: %d', 'lavolta'), $future['upcoming'])) ?></a>
    · <a href="<?= admin_link('blocchi') ?>"><?= e(sprintf(__('Date chiuse da oggi in poi: %d', 'lavolta'), $future['blocks'])) ?></a>
    · <?= e(sprintf(__('Accessi falliti nelle ultime 24 ore: %d', 'lavolta'), $failedLogins)) ?>
</p>
