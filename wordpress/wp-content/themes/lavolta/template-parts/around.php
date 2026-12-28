<?php
/** Around us: each section of the owner is a card. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$page = ViewData::page();
?>
<div class="wrap">
    <h1><?= e(ViewData::title()) ?></h1>
<?php if ($page['intro'] !== ''): ?>
    <p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
<?php if ($page['sections'] !== []): ?>
    <div class="section-cards">
<?php part('_sections', ['sections' => $page['sections'], 'eagerFirst' => true]); ?>
    </div>
<?php else: ?>
    <p class="notice"><?= e(t($page['pending'] ? 'page.preparing' : 'page.pending')) ?></p>
<?php endif; ?>
    <p><a class="button" href="<?= e(lurl('request')) ?>"><?= e(t('nav.request')) ?></a></p>
</div>
