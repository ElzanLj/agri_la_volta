<?php

/*
 * Test site only: docker-compose.yml mounts this file as a must-use plugin of the "wordpress-test" service. It tells
 * the tests whether the page being sent asked the page-cache plugins not to keep it (DONOTCACHEPAGE).
 */

defined('ABSPATH') || exit;

if (defined('LAVOLTA_ENV') && LAVOLTA_ENV === 'testing') {
    header_register_callback(static function (): void {
        if (defined('DONOTCACHEPAGE') && DONOTCACHEPAGE) {
            header('X-Lavolta-Test-Donotcache: 1');
        }
    });
}
