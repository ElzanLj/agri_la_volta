<?php

/* Run by prepare.sh with "wp eval-file": the 14 pages of the TEST site go back to the initial texts of the plugin. */

if (!str_ends_with(DB_NAME, '_test')) {
    exit(1);
}
$definitions = LaVolta\Wp\Front\Pages::definitions();
foreach (LaVolta\Wp\Front\Pages::ids() as $name => $id) {
    global $wpdb;
    $wpdb->update($wpdb->posts, ['post_content' => '', 'post_excerpt' => '', 'post_title' => $definitions[$name]['title']], ['ID' => $id]);
    foreach (['_lavolta_meta_title', '_lavolta_meta_description', '_lavolta_draft', '_lavolta_heading', '_lavolta_content_version', '_thumbnail_id', '_lavolta_kicker', '_lavolta_seed_hash'] as $key) {
        delete_post_meta($id, $key);
    }
    clean_post_cache($id);
}
delete_option('lavolta_content_converted');
delete_option('lavolta_sections_hidden_mark');
delete_option('lavolta_test_read_tables');
// The short descriptions of the apartments are content too: a test site starts without them.
$wpdb->query("DELETE FROM {$wpdb->prefix}lavolta_apartment_translations");
