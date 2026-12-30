<?php
/**
 * @var array<string, string> $values
 * @var array<string, string> $errors messages by field
 * @var array{dateNote: ?string, rows: list<array<string, mixed>>}|null $result
 * @var \LaVolta\Domain\StayDates|null $stay
 */

use LaVolta\Admin\ErrorMessages;
use LaVolta\Admin\Labels;
use LaVolta\Site\Text;
use LaVolta\Wp\Admin\AdminUrl;

use function LaVolta\Wp\Admin\e;
use function LaVolta\Wp\Admin\field_error;
use function LaVolta\Wp\Admin\invalid_attrs;
use function LaVolta\Wp\Admin\old;

defined('ABSPATH') || exit;

$problemText = static function (array $problem, array $conflicts): string {
    return match ($problem['code']) {
        'online_requests_off' => __('Non accetta richieste dal sito (si prenota per telefono o email).', 'lavolta'),
        'not_available' => sprintf(__('Date occupate: %s.', 'lavolta'), implode('; ', array_map(static fn (array $c): string => sprintf(
            $c['type'] === 'booking' ? __('prenotazione n. %1$s dal %2$s al %3$s', 'lavolta') : __('blocco n. %1$s dal %2$s al %3$s', 'lavolta'),
            $c['id'],
            Labels::date($c['start_date']),
            Labels::date($c['end_date']),
        ), $conflicts))),
        default => Text::get('err.' . $problem['code'], 'it', array_map('strval', $problem['context'])),
    };
};
?>
<p class="a-why"><strong><?= e(__('A cosa serve:', 'lavolta')) ?></strong> <?= e(__('scrivi le date e le persone e vedi, per ogni appartamento, che cosa direbbe il sito a un cliente: se si può chiedere e quanto costerebbe, voce per voce. Non salva nulla: serve a controllare il listino e a rispondere al telefono.', 'lavolta')) ?></p>

<?php if ($errors !== []) : ?>
<p class="alert alert-error" role="alert"><?= e(__('Controlla i campi evidenziati.', 'lavolta')) ?></p>
<?php endif; ?>

<form method="get" action="<?= esc_url(admin_url('admin.php')) ?>" class="filters">
    <input type="hidden" name="page" value="<?= e(AdminUrl::slug('simulatore')) ?>">
    <div class="field">
        <label for="check_in"><?= e(__('Arrivo', 'lavolta')) ?></label>
        <input type="date" id="check_in" name="check_in" value="<?= e(old($values, 'check_in')) ?>" required<?= invalid_attrs($errors, 'check_in', 'err-check_in') ?>>
        <?= field_error($errors, 'check_in', 'err-check_in') ?>
    </div>
    <div class="field">
        <label for="check_out"><?= e(__('Partenza', 'lavolta')) ?></label>
        <input type="date" id="check_out" name="check_out" value="<?= e(old($values, 'check_out')) ?>" required<?= invalid_attrs($errors, 'check_out', 'err-check_out') ?>>
        <?= field_error($errors, 'check_out', 'err-check_out') ?>
    </div>
    <div class="field">
        <label for="adults"><?= e(__('Adulti', 'lavolta')) ?></label>
        <input type="number" id="adults" name="adults" min="1" max="20" value="<?= e(old($values, 'adults') === '' ? '2' : old($values, 'adults')) ?>"<?= invalid_attrs($errors, 'adults', 'err-adults') ?>>
        <?= field_error($errors, 'adults', 'err-adults') ?>
    </div>
    <div class="field">
        <label for="children"><?= e(__('Bambini', 'lavolta')) ?></label>
        <input type="number" id="children" name="children" min="0" max="20" value="<?= e(old($values, 'children') === '' ? '0' : old($values, 'children')) ?>"<?= invalid_attrs($errors, 'children', 'err-children') ?>>
        <?= field_error($errors, 'children', 'err-children') ?>
    </div>
    <div class="field">
        <label for="pets"><?= e(__('Animali', 'lavolta')) ?></label>
        <input type="number" id="pets" name="pets" min="0" max="10" value="<?= e(old($values, 'pets') === '' ? '0' : old($values, 'pets')) ?>"<?= invalid_attrs($errors, 'pets', 'err-pets') ?>>
        <?= field_error($errors, 'pets', 'err-pets') ?>
    </div>
    <div class="field"><button type="submit" class="button"><?= e(__('Calcola il prezzo', 'lavolta')) ?></button></div>
</form>

<?php if ($result !== null && $stay !== null) : ?>
<?php if ($result['dateNote'] !== null) : ?>
<p class="lv-notice" role="note"><?= e(sprintf(__('Dal sito questa richiesta non si potrebbe fare: %s Il prezzo è calcolato lo stesso.', 'lavolta'), ErrorMessages::forCode($result['dateNote']))) ?></p>
<?php endif; ?>
<h2><?= e(sprintf(__('Dal %1$s al %2$s (%3$s notti)', 'lavolta'), Labels::date($stay->checkIn), Labels::date($stay->checkOut), (string) $stay->nights())) ?></h2>
<?php foreach ($result['rows'] as $row) : ?>
<?php
$apartment = $row['apartment'];
$summary = $row['quote']->summary('it');
$ok = $row['problems'] === [];
?>
<section class="a-card" aria-labelledby="sim-<?= e((string) $apartment['id']) ?>">
    <h3 id="sim-<?= e((string) $apartment['id']) ?>"><?= e((string) $apartment['name']) ?> <span class="badge <?= $ok ? 'badge-confirmed' : 'badge-rejected' ?>"><?= e($ok ? __('si può chiedere', 'lavolta') : __('non si può chiedere', 'lavolta')) ?></span></h3>
<?php if (!$ok) : ?>
    <ul>
<?php foreach ($row['problems'] as $problem) : ?>
        <li><?= e($problemText($problem, $row['conflicts'])) ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($summary['lines'] !== []) : ?>
    <div class="table-wrap">
    <table>
        <caption class="visually-hidden"><?= e(sprintf(__('Prezzo di %s', 'lavolta'), (string) $apartment['name'])) ?></caption>
        <thead><tr><th scope="col"><?= e(__('Voce', 'lavolta')) ?></th><th scope="col"><?= e(__('Calcolo', 'lavolta')) ?></th><th scope="col"><?= e(__('Importo', 'lavolta')) ?></th></tr></thead>
        <tbody>
<?php foreach ($summary['lines'] as $line) : ?>
            <tr><td><?= e($line['label']) ?></td><td><?= e($line['detail']) ?></td><td><?= e($line['amount']) ?></td></tr>
<?php endforeach; ?>
        </tbody>
        <tfoot><tr><th scope="row" colspan="2"><?= e(__('Totale', 'lavolta')) ?></th><td><strong><?= e($summary['total'] ?? __('da confermare', 'lavolta')) ?></strong></td></tr></tfoot>
    </table>
    </div>
<?php endif; ?>
<?php if ($summary['total'] === null) : ?>
    <p><strong><?= e((string) ($summary['note'] ?? __('Il listino non copre tutte le notti', 'lavolta'))) ?></strong><?= e(__(': il cliente vedrebbe «il gestore ti indicherà il prezzo nella risposta».', 'lavolta')) ?></p>
<?php endif; ?>
</section>
<?php endforeach; ?>
<?php endif; ?>
