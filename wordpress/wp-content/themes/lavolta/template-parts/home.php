<?php
/** Home page: opening sentence, search form, three points, the owner's sections, the apartments, more links. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$page = ViewData::page();
$apartments = ViewData::apartments();
$heading = ViewData::title();
$lead = $page['intro'] !== '' ? $page['intro'] : t('home.lead');
$icons = [
    'online' => '<rect x="3" y="4" width="18" height="17" rx="3"/><path d="M8 2v4M16 2v4M3 10h18"/>',
    'account' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>',
    'reply' => '<path d="M4 12l5 5L20 6"/>',
];
?>
<div class="wrap">
    <div class="hero">
        <div class="hero-text">
            <h1><?= e($heading) ?></h1>
<?php if ($lead !== $heading): ?>
            <p class="lead"><?= e($lead) ?></p>
<?php endif; ?>
            <p class="subtitle"><?= e(t('home.subtitle')) ?></p>
            <p class="actions">
                <a class="button" href="<?= e(lurl('apartments')) ?>"><?= e(t('home.see_apartments')) ?></a>
                <a class="button button-secondary" href="<?= e(lurl('request')) ?>"><?= e(t('nav.request')) ?></a>
            </p>
        </div>
<?php part('_photo', ['label' => ViewData::SITE_NAME, 'class' => 'photo-hero', 'media' => $page['hero'], 'eager' => true]); ?>
    </div>
    <form class="search" method="get" action="<?= e(lurl('request')) ?>" aria-label="<?= e(t('nav.request')) ?>">
        <div>
            <label for="search-in"><?= e(t('form.check_in')) ?></label>
            <input type="date" id="search-in" name="check_in" min="<?= e(ViewData::today()) ?>">
        </div>
        <div>
            <label for="search-out"><?= e(t('form.check_out')) ?></label>
            <input type="date" id="search-out" name="check_out" min="<?= e(ViewData::today()) ?>">
        </div>
        <div>
            <label for="search-adults"><?= e(t('form.adults')) ?></label>
            <select id="search-adults" name="adults">
<?php for ($i = 1; $i <= 10; $i++): ?>
                <option<?= $i === 2 ? ' selected' : '' ?>><?= (int) $i ?></option>
<?php endfor; ?>
            </select>
        </div>
        <div>
            <label for="search-children"><?= e(t('form.children')) ?></label>
            <select id="search-children" name="children">
<?php for ($i = 0; $i <= 10; $i++): ?>
                <option><?= (int) $i ?></option>
<?php endfor; ?>
            </select>
        </div>
        <button class="button" type="submit"><?= e(t('home.search')) ?></button>
    </form>
    <div class="points">
<?php foreach ($icons as $point => $icon): ?>
        <div class="point">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><?= $icon ?></svg>
            <div>
                <h2><?= e(t('home.point.' . $point . '.h')) ?></h2>
                <p><?= e(t('home.point.' . $point . '.p')) ?></p>
            </div>
        </div>
<?php endforeach; ?>
    </div>
</div>
<?php if ($page['sections'] !== []): ?>
<div class="band">
    <div class="wrap">
<?php part('_sections', ['sections' => $page['sections']]); ?>
    </div>
</div>
<?php endif; ?>
<?php if ($apartments !== []): ?>
<section class="wrap block" aria-labelledby="home-apartments">
    <h2 id="home-apartments"><?= e(t('apartments.title')) ?></h2>
    <div class="card-grid">
<?php foreach ($apartments as $apartment): ?>
<?php part('_apartment_card', ['apartment' => $apartment]); ?>
<?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<section class="wrap block" aria-labelledby="home-more">
    <h2 id="home-more"><?= e(t('home.more')) ?></h2>
    <p class="actions">
        <a class="button button-secondary" href="<?= e(lurl('farm')) ?>"><?= e(t('farm.title')) ?></a>
        <a class="button button-secondary" href="<?= e(lurl('around')) ?>"><?= e(t('around.title')) ?></a>
        <a class="button button-secondary" href="<?= e(lurl('contact')) ?>"><?= e(t('contact.title')) ?></a>
    </p>
</section>
