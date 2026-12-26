<?php

namespace BFBG\Payments;

if (!defined('ABSPATH')) {
    exit;
}

final class Schema
{
    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $payments = $wpdb->prefix . 'bfbg_payments';
        $events = $wpdb->prefix . 'bfbg_events';

        $payments_sql = "CREATE TABLE {$payments} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            payment_uuid char(36) NOT NULL,
            checkout_id varchar(80) NOT NULL,
            reference varchar(100) NOT NULL,
            integration varchar(20) NOT NULL DEFAULT 'standalone',
            form_id bigint(20) unsigned NULL,
            entry_id bigint(20) unsigned NULL,
            field_key varchar(191) NULL,
            expected_amount decimal(20,2) NOT NULL,
            currency char(3) NOT NULL,
            status varchar(24) NOT NULL DEFAULT 'pending',
            transaction_id varchar(100) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY payment_uuid (payment_uuid),
            UNIQUE KEY checkout_id (checkout_id),
            UNIQUE KEY reference (reference),
            KEY entry_lookup (form_id, entry_id)
        ) {$charset};";

        $events_sql = "CREATE TABLE {$events} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_id varchar(100) NOT NULL,
            event_type varchar(100) NOT NULL,
            checkout_id varchar(80) NOT NULL DEFAULT '',
            received_at datetime NOT NULL,
            outcome varchar(24) NOT NULL DEFAULT 'received',
            PRIMARY KEY  (id),
            UNIQUE KEY event_id (event_id),
            KEY checkout_id (checkout_id)
        ) {$charset};";

        dbDelta($payments_sql);
        dbDelta($events_sql);
    }
}
