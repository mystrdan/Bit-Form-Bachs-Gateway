<?php

namespace BFBG\Bachs;

use BFBG\BitForm\CustomPaymentAdapter;
use BFBG\Payments\TransactionRepository;

if (!defined('ABSPATH')) {
    exit;
}

final class WebhookController
{
    private $settings;
    private $verifier;
    private $repository;
    private $bitform_adapter;

    public function __construct($settings, WebhookVerifier $verifier, TransactionRepository $repository, ?CustomPaymentAdapter $bitform_adapter = null)
    {
        $this->settings = $settings;
        $this->verifier = $verifier;
        $this->repository = $repository;
        $this->bitform_adapter = $bitform_adapter;
    }

    public function register(): void
    {
        add_action('rest_api_init', array($this, 'register_route'));
    }

    public function register_route(): void
    {
        register_rest_route(
            'bfbg/v1',
            '/webhook',
            array(
                'methods' => 'POST',
                'callback' => array($this, 'handle'),
                'permission_callback' => '__return_true',
            )
        );
    }

    public function handle(\WP_REST_Request $request)
    {
        $raw_body = $request->get_body();
        $signature = (string) $request->get_header('x-bachs-signature-v2');
        $secret = $this->settings->get_webhook_secret();

        if (!$this->verifier->verify($signature, $raw_body, $secret)) {
            return new \WP_REST_Response(array('error' => 'invalid_signature'), 400);
        }

        $event = json_decode($raw_body, true);
        if (!is_array($event) || empty($event['id']) || empty($event['type']) || !is_array($event['data'] ?? null)) {
            return new \WP_REST_Response(array('error' => 'invalid_event'), 400);
        }

        $event_id = sanitize_text_field($event['id']);
        $event_type = sanitize_text_field($event['type']);
        $data = $event['data'];
        $checkout_id = isset($data['checkout_id']) ? sanitize_text_field($data['checkout_id']) : '';

        if ($this->repository->has_event($event_id)) {
            return new \WP_REST_Response(array('received' => true, 'duplicate' => true), 200);
        }

        $outcome = 'ignored';

        if (in_array($event_type, array('checkout.completed', 'collection.succeeded'), true)) {
            if ($checkout_id === '') {
                return new \WP_REST_Response(array('error' => 'missing_checkout_id'), 400);
            }

            $payment = $this->repository->find_by_checkout_id($checkout_id);
            if (!$payment) {
                return new \WP_REST_Response(array('error' => 'unknown_checkout'), 404);
            }

            $amount = isset($data['amount']) ? (string) $data['amount'] : '';
            $currency = isset($data['currency']) ? strtoupper((string) $data['currency']) : '';
            $reference = isset($data['reference']) ? (string) $data['reference'] : '';
            $metadata = isset($data['metadata']) && is_array($data['metadata']) ? $data['metadata'] : array();
            $metadata_matches = ($payment['integration'] ?? 'bitform') !== 'bitform' || (isset($metadata['formID'], $metadata['entryID'], $metadata['fieldKey'])
                && hash_equals((string) $payment['form_id'], (string) $metadata['formID'])
                && hash_equals((string) $payment['entry_id'], (string) $metadata['entryID'])
                && hash_equals((string) $payment['field_key'], (string) $metadata['fieldKey']));

            if (
                !$metadata_matches
                || $amount !== (string) $payment['expected_amount']
                || $currency !== (string) $payment['currency']
                || !hash_equals((string) $payment['reference'], $reference)
            ) {
                if (in_array($payment['status'], array('pending', 'underpaid', 'failed'), true)) {
                    if (!$this->repository->update_status($checkout_id, 'review')) {
                        return new \\WP_REST_Response(array('error' => 'payment_update_failed'), 500);
                    }
                    $outcome = 'mismatch';
                } else {
                    // Never downgrade an already verified or fulfilled payment because a later event conflicts.
                    $outcome = 'mismatch_after_payment';
                }
            } elseif (($event_type === 'checkout.completed' && ($data['payment_status'] ?? '') === 'paid')
                || ($event_type === 'collection.succeeded' && strtoupper((string) ($data['status'] ?? '')) === 'SUCCEEDED')) {
                if ($payment['status'] === 'review' || $payment['status'] === 'bitform_processing') {
                    return new \WP_REST_Response(array('error' => 'manual_review_required'), 500);
                }

                if ($payment['status'] === 'bitform_saved') {
                    $outcome = 'bitform_saved';
                } else {
                    $charge_id = isset($data['charge']['id']) ? sanitize_text_field($data['charge']['id']) : (isset($data['charge_id']) ? sanitize_text_field($data['charge_id']) : '');
                    if (in_array($payment['status'], array('pending', 'underpaid', 'failed'), true)
                        && !$this->repository->update_status($checkout_id, 'paid_verified', $charge_id)) {
                        return new \WP_REST_Response(array('error' => 'payment_update_failed'), 500);
                    }

                    $payment = $this->repository->find_by_checkout_id($checkout_id);
                    if (!$payment || $payment['status'] !== 'paid_verified') {
                        return new \WP_REST_Response(array('error' => 'payment_not_ready'), 500);
                    }

                    if (($payment['integration'] ?? 'bitform') === 'bitform') {
                        if ($this->bitform_adapter === null) {
                            return new \WP_REST_Response(array('error' => 'bitform_integration_unavailable'), 503);
                        }
                        $forwarded = $this->bitform_adapter->forward_verified_payment($payment, $data);
                        if (is_wp_error($forwarded)) {
                            return new \WP_REST_Response(array('error' => 'bitform_persistence_failed'), 500);
                        }
    
                        $outcome = 'bitform_saved';
                    } else {
                        $outcome = 'paid_verified';
                    }
                }
            } else {
                $outcome = 'not_paid';
            }
        } elseif ($event_type === 'checkout.expired') {
            if ($checkout_id !== '') {
                $payment = $this->repository->find_by_checkout_id($checkout_id);
                if ($payment && $payment['status'] === 'pending' && !$this->repository->update_status($checkout_id, 'expired')) {
                    return new \WP_REST_Response(array('error' => 'payment_update_failed'), 500);
                }
                $outcome = $payment ? 'expired' : 'unknown_checkout';
            }
        } elseif ($event_type === 'collection.underpaid') {
            if ($checkout_id !== '') {
                $payment = $this->repository->find_by_checkout_id($checkout_id);
                if ($payment && in_array($payment['status'], array('pending', 'underpaid'), true) && !$this->repository->update_status($checkout_id, 'underpaid')) {
                    return new \WP_REST_Response(array('error' => 'payment_update_failed'), 500);
                }
                $outcome = $payment ? 'underpaid' : 'unknown_checkout';
            }
        } elseif ($event_type === 'collection.failed') {
            if ($checkout_id !== '') {
                $payment = $this->repository->find_by_checkout_id($checkout_id);
                if ($payment && in_array($payment['status'], array('pending', 'failed'), true) && !$this->repository->update_status($checkout_id, 'failed')) {
                    return new \WP_REST_Response(array('error' => 'payment_update_failed'), 500);
                }
                $outcome = $payment ? 'failed' : 'unknown_checkout';
            }
        }

        if (!$this->repository->record_event($event_id, $event_type, $checkout_id, $outcome)) {
            return new \WP_REST_Response(array('error' => 'event_persistence_failed'), 500);
        }

        return new \WP_REST_Response(array('received' => true), 200);
    }
}
