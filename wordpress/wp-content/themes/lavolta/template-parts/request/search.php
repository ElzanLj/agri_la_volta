<?php
/**
 * Step 1: dates and guests.
 *
 * @var array<string, string> $values
 * @var array<string, string> $errors messages by field
 * @var string $today
 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\field_error;
use function LaVolta\Wp\Front\invalid_attrs;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<p class="muted"><?= e(t('request.intro')) ?></p>
<?php part('request/_steps', ['step' => 1]); ?>
<?php part('request/_errors', ['errors' => $errors]); ?>
<p class="hint"><?= e(t('form.required_all')) ?></p>
<form class="panel" method="get" action="<?= e(lurl('request.apartments')) ?>" novalidate>
    <div class="field-row">
<?php foreach (['check_in', 'check_out'] as $name): ?>
        <div class="field">
            <label for="f-<?= e($name) ?>"><?= e(t('form.' . $name)) ?></label>
            <input type="date" id="f-<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($values[$name]) ?>" min="<?= e($today) ?>" required autocomplete="off"<?= invalid_attrs($errors, $name) ?>>
            <?= field_error($errors, $name) ?>
        </div>
<?php endforeach; ?>
    </div>
    <fieldset>
        <legend><?= e(t('form.guests')) ?></legend>
        <div class="field-row">
            <div class="field">
                <label for="f-adults"><?= e(t('form.adults')) ?></label>
                <input type="number" id="f-adults" name="adults" value="<?= e($values['adults']) ?>" min="1" max="20" inputmode="numeric" required<?= invalid_attrs($errors, 'adults') ?>>
                <?= field_error($errors, 'adults') ?>
            </div>
            <div class="field">
                <label for="f-children"><?= e(t('form.children')) ?></label>
                <input type="number" id="f-children" name="children" value="<?= e($values['children']) ?>" min="0" max="20" inputmode="numeric" placeholder="0"<?= invalid_attrs($errors, 'children') ?>>
                <?= field_error($errors, 'children') ?>
            </div>
            <div class="field">
                <label for="f-pets"><?= e(t('form.pets')) ?></label>
                <input type="number" id="f-pets" name="pets" value="<?= e($values['pets']) ?>" min="0" max="10" inputmode="numeric" placeholder="0"<?= invalid_attrs($errors, 'pets') ?>>
                <?= field_error($errors, 'pets') ?>
            </div>
        </div>
    </fieldset>
    <button type="submit" class="button"><?= e(t('form.search')) ?></button>
</form>
