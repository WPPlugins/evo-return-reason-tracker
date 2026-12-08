<?php
/**
 * Plugin activation routines.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles activation tasks.
 */
class WCRRT_Activator {
	/**
	 * Runs on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();

		if ( ! get_option( WCRRT_Reasons::OPTION_KEY ) ) {
			update_option( WCRRT_Reasons::OPTION_KEY, WCRRT_Reasons::get_default_reasons(), false );
		}

		update_option( 'wcrrt_version', WCRRT_VERSION, false );
		update_option( 'wcrrt_db_version', WCRRT_DB_VERSION, false );
	}

	/**
	 * Creates or upgrades plugin tables.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = WCRRT_Events_Repository::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			refund_id bigint(20) unsigned DEFAULT NULL,
			event_type varchar(30) NOT NULL DEFAULT 'return',
			reason_id varchar(80) DEFAULT NULL,
			reason_label varchar(190) DEFAULT NULL,
			status varchar(30) NOT NULL DEFAULT 'needs_reason',
			product_id bigint(20) unsigned DEFAULT NULL,
			variation_id bigint(20) unsigned DEFAULT NULL,
			order_item_id bigint(20) unsigned DEFAULT NULL,
			quantity decimal(18,6) DEFAULT NULL,
			amount decimal(19,4) DEFAULT NULL,
			currency varchar(10) DEFAULT NULL,
			note text DEFAULT NULL,
			source varchar(30) NOT NULL DEFAULT 'manual',
			created_by bigint(20) unsigned DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_by bigint(20) unsigned DEFAULT NULL,
			updated_at datetime DEFAULT NULL,
			metadata longtext DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY order_id (order_id),
			KEY refund_id (refund_id),
			KEY event_type (event_type),
			KEY reason_id (reason_id),
			KEY status (status),
			KEY product_id (product_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		dbDelta( $sql );
	}
}

