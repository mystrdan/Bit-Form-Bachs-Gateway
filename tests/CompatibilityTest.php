<?php

namespace BitCode\BitFormPro\API {
    if (!defined('ABSPATH')) {
        define('ABSPATH', __DIR__);
    }

    class CustomPayment
    {
        public function savePaymentInfo()
        {
        }
    }
}

namespace {
    function add_filter()
    {
    }

    function add_action()
    {
    }

    require_once __DIR__ . '/../includes/BitForm/Compatibility.php';

    $compatibility = new \BFBG\BitForm\Compatibility();
    $status = $compatibility->get_status();

    if (!$compatibility->is_custom_payment_api_available()) {
        throw new \RuntimeException('Expected documented custom-payment API to be detected.');
    }

    if ($status['payment_class'] !== 'BitCode\\BitFormPro\\API\\CustomPayment') {
        throw new \RuntimeException('Unexpected payment persistence class.');
    }

    if ($status['native_gateway_registration'] !== false) {
        throw new \RuntimeException('Native gateway registration must not be reported as available.');
    }

    echo "Compatibility capability test passed.\n";
}
