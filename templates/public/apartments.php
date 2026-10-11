<?php
/**
 * @var list<array<string, mixed>> $apartments
 * @var array<string, mixed> $page what the owner wrote for this page (App\Site\PageContent)
 * @var string $pageTitle
 */
use App\Http\View;
?>
<h1><?= e($pageTitle) ?></h1>
<?php if ($page['intro'] !== ''): ?>
<p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
<?php if ($apartments === []): ?>
<p class="notice"><?= e(t('apartments.none')) ?></p>
<?php else: ?>
<div class="card-grid">
<?php foreach ($apartments as $i => $apartment): ?>
    <?= View::capture('public/_apartment_card', ['apartment' => $apartment, 'level' => 2, 'eager' => $i === 0]) ?>
<?php endforeach; ?>
</div>
<?php if (count($apartments) > 1): ?>
<?= View::capture('public/_compare', ['apartments' => $apartments]) ?>
<?php endif; ?>
<?php endif; ?>
<p><a class="button" href="<?= e(lurl('request')) ?>"><?= e(t('nav.request')) ?></a></p>
