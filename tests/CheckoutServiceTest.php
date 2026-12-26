<?php

namespace {
    if (!defined('ABSPATH')) {
        define('ABSPATH', __DIR__);
    }

    class WP_Error
    {
        private $code;
        public function __construct($code) { $this->code = $code; }
        public function get_error_code() { return $this->code; }
    }

    function __($text) { return $text; }
    function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
    function sanitize_key($value) { return preg_replace('/[^a-z0-9_\\-]/', '', strtolower((string) $value)); }
    function absint($value) { return abs((int) $value); }
    function is_wp_error($value) { return $value instanceof WP_Error; }
    function wp_generate_uuid4() { return '12345678-1234-4234-8234-123456789abc'; }
    function add_query_arg($key, $value, $url) { return $url . '?' . rawurlencode($key) . '=' . rawurlencode($value); }
    function home_url($path = '/') { return 'https://merchant.example' . $path; }
    function current_time() { return '2026-12-26 00:00:00'; }
    function esc_url_raw($value) { return filter_var((string) $value, FILTER_SANITIZE_URL); }
    function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }

    class FakeWpdb
    {
        public $prefix = 'wp_';
        public $inserted = null;
        public function insert($table, $data, $formats = null) { $this->inserted = $data; return 1; }
    }

    $GLOBALS['wpdb'] = new FakeWpdb();

    require_once __DIR__ . '/../includes/Payments/TransactionRepository.php';
    require_once __DIR__ . '/../includes/Payments/CheckoutService.php';

    class FakeBachsClient
    {
        public $args;
        public function create_embedded_checkout(array $args)
        {
            $this->args = $args;
            return array(
                'checkout_id' => 'chk_test_123',
                'client_secret' => 'secret_for_test_only',
                'expires_at' => '2026-12-26T01:00:00Z',
            );
        }
    }

    $client = new FakeBachsClient();
    $repository = new \BFBG\Payments\TransactionRepository();
    $service = new \BFBG\Payments\CheckoutService($client, $repository);

    $result = $service->create(array('amount' => '12.5', 'currency' => 'usd'));

    if (is_wp_error($result)) {
        throw new RuntimeException('Standalone checkout should not require Bit Form context: ' . $result->get_error_code());
    }

    if (($GLOBALS['wpdb']->inserted['integration'] ?? '') !== 'standalone'
        || $GLOBALS['wpdb']->inserted['form_id'] !== null
        || $GLOBALS['wpdb']->inserted['entry_id'] !== null
        || $GLOBALS['wpdb']->inserted['field_key'] !== null) {
        throw new RuntimeException('Standalone transaction was not stored independently of Bit Form.');
    }

    if ($client->args['metadata'] !== array() || $result['checkout_id'] !== 'chk_test_123') {
        throw new RuntimeException('Standalone checkout metadata or response is incorrect.');
    }

    $same_site = $service->create(array(
        'amount' => '12.50',
        'currency' => 'USD',
        'success_url' => 'https://merchant.example/checkout/?bfbg_return=1',
    ));
    if (is_wp_error($same_site) || $client->args['success_url'] !== 'https://merchant.example/checkout/?bfbg_return=1') {
        throw new RuntimeException('A same-site checkout return URL was not preserved.');
    }

    $foreign_site = $service->create(array(
        'amount' => '12.50',
        'currency' => 'USD',
        'success_url' => 'https://attacker.example/return',
    ));
    if (!is_wp_error($foreign_site) || $foreign_site->get_error_code() !== 'bfbg_invalid_return_url') {
        throw new RuntimeException('A cross-site checkout return URL was not rejected.');
    }

    $insecure_return = $service->create(array(
        'amount' => '12.50',
        'currency' => 'USD',
        'success_url' => 'http://merchant.example/checkout/return',
    ));
    if (!is_wp_error($insecure_return) || $insecure_return->get_error_code() !== 'bfbg_invalid_return_url') {
        throw new RuntimeException('An HTTP checkout return URL was not rejected.');
    }

    $invalid = $service->create(array('amount' => '12.50', 'currency' => 'USD', 'integration' => 'unknown'));
    if (!is_wp_error($invalid) || $invalid->get_error_code() !== 'bfbg_invalid_integration') {
        throw new RuntimeException('Unknown integration modes must be rejected.');
    }

    echo "Standalone checkout service test passed.\\n";
}
