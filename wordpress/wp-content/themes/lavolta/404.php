<?php
/** Page not found, in the language of the address. */

use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;

get_header();
part('error');
get_footer();
