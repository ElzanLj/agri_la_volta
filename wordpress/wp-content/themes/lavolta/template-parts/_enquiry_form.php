<?php
/**
 * The form "Scriveteci". It works without scripts: dates and selects are plain fields; the script only adds the
 * calendar and the counters that write into them.
 *
 * @var array<string, mixed> $form see LaVolta\Wp\Front\Enquiry::form()
 */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\field_error;
use function LaVolta\Wp\Front\invalid_attrs;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

['values' => $values, 'errors' => $errors] = $form;
// name => type, autocomplete, maximum length, required
$people = [
    'first_name' => ['text', 'given-name', 100, true],
    'last_name' => ['text', 'family-name', 100, true],
    'email' => ['email', 'email', 254, true],
    'phone' => ['tel', 'tel', 40, true],
    'city' => ['text', 'address-level2', 100, false],
    'country' => ['text', 'country-name', 100, false],
];
$ids = array_map(static fn (string $field): string => 'm-' . $field, array_keys($errors));
$consent = t('form.privacy_before');
?>
<?php if ($errors !== []): ?>
<div class="alert-error" role="alert" id="m-errors">
    <p><strong><?= e(t('flow.errors_intro')) ?></strong></p>
    <ul>
<?php foreach ($errors as $field => $message): ?>
        <li><?php if ($field !== 'form'): ?><a href="#m-<?= e($field) ?>"><?= e($message) ?></a><?php else: ?><?= e($message) ?><?php endif; ?></li>
<?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>
<form class="enquiry" method="post" action="<?= e($form['action']) ?>" novalidate>
    <input type="hidden" name="_form" value="<?= e($form['token']) ?>">
    <div class="hp" aria-hidden="true">
        <label for="m-<?= e($form['honeypot']) ?>"><?= e(t('form.honeypot')) ?></label>
        <input type="text" id="m-<?= e($form['honeypot']) ?>" name="<?= e($form['honeypot']) ?>" value="" tabindex="-1" autocomplete="off">
    </div>
    <div class="field-grid">
<?php foreach ($people as $field => [$type, $autocomplete, $length, $required]): ?>
        <div class="field">
            <label for="m-<?= e($field) ?>"><?= e(t('form.' . $field)) ?><?php if (!$required): ?> <i><?= e(t('form.optional')) ?></i><?php endif; ?></label>
            <input type="<?= e($type) ?>" id="m-<?= e($field) ?>" name="<?= e($field) ?>" value="<?= e($values[$field]) ?>" maxlength="<?= (int) $length ?>" autocomplete="<?= e($autocomplete) ?>"<?= $required ? ' required' : '' ?><?= invalid_attrs($errors, $field) ?>>
            <?= field_error($errors, $field) ?>
        </div>
<?php endforeach; ?>
    </div>
    <fieldset class="stay" data-stay>
        <legend><?= e(t('form.your_stay')) ?></legend>
        <p><?= e(t('form.your_stay_hint')) ?></p>
        <div class="field-row" data-dates data-label="<?= e(t('calendar.label')) ?>" data-previous="<?= e(t('calendar.previous')) ?>" data-following="<?= e(t('calendar.next')) ?>">
<?php foreach (['check_in', 'check_out'] as $name): ?>
            <div class="field">
                <label for="m-<?= e($name) ?>"><?= e(t('form.' . $name)) ?></label>
                <input type="date" id="m-<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($values[$name]) ?>" min="<?= e(ViewData::today()) ?>" autocomplete="off"<?= invalid_attrs($errors, $name) ?>>
                <?= field_error($errors, $name) ?>
            </div>
<?php endforeach; ?>
        </div>
        <div class="field-row">
<?php foreach (['adults' => [1, 20], 'children' => [0, 10], 'pets' => [0, 5]] as $name => [$min, $max]): ?>
            <div class="field" data-counter>
                <label for="m-<?= e($name) ?>"><?= e(t('form.' . $name)) ?></label>
                <select id="m-<?= e($name) ?>" name="<?= e($name) ?>"<?= invalid_attrs($errors, $name) ?>>
<?php for ($i = $min; $i <= $max; $i++): ?>
                    <option<?= (string) $i === $values[$name] ? ' selected' : '' ?>><?= (int) $i ?></option>
<?php endfor; ?>
                </select>
                <?= field_error($errors, $name) ?>
            </div>
<?php endforeach; ?>
        </div>
        <div class="field" data-ages>
            <label for="m-children_ages"><?= e(t('form.children_ages')) ?> <i><?= e(t('form.optional')) ?></i></label>
            <input type="text" id="m-children_ages" name="children_ages" value="<?= e($values['children_ages']) ?>" maxlength="80" placeholder="<?= e(t('form.children_ages_example')) ?>" autocomplete="off"<?= invalid_attrs($errors, 'children_ages') ?>>
            <?= field_error($errors, 'children_ages') ?>
        </div>
        <fieldset class="choices" id="m-apartment">
            <legend><?= e(t('form.apartment')) ?></legend>
            <label for="m-apartment-none"><input type="radio" id="m-apartment-none" name="apartment" value=""<?= $values['apartment'] === '' ? ' checked' : '' ?>> <span><?= e(t('form.apartment_unsure')) ?></span></label>
<?php foreach ($form['apartments'] as $apartment): ?>
            <label for="m-apartment-<?= e($apartment['slug']) ?>" class="card-<?= e($apartment['slug']) ?>"><input type="radio" id="m-apartment-<?= e($apartment['slug']) ?>" name="apartment" value="<?= e($apartment['slug']) ?>"<?= $values['apartment'] === $apartment['slug'] ? ' checked' : '' ?><?= $apartment['disabled'] ? ' disabled' : '' ?>> <span><?= e($apartment['name']) ?></span></label>
<?php endforeach; ?>
            <?= field_error($errors, 'apartment') ?>
<?php if ($form['capacity'] !== null): ?>
            <p class="hint"><?= e(t('form.capacity', ['n' => (string) $form['capacity']])) ?></p>
<?php endif; ?>
        </fieldset>
    </fieldset>
    <div class="field">
        <label for="m-message"><?= e(t('form.message')) ?></label>
        <textarea id="m-message" name="message" rows="3" maxlength="2000"<?= invalid_attrs($errors, 'message') ?>><?= e($values['message']) ?></textarea>
        <?= field_error($errors, 'message') ?>
    </div>
    <div class="field">
        <div class="check">
            <input type="checkbox" id="m-privacy_accepted" name="privacy_accepted" value="1" required<?= invalid_attrs($errors, 'privacy_accepted') ?>>
            <label for="m-privacy_accepted"><?= e($consent) ?><?= str_ends_with($consent, '’') ? '' : ' ' ?><a href="<?= e(lurl('privacy')) ?>" target="_blank" rel="noopener"><?= e(t('form.privacy_link')) ?></a> <?= e(t('form.privacy_after')) ?></label>
        </div>
        <?= field_error($errors, 'privacy_accepted') ?>
    </div>
    <p class="muted"><?= e(t('flow.not_a_booking')) ?></p>
    <p class="actions">
        <button type="submit" class="button"><?= e(t('form.send_enquiry')) ?></button>
<?php if ($form['offerMessage']): ?>
        <button type="submit" class="button button-secondary" name="as_message" value="1"><?= e(t('form.send_message')) ?></button>
<?php endif; ?>
    </p>
</form>
