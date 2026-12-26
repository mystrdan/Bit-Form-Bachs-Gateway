<?php

namespace BFBG\BitForm;

use BFBG\Payments\TransactionRepository;

if (!defined('ABSPATH')) {
    exit;
}

final class CustomPaymentAdapter
{
    private $repository;

    public function __construct(TransactionRepository $repository)
    {
        $this->repository = $repository;
    }

    public function register(): void
    {
        add_filter('bitform_custom_payment_verify', array($this, 'verify'), 10, 1);
        add_action('bitform_custom_payment_transaction_success', array($this, 'save'), 10, 1);
    }

    public function forward_verified_payment(array $payment, array $event_data)
    {
        if (!function_exists('rest_do_request')) {
            return new \WP_Error('bfbg_rest_unavailable', __('WordPress REST API is unavailable.', 'bit-form-bachs-gateway'));
        }

        $payload = array(
            'checkout_id' => (string) $payment['checkout_id'],
            'reference' => (string) $payment['reference'],
            'paymentType' => 'Bachs',
            'transactionId' => isset($event_data['charge']['id']) ? (string) $event_data['charge']['id'] : (isset($event_data['charge_id']) ? (string) $event_data['charge_id'] : ''),
            'metadata' => array(
                'formID' => (string) $payment['form_id'],
                'entryID' => (string) $payment['entry_id'],
                'fieldKey' => (string) $payment['field_key'],
            ),
            'amount' => (string) $payment['expected_amount'],
            'currency' => (string) $payment['currency'],
            'payment_status' => 'paid',
        );

        $request = new \WP_REST_Request('POST', '/bitform/v1/payments/custom_payment');
        $request->set_header('content-type', 'application/json');
        $request->set_body(wp_json_encode($payload));
        $response = rest_do_request($request);

        if (is_wp_error($response)) {
            return $response;
        }

        if (!($response instanceof \WP_REST_Response) || $response->get_status() < 200 || $response->get_status() >= 300) {
            return new \WP_Error('bfbg_bitform_callback_failed', __('Bit Form did not accept the verified payment callback.', 'bit-form-bachs-gateway'));
        }

        $saved_payment = $this->repository->find_by_checkout_id((string) $payment['checkout_id']);
        if (!$saved_payment || $saved_payment['status'] !== 'bitform_saved') {
            return new \WP_Error('bfbg_bitform_persistence_unconfirmed', __('Bit Form did not confirm that the payment was saved.', 'bit-form-bachs-gateway'));
        }

        return true;
    }

    public function verify($data): bool
    {
        $values = $this->to_array($data);
        $metadata = isset($values['metadata']) ? $this->to_array($values['metadata']) : array();
        $checkout_id = isset($values['checkout_id']) ? sanitize_text_field($values['checkout_id']) : '';

        if ($checkout_id === '' || empty($metadata)) {
            return false;
        }

        $payment = $this->repository->find_by_checkout_id($checkout_id);
        if (!$payment || $payment['status'] !== 'paid_verified') {
            return false;
        }

        $form_id = $metadata['formID'] ?? $metadata['formId'] ?? null;
        $entry_id = $metadata['entryID'] ?? $metadata['entryId'] ?? null;

        return $form_id !== null && $entry_id !== null && isset($metadata['fieldKey'])
            && ($values['paymentType'] ?? '') === 'Bachs'
            && ($values['payment_status'] ?? '') === 'paid'
            && (string) ($values['amount'] ?? '') === (string) $payment['expected_amount']
            && strtoupper((string) ($values['currency'] ?? '')) === (string) $payment['currency']
            && hash_equals((string) $payment['form_id'], (string) $form_id)
            && hash_equals((string) $payment['entry_id'], (string) $entry_id)
            && hash_equals((string) $payment['field_key'], (string) $metadata['fieldKey'])
            && hash_equals((string) $payment['reference'], (string) ($values['reference'] ?? ''));
    }

    public function save($data): void
    {
        $values = $this->to_array($data);
        $metadata = isset($values['metadata']) ? $this->to_array($values['metadata']) : array();
        $form_id = $metadata['formID'] ?? $metadata['formId'] ?? 0;
        $entry_id = $metadata['entryID'] ?? $metadata['entryId'] ?? 0;
        $checkout_id = isset($values['checkout_id']) ? sanitize_text_field($values['checkout_id']) : '';

        if (!$this->verify($values) || !$this->repository->claim_for_bitform($checkout_id)) {
            return;
        }

        $class_name = (new Compatibility())->get_custom_payment_class();
        if ($class_name === null) {
            $this->repository->update_status($checkout_id, 'review');
            return;
        }

        try {
            $payment_type = isset($values['paymentType']) ? sanitize_text_field($values['paymentType']) : 'Bachs';
            $transaction_id = isset($values['transactionId']) ? sanitize_text_field($values['transactionId']) : '';
            $payment_string = wp_json_encode($values);

            $payment_api = new $class_name();
            $payment_api->savePaymentInfo(
                (int) $form_id,
                (int) $entry_id,
                (string) $metadata['fieldKey'],
                $payment_type,
                $transaction_id,
                $payment_string
            );

            $this->repository->update_status($checkout_id, 'bitform_saved', $transaction_id);
        } catch (\Throwable $exception) {
            $this->repository->update_status($checkout_id, 'review');
        }
    }

    private function to_array($value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_object($value)) {
            return json_decode(wp_json_encode($value), true) ?: array();
        }

        return array();
    }
}
