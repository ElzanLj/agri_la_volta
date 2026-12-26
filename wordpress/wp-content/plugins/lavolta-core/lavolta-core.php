<?php
/**
 * Plugin Name:       La Volta Core
 * Description:       Disponibilità, prezzi, richieste e prenotazioni dell'Agriturismo La Volta.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Author:            Agriturismo La Volta
 * License:           Proprietary
 * Text Domain:       lavolta
 */

defined('ABSPATH') || exit;

// This file must stay readable by an old PHP, so that it can refuse to load instead of failing.
if (PHP_VERSION_ID < 80200) {
    return;
}

LaVolta_Core_Loader::load();

/** Loads the plugin without leaving global variables behind. */
final class LaVolta_Core_Loader
{
    public static function load()
    {
        $boot = require __DIR__ . '/bootstrap.php';
        LaVolta\Wp\Plugin::register(__FILE__, $boot);
    }
}
