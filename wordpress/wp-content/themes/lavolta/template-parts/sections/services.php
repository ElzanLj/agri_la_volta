<?php
/** @var array<string, mixed> $section @var string $id */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;
?>
<section class="services anchor" id="servizi" aria-labelledby="<?= e($id) ?>">
    <div>
        <h2 id="<?= e($id) ?>"><?= e((string) $section['title']) ?></h2>
<?php part('_text', ['blocks' => $section['blocks']]); ?>
    </div>
    <ul>
<?php foreach ($section['items'] as $item): ?>
        <li>
            <h3><?= e((string) $item['name']) ?></h3>
<?php if ($item['text'] !== ''): ?>
            <p><?= e((string) $item['text']) ?></p>
<?php endif; ?>
        </li>
<?php endforeach; ?>
    </ul>
</section>
