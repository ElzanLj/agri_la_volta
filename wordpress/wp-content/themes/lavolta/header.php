<?php
/** Opening of every page: notice, name, menu, language switch and breadcrumb. */

use LaVolta\Site\Locale;
use LaVolta\Wp\Front\Resolver;
use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\asset;
use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$lang = Locale::current();
$other = Locale::other($lang);
$route = Resolver::route();
$notice = ViewData::settings()->notice($lang);
$crumbs = ViewData::breadcrumbs();
?>
<!doctype html>
<html lang="<?= e($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
<?php wp_head(); ?>
</head>
<body>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main"><?= e(t('a11y.skip')) ?></a>
<?php if ($notice !== null): ?>
<div class="site-notice" role="region" aria-label="<?= e(t('notice.label')) ?>">
    <div class="wrap"><p><?= e($notice) ?></p></div>
</div>
<?php endif; ?>
<header class="site-header">
    <div class="wrap header-row">
        <a class="brand" href="<?= e(lurl('home')) ?>"><?= e(ViewData::SITE_NAME) ?></a>
        <nav class="site-nav" aria-label="<?= e(t('nav.label')) ?>">
            <ul>
<?php foreach (['home', 'farm', 'apartments', 'around', 'contact'] as $key): ?>
                <li><a href="<?= e(lurl($key)) ?>"<?= $route === $key ? ' aria-current="page"' : '' ?><?= $route === 'apartment' && $key === 'apartments' ? ' aria-current="true"' : '' ?>><?= e(t('nav.' . $key)) ?></a></li>
<?php endforeach; ?>
                <li><a href="<?= e(ViewData::switchUrl()) ?>" lang="<?= e($other) ?>" hreflang="<?= e($other) ?>"><?= e(t('nav.switch')) ?></a></li>
            </ul>
        </nav>
        <a class="button button-small" href="<?= e(lurl('request')) ?>"<?= $route === 'request' ? ' aria-current="page"' : '' ?>><?= e(t('nav.request')) ?></a>
    </div>
</header>
<main id="main" tabindex="-1">
<?php if ($crumbs !== []): ?>
<nav class="breadcrumb wrap" aria-label="<?= e(t('nav.breadcrumb')) ?>">
    <ol>
<?php foreach ($crumbs as [$label, $href]): ?>
<?php if ($href !== null): ?>
        <li><a href="<?= e($href) ?>"><?= e($label) ?></a></li>
<?php else: ?>
        <li><span aria-current="page"><?= e($label) ?></span></li>
<?php endif; ?>
<?php endforeach; ?>
    </ol>
</nav>
<?php endif; ?>
