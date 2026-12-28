<?php
/** Privacy notice: the owner's sections, else the draft text of the site. */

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
    <h2><?= e(t('privacy.data.h')) ?></h2>
    <p><?= e(t('privacy.data.p')) ?></p>
    <h2><?= e(t('privacy.purpose.h')) ?></h2>
    <p><?= e(t('privacy.purpose.p')) ?></p>
    <h2><?= e(t('privacy.security.h')) ?></h2>
    <p><?= e(t('privacy.security.p')) ?></p>
    <h2><?= e(t('privacy.todo.h')) ?></h2>
    <ul>
        <li><?= e(t('privacy.todo.controller')) ?></li>
        <li><?= e(t('privacy.todo.basis')) ?></li>
        <li><?= e(t('privacy.todo.retention')) ?></li>
        <li><?= e(t('privacy.todo.recipients')) ?></li>
        <li><?= e(t('privacy.todo.rights')) ?></li>
    </ul>
<?php endif; ?>
</div>
