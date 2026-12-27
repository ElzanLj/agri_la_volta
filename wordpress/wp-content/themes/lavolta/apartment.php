<?php
/** Apartment page, a route of the plugin. */

use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;

get_header();
part('apartment');
get_footer();
