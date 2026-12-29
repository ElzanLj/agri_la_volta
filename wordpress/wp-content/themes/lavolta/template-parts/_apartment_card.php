<?php
/**
 * Photograph, name, lowest price of the price list, short text and how to ask for one apartment.
 *
 * @var array<string, mixed> $apartment
 * @var int|null $level heading level of the name (2 or 3), so headings never skip a level
 * @var bool|null $eager the photograph of this card is the first picture of the page
 * @var bool|null $facts true to list the facts under the text
 */

use LaVolta\Domain\Money;
use LaVolta\Site\ImageSet;
use LaVolta\Site\Locale;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$level = (int) ($level ?? 3);
$lang = Locale::current();
$slug = (string) $apartment['slug'];
$name = (string) $apartment['name'];
$href = lurl('apartment', ['slug' => $slug]);
$photos = $apartment['photos'] ?? [];
?>
<?php if ($photos === []): ?>
<a class="house-photo" href="<?= e($href) ?>" tabindex="-1" aria-hidden="true"><?php part('_photo', ['label' => $name]); ?></a>
<?php else: ?>
<a class="house-photo" href="<?= e(ImageSet::largestUrl($photos[0])) ?>" data-photo="apartment-<?= e($slug) ?>" data-alt="<?= e(ImageSet::alt($photos[0], $lang)) ?>">
<?php part('_photo', ['label' => $name, 'media' => $photos[0], 'eager' => !empty($eager), 'sizes' => '(min-width: 48rem) 500px, 100vw']); ?>
<?php if (count($photos) > 1): ?>
    <span class="count"><?= e(t('apartments.photos', ['n' => (string) count($photos)])) ?></span>
<?php endif; ?>
</a>
<?php foreach (array_slice($photos, 1) as $photo): ?>
<a href="<?= e(ImageSet::largestUrl($photo)) ?>" data-photo="apartment-<?= e($slug) ?>" data-alt="<?= e(ImageSet::alt($photo, $lang)) ?>" hidden></a>
<?php endforeach; ?>
<?php endif; ?>
<div class="house-body">
    <h<?= (int) $level ?>><span class="flower" aria-hidden="true"></span><a href="<?= e($href) ?>"><?= e($name) ?></a></h<?= (int) $level ?>>
    <span class="price"><?= ($apartment['price_cents'] ?? null) !== null ? e(t('apartments.from', ['price' => Money::format((int) $apartment['price_cents'], $lang)])) : '' ?></span>
    <p><?= e((string) ($apartment['short_description'] ?? '')) ?><?php if ($apartment['max_guests'] !== null && empty($facts)): ?> <?= e(t('apartments.max', ['n' => (string) (int) $apartment['max_guests']])) ?><?php endif; ?></p>
    <a class="line-link" href="<?= e(lurl('request') . '?apartment=' . rawurlencode($slug)) ?>" aria-label="<?= e(t('apartments.ask', ['name' => $name])) ?>"><?= e(t('nav.ask')) ?></a>
<?php if (!empty($facts)): ?>
<?php part('_facts', ['apartment' => $apartment, 'price' => false]); ?>
<?php endif; ?>
</div>
