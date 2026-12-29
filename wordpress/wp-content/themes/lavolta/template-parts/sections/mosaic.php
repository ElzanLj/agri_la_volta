<?php
/** Three tiles with a photograph each; the one marked for it shows the mobile number of the settings. @var array<string, mixed> $section @var string $id */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;

$contacts = ViewData::contacts();
?>
<section class="mosaic anchor" id="sala" aria-labelledby="<?= e($id) ?>">
    <h2 id="<?= e($id) ?>" class="visually-hidden"><?= e((string) $section['title']) ?></h2>
<?php foreach ($section['tiles'] as $tile): ?>
<?php if ($tile['title'] !== ''): ?>
    <div class="tile">
        <div class="tile-text">
            <h3><?= e((string) $tile['title']) ?></h3>
<?php part('_text', ['blocks' => $tile['blocks']]); ?>
<?php if ($tile['phone'] && $contacts->mobile !== '' && $contacts->mobileHref() !== null): ?>
            <p><a class="line-link" href="<?= e((string) $contacts->mobileHref()) ?>"><?= e($contacts->mobile) ?></a></p>
<?php endif; ?>
        </div>
<?php if ($tile['media'] !== null): ?>
        <div class="tile-photo">
<?php part('_photo', ['label' => (string) $tile['title'], 'media' => $tile['media'], 'class' => 'cover', 'sizes' => '(min-width: 56rem) 33vw, 100vw']); ?>
        </div>
<?php endif; ?>
    </div>
<?php endif; ?>
<?php endforeach; ?>
</section>
