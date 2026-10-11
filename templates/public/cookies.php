<?php
/**
 * @var array<string, mixed> $page what the owner wrote for this page (App\Site\PageContent)
 * @var string $pageTitle
 */
use App\Http\View;
?>
<h1><?= e($pageTitle) ?></h1>
<?php if ($page['draft']): ?>
<p class="notice"><?= e(t('legal.draft')) ?></p>
<?php endif; ?>
<?php if ($page['intro'] !== ''): ?>
<p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
<?php if ($page['sections'] !== []): ?>
<?= View::capture('public/_sections', ['sections' => $page['sections'], 'eagerFirst' => true]) ?>
<?php else: ?>
<h2><?= e(t('cookies.public.h')) ?></h2>
<p><?= e(t('cookies.public.p')) ?></p>
<h2><?= e(t('cookies.admin.h')) ?></h2>
<p><?= e(t('cookies.admin.p')) ?></p>
<h2><?= e(t('cookies.future.h')) ?></h2>
<p><?= e(t('cookies.future.p')) ?></p>
<?php endif; ?>
