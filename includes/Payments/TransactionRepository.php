<?php

namespace BFBG\Payments;

if (!defined('ABSPATH')) {
    exit;
}

final class TransactionRepository
{
    private string $payments_table;
    private string $events_table;

    public function __construct()
    {
        global $wpdb;
        $this->payments_table = $wpdb->prefix . 'bfbg_payments';
        $this->events_table = $wpdb->prefix . 'bfbg_events';
    }

    public function create(array $payment)
    {
        global $wpdb;

        $now = current_time('mysql', true);
        $inserted = $wpdb->insert(
            $this->payments_table,
            array(
                'payment_uuid' => $payment['payment_uuid'],
                'checkout_id' => $payment['checkout_id'],
                'reference' => $payment['reference'],
                'integration' => $payment['integration'] ?? 'standalone',
                'form_id' => isset($payment['form_id']) ? (int) $payment['form_id'] : null,
                'entry_id' => isset($payment['entry_id']) ? (int) $payment['entry_id'] : null,
                'field_key' => isset($payment['field_key']) ? $payment['field_key'] : null,
                'expected_amount' => $payment['expected_amount'],
                'currency' => $payment['currency'],
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ),
            array('%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s')
        );

        return $inserted === 1;
    }

    public function get_recent(int $limit = 50): array
    {
        global $wpdb;

        $limit = max(1, min(100, $limit));
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT created_at, reference, expected_amount, currency, integration, status, checkout_id FROM {$this->payments_table} ORDER BY id DESC LIMIT %d", $limit),
            ARRAY_A
        );

        return is_array($rows) ? $rows : array();
    }

    public function find_by_payment_uuid(string $payment_uuid): ?array
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$this->payments_table} WHERE payment_uuid = %s LIMIT 1", $payment_uuid),
            ARRAY_A
        );

        return is_array($row) ? $row : null;
    }

    public function find_by_checkout_id(string $checkout_id): ?array
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$this->payments_table} WHERE checkout_id = %s LIMIT 1", $checkout_id),
            ARRAY_A
        );

        return is_array($row) ? $row : null;
    }

    public function has_event(string $event_id): bool
    {
        global $wpdb;

        return (bool) $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$this->events_table} WHERE event_id = %s LIMIT 1", $event_id)
        );
    }

    public function record_event(string $event_id, string $event_type, string $checkout_id, string $outcome): bool
    {
        global $wpdb;

        $inserted = $wpdb->insert(
            $this->events_table,
            array(
                'event_id' => $event_id,
                'event_type' => $event_type,
                'checkout_id' => $checkout_id,
                'received_at' => current_time('mysql', true),
                'outcome' => $outcome,
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );

        return $inserted === 1;
    }

    public function claim_for_bitform(string $checkout_id): bool
    {
        global $wpdb;

        $updated = $wpdb->update(
            $this->payments_table,
            array('status' => 'bitform_processing', 'updated_at' => current_time('mysql', true)),
            array('checkout_id' => $checkout_id, 'status' => 'paid_verified'),
            array('%s', '%s'),
            array('%s', '%s')
        );

        return $updated === 1;
    }

    public function update_status(string $checkout_id, string $status, string $transaction_id = ''): bool
    {
        global $wpdb;

        $allowed = array('pending', 'paid_verified', 'bitform_processing', 'bitform_saved', 'failed', 'underpaid', 'expired', 'review');
        if (!in_array($status, $allowed, true)) {
            return false;
        }

        $updated = $wpdb->update(
            $this->payments_table,
            array(
                'status' => $status,
                'transaction_id' => $transaction_id,
                'updated_at' => current_time('mysql', true),
            ),
            array('checkout_id' => $checkout_id),
            array('%s', '%s', '%s'),
            array('%s')
        );

        return $updated !== false;
    }
}
