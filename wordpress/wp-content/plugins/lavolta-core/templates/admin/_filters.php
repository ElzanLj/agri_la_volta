<?php
/**
 * Filter form (GET: it changes nothing, so it needs no nonce).
 *
 * @var string $page slug of the page
 * @var \LaVolta\Repository\ListFilters $filters
 * @var array<string, string>|null $statuses value => label
 * @var list<array<string, mixed>>|null $apartments
 * @var array<string, string>|null $entities
 * @var bool|null $withOrigin
 * @var bool|null $withPeriod
 */

use LaVolta\Admin\Labels;

use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;
$statuses = $statuses ?? null;
$apartments = $apartments ?? null;
$entities = $entities ?? null;
$withOrigin = $withOrigin ?? false;
$withPeriod = $withPeriod ?? true;
?>
<?php if ($filters->errors !== []) : ?>
<div class="alert alert-error" role="alert">
    <p><?= e(__('Filtri non validi:', 'lavolta')) ?></p>
    <ul>
<?php foreach ($filters->errors as $field => $message) : ?>
        <li><?= e($field) ?>: <?= e($message) ?></li>
<?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<form method="get" action="<?= esc_url(admin_url('admin.php')) ?>" class="filters">
    <input type="hidden" name="page" value="<?= e($page) ?>">
<?php if ($statuses !== null) : ?>
    <div class="field">
        <label for="f-stato"><?= e(__('Stato', 'lavolta')) ?></label>
        <select id="f-stato" name="stato">
            <option value=""><?= e(__('Tutti', 'lavolta')) ?></option>
<?php foreach ($statuses as $value => $label) : ?>
            <option value="<?= e($value) ?>"<?= $filters->status === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
    </div>
<?php endif; ?>
<?php if ($apartments !== null) : ?>
    <div class="field">
        <label for="f-appartamento"><?= e(__('Appartamento', 'lavolta')) ?></label>
        <select id="f-appartamento" name="appartamento">
            <option value=""><?= e(__('Tutti', 'lavolta')) ?></option>
<?php foreach ($apartments as $a) : ?>
            <option value="<?= e((string) $a['id']) ?>"<?= $filters->apartmentId === (int) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option>
<?php endforeach; ?>
        </select>
    </div>
<?php endif; ?>
<?php if ($withOrigin) : ?>
    <div class="field">
        <label for="f-origine"><?= e(__('Origine', 'lavolta')) ?></label>
        <select id="f-origine" name="origine">
            <option value=""><?= e(__('Tutte', 'lavolta')) ?></option>
<?php foreach (Labels::ORIGINS as $value => $label) : ?>
            <option value="<?= e($value) ?>"<?= $filters->origin === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
    </div>
<?php endif; ?>
<?php if ($entities !== null) : ?>
    <div class="field">
        <label for="f-tipo"><?= e(__('Tipo', 'lavolta')) ?></label>
        <select id="f-tipo" name="tipo">
            <option value=""><?= e(__('Tutti', 'lavolta')) ?></option>
<?php foreach ($entities as $value => $label) : ?>
            <option value="<?= e($value) ?>"<?= $filters->entity === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
    </div>
<?php endif; ?>
<?php if ($withPeriod) : ?>
    <div class="field">
        <label for="f-dal"><?= e(__('Soggiorni dal', 'lavolta')) ?></label>
        <input type="date" id="f-dal" name="dal" value="<?= e((string) $filters->from) ?>">
    </div>
    <div class="field">
        <label for="f-al"><?= e(__('al (escluso)', 'lavolta')) ?></label>
        <input type="date" id="f-al" name="al" value="<?= e((string) $filters->to) ?>">
    </div>
<?php endif; ?>
    <div class="field">
        <button type="submit" class="button"><?= e(__('Filtra', 'lavolta')) ?></button>
    </div>
</form>
