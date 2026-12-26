<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Remove stored sandbox credentials on uninstall.
// Keep payment and webhook records by default for audit/reconciliation.
delete_option('bfbg_settings');
