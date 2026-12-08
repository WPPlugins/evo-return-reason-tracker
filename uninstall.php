<?php
/**
 * Uninstall handler.
 *
 * EVO Return Reason Tracker for WooCommerce intentionally preserves plugin data on uninstall.
 * Return reason events, reason library options, version options, and order notes
 * are operational records that may be needed for future audit or reporting.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Intentionally do not delete plugin data.
// A future version may add an explicit admin-controlled cleanup option.

