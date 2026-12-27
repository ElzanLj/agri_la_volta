<?php
/** The Italian home page. */

use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;

get_header();
part('home');
get_footer();
