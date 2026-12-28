<?php
/**
 * Step 3: what the guest writes. It is sent to the summary with the chosen stay, in a posted form.
 *
 * @var array<string, string> $values
 * @var array<string, string> $errors messages by field
 * @var string $name the chosen apartment
 * @var string $from
 * @var string $to
 * @var string $nights
 * @var string $backUrl
 * @var array<string, string> $hidden dates, people and apartment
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

// name => type, autocomplete, maximum length
$fields = [
    ['first_name' => ['text', 'given-name', 100], 'last_name' => ['text', 'family-name', 100]],
    ['email' => ['email', 'email', 254], 'phone' => ['tel', 'tel', 40]],
];
?>
<?php part('request/_steps', ['step' => 3]); ?>
<p class="stay-summary"><strong><?= e($name) ?></strong> — <?= e($from) ?> → <?= e($to) ?> (<?= e($nights) ?>) <a href="<?= e($backUrl) ?>"><?= e(t('form.back')) ?></a></p>
<?php part('request/_errors', ['errors' => $errors]); ?>
<p class="hint"><?= e(t('form.required_except_notes')) ?></p>
<form class="panel" method="post" action="<?= e(lurl('request.summary')) ?>" novalidate>
    <input type="hidden" name="_form" value="<?= e($token) ?>">
<?php foreach ($hidden as $field => $value): ?>
    <input type="hidden" name="<?= e($field) ?>" value="<?= e($value) ?>">
<?php endforeach; ?>
    <div class="hp" aria-hidden="true">
        <label for="f-<?= e($honeypot) ?>"><?= e(t('form.honeypot')) ?></label>
        <input type="text" id="f-<?= e($honeypot) ?>" name="<?= e($honeypot) ?>" value="" tabindex="-1" autocomplete="off">
    </div>
<?php foreach ($fields as $row): ?>
    <div class="field-row">
<?php foreach ($row as $field => [$type, $autocomplete, $length]): ?>
        <div class="field">
            <label for="f-<?= e($field) ?>"><?= e(t('form.' . $field)) ?></label>
            <input type="<?= e($type) ?>" id="f-<?= e($field) ?>" name="<?= e($field) ?>" value="<?= e($values[$field]) ?>" maxlength="<?= (int) $length ?>" autocomplete="<?= e($autocomplete) ?>" required<?= invalid_attrs($errors, $field) ?>>
            <?= field_error($errors, $field) ?>
        </div>
<?php endforeach; ?>
    </div>
<?php endforeach; ?>
    <div class="field">
        <label for="f-notes"><?= e(t('form.notes')) ?></label>
        <textarea id="f-notes" name="notes" rows="4" maxlength="2000"<?= invalid_attrs($errors, 'notes') ?>><?= e($values['notes']) ?></textarea>
        <?= field_error($errors, 'notes') ?>
    </div>
    <button type="submit" class="button"><?= e(t('form.continue')) ?></button>
</form>
