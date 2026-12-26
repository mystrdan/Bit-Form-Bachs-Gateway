<?php

namespace BFBG\Payments;

if (!defined('ABSPATH')) {
    exit;
}

final class CheckoutService
{
    private $client;
    private $repository;

    public function __construct($client, TransactionRepository $repository)
    {
        $this->client = $client;
        $this->repository = $repository;
    }

    public function create(array $input)
    {
        $amount = isset($input['amount']) ? trim((string) $input['amount']) : '';
        $currency = isset($input['currency']) ? strtoupper(sanitize_text_field($input['currency'])) : '';
        $integration = isset($input['integration']) ? sanitize_key($input['integration']) : 'standalone';
        $form_id = isset($input['form_id']) ? absint($input['form_id']) : 0;
        $entry_id = isset($input['entry_id']) ? absint($input['entry_id']) : 0;
        $field_key = isset($input['field_key']) ? sanitize_text_field($input['field_key']) : '';

        if (!preg_match('/^[0-9]{1,12}(\.[0-9]{1,2})?$/', $amount) || trim(str_replace('.', '', $amount), '0') === '') {
            return new \WP_Error('bfbg_invalid_amount', __('The payment amount is invalid.', 'bit-form-bachs-gateway'));
        }

        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            return new \WP_Error('bfbg_invalid_currency', __('The payment currency must be a three-letter ISO code.', 'bit-form-bachs-gateway'));
        }

        if (!in_array($integration, array('standalone', 'bitform'), true)) {
            return new \WP_Error('bfbg_invalid_integration', __('The checkout integration mode is invalid.', 'bit-form-bachs-gateway'));
        }

        if ($integration === 'bitform' && ($form_id < 1 || $entry_id < 1 || $field_key === '' || strlen($field_key) > 191)) {
            return new \WP_Error('bfbg_invalid_bitform_context', __('A valid Bit Form form, entry and payment field are required.', 'bit-form-bachs-gateway'));
        }

        $amount_parts = explode('.', $amount, 2);
        $whole = ltrim($amount_parts[0], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = isset($amount_parts[1]) ? str_pad($amount_parts[1], 2, '0') : '00';
        $amount = $whole . '.' . $fraction;

        $uuid = wp_generate_uuid4();
        $reference = 'bfbg-' . str_replace('-', '', $uuid);
        $success_url = home_url('/');
        if (!empty($input['success_url'])) {
            $candidate_url = esc_url_raw((string) $input['success_url']);
            $candidate_host = wp_parse_url($candidate_url, PHP_URL_HOST);
            $candidate_scheme = strtolower((string) wp_parse_url($candidate_url, PHP_URL_SCHEME));
            $site_host = wp_parse_url(home_url('/'), PHP_URL_HOST);

            if ($candidate_scheme !== 'https' || !$candidate_host || !$site_host || !hash_equals(strtolower($site_host), strtolower($candidate_host))) {
                return new \WP_Error('bfbg_invalid_return_url', __('The checkout return URL must belong to this WordPress site.', 'bit-form-bachs-gateway'));
            }

            $success_url = $candidate_url;
        }

        $session = $this->client->create_embedded_checkout(array(
            'amount' => $amount,
            'currency' => $currency,
            'success_url' => $success_url,
            'reference' => $reference,
            'idempotency_key' => $reference . '-create',
            'metadata' => $integration === 'bitform' ? array(
                'formID' => (string) $form_id,
                'entryID' => (string) $entry_id,
                'fieldKey' => $field_key,
            ) : array(),
        ));

        if (is_wp_error($session)) {
            return $session;
        }

        $created = $this->repository->create(array(
            'payment_uuid' => $uuid,
            'checkout_id' => $session['checkout_id'],
            'reference' => $reference,
            'integration' => $integration,
            'form_id' => $integration === 'bitform' ? $form_id : null,
            'entry_id' => $integration === 'bitform' ? $entry_id : null,
            'field_key' => $integration === 'bitform' ? $field_key : null,
            'expected_amount' => $amount,
            'currency' => $currency,
        ));

        if (!$created) {
            return new \WP_Error('bfbg_transaction_store_failed', __('The checkout was created but could not be safely linked to a local transaction. Do not retry payment; contact the site administrator.', 'bit-form-bachs-gateway'));
        }

        return array(
            'checkout_id' => $session['checkout_id'],
            'payment_token' => $uuid,
            'client_secret' => $session['client_secret'],
            'expires_at' => $session['expires_at'],
        );
    }
}
