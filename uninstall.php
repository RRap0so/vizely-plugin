<?php
/**
 * Vizely Uninstall Script
 * 
 * This file is executed when the plugin is uninstalled (deleted).
 * It cleans up all plugin data from the database.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Clean up plugin options
 */
$options_to_delete = array(
    'vizely_backend_credentials',
    'vizely_jwt_token',
    'vizely_jwt_expires',
    'vizely_auto_convert',
    'vizely_serve_webp',
    'vizely_quality',
    'vizely_last_quality',
    'vizely_enable_logging',
    'vizely_version'
);

foreach ($options_to_delete as $option) {
    delete_option($option);
}

/**
 * Clean up transients
 */
$transients_to_delete = array(
    'vizely_quota_exceeded',
    'vizely_user_info_cache',
    'vizely_api_status'
);

foreach ($transients_to_delete as $transient) {
    delete_transient($transient);
}

/**
 * Clean up log files
 */
$upload_dir = wp_upload_dir();
$log_file = $upload_dir['basedir'] . '/vizely.log';
$backup_log = $log_file . '.old';

if (file_exists($log_file)) {
    wp_delete_file($log_file);
}

if (file_exists($backup_log)) {
    wp_delete_file($backup_log);
}

/**
 * Clean up user meta (if any were added in future versions)
 */
global $wpdb;

$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
        'vizely_%'
    )
);

/**
 * Note: We intentionally do NOT delete WebP files created by the plugin
 * as users may want to keep the optimized images even after uninstalling.
 * If users want to remove WebP files, they should do so manually.
 */