<?php
/**
 * Plugin Name: Bit Form – Bachs Gateway
 * Description: Sandbox-first Bachs checkout for WordPress, with optional Bit Form integrations.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Bit Form Bachs Gateway contributors
 * Text Domain: bit-form-bachs-gateway
 */

if (!defined('ABSPATH')) {
    exit;
}

define('BFBG_VERSION', '0.1.0');
define('BFBG_FILE', __FILE__);
define('BFBG_PATH', plugin_dir_path(__FILE__));
define('BFBG_URL', plugin_dir_url(__FILE__));

require_once BFBG_PATH . 'includes/Plugin.php';

register_activation_hook(__FILE__, array('BFBG\\Plugin', 'activate'));

add_action('plugins_loaded', static function (): void {
    BFBG\Plugin::instance()->boot();
});
