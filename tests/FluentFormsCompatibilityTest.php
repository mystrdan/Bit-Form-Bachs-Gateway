<?php

namespace FluentFormPro\Payments\PaymentMethods {
    if (!defined('ABSPATH')) {
        define('ABSPATH', __DIR__);
    }

    class BasePaymentMethod
    {
        public function getGlobalFields() {}
        public function getGlobalSettings() {}
    }
    class BaseProcessor
    {
        public function init() {}
        public function handlePaymentAction() {}
    }
}

namespace {
    require_once __DIR__ . '/../includes/FluentForms/Compatibility.php';

    $compatibility = new \BFBG\FluentForms\Compatibility();
    $status = $compatibility->get_status();

    if (!$compatibility->is_payment_api_available()) {
        throw new \RuntimeException('Expected Fluent Forms Pro payment APIs to be detected.');
    }

    if (!$status['requires_pro'] || $status['ready_for_checkout_handoff']) {
        throw new \RuntimeException('Fluent Forms Pro must remain optional and unverified until the adapter is tested.');
    }

    echo "Fluent Forms capability test passed.\n";
}
