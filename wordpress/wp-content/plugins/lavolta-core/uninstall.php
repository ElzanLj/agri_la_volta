<?php
/**
 * Removing the plugin keeps every booking, price and text. Data are erased only when wp-config.php says so
 * explicitly, before the plugin is deleted: define('LAVOLTA_UNINSTALL_DELETE_DATA', true);
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

require __DIR__ . '/bootstrap.php';

// The capability and the options that only serve the running plugin go away in any case.
LaVolta\Wp\Capability::uninstall();
delete_option('lavolta_login_limit_failure');
delete_option('lavolta_rewrite_version');
delete_option(LaVolta\Wp\Mail\QueueRunner::LAST_RUN_OPTION);
wp_clear_scheduled_hook(LaVolta\Wp\Privacy::RETENTION_EVENT);
global $wpdb;
// The data of the sessions: one user meta per session, so they are found by the beginning of the name.
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
    $wpdb->esc_like(LaVolta\Wp\Auth\SessionData::META_PREFIX) . '%',
));
// The choice "full menu of WordPress" only means something while the plugin is there.
delete_metadata('user', 0, LaVolta\Wp\Admin\Simplify::FULL_META, '', true);

if (!defined('LAVOLTA_UNINSTALL_DELETE_DATA') || LAVOLTA_UNINSTALL_DELETE_DATA !== true) {
    return;
}

// The tables reference each other: the checks are suspended only while they are all being dropped.
$wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
foreach (LaVolta\Database\PrefixedPdo::TABLES as $name) {
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', LaVolta\Database\PrefixedPdo::tableName($wpdb->prefix, $name)));
}
$wpdb->query('SET FOREIGN_KEY_CHECKS = 1');

// The photographs: their attachments, then the public folder of the variants (the masters are in the storage).
foreach (get_posts(['post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => LaVolta\Wp\Media\Library::META]) as $lavoltaAttachment) {
    wp_delete_attachment((int) $lavoltaAttachment, true);
}
LaVolta\Service\MediaService::removeDir(wp_upload_dir(null, false)['basedir'] . '/lavolta');

delete_option('lavolta_db_version');
delete_metadata('user', 0, 'lavolta_last_login', '', true);
LaVolta\Service\MediaService::removeDir(WP_CONTENT_DIR . '/lavolta-storage');
