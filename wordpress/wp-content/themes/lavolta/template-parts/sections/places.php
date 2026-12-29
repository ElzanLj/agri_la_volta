<?php
/** The places around: an opening photograph and the places side by side. @var array<string, mixed> $section @var string $id @var bool $eager */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<section class="gita row" aria-labelledby="<?= e($id) ?>" data-strip data-pin>
    <h2 id="<?= e($id) ?>" class="visually-hidden"><?= e((string) $section['title']) ?></h2>
<?php if ($section['media'] !== null): ?>
    <div class="opening-photo">
<?php part('_photo', ['label' => (string) $section['title'], 'media' => $section['media'], 'class' => 'cover', 'eager' => $eager, 'sizes' => '100vw']); ?>
    </div>
<?php endif; ?>
    <div class="pin">
        <ul class="track" data-track>
<?php foreach ($section['items'] as $i => $place): ?>
<?php $n = (int) $i + 1; ?>
            <li class="place anchor" id="luogo-<?= (int) $n ?>">
<?php if (($place['media'] ?? null) !== null): ?>
                <div class="place-photo">
<?php part('_photo', ['label' => (string) $place['name'], 'media' => $place['media'], 'class' => 'cover', 'sizes' => '(min-width: 48rem) 720px, 84vw']); ?>
<?php part('_credit', ['media' => $place['media']]); ?>
                </div>
<?php endif; ?>
                <div class="place-text">
<?php if ($place['where'] !== ''): ?>
                    <p class="place-where"><?= e((string) $place['where']) ?></p>
<?php endif; ?>
                    <h3><?= e((string) ($place['activity'] !== '' ? $place['activity'] : $place['name'])) ?></h3>
<?php if ($place['text'] !== ''): ?>
                    <p><?= e((string) $place['text']) ?></p>
<?php endif; ?>
<?php if ($place['km'] !== null): ?>
                    <p class="distance"><?= e(t('places.km', ['n' => (string) $place['km']])) ?></p>
<?php endif; ?>
<?php if ($place['minutes'] !== null): ?>
                    <p class="distance"><?= e(t('places.minutes', ['n' => (string) $place['minutes']])) ?></p>
<?php endif; ?>
                </div>
            </li>
<?php endforeach; ?>
        </ul>
        <ul class="names" aria-label="<?= e((string) $section['title']) ?>">
<?php foreach ($section['items'] as $i => $place): ?>
<?php $n = (int) $i + 1; ?>
            <li><a href="#luogo-<?= (int) $n ?>"><?= e((string) ($place['name'] !== '' ? $place['name'] : $place['activity'])) ?></a></li>
<?php endforeach; ?>
        </ul>
        <div class="section-head">
            <div class="progress" aria-hidden="true" hidden><i data-progress></i></div>
            <div class="controls">
                <button type="button" class="arrow" data-prev aria-label="<?= e(t('places.previous')) ?>" hidden>‹</button>
                <button type="button" class="arrow" data-next aria-label="<?= e(t('places.next')) ?>" hidden>›</button>
            </div>
        </div>
    </div>
</section>
