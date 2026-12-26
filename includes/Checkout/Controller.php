<?php

namespace BFBG\Checkout;

use BFBG\Admin\Settings;
use BFBG\Bachs\Client;
use BFBG\Payments\CheckoutService;
use BFBG\Payments\TransactionRepository;

if (!defined('ABSPATH')) {
    exit;
}

final class Controller
{
    private $settings;
    private $repository;
    private $service;

    public function __construct(Settings $settings, TransactionRepository $repository)
    {
        $this->settings = $settings;
        $this->repository = $repository;
        $this->service = new CheckoutService(new Client($settings), $repository);
    }

    public function register(): void
    {
        add_shortcode('bfbg_checkout', array($this, 'render_shortcode'));
        add_action('rest_api_init', array($this, 'register_routes'));
    }

    public function render_shortcode($attributes = array()): string
    {
        $attributes = shortcode_atts(array(
            'amount' => '',
            'currency' => 'USD',
            'button' => __('Continue to payment', 'bit-form-bachs-gateway'),
            'title' => '',
        ), $attributes, 'bfbg_checkout');

        $amount = trim((string) $attributes['amount']);
        $currency = strtoupper(sanitize_text_field($attributes['currency']));
        if (!preg_match('/^[0-9]{1,12}(\.[0-9]{1,2})?$/', $amount)
            || trim(str_replace('.', '', $amount), '0') === ''
            || !preg_match('/^[A-Z]{3}$/', $currency)) {
            return '<p class="bfbg-error">' . esc_html__('Checkout configuration is invalid. Please contact the site administrator.', 'bit-form-bachs-gateway') . '</p>';
        }

        $amount_parts = explode('.', $amount, 2);
        $whole_amount = ltrim($amount_parts[0], '0');
        $whole_amount = $whole_amount === '' ? '0' : $whole_amount;
        $fraction_amount = isset($amount_parts[1]) ? str_pad($amount_parts[1], 2, '0') : '00';
        $amount = $whole_amount . '.' . $fraction_amount;

        $page_url = get_permalink();
        if (!is_string($page_url) || $page_url === '') {
            $page_url = home_url('/');
        }
        $success_url = add_query_arg('bfbg_return', '1', $page_url);
        $token = $this->sign_config(array('amount' => $amount, 'currency' => $currency, 'success_url' => $success_url));
        $id = wp_unique_id('bfbg-checkout-');
        wp_enqueue_script('bfbg-bachs-elements');
        wp_enqueue_script('bfbg-checkout');
        wp_enqueue_style('bfbg-checkout');

        ob_start();
        ?>
        <section class="bfbg-checkout" id="<?php echo esc_attr($id); ?>" data-config="<?php echo esc_attr($token); ?>" data-rest="<?php echo esc_url(rest_url('bfbg/v1/checkout')); ?>" data-status="<?php echo esc_url(rest_url('bfbg/v1/status')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>">
            <?php if ($attributes['title'] !== '') : ?>
                <h3><?php echo esc_html($attributes['title']); ?></h3>
            <?php endif; ?>
            <p class="bfbg-total"><?php echo esc_html($currency . ' ' . $amount); ?></p>
            <div class="bfbg-payment-element" aria-live="polite"></div>
            <div class="bfbg-verification"></div>
            <p class="bfbg-message" role="status" aria-live="polite"></p>
            <div class="bfbg-actions">
                <button type="button" class="bfbg-start"><?php echo esc_html($attributes['button']); ?></button>
                <button type="button" class="bfbg-cancel" hidden><?php echo esc_html__('Cancel current attempt', 'bit-form-bachs-gateway'); ?></button>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }

    public function register_routes(): void
    {
        register_rest_route('bfbg/v1', '/checkout', array(
            'methods' => 'POST',
            'callback' => array($this, 'create_checkout'),
            'permission_callback' => '__return_true',
        ));
        register_rest_route('bfbg/v1', '/status', array(
            'methods' => 'POST',
            'callback' => array($this, 'payment_status'),
            'permission_callback' => '__return_true',
        ));
    }

    public function create_checkout(\WP_REST_Request $request)
    {
        if (!$this->valid_nonce($request) || !$this->within_rate_limit()) {
            return new \WP_REST_Response(array('error' => 'request_not_allowed'), 429);
        }

        $config = $this->verify_config((string) $request->get_param('config'));
        if (!$config) {
            return new \WP_REST_Response(array('error' => 'invalid_checkout_configuration'), 400);
        }

        $result = $this->service->create(array(
            'integration' => 'standalone',
            'amount' => $config['amount'],
            'currency' => $config['currency'],
            'success_url' => $config['success_url'] ?? home_url('/'),
        ));

        if (is_wp_error($result)) {
            return new \WP_REST_Response(array('error' => $result->get_error_code()), 400);
        }

        return new \WP_REST_Response($result, 201);
    }

    public function payment_status(\WP_REST_Request $request)
    {
        if (!$this->valid_nonce($request)) {
            return new \WP_REST_Response(array('error' => 'request_not_allowed'), 403);
        }

        $token = sanitize_text_field((string) $request->get_param('payment_token'));
        $checkout_id = sanitize_text_field((string) $request->get_param('checkout_id'));

        if ($token !== '' && preg_match('/^[a-f0-9-]{36}$/i', $token)) {
            $payment = $this->repository->find_by_payment_uuid($token);
        } elseif ($checkout_id !== '' && preg_match('/^chk_[A-Za-z0-9_]+$/', $checkout_id)) {
            $payment = $this->repository->find_by_checkout_id($checkout_id);
        } else {
            return new \WP_REST_Response(array('error' => 'invalid_payment_lookup'), 400);
        }
        if (!$payment) {
            return new \WP_REST_Response(array('error' => 'payment_not_found'), 404);
        }

        return new \WP_REST_Response(array(
            'status' => sanitize_key($payment['status']),
            'confirmed' => in_array($payment['status'], array('paid_verified', 'bitform_saved'), true),
        ), 200);
    }

    private function valid_nonce(\WP_REST_Request $request): bool
    {
        return (bool) wp_verify_nonce((string) $request->get_header('x-wp-nonce'), 'wp_rest');
    }

    private function within_rate_limit(): bool
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
        $key = 'bfbg_rl_' . substr(hash_hmac('sha256', $ip, wp_salt('auth')), 0, 32);
        $count = (int) get_transient($key);
        if ($count >= 8) {
            return false;
        }
        set_transient($key, $count + 1, 10 * MINUTE_IN_SECONDS);
        return true;
    }

    private function sign_config(array $config): string
    {
        $payload = rtrim(strtr(base64_encode(wp_json_encode($config)), '+/', '-_'), '=');
        $signature = hash_hmac('sha256', $payload, wp_salt('auth'));

        return $payload . '.' . $signature;
    }

    private function verify_config(string $token): ?array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            return null;
        }

        $expected = hash_hmac('sha256', $parts[0], wp_salt('auth'));
        if (!hash_equals($expected, $parts[1])) {
            return null;
        }

        $encoded = strtr($parts[0], '-_', '+/');
        $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $decoded = base64_decode($encoded, true);
        $config = $decoded === false ? null : json_decode($decoded, true);

        if (!is_array($config) || !isset($config['amount'], $config['currency'])) {
            return null;
        }

        return $config;
    }
}
