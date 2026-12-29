<?php
/** The apartments side by side; the cards come from Appartamenti. @var array<string, mixed> $section @var string $id */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$apartments = ViewData::apartments();
?>
<?php if ($apartments !== []): ?>
<section class="perno row anchor" id="appartamenti" aria-labelledby="<?= e($id) ?>" data-strip data-pin>
    <div class="pin">
        <div class="section-head">
            <div>
                <h2 id="<?= e($id) ?>"><?= e((string) $section['title']) ?></h2>
<?php part('_text', ['blocks' => $section['blocks']]); ?>
            </div>
            <div class="controls">
                <button type="button" class="arrow" data-prev aria-label="<?= e(t('apartments.previous')) ?>" hidden>‹</button>
                <button type="button" class="arrow" data-next aria-label="<?= e(t('apartments.next')) ?>" hidden>›</button>
            </div>
        </div>
        <ul class="track" data-track>
<?php foreach ($apartments as $apartment): ?>
            <li class="house card-<?= e((string) $apartment['slug']) ?>">
<?php part('_apartment_card', ['apartment' => $apartment]); ?>
            </li>
<?php endforeach; ?>
        </ul>
        <div class="progress" aria-hidden="true" hidden><i data-progress></i></div>
    </div>
</section>
<?php endif; ?>
