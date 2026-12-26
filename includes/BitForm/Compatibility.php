<?php

namespace BFBG\BitForm;

if (!defined('ABSPATH')) {
    exit;
}

final class Compatibility
{
    /**
     * Check for the documented Bit Form Pro payment persistence API.
     *
     * This is a preliminary capability check. The installed Pro version and
     * the full callback lifecycle still require an integration test.
     */
    public function is_custom_payment_api_available(): bool
    {
        return class_exists('BitCode\\BitFormPro\\API\\CustomPayment')
            && function_exists('add_filter')
            && function_exists('add_action');
    }

    public function get_status(): array
    {
        $api_available = $this->is_custom_payment_api_available();

        return array(
            'supported' => $api_available,
            'adapter' => 'bitform-pro-custom-payment-webhook',
            'native_gateway_registration' => false,
            'reason' => $api_available
                ? 'The documented Bit Form Pro CustomPayment class is available. Full runtime compatibility is not yet verified.'
                : 'The documented Bit Form Pro CustomPayment class is not available.',
        );
    }
}
