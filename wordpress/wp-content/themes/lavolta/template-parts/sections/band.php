<?php
/** A wide photograph with a short text in the middle. @var array<string, mixed> $section @var string $id @var bool $eager */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\link_attrs;
use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;
?>
<section class="band-section" aria-labelledby="<?= e($id) ?>" data-parallax>
<?php if ($section['media'] !== null): ?>
<?php part('_photo', ['label' => (string) $section['title'], 'media' => $section['media'], 'class' => 'cover', 'eager' => $eager, 'sizes' => '100vw']); ?>
<?php endif; ?>
    <div class="over">
<?php if ($section['kicker'] !== ''): ?>
        <p class="overline"><?= e((string) $section['kicker']) ?></p>
<?php endif; ?>
        <h2 id="<?= e($id) ?>"><?= e((string) $section['title']) ?></h2>
<?php part('_text', ['blocks' => $section['blocks']]); ?>
<?php if ($section['link_url'] !== ''): ?>
        <p><a class="line-link"<?= link_attrs((string) $section['link_url']) ?>><?= e((string) $section['link_text']) ?></a></p>
<?php endif; ?>
    </div>
</section>
