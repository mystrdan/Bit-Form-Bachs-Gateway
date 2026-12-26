<?php

namespace {
    if (!defined('ABSPATH')) {
        define('ABSPATH', __DIR__);
    }
    if (!defined('ARRAY_A')) {
        define('ARRAY_A', 'ARRAY_A');
    }

    function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
    function current_time($type, $gmt = false) { return gmdate('Y-m-d H:i:s'); }
    function is_wp_error($value) { return $value instanceof \WP_Error; }

    class WP_Error
    {
        public function __construct($code) {}
    }

    class WP_REST_Request
    {
        private $body;
        private $headers;
        public function __construct($body, $headers) { $this->body = $body; $this->headers = $headers; }
        public function get_body() { return $this->body; }
        public function get_header($name) { return $this->headers[strtolower($name)] ?? ''; }
    }

    class WP_REST_Response
    {
        private $data;
        private $status;
        public function __construct($data, $status = 200) { $this->data = $data; $this->status = $status; }
        public function get_status() { return $this->status; }
    }

    class FakeWebhookWpdb
    {
        public $prefix = 'wp_';
        public $payment;
        public $events = array();
        public function prepare($query, ...$args) { foreach ($args as $arg) { $query = preg_replace('/%s/', "'" . addslashes((string) $arg) . "'", $query, 1); } return $query; }
        public function get_var($query)
        {
            foreach ($this->events as $event) {
                if (strpos($query, $event['event_id']) !== false) {
                    return 1;
                }
            }
            return null;
        }
        public function get_row($query, $format)
        {
            return $this->payment;
        }
        public function update($table, $data, $where, $formats = null, $where_formats = null)
        {
            if ($this->payment && isset($where['checkout_id']) && $where['checkout_id'] === $this->payment['checkout_id']) {
                $this->payment = array_merge($this->payment, $data);
                return 1;
            }
            return 0;
        }
        public function insert($table, $data, $formats = null)
        {
            if (strpos($table, 'bfbg_events') !== false) {
                $this->events[] = $data;
            }
            return 1;
        }
    }

    class FakeWebhookSettings
    {
        public function get_webhook_secret() { return 'whsec_unit_test_secret'; }
    }

    $wpdb = new FakeWebhookWpdb();
    $wpdb->payment = array(
        'payment_uuid' => '12345678-1234-4234-8234-123456789abc',
        'checkout_id' => 'chk_unit_123',
        'reference' => 'bfbg-unit-reference',
        'integration' => 'standalone',
        'form_id' => null,
        'entry_id' => null,
        'field_key' => null,
        'expected_amount' => '10.00',
        'currency' => 'USD',
        'status' => 'pending',
    );
    $GLOBALS['wpdb'] = $wpdb;

    require_once __DIR__ . '/../includes/Payments/TransactionRepository.php';
    require_once __DIR__ . '/../includes/Bachs/WebhookVerifier.php';
    require_once __DIR__ . '/../includes/Bachs/WebhookController.php';

    $repository = new \BFBG\Payments\TransactionRepository();
    $controller = new \BFBG\Bachs\WebhookController(new FakeWebhookSettings(), new \BFBG\Bachs\WebhookVerifier(), $repository, null);

    $event = array(
        'id' => 'evt_unit_collection_succeeded',
        'type' => 'collection.succeeded',
        'data' => array(
            'checkout_id' => 'chk_unit_123',
            'reference' => 'bfbg-unit-reference',
            'amount' => '10.00',
            'currency' => 'USD',
            'status' => 'SUCCEEDED',
            'charge_id' => 'ch_unit_123',
            'metadata' => array(),
        ),
    );
    $body = json_encode($event);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp . '.' . $body, 'whsec_unit_test_secret');
    $request = new WP_REST_Request($body, array('x-bachs-signature-v2' => 't=' . $timestamp . ',v1=' . $signature));

    $response = $controller->handle($request);
    if ($response->get_status() !== 200 || $wpdb->payment['status'] !== 'paid_verified') {
        throw new \RuntimeException('A valid collection.succeeded event did not mark the standalone transaction paid_verified.');
    }

    $duplicate = $controller->handle($request);
    if ($duplicate->get_status() !== 200 || count($wpdb->events) !== 1) {
        throw new \RuntimeException('A duplicate Bachs event was not safely deduplicated.');
    }

    $wpdb->payment['status'] = 'underpaid';
    $recovery_event = array(
        'id' => 'evt_unit_checkout_recovered',
        'type' => 'checkout.completed',
        'data' => array(
            'checkout_id' => 'chk_unit_123',
            'reference' => 'bfbg-unit-reference',
            'amount' => '10.00',
            'currency' => 'USD',
            'payment_status' => 'paid',
            'charge' => array('id' => 'ch_unit_recovered'),
            'metadata' => array(),
        ),
    );
    $recovery_body = json_encode($recovery_event);
    $recovery_signature = hash_hmac('sha256', $timestamp . '.' . $recovery_body, 'whsec_unit_test_secret');
    $recovery_request = new WP_REST_Request($recovery_body, array('x-bachs-signature-v2' => 't=' . $timestamp . ',v1=' . $recovery_signature));
    $recovery_response = $controller->handle($recovery_request);
    if ($recovery_response->get_status() !== 200 || $wpdb->payment['status'] !== 'paid_verified') {
        throw new \RuntimeException('A later exact successful payment did not recover the transaction from underpaid.');
    }

    $wpdb->payment['status'] = 'paid_verified';
    $mismatch_event = array(
        'id' => 'evt_unit_conflicting_late_event',
        'type' => 'checkout.completed',
        'data' => array(
            'checkout_id' => 'chk_unit_123',
            'reference' => 'bfbg-unit-reference',
            'amount' => '9.00',
            'currency' => 'USD',
            'payment_status' => 'paid',
            'metadata' => array(),
        ),
    );
    $mismatch_body = json_encode($mismatch_event);
    $mismatch_signature = hash_hmac('sha256', $timestamp . '.' . $mismatch_body, 'whsec_unit_test_secret');
    $mismatch_request = new WP_REST_Request($mismatch_body, array('x-bachs-signature-v2' => 't=' . $timestamp . ',v1=' . $mismatch_signature));
    $mismatch_response = $controller->handle($mismatch_request);
    if ($mismatch_response->get_status() !== 200 || $wpdb->payment['status'] !== 'paid_verified') {
        throw new \\RuntimeException('A mismatched late event downgraded an already verified payment.');
    }

    $wpdb->payment['status'] = 'pending';
    $expired_event = array(
        'id' => 'evt_unit_checkout_expired',
        'type' => 'checkout.expired',
        'data' => array('checkout_id' => 'chk_unit_123'),
    );
    $expired_body = json_encode($expired_event);
    $expired_signature = hash_hmac('sha256', $timestamp . '.' . $expired_body, 'whsec_unit_test_secret');
    $expired_request = new WP_REST_Request($expired_body, array('x-bachs-signature-v2' => 't=' . $timestamp . ',v1=' . $expired_signature));
    $expired_response = $controller->handle($expired_request);
    if ($expired_response->get_status() !== 200 || $wpdb->payment['status'] !== 'expired') {
        throw new \RuntimeException('A valid checkout.expired event did not mark the pending transaction expired.');
    }

    echo "Standalone webhook reconciliation tests passed.\n";
}
