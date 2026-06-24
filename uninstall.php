<?php

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

delete_option('aisp_settings');

global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}aisp_activity_log");
