<?php
/**
 * Plugin Name:          AxleMile Bulk Delivery Calculator
 * Plugin URI:           https://www.axlemile.com/wordpress
 * Description:          Free WordPress bulk material delivery calculator plus Cloud-Key WooCommerce multi-truck checkout shipping rates, automatic load splits, and click-to-drop driveway pin maps.
 * Version:              1.2.1
 * Requires at least:    6.2
 * Requires PHP:         7.4
 * WC requires at least: 7.0
 * WC tested up to:      11.4
 * Author:               AxleMile
 * Author URI:           https://www.axlemile.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          axlemile-bulk-delivery-calculator
 *
 * @package AxleMile_Bulk_Delivery_Calculator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AXLEMILE_BDC_VERSION', '1.2.1' );
define( 'AXLEMILE_BDC_PLUGIN_FILE', __FILE__ );
define( 'AXLEMILE_BDC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AXLEMILE_BDC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AXLEMILE_BDC_OPTION_KEY', 'axlemile_bdc_settings' );

require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-settings.php';
require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-calculator.php';
require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-ajax.php';
require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-droppin.php';
require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-cloud.php';
require_once AXLEMILE_BDC_PLUGIN_DIR . 'includes/class-axlemile-woocommerce.php';

/**
 * Declare WooCommerce HPOS (Custom Order Tables) and Cart/Checkout Blocks compatibility.
 */
function axlemile_bdc_declare_wc_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', AXLEMILE_BDC_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', AXLEMILE_BDC_PLUGIN_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'axlemile_bdc_declare_wc_compatibility' );

/**
 * Seed default plugin settings on first activation without overwriting existing data.
 */
function axlemile_bdc_activate() {
	if ( false === get_option( AXLEMILE_BDC_OPTION_KEY ) ) {
		add_option( AXLEMILE_BDC_OPTION_KEY, AxleMile_BDC_Settings::get_defaults() );
	}
}
register_activation_hook( __FILE__, 'axlemile_bdc_activate' );

/**
 * Add Settings shortcut on the Plugins screen.
 *
 * @param array $links Existing plugin action links.
 * @return array
 */
function axlemile_bdc_plugin_action_links( $links ) {
	$settings_url  = admin_url( 'options-general.php?page=axlemile-bulk-delivery-calculator' );
	$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'axlemile-bulk-delivery-calculator' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'axlemile_bdc_plugin_action_links' );

/**
 * Bootstrap plugin components after plugins are loaded so WooCommerce can be detected reliably.
 */
function axlemile_bdc_init() {
	if ( file_exists( AXLEMILE_BDC_PLUGIN_DIR . 'vendor/plugin-update-checker/plugin-update-checker.php' ) ) {
		require_once AXLEMILE_BDC_PLUGIN_DIR . 'vendor/plugin-update-checker/plugin-update-checker.php';
		if ( class_exists( '\YahnisElsts\PluginUpdateChecker\v6\PucFactory' ) ) {
			\YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
				'https://www.axlemile.com/api/plugin/update.json',
				AXLEMILE_BDC_PLUGIN_FILE,
				'axlemile-bulk-delivery-calculator'
			);
		}
	}

	AxleMile_BDC_Settings::init();
	AxleMile_BDC_Calculator::init();
	AxleMile_BDC_Ajax::init();
	AxleMile_BDC_DropPin::init();
	AxleMile_BDC_Cloud::init();

	if ( class_exists( 'WooCommerce' ) ) {
		AxleMile_BDC_WooCommerce::init();
	}
}
add_action( 'plugins_loaded', 'axlemile_bdc_init' );
