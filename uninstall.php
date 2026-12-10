<?php
/**
 * Removes the plugin's non-credential data when the plugin is deleted.
 *
 * The API key and install token are intentionally kept: the Luhnify account already exists for
 * this site's email, and it cannot be registered again until an account-recovery flow exists.
 * Remove the two options below as well once that flow is available.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('luhnify_style');
delete_option('luhnify_custom_css'); // Legacy (< 0.2.1).
delete_option('luhnify_registration_token');
delete_option('luhnify_registration_token_expires_at');

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('_transient_luhnify_') . '%',
        $wpdb->esc_like('_transient_timeout_luhnify_') . '%'
    )
);
