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
