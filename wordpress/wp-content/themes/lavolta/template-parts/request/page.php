<?php
/**
 * The availability check on one page: dates and guests, the free apartments with their price, the detail of the one
 * chosen, then "Scriveteci" already filled in.
 *
 * @var array<string, string> $values dates, guests, apartment
 * @var array<string, string> $errors messages of the search, by field
 * @var string $today
 * @var ?array<string, mixed> $results null before a search
 * @var ?array<string, mixed> $chosen the detail of the apartment chosen
 * @var ?array<string, mixed> $enquiry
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
<?php if ($errors !== []): ?>
<?php part('request/_errors', ['errors' => $errors]); ?>
<?php endif; ?>
<form class="panel stay" method="get" action="<?= e(lurl('request')) ?>#risultati" novalidate data-stay data-search>
    <div class="field-row" data-dates data-label="<?= e(t('calendar.label')) ?>" data-previous="<?= e(t('calendar.previous')) ?>" data-following="<?= e(t('calendar.next')) ?>">
<?php foreach (['check_in', 'check_out'] as $name): ?>
        <div class="field">
            <label for="f-<?= e($name) ?>"><?= e(t('form.' . $name)) ?></label>
            <input type="date" id="f-<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($values[$name]) ?>" min="<?= e($today) ?>" required autocomplete="off"<?= invalid_attrs($errors, $name) ?>>
            <?= field_error($errors, $name) ?>
        </div>
<?php endforeach; ?>
    </div>
    <div class="field-row">
<?php foreach (['adults' => [1, 20], 'children' => [0, 10], 'pets' => [0, 5]] as $name => [$min, $max]): ?>
        <div class="field" data-counter>
            <label for="f-<?= e($name) ?>"><?= e(t('form.' . $name)) ?></label>
            <select id="f-<?= e($name) ?>" name="<?= e($name) ?>"<?= invalid_attrs($errors, $name) ?>>
<?php for ($i = $min; $i <= $max; $i++): ?>
                <option<?= (string) $i === $values[$name] ? ' selected' : '' ?>><?= (int) $i ?></option>
<?php endfor; ?>
            </select>
            <?= field_error($errors, $name) ?>
        </div>
<?php endforeach; ?>
    </div>
    <button type="submit" class="button"><?= e(t('form.search')) ?></button>
</form>
<?php if ($results !== null): ?>
<?php part('request/_results', $results); ?>
<?php endif; ?>
<?php if ($chosen !== null): ?>
<?php part('request/_chosen', $chosen); ?>
<?php endif; ?>
<?php if ($enquiry !== null): ?>
<?php part('_enquiry', ['enquiry' => $enquiry]); ?>
<?php endif; ?>
