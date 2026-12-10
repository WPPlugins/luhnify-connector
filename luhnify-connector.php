<?php
/**
 * Plugin Name: Luhnify Connector
 * Description: Connects WordPress with Luhnify transparently, managing onboarding, API key synchronization, and real-time identity document validation.
 * Version: 0.2.1
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Jose Luis Bermejo
 * Author URI: https://luhnify.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: luhnify-connector
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LUHNIFY_WP_TEXT_DOMAIN')) {
    define('LUHNIFY_WP_TEXT_DOMAIN', 'luhnify-connector');
}

define('LUHNIFY_WP_VERSION', '0.2.1');
define('LUHNIFY_WP_PATH', plugin_dir_path(__FILE__));
define('LUHNIFY_WP_URL', plugin_dir_url(__FILE__));

// Can be defined in wp-config.php before the plugin loads (local / testing environments).
if (!defined('LUHNIFY_API_BASE_URL')) {
    define('LUHNIFY_API_BASE_URL', 'https://luhnify.com');
}

// Legal pages of the external service (also listed in readme.txt).
if (!defined('LUHNIFY_TERMS_URL')) {
    define('LUHNIFY_TERMS_URL', 'https://luhnify.com/legal/terms');
}
if (!defined('LUHNIFY_PRIVACY_URL')) {
    define('LUHNIFY_PRIVACY_URL', 'https://luhnify.com/legal/privacy');
}

require_once LUHNIFY_WP_PATH . 'includes/class-luhnify-client.php';
require_once LUHNIFY_WP_PATH . 'includes/class-luhnify-admin.php';
require_once LUHNIFY_WP_PATH . 'includes/class-luhnify-scanner.php';

add_action('plugins_loaded', static function (): void {
    $client  = new Luhnify_Client();
    $admin   = new Luhnify_Admin($client);
    $scanner = new Luhnify_Scanner($client);

    $admin->hooks();
    $scanner->hooks();
});
