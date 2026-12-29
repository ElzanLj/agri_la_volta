<?php
/** The story of the farm. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$page = ViewData::page();
$where = ViewData::where();
?>
<?php if ($page['hero'] !== null): ?>
<div class="opening">
<?php part('_photo', ['label' => ViewData::title(), 'class' => 'cover', 'media' => $page['hero'], 'eager' => true, 'sizes' => '100vw']); ?>
    <div class="over">
        <h1><?= e(ViewData::title()) ?></h1>
<?php if ($page['intro'] !== ''): ?>
        <p><?= e($page['intro']) ?></p>
<?php endif; ?>
    </div>
</div>
<?php else: ?>
<div class="wrap page-head">
    <h1><?= e(ViewData::title()) ?></h1>
<?php if ($page['intro'] !== ''): ?>
    <p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
</div>
<?php endif; ?>
<?php if ($page['sections'] !== []): ?>
<?php part('_sections', ['sections' => $page['sections'], 'story' => true, 'eagerFirst' => $page['hero'] === null]); ?>
<?php else: ?>
<div class="wrap"><p class="notice"><?= e(t($page['pending'] ? 'page.preparing' : 'page.pending')) ?></p></div>
<?php endif; ?>
<div class="wrap">
    <p class="actions">
        <a class="button" href="<?= e(lurl('request')) ?>"><?= e(t('nav.check')) ?></a>
        <a class="button button-secondary" href="<?= e(lurl('apartments')) ?>"><?= e(t('home.see_apartments')) ?></a>
    </p>
</div>
<?php if ($where !== null): ?>
<?php part('sections/where', ['section' => $where, 'id' => 'farm-where']); ?>
<?php endif; ?>
