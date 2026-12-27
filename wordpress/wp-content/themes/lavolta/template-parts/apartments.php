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
?>
<div class="wrap">
    <h1><?= e(ViewData::title()) ?></h1>
<?php if ($page['intro'] !== ''): ?>
    <p class="lead"><?= e($page['intro']) ?></p>
<?php endif; ?>
<?php if ($apartments === []): ?>
    <p class="notice"><?= e(t('apartments.none')) ?></p>
<?php else: ?>
    <div class="card-grid">
<?php foreach ($apartments as $apartment): ?>
<?php part('_apartment_card', ['apartment' => $apartment, 'level' => 2]); ?>
<?php endforeach; ?>
    </div>
<?php if (count($apartments) > 1): ?>
<?php part('_compare', ['apartments' => $apartments]); ?>
<?php endif; ?>
<?php endif; ?>
    <p><a class="button" href="<?= e(lurl('request')) ?>"><?= e(t('nav.request')) ?></a></p>
</div>
