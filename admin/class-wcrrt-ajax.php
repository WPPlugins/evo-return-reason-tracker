<?php
/**
 * Admin AJAX handlers.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles authenticated admin AJAX requests for return reason events.
 */
class WCRRT_Ajax {
	/**
	 * Registers AJAX actions.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_ajax_wcrrt_create_event', array( $this, 'create_event' ) );
		add_action( 'wp_ajax_wcrrt_assign_event', array( $this, 'assign_event' ) );
		add_action( 'wp_ajax_wcrrt_delete_event', array( $this, 'delete_event' ) );
		add_action( 'wp_ajax_wcrrt_get_order_events', array( $this, 'get_order_events' ) );
	}

	/**
	 * Creates a manual reason event for an order.
	 *
	 * @return void
	 */
	public function create_event() {
		$this->verify_request( 'edit_shop_orders' );

		$order_id   = $this->get_order_id_from_request();
		$this->verify_order_access( $order_id );
		$event_type = $this->get_event_type_from_request();
		$reason_id  = $this->get_reason_id_from_request();
		$note       = $this->get_note_from_request();
		$order      = wc_get_order( $order_id );

		$result = WCRRT_Events_Repository::create_event(
			array(
				'order_id'    => $order_id,
				'event_type'  => $event_type,
				'reason_id'   => $reason_id,
				'status'      => WCRRT_Events_Repository::STATUS_ASSIGNED,
				'note'        => $note,
				'source'      => 'manual',
				'currency'    => $order ? $order->get_currency() : get_woocommerce_currency(),
				'created_by'  => get_current_user_id(),
			)
		);

		if ( is_wp_error( $result ) ) {
			$this->send_error( $result );
		}

		$this->maybe_add_order_note( $order, $event_type, $reason_id, $note );

		wp_send_json_success( $this->build_order_events_response( $order_id ) );
	}

	/**
	 * Assigns a reason to an existing unassigned event.
	 *
	 * @return void
	 */
	public function assign_event() {
		$this->verify_request( 'edit_shop_orders' );

		$order_id  = $this->get_order_id_from_request();
		$this->verify_order_access( $order_id );
		$event_id  = $this->get_event_id_from_request();
		$reason_id = $this->get_reason_id_from_request();
		$note      = $this->get_note_from_request();
		$event     = WCRRT_Events_Repository::get_event( $event_id );

		if ( ! $event || absint( $event['order_id'] ) !== $order_id ) {
			wp_send_json_error(
				array(
					'code'    => 'wcrrt_invalid_event',
					'message' => __( 'Invalid return reason event.', 'evo-return-reason-tracker' ),
				),
				400
			);
		}

		$result = WCRRT_Events_Repository::update_event(
			$event_id,
			array(
				'reason_id' => $reason_id,
				'status'    => WCRRT_Events_Repository::STATUS_ASSIGNED,
				'note'      => $note,
			)
		);

		if ( is_wp_error( $result ) ) {
			$this->send_error( $result );
		}

		$order = wc_get_order( $order_id );
		$this->maybe_add_order_note( $order, ! empty( $event['event_type'] ) ? $event['event_type'] : 'manual', $reason_id, $note );

		wp_send_json_success( $this->build_order_events_response( $order_id ) );
	}

	/**
	 * Soft-deletes an event by marking it void.
	 *
	 * @return void
	 */
	public function delete_event() {
		$this->verify_request( 'edit_shop_orders' );

		$order_id = $this->get_order_id_from_request();
		$this->verify_order_access( $order_id );
		$event_id = $this->get_event_id_from_request();
		$event    = WCRRT_Events_Repository::get_event( $event_id );

		if ( ! $event || absint( $event['order_id'] ) !== $order_id ) {
			wp_send_json_error(
				array(
					'code'    => 'wcrrt_invalid_event',
					'message' => __( 'Invalid return reason event.', 'evo-return-reason-tracker' ),
				),
				400
			);
		}

		$result = WCRRT_Events_Repository::update_event(
			$event_id,
			array(
				'status' => WCRRT_Events_Repository::STATUS_VOID,
			)
		);

		if ( is_wp_error( $result ) ) {
			$this->send_error( $result );
		}

		$order = wc_get_order( $order_id );
		$this->maybe_add_delete_order_note( $order, $event );

		wp_send_json_success( $this->build_order_events_response( $order_id ) );
	}

	/**
	 * Returns current events for an order.
	 *
	 * @return void
	 */
	public function get_order_events() {
		$this->verify_request( 'edit_shop_orders' );

		$order_id = $this->get_order_id_from_request();
		$this->verify_order_access( $order_id );

		wp_send_json_success( $this->build_order_events_response( $order_id ) );
	}

	/**
	 * Verifies nonce and capability.
	 *
	 * @param string $capability Required capability.
	 * @return void
	 */
	private function verify_request( $capability ) {
		check_ajax_referer( 'wcrrt_nonce', 'nonce' );

		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error(
				array(
					'code'    => 'wcrrt_forbidden',
					'message' => __( 'You do not have permission to manage return reasons.', 'evo-return-reason-tracker' ),
				),
				403
			);
		}
	}

	/**
	 * Verifies access to the specific order referenced by an AJAX request.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @return void
	 */
	private function verify_order_access( $order_id ) {
		if ( ! current_user_can( 'edit_shop_order', absint( $order_id ) ) ) {
			wp_send_json_error(
				array(
					'code'    => 'wcrrt_forbidden_order',
					'message' => __( 'You do not have permission to manage return reasons for this order.', 'evo-return-reason-tracker' ),
				),
				403
			);
		}
	}

	/**
	 * Gets and validates order ID from the request.
	 *
	 * @return int
	 */
	private function get_order_id_from_request() {
		$order_id = isset( $_POST['order_id'] ) && is_scalar( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_request() runs before request access.

		if ( ! $order_id || ! wc_get_order( $order_id ) ) {
			wp_send_json_error(
				array(
					'code'    => 'wcrrt_invalid_order',
					'message' => __( 'Invalid WooCommerce order.', 'evo-return-reason-tracker' ),
				),
				400
			);
		}

		return $order_id;
	}

	/**
	 * Gets and validates event ID from the request.
	 *
	 * @return int
	 */
	private function get_event_id_from_request() {
		$event_id = isset( $_POST['event_id'] ) && is_scalar( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_request() runs before request access.

		if ( ! $event_id ) {
			wp_send_json_error(
				array(
					'code'    => 'wcrrt_missing_event',
					'message' => __( 'Missing return reason event.', 'evo-return-reason-tracker' ),
				),
				400
			);
		}

		return $event_id;
	}

	/**
	 * Gets and validates event type from the request.
	 *
	 * @return string
	 */
	private function get_event_type_from_request() {
		$event_type = isset( $_POST['event_type'] ) && is_scalar( $_POST['event_type'] ) ? sanitize_key( wp_unslash( $_POST['event_type'] ) ) : 'manual'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_request() runs before request access.
		$allowed    = array( 'refund', 'return', 'exchange', 'cancel', 'manual' );

		return in_array( $event_type, $allowed, true ) ? $event_type : 'manual';
	}

	/**
	 * Gets and validates reason ID from the request.
	 *
	 * @return string
	 */
	private function get_reason_id_from_request() {
		$reason_id = isset( $_POST['reason_id'] ) && is_scalar( $_POST['reason_id'] ) ? sanitize_key( wp_unslash( $_POST['reason_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_request() runs before request access.

		if ( ! $reason_id || ! WCRRT_Reasons::is_active_reason( $reason_id ) ) {
			wp_send_json_error(
				array(
					'code'    => 'wcrrt_invalid_reason',
					'message' => __( 'Choose a valid return reason.', 'evo-return-reason-tracker' ),
				),
				400
			);
		}

		return $reason_id;
	}

	/**
	 * Gets note from request.
	 *
	 * @return string
	 */
	private function get_note_from_request() {
		return isset( $_POST['note'] ) && is_scalar( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_request() runs before request access.
	}

	/**
	 * Builds the normalized events response for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return array<string,mixed>
	 */
	private function build_order_events_response( $order_id ) {
		$events = WCRRT_Events_Repository::get_order_events( $order_id );
		$output = array();

		foreach ( $events as $event ) {
			$status = ! empty( $event['status'] ) ? sanitize_key( $event['status'] ) : WCRRT_Events_Repository::STATUS_NEEDS_REASON;

			if ( WCRRT_Events_Repository::STATUS_VOID === $status ) {
				continue;
			}

			$event_type = ! empty( $event['event_type'] ) ? sanitize_key( $event['event_type'] ) : 'manual';
			$reason_id  = ! empty( $event['reason_id'] ) ? sanitize_key( $event['reason_id'] ) : '';

			$output[] = array(
				'id'           => ! empty( $event['id'] ) ? absint( $event['id'] ) : 0,
				'order_id'     => ! empty( $event['order_id'] ) ? absint( $event['order_id'] ) : absint( $order_id ),
				'event_type'   => $event_type,
				'event_label'  => $this->get_event_type_label( $event_type ),
				'reason_id'    => $reason_id,
				'reason_label' => ! empty( $event['reason_label'] ) ? sanitize_text_field( $event['reason_label'] ) : ( $reason_id ? WCRRT_Reasons::get_label( $reason_id ) : '' ),
				'status'       => $status,
				'status_label' => $this->get_status_label( $status ),
				'note'         => ! empty( $event['note'] ) ? sanitize_textarea_field( $event['note'] ) : '',
				'amount'       => isset( $event['amount'] ) ? (float) $event['amount'] : 0,
				'currency'     => ! empty( $event['currency'] ) ? sanitize_text_field( $event['currency'] ) : get_woocommerce_currency(),
				'created_at'   => ! empty( $event['created_at'] ) ? sanitize_text_field( $event['created_at'] ) : '',
			);
		}

		return array(
			'order_id' => absint( $order_id ),
			'events'   => array_values( $output ),
		);
	}

	/**
	 * Gets a readable event type label.
	 *
	 * @param string $event_type Event type.
	 * @return string
	 */
	private function get_event_type_label( $event_type ) {
		$labels = array(
			'refund'   => __( 'Refund', 'evo-return-reason-tracker' ),
			'return'   => __( 'Return', 'evo-return-reason-tracker' ),
			'exchange' => __( 'Exchange', 'evo-return-reason-tracker' ),
			'cancel'   => __( 'Cancel', 'evo-return-reason-tracker' ),
			'manual'   => __( 'Manual', 'evo-return-reason-tracker' ),
		);

		$event_type = sanitize_key( $event_type );

		return isset( $labels[ $event_type ] ) ? $labels[ $event_type ] : ucfirst( $event_type );
	}

	/**
	 * Gets a readable status label.
	 *
	 * @param string $status Event status.
	 * @return string
	 */
	private function get_status_label( $status ) {
		$labels = array(
			WCRRT_Events_Repository::STATUS_NEEDS_REASON => __( 'Needs reason', 'evo-return-reason-tracker' ),
			WCRRT_Events_Repository::STATUS_ASSIGNED     => __( 'Assigned', 'evo-return-reason-tracker' ),
			WCRRT_Events_Repository::STATUS_RESOLVED     => __( 'Resolved', 'evo-return-reason-tracker' ),
			WCRRT_Events_Repository::STATUS_VOID         => __( 'Void', 'evo-return-reason-tracker' ),
		);

		$status = sanitize_key( $status );

		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( str_replace( '_', ' ', $status ) );
	}

	/**
	 * Adds an internal WooCommerce order note for traceability.
	 *
	 * @param WC_Order|false|null $order      Order object.
	 * @param string             $event_type Event type.
	 * @param string             $reason_id  Reason ID.
	 * @param string             $note       Staff note.
	 * @return void
	 */
	private function maybe_add_order_note( $order, $event_type, $reason_id, $note ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$reason_label = WCRRT_Reasons::get_label( $reason_id );
		$type_label   = $this->get_event_type_label( $event_type );

		$message = sprintf(
			/* translators: 1: event type label, 2: reason label. */
			__( 'EVO Return Reason Tracker for WooCommerce: %1$s reason set to "%2$s".', 'evo-return-reason-tracker' ),
			$type_label,
			$reason_label
		);

		if ( '' !== $note ) {
			$message .= ' ' . sprintf(
				/* translators: %s: staff note. */
				__( 'Note: %s', 'evo-return-reason-tracker' ),
				$note
			);
		}

		$order->add_order_note( $message, false, true );
	}

	/**
	 * Adds an internal WooCommerce order note when an event is voided.
	 *
	 * @param WC_Order|false|null $order Order object.
	 * @param array<string,mixed> $event Event row.
	 * @return void
	 */
	private function maybe_add_delete_order_note( $order, $event ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$event_type = ! empty( $event['event_type'] ) ? sanitize_key( $event['event_type'] ) : 'manual';
		$reason     = ! empty( $event['reason_label'] ) ? sanitize_text_field( $event['reason_label'] ) : __( 'No reason assigned', 'evo-return-reason-tracker' );

		$message = sprintf(
			/* translators: 1: event type label, 2: reason label. */
			__( 'EVO Return Reason Tracker for WooCommerce: %1$s reason event voided. Previous reason: "%2$s". History was preserved.', 'evo-return-reason-tracker' ),
			$this->get_event_type_label( $event_type ),
			$reason
		);

		$order->add_order_note( $message, false, true );
	}

	/**
	 * Sends a normalized WP_Error response.
	 *
	 * @param WP_Error $error Error object.
	 * @return void
	 */
	private function send_error( WP_Error $error ) {
		wp_send_json_error(
			array(
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
			),
			400
		);
	}
}

