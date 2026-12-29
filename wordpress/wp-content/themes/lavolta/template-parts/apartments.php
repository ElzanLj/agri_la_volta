<?php
/** List of the apartments and their comparison. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$page = ViewData::page();
$apartments = ViewData::apartments();
// The first cover of the list is the first picture of the page: the only one that does not load lazily.
$first = array_key_first(array_filter($apartments, static fn (array $a): bool => ($a['photos'] ?? []) !== []));
?>
<div class="wrap page-head">
    <h1><?= e(ViewData::title()) ?></h1>
<?php if ($page['intro'] !== ''): ?>
    <p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
<?php if ($apartments === []): ?>
    <p class="notice"><?= e(t('apartments.none')) ?></p>
<?php else: ?>
    <div class="card-grid">
<?php foreach ($apartments as $i => $apartment): ?>
        <article class="house card card-<?= e((string) $apartment['slug']) ?>">
<?php part('_apartment_card', ['apartment' => $apartment, 'level' => 2, 'eager' => $i === $first, 'facts' => true]); ?>
        </article>
<?php endforeach; ?>
    </div>
<?php if (count($apartments) > 1): ?>
<?php part('_compare', ['apartments' => $apartments]); ?>
<?php endif; ?>
<?php endif; ?>
    <p><a class="button" href="<?= e(lurl('request')) ?>"><?= e(t('nav.request')) ?></a></p>
</div>
