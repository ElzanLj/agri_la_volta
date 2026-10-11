<?php
/**
 * @var array<string, mixed> $page what the owner wrote for this page (App\Site\PageContent)
 * @var string $pageTitle
 */
use App\Http\View;
?>
<h1><?= e($pageTitle) ?></h1>
<?php if ($page['intro'] !== ''): ?>
<p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
<?php if ($page['sections'] !== []): ?>
<?= View::capture('public/_sections', ['sections' => $page['sections'], 'eagerFirst' => true]) ?>
<?php elseif ($page['pending']): ?>
<p class="notice"><?= e(t('page.preparing')) ?></p>
<?php else: ?>
<p class="notice"><?= e(t('page.pending')) ?></p>
<?php endif; ?>
<p><a class="button" href="<?= e(lurl('request')) ?>"><?= e(t('nav.request')) ?></a></p>
