<?php
/** The farm. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$page = ViewData::page();
?>
<div class="wrap">
    <div class="split">
        <div>
            <h1><?= e(ViewData::title()) ?></h1>
<?php if ($page['intro'] !== ''): ?>
            <p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
<?php if ($page['sections'] !== []): ?>
<?php part('_sections', ['sections' => $page['sections'], 'eagerFirst' => true]); ?>
<?php else: ?>
            <p class="notice"><?= e(t($page['pending'] ? 'page.preparing' : 'page.pending')) ?></p>
<?php endif; ?>
            <p class="actions">
                <a class="button" href="<?= e(lurl('request')) ?>"><?= e(t('nav.request')) ?></a>
                <a class="button button-secondary" href="<?= e(lurl('apartments')) ?>"><?= e(t('home.see_apartments')) ?></a>
            </p>
        </div>
<?php part('_photo', ['label' => ViewData::title(), 'class' => 'photo-arch']); ?>
    </div>
</div>
