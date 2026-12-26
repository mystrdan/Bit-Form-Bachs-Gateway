<?php

namespace BFBG\FluentForms;

if (!defined('ABSPATH')) {
    exit;
}

final class Compatibility
{
    private const PAYMENT_METHOD_CLASS = 'FluentFormPro\\Payments\\PaymentMethods\\BasePaymentMethod';
    private const PAYMENT_PROCESSOR_CLASS = 'FluentFormPro\\Payments\\PaymentMethods\\BaseProcessor';

    public function get_status(): array
    {
        $method_available = class_exists(self::PAYMENT_METHOD_CLASS)
            && method_exists(self::PAYMENT_METHOD_CLASS, 'getGlobalFields')
            && method_exists(self::PAYMENT_METHOD_CLASS, 'getGlobalSettings');
        $processor_available = class_exists(self::PAYMENT_PROCESSOR_CLASS)
            && method_exists(self::PAYMENT_PROCESSOR_CLASS, 'init')
            && method_exists(self::PAYMENT_PROCESSOR_CLASS, 'handlePaymentAction');

        return array(
            'installed' => function_exists('fluentForm') || defined('FLUENTFORM'),
            'payment_method_api' => $method_available,
            'payment_processor_api' => $processor_available,
            'required_method_contract' => $method_available,
            'required_processor_contract' => $processor_available,
            'supported' => $method_available && $processor_available,
            'native_payment_method_extension' => $method_available && $processor_available,
            'requires_pro' => true,
            'ready_for_checkout_handoff' => false,
            'reason' => ($method_available && $processor_available)
                ? 'Fluent Forms Pro payment extension classes are available. The Bachs processor and verified webhook-to-submission reconciliation still require implementation and sandbox testing.'
                : 'The documented Fluent Forms Pro payment extension classes are not both available. Standalone Bachs checkout remains independent.',
        );
    }

    public function is_payment_api_available(): bool
    {
        $status = $this->get_status();

        return $status['payment_method_api'] && $status['payment_processor_api'];
    }
}
