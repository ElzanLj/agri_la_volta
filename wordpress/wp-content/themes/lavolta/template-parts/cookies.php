<?php
/** Cookie policy: the owner's sections, else the draft text of the site. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$page = ViewData::page();
?>
<div class="wrap prose">
    <h1><?= e(ViewData::title()) ?></h1>
<?php if ($page['draft']): ?>
    <p class="notice"><?= e(t('legal.draft')) ?></p>
<?php endif; ?>
<?php if ($page['intro'] !== ''): ?>
    <p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
<?php if ($page['sections'] !== []): ?>
<?php part('_sections', ['sections' => $page['sections'], 'eagerFirst' => true]); ?>
<?php else: ?>
    <h2><?= e(t('cookies.public.h')) ?></h2>
    <p><?= e(t('cookies.public.p')) ?></p>
    <h2><?= e(t('cookies.admin.h')) ?></h2>
    <p><?= e(t('cookies.admin.p')) ?></p>
    <h2><?= e(t('cookies.future.h')) ?></h2>
    <p><?= e(t('cookies.future.p')) ?></p>
<?php endif; ?>
</div>
