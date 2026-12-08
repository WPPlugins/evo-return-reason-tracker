<?php
/**
 * Hook loader.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers plugin hooks.
 */
class WCRRT_Loader {
	/**
	 * Registers all current hooks.
	 *
	 * @return void
	 */
	public function run() {
		require_once WCRRT_PLUGIN_DIR . 'includes/class-wcrrt-event-display.php';
		require_once WCRRT_PLUGIN_DIR . 'admin/class-wcrrt-orders-column.php';
		require_once WCRRT_PLUGIN_DIR . 'admin/class-wcrrt-ajax.php';
		require_once WCRRT_PLUGIN_DIR . 'admin/class-wcrrt-order-panel.php';
		require_once WCRRT_PLUGIN_DIR . 'admin/class-wcrrt-needs-reason-page.php';
		require_once WCRRT_PLUGIN_DIR . 'admin/class-wcrrt-reasons-page.php';
		require_once WCRRT_PLUGIN_DIR . 'admin/class-wcrrt-reports-page.php';
		require_once WCRRT_PLUGIN_DIR . 'admin/class-wcrrt-reports-exporter.php';
		require_once WCRRT_PLUGIN_DIR . 'admin/class-wcrrt-admin-tabs.php';
		require_once WCRRT_PLUGIN_DIR . 'includes/class-wcrrt-event-listeners.php';

		add_action( 'admin_init', array( $this, 'maybe_upgrade_database' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		$orders_column = new WCRRT_Orders_Column();
		$orders_column->register();

		$order_panel = new WCRRT_Order_Panel();
		$order_panel->register();

		$needs_reason_page = new WCRRT_Needs_Reason_Page();
		$needs_reason_page->register();

		$reasons_page = new WCRRT_Reasons_Page();
		$reasons_page->register();

		$reports_page = new WCRRT_Reports_Page();
		$reports_page->register();

		$reports_exporter = new WCRRT_Reports_Exporter();
		$reports_exporter->register();

		$admin_tabs = new WCRRT_Admin_Tabs();
		$admin_tabs->register();

		$ajax = new WCRRT_Ajax();
		$ajax->register();

		$event_listeners = new WCRRT_Event_Listeners();
		$event_listeners->register();
	}


	/**
	 * Runs safe database upgrades when the stored DB version is stale.
	 *
	 * @return void
	 */
	public function maybe_upgrade_database() {
		if ( get_option( 'wcrrt_db_version' ) === WCRRT_DB_VERSION ) {
			return;
		}

		WCRRT_Activator::create_tables();
		update_option( 'wcrrt_db_version', WCRRT_DB_VERSION, false );
	}

	/**
	 * Enqueues admin assets only on plugin-relevant screens.
	 *
	 * @param string $hook Current admin hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( ! $this->is_plugin_screen( $hook ) ) {
			return;
		}

		wp_enqueue_style(
			'wcrrt-admin',
			WCRRT_PLUGIN_URL . 'assets/css/wcrrt-admin.css',
			array(),
			WCRRT_VERSION
		);

		wp_register_script(
			'wcrrt-admin',
			WCRRT_PLUGIN_URL . 'assets/js/wcrrt-admin.js',
			array( 'jquery' ),
			WCRRT_VERSION,
			true
		);

		wp_localize_script(
			'wcrrt-admin',
			'wcrrtData',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'wcrrt_nonce' ),
				'reasons'    => WCRRT_Reasons::get_active(),
				'eventTypes' => array(
					'manual'   => __( 'Manual', 'evo-return-reason-tracker' ),
					'refund'   => __( 'Refund', 'evo-return-reason-tracker' ),
					'return'   => __( 'Return', 'evo-return-reason-tracker' ),
					'exchange' => __( 'Exchange', 'evo-return-reason-tracker' ),
					'cancel'   => __( 'Cancel', 'evo-return-reason-tracker' ),
				),
				'i18n'       => array(
					'addReason'    => __( 'Add return reason', 'evo-return-reason-tracker' ),
					'chooseReasonOption' => __( 'Choose a reason', 'evo-return-reason-tracker' ),
					'eventType'    => __( 'Event type', 'evo-return-reason-tracker' ),
					'reason'       => __( 'Reason', 'evo-return-reason-tracker' ),
					'reasonLabel'  => __( 'Reason:', 'evo-return-reason-tracker' ),
					'note'         => __( 'Internal note', 'evo-return-reason-tracker' ),
					'noteLabel'    => __( 'Note:', 'evo-return-reason-tracker' ),
					'noteHelp'     => __( 'Optional staff note.', 'evo-return-reason-tracker' ),
					'save'         => __( 'Save reason', 'evo-return-reason-tracker' ),
					'cancel'       => __( 'Cancel', 'evo-return-reason-tracker' ),
					'needsReason'  => __( 'Needs reason', 'evo-return-reason-tracker' ),
					'noEvents'     => __( 'No reason events', 'evo-return-reason-tracker' ),
					'chooseReason' => __( 'Choose a reason.', 'evo-return-reason-tracker' ),
					'queueSaved'   => __( 'Reason assigned.', 'evo-return-reason-tracker' ),
					'genericError' => __( 'Could not save return reason.', 'evo-return-reason-tracker' ),
					'reasonRequired' => __( 'Choose a reason before saving.', 'evo-return-reason-tracker' ),
					'eventAdded'   => __( 'Reason event added.', 'evo-return-reason-tracker' ),
					'missingEvent' => __( 'The return reason event could not be identified.', 'evo-return-reason-tracker' ),
					'voidEvent'    => __( 'Void reason event', 'evo-return-reason-tracker' ),
					'voidConfirm'  => __( 'Void this reason event? It will be removed from active views, but its history will be preserved.', 'evo-return-reason-tracker' ),
					'voidError'    => __( 'Could not void the return reason event.', 'evo-return-reason-tracker' ),
					'voided'       => __( 'Reason event voided. History was preserved.', 'evo-return-reason-tracker' ),
					'panelEmpty'   => __( 'No return reason events have been recorded for this order yet.', 'evo-return-reason-tracker' ),
					'assigned'     => __( 'Assigned', 'evo-return-reason-tracker' ),
					'unsavedChanges' => __( 'You have unsaved changes to return reasons. Leave without saving?', 'evo-return-reason-tracker' ),
					'unsaved'      => __( 'Unsaved changes', 'evo-return-reason-tracker' ),
					'saved'        => __( 'All changes saved', 'evo-return-reason-tracker' ),
					'removeConfirm' => __( 'Remove the selected custom reasons? Existing event history will keep its stored reason labels.', 'evo-return-reason-tracker' ),
				),
			)
		);

		wp_enqueue_script( 'wcrrt-admin' );
	}

	/**
	 * Determines whether the current screen belongs to this plugin workflow.
	 *
	 * @param string $hook Current admin hook suffix.
	 * @return bool
	 */
	private function is_plugin_screen( $hook ) {
		return $this->is_order_screen( $hook )
			|| false !== strpos( $hook, WCRRT_Needs_Reason_Page::PAGE_SLUG )
			|| false !== strpos( $hook, WCRRT_Reasons_Page::PAGE_SLUG )
			|| false !== strpos( $hook, WCRRT_Reports_Page::PAGE_SLUG );
	}

	/**
	 * Determines whether the current admin screen is a WooCommerce order screen.
	 *
	 * @param string $hook Current admin hook suffix.
	 * @return bool
	 */
	private function is_order_screen( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order', 'shop_order' ), true ) ) {
			return true;
		}

		return in_array( $hook, array( 'woocommerce_page_wc-orders', 'edit.php', 'post.php', 'post-new.php' ), true );
	}
}

