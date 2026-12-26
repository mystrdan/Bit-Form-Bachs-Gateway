<?php

namespace BFBG\Admin;

if (!defined('ABSPATH')) {
    exit;
}

final class Settings
{
    private const OPTION = 'bfbg_settings';

    public function register(): void
    {
        add_action('admin_menu', array($this, 'add_menu'));
        add_action('admin_post_bfbg_save_settings', array($this, 'save'));
        add_action('admin_post_bfbg_test_connection', array($this, 'test_connection'));
    }

    public function add_menu(): void
    {
        add_options_page(
            __('Bit Form Bachs', 'bit-form-bachs-gateway'),
            __('Bit Form Bachs', 'bit-form-bachs-gateway'),
            'manage_options',
            'bfbg-settings',
            array($this, 'render')
        );
    }

    public function get(): array
    {
        $saved = get_option(self::OPTION, array());

        return wp_parse_args(
            is_array($saved) ? $saved : array(),
            array(
                'environment' => 'sandbox',
                'sandbox_api_key' => '',
                'webhook_secret' => '',
                'debug_logging' => false,
                'connection_test' => array(),
            )
        );
    }

    public function get_api_key(): string
    {
        return (string) $this->get()['sandbox_api_key'];
    }

    public function get_webhook_secret(): string
    {
        return (string) $this->get()['webhook_secret'];
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = $this->get();
        $bitform_status = (new \BFBG\BitForm\Compatibility())->get_status();
        $fluent_status = (new \BFBG\FluentForms\Compatibility())->get_status();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Bit Form – Bachs Gateway', 'bit-form-bachs-gateway'); ?></h1>
            <p><?php echo esc_html__('Development is sandbox-only. Live credentials and live transactions are not supported.', 'bit-form-bachs-gateway'); ?></p>
            <p><strong><?php echo esc_html__('Bachs webhook endpoint:', 'bit-form-bachs-gateway'); ?></strong> <code><?php echo esc_html(rest_url('bfbg/v1/webhook')); ?></code></p>
            <p class="description"><?php echo esc_html__('Standalone checkout shortcode: [bfbg_checkout amount="25.00" currency="NGN"]. Set the amount and currency in the shortcode; do not accept untrusted client-side prices. Bachs requires a publicly reachable success URL. Local WordPress testing may require an HTTPS tunnel; localhost return URLs are not accepted by Bachs.', 'bit-form-bachs-gateway'); ?></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="bfbg_save_settings">
                <?php wp_nonce_field('bfbg_save_settings', 'bfbg_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php echo esc_html__('Environment', 'bit-form-bachs-gateway'); ?></th>
                        <td><strong><?php echo esc_html__('Sandbox (locked)', 'bit-form-bachs-gateway'); ?></strong></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bfbg_sandbox_api_key"><?php echo esc_html__('Bachs sandbox secret key', 'bit-form-bachs-gateway'); ?></label></th>
                        <td>
                            <input type="password" autocomplete="new-password" class="regular-text" id="bfbg_sandbox_api_key" name="sandbox_api_key" value="" placeholder="<?php echo esc_attr($settings['sandbox_api_key'] !== '' ? '•••••••• (saved; leave blank to keep)' : 'sk_sandbox_…'); ?>">
                            <p class="description"><?php echo esc_html__('Stored server-side. Never use a live key here.', 'bit-form-bachs-gateway'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="bfbg_webhook_secret"><?php echo esc_html__('Bachs webhook signing secret', 'bit-form-bachs-gateway'); ?></label></th>
                        <td>
                            <input type="password" autocomplete="new-password" class="regular-text" id="bfbg_webhook_secret" name="webhook_secret" value="" placeholder="<?php echo esc_attr($settings['webhook_secret'] !== '' ? '•••••••• (saved; leave blank to keep)' : 'whsec_…'); ?>">
                            <p class="description"><?php echo esc_html__('Used only to verify signed webhook requests.', 'bit-form-bachs-gateway'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Debug logging', 'bit-form-bachs-gateway'); ?></th>
                        <td><label><input type="checkbox" name="debug_logging" value="1" <?php checked(!empty($settings['debug_logging'])); ?>> <?php echo esc_html__('Enable redacted diagnostic logging', 'bit-form-bachs-gateway'); ?></label></td>
                    </tr>
                </table>
                <?php submit_button(__('Save sandbox settings', 'bit-form-bachs-gateway')); ?>
            </form>
            <hr>
            <h2><?php echo esc_html__('Connection test', 'bit-form-bachs-gateway'); ?></h2>
            <?php if (!empty($settings['connection_test']['tested_at'])) : ?>
                <p><?php echo esc_html__('Last checked:', 'bit-form-bachs-gateway'); ?> <?php echo esc_html($settings['connection_test']['tested_at']); ?> — <?php echo esc_html($settings['connection_test']['message'] ?? ''); ?></p>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="bfbg_test_connection">
                <?php wp_nonce_field('bfbg_test_connection', 'bfbg_test_nonce'); ?>
                <?php submit_button(__('Test Bachs sandbox connection', 'bit-form-bachs-gateway'), 'secondary'); ?>
            </form>
            <hr>
            <h2><?php echo esc_html__('Integration availability', 'bit-form-bachs-gateway'); ?></h2>
            <table class="widefat striped" style="max-width: 760px">
                <tbody>
                    <tr>
                        <th><?php echo esc_html__('Standalone checkout', 'bit-form-bachs-gateway'); ?></th>
                        <td><?php echo esc_html__('Available in this sandbox development build; end-to-end site test still required.', 'bit-form-bachs-gateway'); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Bit Form Pro custom payment API', 'bit-form-bachs-gateway'); ?></th>
                        <td><?php echo esc_html($bitform_status['supported'] ? __('API detected; licensed Pro end-to-end test still required.', 'bit-form-bachs-gateway') : __('Not detected. Standalone checkout is unaffected.', 'bit-form-bachs-gateway')); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Fluent Forms Pro payment API', 'bit-form-bachs-gateway'); ?></th>
                        <td><?php echo esc_html($fluent_status['supported'] ? __('API detected; Bachs processor is not yet enabled.', 'bit-form-bachs-gateway') : __('Not detected. Standalone checkout is unaffected.', 'bit-form-bachs-gateway')); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function test_connection(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to test this connection.', 'bit-form-bachs-gateway'));
        }

        check_admin_referer('bfbg_test_connection', 'bfbg_test_nonce');

        $settings = $this->get();
        $result = (new \BFBG\Bachs\Client($this))->get_checkout_settings();
        if (is_wp_error($result)) {
            $settings['connection_test'] = array(
                'tested_at' => current_time('mysql'),
                'message' => $result->get_error_message(),
                'success' => false,
            );
        } else {
            $enabled = isset($result['enabled_payment_methods']) && is_array($result['enabled_payment_methods'])
                ? count($result['enabled_payment_methods'])
                : 0;
            $settings['connection_test'] = array(
                'tested_at' => current_time('mysql'),
                'message' => sprintf(__('Connected. %d payment method groups returned.', 'bit-form-bachs-gateway'), $enabled),
                'success' => true,
            );
        }

        update_option(self::OPTION, $settings, false);
        wp_safe_redirect(add_query_arg(array('page' => 'bfbg-settings', 'connection_tested' => '1'), admin_url('options-general.php')));
        exit;
    }

    public function save(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to change these settings.', 'bit-form-bachs-gateway'));
        }

        check_admin_referer('bfbg_save_settings', 'bfbg_nonce');

        $settings = $this->get();
        $api_key = isset($_POST['sandbox_api_key']) ? trim(sanitize_text_field(wp_unslash($_POST['sandbox_api_key']))) : '';
        $webhook_secret = isset($_POST['webhook_secret']) ? trim(sanitize_text_field(wp_unslash($_POST['webhook_secret']))) : '';

        if ($api_key !== '') {
            if (strpos($api_key, 'sk_sandbox_') !== 0) {
                wp_die(esc_html__('The API key must be a Bachs sandbox key beginning with sk_sandbox_.', 'bit-form-bachs-gateway'));
            }
            $settings['sandbox_api_key'] = $api_key;
        }

        if ($webhook_secret !== '') {
            $settings['webhook_secret'] = $webhook_secret;
        }

        $settings['environment'] = 'sandbox';
        $settings['debug_logging'] = isset($_POST['debug_logging']);

        update_option(self::OPTION, $settings, false);

        wp_safe_redirect(add_query_arg(array('page' => 'bfbg-settings', 'updated' => '1'), admin_url('options-general.php')));
        exit;
    }
}
