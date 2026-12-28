<?php
/**
 * Step 4: what will be sent, with the price computed by the server, and the consent.
 *
 * @var array<string, string> $errors messages by field
 * @var string $name the chosen apartment
 * @var string $from
 * @var string $to
 * @var string $nights
 * @var string $guests
 * @var array<string, string> $values
 * @var array{lines: list<array{label: string, detail: string, amount: string}>, total: ?string, note: ?string} $quote
 * @var string $conditions cancellation and payment conditions in this language ("" = none written)
 * @var string $taxNote the note about the tourist tax ("" = none written)
 * @var array<string, string> $hidden everything the guest chose and wrote
 * @var string $token
 * @var string $honeypot
 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\field_error;
use function LaVolta\Wp\Front\invalid_attrs;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$consentStart = t('form.privacy_before');
?>
<?php part('request/_steps', ['step' => 4]); ?>
<?php part('request/_errors', ['errors' => $errors]); ?>
<div class="panel">
    <table class="summary-table">
        <tbody>
            <tr><th scope="row"><?= e(t('summary.apartment')) ?></th><td><?= e($name) ?></td></tr>
            <tr><th scope="row"><?= e(t('summary.dates')) ?></th><td><?= e($from) ?> → <?= e($to) ?> (<?= e($nights) ?>)</td></tr>
            <tr><th scope="row"><?= e(t('form.guests')) ?></th><td><?= e($guests) ?></td></tr>
            <tr><th scope="row"><?= e(t('summary.contact')) ?></th><td><?= e($values['first_name'] . ' ' . $values['last_name']) ?><br><?= e($values['email']) ?><br><?= e($values['phone']) ?></td></tr>
<?php if ($values['notes'] !== ''): ?>
            <tr><th scope="row"><?= e(t('form.notes')) ?></th><td><?= nl2br(e($values['notes'])) ?></td></tr>
<?php endif; ?>
        </tbody>
    </table>

    <h2><?= e(t('summary.price')) ?></h2>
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
    <p class="muted"><?= e(t('flow.price_note')) ?></p>
<?php if ($conditions !== '' || $taxNote !== ''): ?>
    <div class="notice">
<?php if ($conditions !== ''): ?>
        <h2><?= e(t('summary.conditions')) ?></h2>
        <p><?= nl2br(e($conditions)) ?></p>
<?php endif; ?>
<?php if ($taxNote !== ''): ?>
        <p><?= e($taxNote) ?></p>
<?php endif; ?>
    </div>
<?php endif; ?>

    <form method="post" action="<?= e(lurl('request.submit')) ?>" novalidate>
        <input type="hidden" name="_form" value="<?= e($token) ?>">
<?php foreach ($hidden as $field => $value): ?>
        <input type="hidden" name="<?= e($field) ?>" value="<?= e($value) ?>">
<?php endforeach; ?>
        <div class="hp" aria-hidden="true">
            <label for="f-<?= e($honeypot) ?>"><?= e(t('form.honeypot')) ?></label>
            <input type="text" id="f-<?= e($honeypot) ?>" name="<?= e($honeypot) ?>" value="" tabindex="-1" autocomplete="off">
        </div>
        <div class="field">
            <div class="check">
                <input type="checkbox" id="f-privacy_accepted" name="privacy_accepted" value="1" required<?= invalid_attrs($errors, 'privacy_accepted') ?>>
                <label for="f-privacy_accepted"><?= e($consentStart) ?><?= str_ends_with($consentStart, '’') ? '' : ' ' ?><a href="<?= e(lurl('privacy')) ?>" target="_blank" rel="noopener"><?= e(t('form.privacy_link')) ?></a> <?= e(t('form.privacy_after')) ?></label>
            </div>
            <?= field_error($errors, 'privacy_accepted') ?>
        </div>
        <p class="muted"><?= e(t('flow.not_a_booking')) ?></p>
        <p class="actions">
            <button type="submit" class="button"><?= e(t('form.send')) ?></button>
            <button type="submit" class="button button-secondary" form="f-edit"><?= e(t('form.edit_data')) ?></button>
        </p>
    </form>
    <?php /* Outside the form above: the button "edit" belongs to this one. */ ?>
    <form id="f-edit" method="post" action="<?= e(lurl('request.details')) ?>">
<?php foreach ($hidden as $field => $value): ?>
        <input type="hidden" name="<?= e($field) ?>" value="<?= e($value) ?>">
<?php endforeach; ?>
    </form>
</div>
