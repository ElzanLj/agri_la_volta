<?php
/** A tall photograph with its text at the bottom. @var array<string, mixed> $section @var string $id @var bool $eager */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\link_attrs;
use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;
?>
<section class="feature" aria-labelledby="<?= e($id) ?>">
<?php if ($section['media'] !== null): ?>
<?php part('_photo', ['label' => (string) $section['title'], 'media' => $section['media'], 'class' => 'cover', 'eager' => $eager, 'sizes' => '100vw']); ?>
<?php endif; ?>
    <div class="over">
        <h2 id="<?= e($id) ?>"><?= e((string) $section['title']) ?></h2>
<?php part('_text', ['blocks' => $section['blocks']]); ?>
<?php if ($section['note'] !== ''): ?>
        <p class="strong"><?= e((string) $section['note']) ?></p>
<?php endif; ?>
<?php if ($section['link_url'] !== ''): ?>
        <p><a class="line-link"<?= link_attrs((string) $section['link_url']) ?>><?= e((string) $section['link_text']) ?></a></p>
<?php endif; ?>
    </div>
</section>
