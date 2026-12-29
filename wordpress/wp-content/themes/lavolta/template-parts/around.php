<?php
/** Around us. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$page = ViewData::page();
$where = ViewData::where();
?>
<div class="wrap page-head">
    <h1><?= e(ViewData::title()) ?></h1>
<?php if ($page['intro'] !== ''): ?>
    <p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
<?php if ($page['sections'] === []): ?>
    <p class="notice"><?= e(t($page['pending'] ? 'page.preparing' : 'page.pending')) ?></p>
<?php endif; ?>
</div>
<?php part('_sections', ['sections' => $page['sections'], 'eagerFirst' => true]); ?>
<div class="wrap">
    <p><a class="button" href="<?= e(lurl('request')) ?>"><?= e(t('nav.check')) ?></a></p>
</div>
<?php if ($where !== null): ?>
<?php part('sections/where', ['section' => $where, 'id' => 'around-where']); ?>
<?php endif; ?>
