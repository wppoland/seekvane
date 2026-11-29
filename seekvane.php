<?php
/**
 * Plugin Name:       Seekvane - Order Search by SKU and Phone for WooCommerce
 * Plugin URI:        https://plogins.com/seekvane/
 * Description:       Find orders in the admin order list by product SKU, phone number in any format and exact order total.
 * Version:           0.1.1
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            WPPoland
 * Author URI:        https://plogins.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seekvane
 * Domain Path:       /languages
 * WC requires at least: 8.9
 *
 * existing-checked: plogins-plugins/coverwick/coverwick.php - new plugin with its own repo, nothing to extend.
 *
 * @package Seekvane
 */

declare(strict_types=1);

namespace Seekvane;

defined('ABSPATH') || exit;

const VERSION = '0.1.1';

require_once __DIR__ . '/src/Matcher.php';
require_once __DIR__ . '/src/Search.php';

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('plugins_loaded', static function (): void {
    if (is_admin() && class_exists('WooCommerce')) {
        Search::register(plugin_basename(__FILE__));
    }
});
