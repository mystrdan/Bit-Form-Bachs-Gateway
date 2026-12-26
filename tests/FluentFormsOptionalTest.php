<?php

namespace {
    if (!defined('ABSPATH')) {
        define('ABSPATH', __DIR__);
    }

    require_once __DIR__ . '/../includes/FluentForms/Compatibility.php';

    $compatibility = new \BFBG\FluentForms\Compatibility();

    if ($compatibility->is_payment_api_available()) {
        throw new \RuntimeException('Fluent Forms Pro APIs must not be assumed when Fluent Forms is absent.');
    }

    $status = $compatibility->get_status();
    if ($status['ready_for_checkout_handoff']) {
        throw new \RuntimeException('Missing Fluent Forms Pro must not be reported as checkout-ready.');
    }

    echo "Fluent Forms optional-dependency test passed.\n";
}
