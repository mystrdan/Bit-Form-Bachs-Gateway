<?php

namespace {
    if (!defined('ABSPATH')) {
        define('ABSPATH', __DIR__);
    }

    require_once __DIR__ . '/../includes/Bachs/WebhookVerifier.php';

    $verifier = new \BFBG\Bachs\WebhookVerifier();
    $secret = 'test_webhook_secret_only';
    $timestamp = time();
    $body = '{"id":"evt_test_123","type":"checkout.completed"}';
    $signature = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    $header = 't=' . $timestamp . ',v1=' . $signature;

    if (!$verifier->verify($header, $body, $secret)) {
        throw new \RuntimeException('A valid signature should pass.');
    }

    if ($verifier->verify($header, $body . ' ', $secret)) {
        throw new \RuntimeException('A modified raw body must fail.');
    }

    if ($verifier->verify($header, $body, 'wrong_secret')) {
        throw new \RuntimeException('A wrong secret must fail.');
    }

    $stale = 't=' . ($timestamp - 1000) . ',v1=' . $signature;
    if ($verifier->verify($stale, $body, $secret)) {
        throw new \RuntimeException('A stale signature must fail.');
    }

    echo "Webhook verifier tests passed.\n";
}
