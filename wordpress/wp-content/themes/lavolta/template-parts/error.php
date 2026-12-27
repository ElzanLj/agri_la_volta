<?php
/** "Page not found" and "method not allowed". */

use LaVolta\Wp\Front\Resolver;
use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\lurl;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;
?>
<div class="wrap center-page">
    <h1><?= e(ViewData::title()) ?></h1>
    <p><?= e(t(Resolver::status() === 405 ? 'error.method' : 'error.not_found')) ?></p>
    <p class="actions">
        <a class="button" href="<?= e(lurl('home')) ?>"><?= e(t('error.home')) ?></a>
        <a class="button button-secondary" href="<?= e(lurl('apartments')) ?>"><?= e(t('home.see_apartments')) ?></a>
    </p>
</div>
