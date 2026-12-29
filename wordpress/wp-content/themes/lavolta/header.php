<?php
/** Opening of every page: notice, menu, name, request button, language switch and breadcrumb. */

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
$contacts = ViewData::contacts();
$kinds = ViewData::homeKinds();
$current = static fn (string $key): string => $route === $key ? 'page' : '';
// A part of the home page is linked only when the home page shows it.
$part = static fn (string $kind, string $anchor, string $else): ?string => in_array($kind, $kinds, true) ? lurl('home') . '#' . $anchor : ($else === '' ? null : lurl($else));
$top = [
    [t('nav.gallery'), $part('gallery', 'galleria', ''), ''],
    [t('nav.apartments'), $part('apartments', 'appartamenti', 'apartments'), $route === 'apartment' ? 'true' : $current('apartments')],
    [t('nav.around'), lurl('around'), $current('around')],
];
$drawer = [
    $top[0],
    $top[1],
    [t('nav.services'), $part('services', 'servizi', ''), ''],
    [t('nav.farm'), lurl('farm'), $current('farm')],
    $top[2],
    [t('nav.check'), lurl('request'), $current('request')],
    [t('nav.contact'), lurl('contact'), $current('contact')],
];
$phones = array_filter([[$contacts->phone, $contacts->phoneHref()], [$contacts->mobile, $contacts->mobileHref()]], static fn (array $p): bool => $p[0] !== '');
$whatsapp = ViewData::whatsapp();
?>
<!doctype html>
<html lang="<?= e($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
<link rel="preload" href="<?= e(strtok(asset('fonts/libre-caslon-condensed-400-latin.woff2'), '?')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= e(strtok(asset('fonts/alegreya-sans-400-latin.woff2'), '?')) ?>" as="font" type="font/woff2" crossorigin>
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
    <div class="header-row">
        <div class="header-start">
            <a class="menu-open" href="#menu" data-menu-open aria-controls="menu" aria-label="<?= e(t('nav.menu')) ?>"><svg class="icon" viewBox="0 0 26 16" aria-hidden="true" focusable="false"><path d="M0 1h26M0 5.7h26M0 10.4h26M0 15h26"/></svg></a>
            <nav class="site-nav" aria-label="<?= e(t('nav.label')) ?>">
                <ul>
<?php foreach ($top as [$label, $href, $state]): ?>
<?php if ($href !== null): ?>
                    <li><a href="<?= e($href) ?>"<?= $state !== '' ? ' aria-current="' . e($state) . '"' : '' ?>><?= e($label) ?></a></li>
<?php endif; ?>
<?php endforeach; ?>
                </ul>
            </nav>
        </div>
        <a class="brand" href="<?= e(lurl('home')) ?>"><?= e(t('brand.short')) ?></a>
        <div class="header-end">
            <a class="button button-small" href="<?= e(lurl('request')) ?>"<?= $route === 'request' ? ' aria-current="page"' : '' ?>><?= e(t('nav.ask')) ?></a>
            <a class="lang" href="<?= e(ViewData::switchUrl()) ?>" lang="<?= e($other) ?>" hreflang="<?= e($other) ?>" aria-label="<?= e(t('nav.switch')) ?>"><?= e(strtoupper($other)) ?></a>
        </div>
    </div>
</header>
<div class="menu" id="menu">
    <a class="menu-close" href="#main" data-menu-close aria-label="<?= e(t('nav.close')) ?>"><svg class="icon" viewBox="0 0 22 22" aria-hidden="true" focusable="false"><path d="M4 4l14 14M18 4L4 18"/></svg></a>
    <nav aria-label="<?= e(t('nav.menu')) ?>">
        <ul>
<?php foreach ($drawer as [$label, $href, $state]): ?>
<?php if ($href !== null): ?>
            <li><a href="<?= e($href) ?>"<?= $state !== '' ? ' aria-current="' . e($state) . '"' : '' ?>><?= e($label) ?></a></li>
<?php endif; ?>
<?php endforeach; ?>
        </ul>
    </nav>
    <ul class="menu-contacts">
<?php foreach ($phones as [$number, $href]): ?>
        <li><?php if ($href !== null): ?><a href="<?= e($href) ?>"><?= e($number) ?></a><?php else: ?><?= e($number) ?><?php endif; ?></li>
<?php endforeach; ?>
<?php if ($whatsapp !== null): ?>
        <li><a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a></li>
<?php endif; ?>
        <li><a href="<?= e(ViewData::switchUrl()) ?>" lang="<?= e($other) ?>" hreflang="<?= e($other) ?>"><?= e(t('nav.switch')) ?></a></li>
    </ul>
</div>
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
