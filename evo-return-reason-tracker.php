<?php
/**
 * Plugin Name: EVO Return Reason Tracker for WooCommerce
 * Plugin URI: https://throughevo.com/products/evo-return-reason-tracker/
 * Description: Tracks refund, return, exchange, and cancellation reasons for WooCommerce orders.
 * Version: 0.8.6
 * Author: EVO
 * Author URI: https://throughevo.com/
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: evo-return-reason-tracker
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 8.2
 * WC tested up to: 10.8
 * Requires Plugins: woocommerce
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WCRRT_VERSION', '0.8.6' );
define( 'WCRRT_DB_VERSION', '1' );
define( 'WCRRT_PLUGIN_FILE', __FILE__ );
define( 'WCRRT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WCRRT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WCRRT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	function () {
		$features_util = 'Automattic\\WooCommerce\\Utilities\\FeaturesUtil';

		if ( class_exists( $features_util ) ) {
			$features_util::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

require_once WCRRT_PLUGIN_DIR . 'includes/class-wcrrt-reasons.php';
require_once WCRRT_PLUGIN_DIR . 'includes/class-wcrrt-events-repository.php';
require_once WCRRT_PLUGIN_DIR . 'includes/class-wcrrt-activator.php';
require_once WCRRT_PLUGIN_DIR . 'includes/class-wcrrt-deactivator.php';
require_once WCRRT_PLUGIN_DIR . 'includes/class-wcrrt-loader.php';

register_activation_hook( __FILE__, array( 'WCRRT_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WCRRT_Deactivator', 'deactivate' ) );

/**
 * Shows an admin notice when WooCommerce is missing.
 *
 * @return void
 */
function wcrrt_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'EVO Return Reason Tracker for WooCommerce requires WooCommerce to be installed and active.', 'evo-return-reason-tracker' )
	);
}

/**
 * Boots the plugin after plugins are loaded.
 *
 * @return void
 */
function wcrrt_bootstrap() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'wcrrt_missing_woocommerce_notice' );
		return;
	}

	$loader = new WCRRT_Loader();
	$loader->run();
}
add_action( 'plugins_loaded', 'wcrrt_bootstrap' );

