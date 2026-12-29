<?php
/**
 * Facts of an apartment. Only what the admin has filled in is shown.
 *
 * @var array<string, mixed> $apartment
 * @var bool|null $price false where the price is already shown
 */

use LaVolta\Domain\Money;
use LaVolta\Site\Locale;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$facts = [];
if ($apartment['max_guests'] !== null) {
    $facts[] = t('fact.guests', ['n' => (string) (int) $apartment['max_guests']]);
}
if ($apartment['bedrooms'] !== null) {
    $facts[] = t((int) $apartment['bedrooms'] === 1 ? 'fact.bedroom' : 'fact.bedrooms', ['n' => (string) (int) $apartment['bedrooms']]);
}
if ($apartment['beds'] !== null) {
    $facts[] = t((int) $apartment['beds'] === 1 ? 'fact.bed' : 'fact.beds', ['n' => (string) (int) $apartment['beds']]);
}
if ((string) ($apartment['floor'] ?? '') !== '') {
    $facts[] = t('fact.floor', ['floor' => (string) $apartment['floor']]);
}
if ($apartment['step_free'] !== null) {
    $facts[] = t((int) $apartment['step_free'] === 1 ? 'fact.step_free' : 'fact.not_step_free');
}
// The lowest price of the price list wins; an apartment without one keeps the indicative price written by the owner.
if (($price ?? true) && ($apartment['price_cents'] ?? null) !== null) {
    $facts[] = t('apartments.from', ['price' => Money::format((int) $apartment['price_cents'], Locale::current())]);
} elseif (($price ?? true) && $apartment['indicative_price_cents'] !== null) {
    $facts[] = t('fact.price_from', ['price' => Money::format((int) $apartment['indicative_price_cents'], Locale::current())]);
}
?>
<?php if ($facts !== []): ?>
<ul class="facts">
<?php foreach ($facts as $fact): ?>
    <li><?= e($fact) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
