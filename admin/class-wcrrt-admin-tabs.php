<?php
/**
 * Shared Return Reasons admin tab navigation.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCRRT_Admin_Tabs {
	public function register() {
		add_action( 'admin_menu', array( $this, 'consolidate_submenus' ), 999 );
		add_action( 'all_admin_notices', array( $this, 'maybe_render_tabs' ) );
	}

	public function consolidate_submenus() {
		remove_submenu_page( 'woocommerce', WCRRT_Needs_Reason_Page::PAGE_SLUG );
		remove_submenu_page( 'woocommerce', WCRRT_Reports_Page::PAGE_SLUG );
	}

	public function maybe_render_tabs() {
		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin filter/navigation input.

		if ( WCRRT_Needs_Reason_Page::PAGE_SLUG === $page ) {
			self::render( 'tracker' );
			return;
		}

		if ( WCRRT_Reasons_Page::PAGE_SLUG === $page ) {
			self::render( 'reasons' );
			return;
		}

		if ( WCRRT_Reports_Page::PAGE_SLUG === $page ) {
			self::render( 'reports' );
			return;
		}
	}

	public static function render( $active ) {
		$tabs = array(
			'tracker' => array(
				'label' => __( 'Tracker', 'evo-return-reason-tracker' ),
				'url'   => admin_url( 'admin.php?page=' . WCRRT_Needs_Reason_Page::PAGE_SLUG ),
			),
			'reasons' => array(
				'label' => __( 'Reasons', 'evo-return-reason-tracker' ),
				'url'   => admin_url( 'admin.php?page=' . WCRRT_Reasons_Page::PAGE_SLUG ),
			),
			'reports' => array(
				'label' => __( 'Reports', 'evo-return-reason-tracker' ),
				'url'   => admin_url( 'admin.php?page=' . WCRRT_Reports_Page::PAGE_SLUG ),
			),
		);

		echo '<div class="wrap wcrrt-admin-tabs-wrap">';
		echo '<nav class="nav-tab-wrapper wcrrt-admin-tabs" aria-label="' . esc_attr__( 'Return Reasons sections', 'evo-return-reason-tracker' ) . '">';

		foreach ( $tabs as $key => $tab ) {
			$class = 'nav-tab';

			if ( $active === $key ) {
				$class .= ' nav-tab-active';
			}

			if ( $active === $key ) {
				echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $tab['url'] ) . '" aria-current="page">' . esc_html( $tab['label'] ) . '</a>';
			} else {
				echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $tab['url'] ) . '">' . esc_html( $tab['label'] ) . '</a>';
			}
		}

		echo '</nav>';
		echo '</div>';
	}
}

