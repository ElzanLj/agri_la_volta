<?php
/** @var array<string, mixed> $section @var string $id */

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;
?>
<section class="parla" aria-labelledby="<?= e($id) ?>">
<?php if ($section['kicker'] !== ''): ?>
    <div class="ghost" aria-hidden="true"><?= e((string) $section['kicker']) ?></div>
<?php endif; ?>
    <h2 id="<?= e($id) ?>"><?= e((string) $section['title']) ?></h2>
    <div data-words>
<?php part('_text', ['blocks' => $section['blocks']]); ?>
    </div>
</section>
