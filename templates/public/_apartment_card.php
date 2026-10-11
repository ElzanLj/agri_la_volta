<?php
/**
 * @var array<string, mixed> $apartment
 * @var int|null $level heading level of the name (2 or 3), so headings never skip a level
 * @var bool|null $eager the card photo is the first picture of the page
 */
use App\Http\View;

$level = $level ?? 3;
?>
<article class="card">
    <?= View::capture('public/_photo', ['label' => (string) $apartment['name'], 'media' => $apartment['photos'][0] ?? null, 'eager' => !empty($eager), 'sizes' => '(min-width: 48rem) 22rem, 100vw']) ?>
    <div class="card-body">
        <h<?= $level ?>><a href="<?= e(lurl('apartment', ['slug' => (string) $apartment['slug']])) ?>"><?= e((string) $apartment['name']) ?></a></h<?= $level ?>>
<?php if ((string) ($apartment['short_description'] ?? '') !== ''): ?>
        <p><?= e((string) $apartment['short_description']) ?></p>
<?php endif; ?>
        <?= View::capture('public/_facts', ['apartment' => $apartment]) ?>
        <p><a href="<?= e(lurl('apartment', ['slug' => (string) $apartment['slug']])) ?>"><?= e(t('apartments.discover', ['name' => (string) $apartment['name']])) ?></a></p>
    </div>
</article>
