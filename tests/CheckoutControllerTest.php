<?php

namespace {
    if (!defined('ABSPATH')) {
        define('ABSPATH', __DIR__);
    }
    if (!defined('MINUTE_IN_SECONDS')) {
        define('MINUTE_IN_SECONDS', 60);
    }

    function __($text) { return $text; }
    function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
    function shortcode_atts($defaults, $attributes) { return array_merge($defaults, is_array($attributes) ? $attributes : array()); }
    function wp_enqueue_script($handle) {}
    function wp_enqueue_style($handle) {}
    function wp_unique_id($prefix = '') { static $id = 0; return $prefix . ++$id; }
    function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
    function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
    function esc_html__($value) { return esc_html($value); }
    function esc_url($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
    function rest_url($path) { return 'https://merchant.example/wp-json/' . $path; }
    function get_permalink() { return 'https://merchant.example/checkout/'; }
    function home_url($path = '/') { return 'https://merchant.example' . $path; }
    function add_query_arg($key, $value, $url) { return $url . (strpos($url, '?') === false ? '?' : '&') . rawurlencode($key) . '=' . rawurlencode($value); }
    function wp_create_nonce($action) { return 'test-nonce'; }
    function wp_salt($scheme = 'auth') { return 'test-salt-for-unit-test-only'; }
    function wp_json_encode($value) { return json_encode($value); }

    class FakeWpdbForCheckoutController
    {
        public $prefix = 'wp_';
    }
    $GLOBALS['wpdb'] = new FakeWpdbForCheckoutController();

    require_once __DIR__ . '/../includes/Admin/Settings.php';
    require_once __DIR__ . '/../includes/Payments/TransactionRepository.php';
    require_once __DIR__ . '/../includes/Payments/CheckoutService.php';
    require_once __DIR__ . '/../includes/Bachs/Client.php';
    require_once __DIR__ . '/../includes/Checkout/Controller.php';

    $controller = new \BFBG\Checkout\Controller(
        new \BFBG\Admin\Settings(),
        new \BFBG\Payments\TransactionRepository()
    );

    $html = $controller->render_shortcode(array('amount' => '25.50', 'currency' => 'NGN'));
    if (strpos($html, 'bfbg-checkout') === false || !preg_match('/data-config="([^"]+)"/', $html, $matches)) {
        throw new \RuntimeException('Checkout shortcode did not render its signed configuration.');
    }

    $method = new \ReflectionMethod($controller, 'verify_config');
    $method->setAccessible(true);
    $config = $method->invoke($controller, html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'));
    if ($config !== array('amount' => '25.50', 'currency' => 'NGN', 'success_url' => 'https://merchant.example/checkout/?bfbg_return=1')) {
        throw new \RuntimeException('Signed checkout configuration did not preserve the configured amount and currency.');
    }

    $tampered = $method->invoke($controller, html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8') . 'x');
    if ($tampered !== null) {
        throw new \RuntimeException('Tampered checkout configuration was accepted.');
    }

    $normalized = $controller->render_shortcode(array('amount' => '00025.5', 'currency' => 'NGN'));
    if (strpos($normalized, 'NGN 25.50') === false) {
        throw new \\RuntimeException('The displayed shortcode amount was not normalized to the charge amount.');
    }

    $invalid = $controller->render_shortcode(array('amount' => '0', 'currency' => 'NGN'));
    if (strpos($invalid, 'configuration is invalid') === false) {
        throw new \RuntimeException('Invalid shortcode amount was not rejected.');
    }

    echo "Standalone checkout shortcode test passed.\n";
}
