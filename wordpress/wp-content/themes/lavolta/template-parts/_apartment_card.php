<?php
/**
 * @var array<string, mixed> $apartment
 * @var int|null $level heading level of the name (2 or 3), so headings never skip a level
 * @var bool|null $eager the photograph of this card is the first picture of the page
 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$level = (int) ($level ?? 3);
$href = lurl('apartment', ['slug' => (string) $apartment['slug']]);
?>
<article class="card card-<?= e((string) $apartment['slug']) ?>">
<?php part('_photo', ['label' => (string) $apartment['name'], 'media' => $apartment['photos'][0] ?? null, 'eager' => !empty($eager), 'sizes' => '(min-width: 48rem) 22rem, 100vw']); ?>
    <div class="card-body">
        <h<?= (int) $level ?>><a href="<?= e($href) ?>"><?= e((string) $apartment['name']) ?></a></h<?= (int) $level ?>>
<?php if ((string) ($apartment['short_description'] ?? '') !== ''): ?>
        <p><?= e((string) $apartment['short_description']) ?></p>
<?php endif; ?>
<?php part('_facts', ['apartment' => $apartment]); ?>
        <p class="more"><a href="<?= e($href) ?>"><?= e(t('apartments.discover', ['name' => (string) $apartment['name']])) ?></a></p>
    </div>
</article>
