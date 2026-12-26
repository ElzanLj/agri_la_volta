<?php
/**
 * Removing the plugin keeps every booking, price and text. Data are erased only when wp-config.php says so
 * explicitly, before the plugin is deleted: define('LAVOLTA_UNINSTALL_DELETE_DATA', true);
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

if (!defined('LAVOLTA_UNINSTALL_DELETE_DATA') || LAVOLTA_UNINSTALL_DELETE_DATA !== true) {
    return;
}

require __DIR__ . '/bootstrap.php';

global $wpdb;

// The tables reference each other: the checks are suspended only while they are all being dropped.
$wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
foreach (LaVolta\Database\PrefixedPdo::TABLES as $name) {
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', LaVolta\Database\PrefixedPdo::tableName($wpdb->prefix, $name)));
}
$wpdb->query('SET FOREIGN_KEY_CHECKS = 1');

delete_option('lavolta_db_version');
LaVolta\Service\MediaService::removeDir(WP_CONTENT_DIR . '/lavolta-storage');
