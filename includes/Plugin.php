<?php

namespace BFBG;

if (!defined('ABSPATH')) {
    exit;
}

require_once BFBG_PATH . 'includes/BitForm/Compatibility.php';
require_once BFBG_PATH . 'includes/BitForm/CustomPaymentAdapter.php';
require_once BFBG_PATH . 'includes/FluentForms/Compatibility.php';
require_once BFBG_PATH . 'includes/Admin/Settings.php';
require_once BFBG_PATH . 'includes/Admin/Transactions.php';
require_once BFBG_PATH . 'includes/Payments/Schema.php';
require_once BFBG_PATH . 'includes/Payments/TransactionRepository.php';
require_once BFBG_PATH . 'includes/Payments/CheckoutService.php';
require_once BFBG_PATH . 'includes/Checkout/Controller.php';
require_once BFBG_PATH . 'includes/Bachs/Client.php';
require_once BFBG_PATH . 'includes/Bachs/WebhookVerifier.php';
require_once BFBG_PATH . 'includes/Bachs/WebhookController.php';

final class Plugin
{
    private static ?self $instance = null;

    private bool $booted = false;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public static function activate(): void
    {
        if (PHP_VERSION_ID < 80000) {
            deactivate_plugins(plugin_basename(BFBG_FILE));
            wp_die(
                esc_html__('Bit Form – Bachs Gateway requires PHP 8.0 or newer.', 'bit-form-bachs-gateway'),
                esc_html__('Plugin requirements not met', 'bit-form-bachs-gateway'),
                array('back_link' => true)
            );
        }

        if (version_compare(get_bloginfo('version'), '6.5', '<')) {
            deactivate_plugins(plugin_basename(BFBG_FILE));
            wp_die(
                esc_html__('Bit Form – Bachs Gateway requires WordPress 6.5 or newer.', 'bit-form-bachs-gateway'),
                esc_html__('Plugin requirements not met', 'bit-form-bachs-gateway'),
                array('back_link' => true)
            );
        }

        Payments\Schema::install();
    }

    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $this->booted = true;

        load_plugin_textdomain(
            'bit-form-bachs-gateway',
            false,
            dirname(plugin_basename(BFBG_FILE)) . '/languages'
        );

        $settings = new Admin\Settings();
        $settings->register();

        add_action('wp_enqueue_scripts', static function (): void {
            wp_register_script('bfbg-bachs-elements', 'https://sandbox-checkout.bachs.io/v1/bachs.js', array(), null, true);
            wp_register_script('bfbg-checkout', BFBG_URL . 'assets/js/checkout.js', array('bfbg-bachs-elements'), BFBG_VERSION, true);
            wp_register_style('bfbg-checkout', BFBG_URL . 'assets/css/checkout.css', array(), BFBG_VERSION);
        });

        $repository = new Payments\TransactionRepository();
        (new Admin\Transactions($repository))->register();
        (new Checkout\Controller($settings, $repository))->register();
        $compatibility = new BitForm\Compatibility();
        $bitform_adapter = null;

        // Bit Form Pro is an optional integration. The core plugin must boot
        // without Bit Form or Bit Form Pro; only register this adapter when
        // its documented custom-payment API is present.
        if ($compatibility->is_custom_payment_api_available()) {
            $bitform_adapter = new BitForm\CustomPaymentAdapter($repository);
            $bitform_adapter->register();
        }

        $webhook = new Bachs\WebhookController(
            $settings,
            new Bachs\WebhookVerifier(),
            $repository,
            $bitform_adapter
        );
        $webhook->register();

    }

}
