<?php
/** Request of availability: placeholder until phase WP 5. It shows what the search form sent and how to reach us. */

use LaVolta\Wp\Front\ViewData;

use function LaVolta\Wp\Front\e;
use function LaVolta\Wp\Front\part;
use function LaVolta\Wp\Front\t;

defined('ABSPATH') || exit;

$summary = ViewData::searchSummary();

get_header();
?>
<div class="wrap narrow">
    <h1><?= e(ViewData::title()) ?></h1>
<?php if ($summary !== null): ?>
    <p class="notice search-summary"><?= e($summary) ?></p>
<?php endif; ?>
    <p class="notice"><?= e(t('request.phase5')) ?></p>
<?php part('_contacts'); ?>
</div>
<?php
get_footer();
