<?php
/**
 * The stay and the apartment chosen, with the price computed by the server and the conditions.
 *
 * @var string $name
 * @var string $from
 * @var string $to
 * @var string $nights
 * @var string $guests
 * @var array{lines: list<array{label: string, detail: string, amount: string}>, total: ?string, note: ?string} $quote
 * @var string $conditions cancellation and payment conditions in this language ("" = none written)
 * @var string $taxNote the note about the tourist tax ("" = none written)
 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<section class="panel chosen" aria-labelledby="t-scelta">
    <h2 id="t-scelta"><?= e(t('flow.summary.title')) ?></h2>
    <table class="summary-table">
        <tbody>
            <tr><th scope="row"><?= e(t('summary.apartment')) ?></th><td><?= e($name) ?></td></tr>
            <tr><th scope="row"><?= e(t('summary.dates')) ?></th><td><?= e($from) ?> → <?= e($to) ?> (<?= e($nights) ?>)</td></tr>
            <tr><th scope="row"><?= e(t('form.guests')) ?></th><td><?= e($guests) ?></td></tr>
        </tbody>
    </table>
<?php if ($quote['lines'] !== []): ?>
    <div class="table-wrap">
        <table>
            <caption class="visually-hidden"><?= e(t('summary.price')) ?></caption>
            <tbody>
<?php foreach ($quote['lines'] as $line): ?>
                <tr><th scope="row"><?= e($line['label']) ?><br><span class="muted"><?= e($line['detail']) ?></span></th><td><?= e($line['amount']) ?></td></tr>
<?php endforeach; ?>
            </tbody>
<?php if ($quote['total'] !== null): ?>
            <tfoot><tr><th scope="row"><?= e(t('summary.total')) ?></th><td><strong><?= e($quote['total']) ?></strong></td></tr></tfoot>
<?php endif; ?>
        </table>
    </div>
<?php endif; ?>
<?php if ($quote['total'] === null): ?>
    <p><strong><?= e((string) $quote['note']) ?></strong> — <?= e(t('summary.unquoted')) ?></p>
<?php endif; ?>
<?php if ($conditions !== ''): ?>
    <h3><?= e(t('summary.conditions')) ?></h3>
    <p><?= nl2br(e($conditions)) ?></p>
<?php endif; ?>
<?php if ($taxNote !== ''): ?>
    <p><?= e($taxNote) ?></p>
<?php endif; ?>
</section>
