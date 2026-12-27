<?php
/** The fixed pages: which one is shown is decided by the plugin (the route of the address). */

use LaVolta\Wp\Front\Resolver;

use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;

get_header();
part((string) Resolver::route());
get_footer();
