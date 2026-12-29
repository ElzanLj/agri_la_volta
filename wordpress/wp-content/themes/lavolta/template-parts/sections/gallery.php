<?php
/** The photographs that roll: a strip that scrolls; each opens larger. @var array<string, mixed> $section @var string $id */

use LaVolta\Site\ImageSet;
use LaVolta\Site\Locale;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$lang = Locale::current();
?>
<?php if ($section['photos'] !== []): ?>
<section class="sfila anchor" id="galleria" aria-labelledby="<?= e($id) ?>" data-strip>
    <div class="section-head">
        <h2 id="<?= e($id) ?>"><?= e((string) $section['title']) ?></h2>
        <div class="controls">
            <button type="button" class="line-link" data-pause data-resume="<?= e(t('viewer.resume')) ?>" hidden><?= e(t('viewer.pause')) ?></button>
            <button type="button" class="arrow" data-prev aria-label="<?= e(t('viewer.previous')) ?>" hidden>‹</button>
            <button type="button" class="arrow" data-next aria-label="<?= e(t('viewer.next')) ?>" hidden>›</button>
        </div>
    </div>
    <ul class="track" data-track tabindex="0" aria-labelledby="<?= e($id) ?>">
<?php foreach ($section['photos'] as $photo): ?>
        <li><a href="<?= e(ImageSet::largestUrl($photo)) ?>" data-photo="gallery" data-alt="<?= e(ImageSet::alt($photo, $lang)) ?>"><?php part('_photo', ['label' => (string) $section['title'], 'media' => $photo, 'sizes' => '(min-width: 48rem) 50vw, 90vw']); ?></a></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
