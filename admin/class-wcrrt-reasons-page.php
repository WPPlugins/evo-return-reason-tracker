<?php
/**
 * Return Reasons management page.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets admins manage active return reason labels and custom reasons.
 */
class WCRRT_Reasons_Page {
	const PAGE_SLUG     = 'wcrrt-return-reasons';
	const NONCE_ACTION = 'wcrrt_save_reasons';
	const NONCE_NAME   = 'wcrrt_reasons_nonce';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 31 );
		add_action( 'admin_init', array( $this, 'maybe_save' ) );
	}

	/**
	 * Adds the settings page under WooCommerce.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			'woocommerce',
			esc_html__( 'Return Reasons', 'evo-return-reason-tracker' ),
			esc_html__( 'Return Reasons', 'evo-return-reason-tracker' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Handles form saves.
	 *
	 * @return void
	 */
	public function maybe_save() {
		if ( ! isset( $_POST['wcrrt_save_reasons'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage return reasons.', 'evo-return-reason-tracker' ) );
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );

		$raw_reasons = isset( $_POST['wcrrt_reasons'] ) && is_array( $_POST['wcrrt_reasons'] ) ? wp_unslash( $_POST['wcrrt_reasons'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nested values are sanitized by WCRRT_Reasons::save_library().
		$all_reasons = WCRRT_Reasons::get_all();
		$to_save     = array();

		foreach ( $all_reasons as $reason_id => $reason ) {
			$reason_id  = sanitize_key( $reason_id );
			$posted     = isset( $raw_reasons[ $reason_id ] ) && is_array( $raw_reasons[ $reason_id ] ) ? $raw_reasons[ $reason_id ] : array();
			$is_default = ! empty( $reason['is_default'] );

			if ( ! $is_default && ! empty( $posted['remove'] ) ) {
				continue;
			}

			$to_save[ $reason_id ] = array(
				'label'       => isset( $posted['label'] ) ? $posted['label'] : ( isset( $reason['label'] ) ? $reason['label'] : $reason_id ),
				'description' => isset( $posted['description'] ) ? $posted['description'] : ( isset( $reason['description'] ) ? $reason['description'] : '' ),
				'is_active'   => ! empty( $posted['is_active'] ),
			);
		}

		$new_label = isset( $_POST['wcrrt_new_reason_label'] ) && is_scalar( $_POST['wcrrt_new_reason_label'] ) ? sanitize_text_field( wp_unslash( $_POST['wcrrt_new_reason_label'] ) ) : '';
		$new_desc  = isset( $_POST['wcrrt_new_reason_description'] ) && is_scalar( $_POST['wcrrt_new_reason_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wcrrt_new_reason_description'] ) ) : '';

		if ( '' !== $new_label ) {
			$new_id = WCRRT_Reasons::generate_custom_id( $new_label, $all_reasons );

			$to_save[ $new_id ] = array(
				'label'       => $new_label,
				'description' => $new_desc,
				'is_active'   => true,
			);
		}

		$result = WCRRT_Reasons::save_library( $to_save );

		if ( is_wp_error( $result ) ) {
			$redirect = add_query_arg(
				array(
					'page'        => self::PAGE_SLUG,
					'wcrrt_error' => rawurlencode( $result->get_error_message() ),
				),
				admin_url( 'admin.php' )
			);
		} else {
			$redirect = add_query_arg(
				array(
					'page'          => self::PAGE_SLUG,
					'wcrrt_updated' => 1,
				),
				admin_url( 'admin.php' )
			);
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage return reasons.', 'evo-return-reason-tracker' ) );
		}

		$reasons = WCRRT_Reasons::get_all();

		echo '<div class="wrap wcrrt-reasons-page">';
		echo '<h1>' . esc_html__( 'Return Reasons', 'evo-return-reason-tracker' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Manage the reason choices shown in the Orders list, order details panel, and Return Tracker.', 'evo-return-reason-tracker' ) . '</p>';

		$this->render_notices();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) . '" class="wcrrt-reasons-form">';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		echo '<input type="hidden" name="wcrrt_save_reasons" value="1" />';

		$this->render_reasons_table( $reasons );
		$this->render_add_reason_section();

		echo '<div class="wcrrt-save-bar"><span class="wcrrt-unsaved-state" role="status" aria-live="polite">' . esc_html__( 'All changes saved', 'evo-return-reason-tracker' ) . '</span>';
		submit_button( __( 'Save return reasons', 'evo-return-reason-tracker' ), 'primary', 'submit', false );
		echo '</div>';
		echo '</form>';
		echo '</div>';
	}

	/**
	 * Renders success/error notices.
	 *
	 * @return void
	 */
	private function render_notices() {
		if ( isset( $_GET['wcrrt_updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin redirect notice.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Return reasons saved.', 'evo-return-reason-tracker' ) . '</p></div>';
		}

		if ( isset( $_GET['wcrrt_error'] ) && is_scalar( $_GET['wcrrt_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin redirect notice.
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['wcrrt_error'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
	}

	/**
	 * Renders existing reasons table.
	 *
	 * @param array<string,array<string,mixed>> $reasons Reasons.
	 * @return void
	 */
	private function render_reasons_table( $reasons ) {
		echo '<h2>' . esc_html__( 'Reason library', 'evo-return-reason-tracker' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Deactivate reasons to hide them from future assignment. Remove is available for custom reasons only; default reasons are kept for consistency.', 'evo-return-reason-tracker' ) . '</p>';
		echo '<table class="widefat striped wcrrt-reasons-table">';
		echo '<thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Active', 'evo-return-reason-tracker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Reference', 'evo-return-reason-tracker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Label', 'evo-return-reason-tracker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Description', 'evo-return-reason-tracker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Type', 'evo-return-reason-tracker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Remove', 'evo-return-reason-tracker' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $reasons as $reason_id => $reason ) {
			$this->render_reason_row( $reason_id, $reason );
		}

		echo '</tbody></table>';
	}

	/**
	 * Renders one reason row.
	 *
	 * @param string              $reason_id Reason ID.
	 * @param array<string,mixed> $reason    Reason definition.
	 * @return void
	 */
	private function render_reason_row( $reason_id, $reason ) {
		$reason_id   = sanitize_key( $reason_id );
		$label       = isset( $reason['label'] ) ? (string) $reason['label'] : $reason_id;
		$description = isset( $reason['description'] ) ? (string) $reason['description'] : '';
		$is_active   = ! empty( $reason['is_active'] );
		$is_default  = ! empty( $reason['is_default'] );
		$field_base  = 'wcrrt_reasons[' . $reason_id . ']';
		/* translators: %s: return reason label. */
		$label_accessible_name = sprintf( __( 'Label for %s', 'evo-return-reason-tracker' ), $label );
		/* translators: %s: return reason label. */
		$description_accessible_name = sprintf( __( 'Description for %s', 'evo-return-reason-tracker' ), $label );

		echo '<tr>';
		echo '<td><label><input type="checkbox" name="' . esc_attr( $field_base ) . '[is_active]" value="1" ' . checked( $is_active, true, false ) . ' /> <span class="screen-reader-text">' . esc_html__( 'Active', 'evo-return-reason-tracker' ) . '</span></label></td>';
		echo '<td><code>' . esc_html( $reason_id ) . '</code></td>';
		echo '<td><label><span class="screen-reader-text">' . esc_html( $label_accessible_name ) . '</span><input type="text" class="regular-text" name="' . esc_attr( $field_base ) . '[label]" value="' . esc_attr( $label ) . '" /></label></td>';
		echo '<td><label><span class="screen-reader-text">' . esc_html( $description_accessible_name ) . '</span><textarea name="' . esc_attr( $field_base ) . '[description]" rows="2" class="large-text">' . esc_textarea( $description ) . '</textarea></label></td>';
		echo '<td>' . esc_html( $is_default ? __( 'Default', 'evo-return-reason-tracker' ) : __( 'Custom', 'evo-return-reason-tracker' ) ) . '</td>';

		if ( $is_default ) {
			echo '<td><em>' . esc_html__( 'Protected', 'evo-return-reason-tracker' ) . '</em></td>';
		} else {
			echo '<td><label><input type="checkbox" class="wcrrt-remove-reason" name="' . esc_attr( $field_base ) . '[remove]" value="1" /> ' . esc_html__( 'Remove', 'evo-return-reason-tracker' ) . '<span class="screen-reader-text"> ' . esc_html( $label ) . '</span></label></td>';
		}

		echo '</tr>';
	}

	/**
	 * Renders add reason fields.
	 *
	 * @return void
	 */
	private function render_add_reason_section() {
		echo '<h2>' . esc_html__( 'Add custom reason', 'evo-return-reason-tracker' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="wcrrt-new-reason-label">' . esc_html__( 'Reason label', 'evo-return-reason-tracker' ) . '</label></th>';
		echo '<td><input type="text" id="wcrrt-new-reason-label" name="wcrrt_new_reason_label" class="regular-text" placeholder="' . esc_attr__( 'Example: Customer ordered by mistake', 'evo-return-reason-tracker' ) . '" /></td></tr>';
		echo '<tr><th scope="row"><label for="wcrrt-new-reason-description">' . esc_html__( 'Description', 'evo-return-reason-tracker' ) . '</label></th>';
		echo '<td><textarea id="wcrrt-new-reason-description" name="wcrrt_new_reason_description" rows="3" class="large-text" placeholder="' . esc_attr__( 'Optional internal description.', 'evo-return-reason-tracker' ) . '"></textarea></td></tr>';
		echo '</tbody></table>';
	}
}

