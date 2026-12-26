<?php

namespace BFBG\BitForm;

if (!defined('ABSPATH')) {
    exit;
}

final class Compatibility
{
    /**
     * Bit Form's published custom-payment example documents this class name.
     * Keep the adapter tied to that public contract until Bit Apps documents
     * a replacement class or a new external gateway API.
     */
    private const CUSTOM_PAYMENT_CLASSES = array(
        'BitCode\\BitFormPro\\API\\CustomPayment',
    );

    public function get_custom_payment_class()
    {
        foreach (self::CUSTOM_PAYMENT_CLASSES as $class_name) {
            if (class_exists($class_name) && method_exists($class_name, 'savePaymentInfo')) {
                return $class_name;
            }
        }

        return null;
    }

    public function is_custom_payment_api_available(): bool
    {
        return $this->get_custom_payment_class() !== null
            && function_exists('add_filter')
            && function_exists('add_action');
    }

    public function get_status(): array
    {
        $payment_class = $this->get_custom_payment_class();
        $hooks_available = function_exists('add_filter') && function_exists('add_action');
        $api_available = $payment_class !== null && $hooks_available;

        return array(
            'supported' => $api_available,
            'adapter' => 'bitform-pro-custom-payment-webhook',
            'payment_class' => $payment_class,
            'persistence_method' => $payment_class !== null ? 'savePaymentInfo' : null,
            'verification_filter_available' => function_exists('add_filter'),
            'success_action_available' => function_exists('add_action'),
            'native_gateway_registration' => false,
            'reason' => $api_available
                ? 'The documented custom-payment persistence class and WordPress hooks are available. End-to-end compatibility still requires a sandbox integration test.'
                : 'A required documented Bit Form Pro custom-payment capability is missing. Payment processing must remain disabled.',
        );
    }
}
