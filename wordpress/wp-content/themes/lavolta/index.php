<?php
/**
 * Fallback: whatever has no template of its own is "not found". The plugin also uses it for "back soon" (503)
 * and "method not allowed" (405).
 */

use LaVolta\Wp\Front\Resolver;

use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;

get_header();
part(Resolver::status() === 503 ? 'unavailable' : 'error');
get_footer();
