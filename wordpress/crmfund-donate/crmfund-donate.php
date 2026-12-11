<?php
/**
 * Plugin Name: CRMFund
 * Plugin URI: https://github.com/aspenolmsted/CRMFund
 * Description: Fundraising donation form for SuiteCRM CRMFund (fr_Donations). Use the [crmfund_donate] shortcode. Requires the CRM Payments plugin for Stripe / PayPal.
 * Version: 1.4.0
 * Author: Aspen Olmsted
 * Author URI: https://www.linkedin.com/in/aspeno/
 * Requires PHP: 8.0
 * Text Domain: crmfund-donate
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 */

defined('ABSPATH') || exit;

define('CRMFUND_DONATE_VERSION', '1.4.0');
define('CRMFUND_DONATE_PATH', plugin_dir_path(__FILE__));

spl_autoload_register(static function ($class) {
    $prefix = 'Alliance\\CrmFund\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = CRMFUND_DONATE_PATH . 'includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

add_action('plugins_loaded', ['Alliance\\CrmFund\\Plugin', 'init']);
