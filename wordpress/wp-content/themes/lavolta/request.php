<?php
/**
 * Request of availability: the heading and the step the plugin prepared (LaVolta\Wp\Front\RequestFlow).
 */

use LaVolta\Wp\Front\RequestFlow;
use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;

$view = RequestFlow::view();

get_header();
?>
<div class="wrap narrow flow<?= $view === 'received' ? ' received' : '' ?>">
<?php if ($view === 'received'): ?>
    <div class="tick" aria-hidden="true"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>
<?php endif; ?>
    <h1><?= e(ViewData::title()) ?></h1>
<?php if ($view !== null): ?>
<?php part('request/' . $view, RequestFlow::data()); ?>
<?php endif; ?>
</div>
<?php
get_footer();
