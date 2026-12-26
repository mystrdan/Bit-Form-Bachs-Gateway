<?php

namespace BFBG;

if (!defined('ABSPATH')) {
    exit;
}

require_once BFBG_PATH . 'includes/BitForm/Compatibility.php';
require_once BFBG_PATH . 'includes/BitForm/CustomPaymentAdapter.php';
require_once BFBG_PATH . 'includes/Admin/Settings.php';
require_once BFBG_PATH . 'includes/Payments/Schema.php';
require_once BFBG_PATH . 'includes/Payments/TransactionRepository.php';
require_once BFBG_PATH . 'includes/Payments/CheckoutService.php';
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

        $repository = new Payments\TransactionRepository();
        $bitform_adapter = new BitForm\CustomPaymentAdapter($repository);
        $bitform_adapter->register();

        $webhook = new Bachs\WebhookController(
            $settings,
            new Bachs\WebhookVerifier(),
            $repository,
            $bitform_adapter
        );
        $webhook->register();

        add_action('admin_notices', array($this, 'render_compatibility_notice'));
    }

    public function render_compatibility_notice(): void
    {
        if (!is_admin() || !current_user_can('activate_plugins')) {
            return;
        }

        $compatibility = new BitForm\Compatibility();

        if ($compatibility->is_custom_payment_api_available()) {
            return;
        }

        echo '<div class="notice notice-warning"><p>';
        echo esc_html__(
            'Bit Form – Bachs Gateway is installed, but the Bit Form Pro custom-payment API was not detected. Payment processing is unavailable until a compatible Bit Form Pro version is active.',
            'bit-form-bachs-gateway'
        );
        echo '</p></div>';
    }
}
