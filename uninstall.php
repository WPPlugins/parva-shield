<?php
/**
 * Remove Parva Shield settings when the plugin is deleted.
 *
 * Posts and media created from approved submissions are part of the site's
 * content, so they and their post meta are kept.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/** Delete this plugin's options and saved form entries for the current site. */
function parva_shield_uninstall_site() {
    global $wpdb;

    delete_option('parva_shield_settings');

    $prefixes = array(
        'parva_shield_submission_post_',
        'parva_shield_media_attachment_',
        '_parva_shield_publish_lock_',
        '_transient_parva_shield_form_',
        '_transient_timeout_parva_shield_form_',
    );
    foreach ($prefixes as $prefix) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off uninstall lookup of this plugin's own options; WordPress has no API to list options by prefix.
        $option_names = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like($prefix) . '%'));
        foreach ($option_names as $option_name) {
            delete_option($option_name);
        }
    }
}

if (is_multisite()) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $parva_shield_site_id) {
        switch_to_blog($parva_shield_site_id);
        parva_shield_uninstall_site();
        restore_current_blog();
    }
} else {
    parva_shield_uninstall_site();
}
