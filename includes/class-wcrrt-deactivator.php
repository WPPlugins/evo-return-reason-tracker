<?php
/**
 * Plugin deactivation routines.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles deactivation tasks.
 */
class WCRRT_Deactivator {
	/**
	 * Runs on plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Intentionally preserve settings and event data on deactivation.
	}
}

