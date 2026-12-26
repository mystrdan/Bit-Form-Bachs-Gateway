<?php

namespace BFBG\Bachs;

if (!defined('ABSPATH')) {
    exit;
}

final class WebhookVerifier
{
    public function verify(string $header, string $raw_body, string $secret, int $tolerance = 300): bool
    {
        if ($header === '' || $raw_body === '' || $secret === '') {
            return false;
        }

        $timestamp = null;
        $signatures = array();

        foreach (explode(',', $header) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }

            if ($pair[0] === 't' && ctype_digit($pair[1])) {
                $timestamp = (int) $pair[1];
            } elseif ($pair[0] === 'v1' && preg_match('/^[a-f0-9]{64}$/i', $pair[1])) {
                $signatures[] = strtolower($pair[1]);
            }
        }

        if ($timestamp === null || empty($signatures) || abs(time() - $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $raw_body, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
