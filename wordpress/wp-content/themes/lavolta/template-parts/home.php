<?php
/** Home page: opening photograph, search bar, then the sections of the owner in their order. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$page = ViewData::page();
$kinds = array_column($page['sections'], 'kind');
$where = ViewData::where();
// The sentence of the site until the owner writes an introduction.
$intro = $page['intro'] !== '' ? $page['intro'] : t('home.lead');
$videos = ViewData::homeVideos();
?>
<div class="eroe">
    <div class="stage">
<?php part('_photo', ['label' => ViewData::SITE_NAME, 'class' => 'cover photo-hero', 'media' => $page['hero'], 'eager' => true, 'sizes' => '100vw']); ?>
<?php if (isset($videos['background'])): ?>
        <video data-background="<?= e((string) $videos['background']['url']) ?>" poster="<?= e((string) $videos['background']['poster']) ?>" muted loop playsinline preload="none" aria-label="<?= e((string) $videos['background']['label']) ?>" hidden></video>
<?php endif; ?>
        <div class="veil"></div>
        <div class="stage-text">
            <h1><?php if (($page['kicker'] ?? '') !== ''): ?><span class="kicker"><?= e((string) $page['kicker']) ?></span> <?php endif; ?><span class="name"><?= e(ViewData::title()) ?></span></h1>
            <p><?= e($intro) ?></p>
<?php if (isset($videos['full'])): ?>
            <a class="line-link" href="<?= e((string) $videos['full']['url']) ?>" data-video="<?= e((string) $videos['full']['label']) ?>"><?= e(t('video.watch')) ?></a>
<?php endif; ?>
<?php if (isset($videos['background'])): ?>
            <button type="button" class="line-link video-pause" data-video-pause data-resume="<?= e(t('viewer.resume')) ?>" hidden><?= e(t('viewer.pause')) ?></button>
<?php endif; ?>
        </div>
    </div>
    <form class="search" method="get" action="<?= e(lurl('request')) ?>" aria-label="<?= e(t('nav.check')) ?>">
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
        <div>
            <label for="search-pets"><?= e(t('form.pets')) ?></label>
            <select id="search-pets" name="pets">
<?php for ($i = 0; $i <= 5; $i++): ?>
                <option><?= (int) $i ?></option>
<?php endfor; ?>
            </select>
        </div>
        <button class="button button-sand" type="submit"><?= e(t('home.search')) ?></button>
    </form>
</div>
<?php part('_sections', ['sections' => $page['sections']]); ?>
<?php if (!in_array('apartments', $kinds, true)): ?>
<?php part('sections/apartments', ['section' => ['title' => t('apartments.title'), 'blocks' => []], 'id' => 'home-apartments']); ?>
<?php endif; ?>
<?php if ($where !== null): ?>
<?php part('sections/where', ['section' => $where, 'id' => 'home-where']); ?>
<?php endif; ?>
<?php $enquiry = ViewData::enquiry(); ?>
<?php if ($enquiry !== null): ?>
<?php part('_enquiry', ['enquiry' => $enquiry]); ?>
<?php endif; ?>
