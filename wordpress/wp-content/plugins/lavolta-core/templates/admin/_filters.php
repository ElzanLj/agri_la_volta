<?php
/**
 * Views and filters of a list (GET: they change nothing, so they need no nonce).
 *  - views: tabs that are links, each with its counter; the current one has aria-current="page";
 *  - «Altri filtri»: a <details>, open when one of them is set, with the line «Filtri attivi: …» and «Togli i filtri».
 * The form keeps the current view (hidden stato/periodo) and the tabs keep the other filters.
 *
 * @var string $page slug of the page ("lavolta-richieste")
 * @var \LaVolta\Repository\ListFilters $filters
 * @var list<array{label: string, count: ?int, args: array<string, string>}>|null $tabs
 * @var string|null $tabsLabel accessible name of the tabs
 * @var list<array<string, mixed>>|null $apartments
 * @var array<string, string>|null $entities
 * @var bool|null $withOrigin
 * @var bool|null $withPeriod the dates "dal"/"al"
 */

use LaVolta\Admin\Labels;
use LaVolta\Repository\ListFilters;

use function LaVolta\Wp\Admin\e;

defined('ABSPATH') || exit;
$tabs = $tabs ?? null;
$apartments = $apartments ?? null;
$entities = $entities ?? null;
$withOrigin = $withOrigin ?? false;
$withPeriod = $withPeriod ?? true;
/** @param array<string, string> $args */
$link = static fn (array $args): string => esc_url(admin_url('admin.php?' . http_build_query(['page' => $page] + $args)));

$view = $filters->viewParams();
// A list without a default view shows everything when the address has no status: that is the tab «Tutte».
$currentView = $view === [] ? ['stato' => ListFilters::ALL] : $view;
$other = $filters->otherParams();
$names = $apartments === null ? [] : array_column($apartments, 'name', 'id');
$active = array_values(array_filter([
    $filters->apartmentId === null ? '' : (string) ($names[$filters->apartmentId] ?? sprintf(__('appartamento %d', 'lavolta'), $filters->apartmentId)),
    $filters->origin === null ? '' : Labels::origin($filters->origin),
    $filters->entity === null ? '' : ($entities[$filters->entity] ?? $filters->entity),
    $filters->from === null ? '' : sprintf(__('dal %s', 'lavolta'), Labels::date($filters->from)),
    $filters->to === null ? '' : sprintf(__('al %s', 'lavolta'), Labels::date($filters->to)),
]));
$hasOther = $apartments !== null || $withOrigin || $entities !== null || $withPeriod;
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

<?php if ($tabs !== null) : ?>
<nav class="a-tabs" aria-label="<?= e($tabsLabel ?? __('Viste', 'lavolta')) ?>">
<?php foreach ($tabs as $tab) : ?>
<?php $current = $filters->isValid() && $tab['args'] === $currentView; ?>
    <a href="<?= $link($tab['args'] + $other) ?>"<?= $current ? ' aria-current="page"' : '' ?>><?= e($tab['label']) ?><?php if ($tab['count'] !== null) : ?> <span class="a-count">(<?= e((string) $tab['count']) ?>)</span><?php endif; ?></a>
<?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($hasOther) : ?>
<details class="a-more"<?= $active !== [] ? ' open' : '' ?>>
    <summary><?= e(__('Altri filtri', 'lavolta')) ?></summary>
<?php if ($active !== []) : ?>
    <p class="a-active"><?= e(__('Filtri attivi:', 'lavolta')) ?> <strong><?= e(implode(' · ', $active)) ?></strong> · <a href="<?= $link($view) ?>"><?= e(__('Togli i filtri', 'lavolta')) ?></a></p>
<?php endif; ?>
    <form method="get" action="<?= esc_url(admin_url('admin.php')) ?>" class="filters">
        <input type="hidden" name="page" value="<?= e($page) ?>">
<?php foreach ($view as $name => $value) : ?>
        <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
<?php endforeach; ?>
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
            <button type="submit" class="button button-secondary"><?= e(__('Applica i filtri', 'lavolta')) ?></button>
        </div>
    </form>
</details>
<?php endif; ?>
