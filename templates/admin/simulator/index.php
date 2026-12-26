<?php
/**
 * @var array<string, string> $values
 * @var array<string, string> $errors messages by field
 * @var array{dateNote: ?string, rows: list<array<string, mixed>>}|null $result
 * @var bool $searched
 * @var \App\Domain\StayDates|null $stay
 */

use App\Http\Admin\ErrorMessages;
use App\Http\Admin\Labels;
use App\Site\Text;

$stay = $stay ?? null;
$problemText = static function (array $problem, array $conflicts): string {
    return match ($problem['code']) {
        'online_requests_off' => 'Non accetta richieste dal sito (si prenota per telefono o email).',
        'not_available' => 'Date occupate: ' . implode('; ', array_map(static fn (array $c): string => ($c['type'] === 'booking' ? 'prenotazione n. ' : 'blocco n. ') . $c['id'] . ' dal ' . Labels::date($c['start_date']) . ' al ' . Labels::date($c['end_date']), $conflicts)) . '.',
        default => Text::get('err.' . $problem['code'], 'it', array_map('strval', $problem['context'])),
    };
};
?>
<h1>Simulatore prezzi</h1>
<p class="a-why"><strong>A cosa serve:</strong> scrivi le date e le persone e vedi, per ogni appartamento, che cosa direbbe il sito a un cliente: se si può chiedere e quanto costerebbe, voce per voce. Non salva nulla: serve a controllare il listino e a rispondere al telefono.</p>

<?php if ($errors !== []): ?>
<p class="alert alert-error" role="alert">Controlla i campi evidenziati.</p>
<?php endif; ?>

<form method="get" action="<?= e(url('/admin/simulatore')) ?>" class="filters">
    <div class="field">
        <label for="check_in">Arrivo</label>
        <input type="date" id="check_in" name="check_in" value="<?= e(old($values, 'check_in')) ?>" required<?= invalid_attrs($errors, 'check_in', 'err-check_in') ?>>
        <?= field_error($errors, 'check_in', 'err-check_in') ?>
    </div>
    <div class="field">
        <label for="check_out">Partenza</label>
        <input type="date" id="check_out" name="check_out" value="<?= e(old($values, 'check_out')) ?>" required<?= invalid_attrs($errors, 'check_out', 'err-check_out') ?>>
        <?= field_error($errors, 'check_out', 'err-check_out') ?>
    </div>
    <div class="field">
        <label for="adults">Adulti</label>
        <input type="number" id="adults" name="adults" min="1" max="20" value="<?= e(old($values, 'adults', '2')) ?>"<?= invalid_attrs($errors, 'adults', 'err-adults') ?>>
        <?= field_error($errors, 'adults', 'err-adults') ?>
    </div>
    <div class="field">
        <label for="children">Bambini</label>
        <input type="number" id="children" name="children" min="0" max="20" value="<?= e(old($values, 'children', '0')) ?>"<?= invalid_attrs($errors, 'children', 'err-children') ?>>
        <?= field_error($errors, 'children', 'err-children') ?>
    </div>
    <div class="field">
        <label for="pets">Animali</label>
        <input type="number" id="pets" name="pets" min="0" max="10" value="<?= e(old($values, 'pets', '0')) ?>"<?= invalid_attrs($errors, 'pets', 'err-pets') ?>>
        <?= field_error($errors, 'pets', 'err-pets') ?>
    </div>
    <div class="field"><button type="submit" class="button">Simula</button></div>
</form>

<?php if ($result !== null && $stay !== null): ?>
<?php if ($result['dateNote'] !== null): ?>
<p class="notice" role="note">Dal sito questa richiesta non si potrebbe fare: <?= e(ErrorMessages::forCode($result["dateNote"])) ?> Il prezzo è calcolato lo stesso.</p>
<?php endif; ?>
<h2>Dal <?= e(Labels::date($stay->checkIn)) ?> al <?= e(Labels::date($stay->checkOut)) ?> (<?= e((string) $stay->nights()) ?> notti)</h2>
<?php foreach ($result['rows'] as $row): ?>
<?php $apartment = $row['apartment']; $summary = $row['quote']->summary('it'); $ok = $row['problems'] === []; ?>
<section class="a-card" aria-labelledby="sim-<?= e((string) $apartment['id']) ?>">
    <h3 id="sim-<?= e((string) $apartment['id']) ?>"><?= e((string) $apartment['name']) ?> <span class="badge <?= $ok ? 'badge-confirmed' : 'badge-rejected' ?>"><?= e($ok ? 'si può chiedere' : 'non si può chiedere') ?></span></h3>
<?php if (!$ok): ?>
    <ul>
<?php foreach ($row['problems'] as $problem): ?>
        <li><?= e($problemText($problem, $row['conflicts'])) ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($summary['lines'] !== []): ?>
    <div class="table-wrap">
    <table>
        <caption class="visually-hidden">Prezzo di <?= e((string) $apartment['name']) ?></caption>
        <thead><tr><th scope="col">Voce</th><th scope="col">Calcolo</th><th scope="col">Importo</th></tr></thead>
        <tbody>
<?php foreach ($summary['lines'] as $line): ?>
            <tr><td><?= e($line['label']) ?></td><td><?= e($line['detail']) ?></td><td><?= e($line['amount']) ?></td></tr>
<?php endforeach; ?>
        </tbody>
        <tfoot><tr><th scope="row" colspan="2">Totale</th><td><strong><?= e($summary['total'] ?? 'da confermare') ?></strong></td></tr></tfoot>
    </table>
    </div>
<?php endif; ?>
<?php if ($summary['total'] === null): ?>
    <p><strong><?= e((string) ($summary['note'] ?? 'Il listino non copre tutte le notti')) ?></strong>: il cliente vedrebbe «il gestore ti indicherà il prezzo nella risposta».</p>
<?php endif; ?>
</section>
<?php endforeach; ?>
<?php endif; ?>
