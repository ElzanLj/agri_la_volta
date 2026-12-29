<?php
/**
 * A plain section: title, text, list, a photograph and a link.
 *
 * @var array<string, mixed> $section
 * @var string $id
 * @var bool $story
 * @var bool $eager
 */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\link_attrs;
use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;

$media = $section['media'] ?? null;
?>
<?php if ($story && $media !== null): ?>
<section class="checker" aria-labelledby="<?= e($id) ?>">
    <div class="checker-photo" data-parallax>
<?php part('_photo', ['label' => (string) $section['title'], 'media' => $media, 'class' => 'cover', 'eager' => $eager, 'sizes' => '(min-width: 56rem) 50vw, 100vw']); ?>
    </div>
    <div class="checker-text">
        <h2 id="<?= e($id) ?>"><?= e((string) $section['title']) ?></h2>
<?php part('_text', ['blocks' => $section['blocks']]); ?>
<?php if (($section['link_url'] ?? '') !== ''): ?>
        <p><a<?= link_attrs((string) $section['link_url']) ?>><?= e((string) $section['link_text']) ?></a></p>
<?php endif; ?>
    </div>
</section>
<?php else: ?>
<section class="<?= $story ? 'told' : 'page-section' ?>" aria-labelledby="<?= e($id) ?>">
    <h2 id="<?= e($id) ?>"><?= e((string) $section['title']) ?></h2>
<?php if ($story): ?>
    <div class="story">
<?php endif; ?>
<?php if ($media !== null): ?>
<?php part('_photo', ['label' => (string) $section['title'], 'media' => $media, 'class' => 'photo-section', 'eager' => $eager, 'sizes' => '(min-width: 50rem) 50rem, 100vw']); ?>
<?php endif; ?>
<?php part('_text', ['blocks' => $section['blocks']]); ?>
<?php if (($section['link_url'] ?? '') !== ''): ?>
        <p><a<?= link_attrs((string) $section['link_url']) ?>><?= e((string) $section['link_text']) ?></a></p>
<?php endif; ?>
<?php if ($story): ?>
    </div>
<?php endif; ?>
</section>
<?php endif; ?>
