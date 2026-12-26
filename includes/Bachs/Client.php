<?php

namespace BFBG\Bachs;

if (!defined('ABSPATH')) {
    exit;
}

final class Client
{
    private const SANDBOX_API = 'https://sandbox-api.bachs.io';
    private $settings;

    public function __construct($settings)
    {
        $this->settings = $settings;
    }

    public function get_checkout_settings()
    {
        $api_key = $this->settings->get_api_key();
        if ($api_key === '' || strpos($api_key, 'sk_sandbox_') !== 0) {
            return new \\WP_Error('bfbg_missing_sandbox_key', __('A valid Bachs sandbox key is required.', 'bit-form-bachs-gateway'));
        }

        $response = wp_remote_get(
            self::SANDBOX_API . '/v1/accounts/checkout/settings',
            array(
                'timeout' => 15,
                'redirection' => 0,
                'headers' => array('Authorization' => 'Bearer ' . $api_key),
            )
        );

        if (is_wp_error($response)) {
            return new \\WP_Error('bfbg_bachs_network_error', __('Could not connect to Bachs sandbox.', 'bit-form-bachs-gateway'));
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300 || !is_array($body)) {
            return new \\WP_Error('bfbg_bachs_connection_failed', __('Bachs sandbox connection check failed. Verify the key and its permissions.', 'bit-form-bachs-gateway'), array('http_status' => $status));
        }

        return $body;
    }

    public function create_embedded_checkout(array $args)
    {
        $api_key = $this->settings->get_api_key();
        if ($api_key === '' || strpos($api_key, 'sk_sandbox_') !== 0) {
            return new \WP_Error('bfbg_missing_sandbox_key', __('A valid Bachs sandbox key is required.', 'bit-form-bachs-gateway'));
        }

        $payload = array(
            'ui_mode' => 'embedded',
            'pricing' => array(
                'currency' => $args['currency'],
                'amount' => $args['amount'],
            ),
            'success_url' => $args['success_url'],
            'reference' => $args['reference'],
            'metadata' => $args['metadata'],
        );

        $response = wp_remote_post(
            self::SANDBOX_API . '/v1/checkout-sessions',
            array(
                'timeout' => 20,
                'redirection' => 0,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $api_key,
                    'Content-Type' => 'application/json',
                    'Idempotency-Key' => $args['idempotency_key'],
                ),
                'body' => wp_json_encode($payload),
            )
        );

        if (is_wp_error($response)) {
            return new \WP_Error('bfbg_bachs_network_error', __('Could not connect to Bachs sandbox.', 'bit-form-bachs-gateway'));
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($status < 200 || $status >= 300 || !is_array($body)) {
            return new \WP_Error('bfbg_bachs_api_error', __('Bachs sandbox rejected the checkout request.', 'bit-form-bachs-gateway'), array('http_status' => $status));
        }

        if (
            empty($body['checkout_id'])
            || empty($body['client_secret'])
            || !isset($body['amount'], $body['currency'])
            || strtoupper((string) $body['currency']) !== $args['currency']
            || (string) $body['amount'] !== $args['amount']
        ) {
            return new \WP_Error('bfbg_bachs_invalid_response', __('Bachs returned an incomplete or mismatched checkout session.', 'bit-form-bachs-gateway'));
        }

        return array(
            'checkout_id' => sanitize_text_field($body['checkout_id']),
            'client_secret' => sanitize_text_field($body['client_secret']),
            'expires_at' => isset($body['expires_at']) ? sanitize_text_field($body['expires_at']) : '',
        );
    }
}
