<?php
/**
 * Single order return reason panel.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a return reason event history and add-event panel to order edit screens.
 */
class WCRRT_Order_Panel {
	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ), 20, 2 );
	}

	/**
	 * Registers the panel on legacy and HPOS order screens.
	 *
	 * @param string $post_type Current screen context.
	 * @return void
	 */
	public function register_metabox( $post_type ) {
		if ( ! in_array( $post_type, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}

		add_meta_box(
			'wcrrt-order-reasons',
			esc_html__( 'Return Reason Events', 'evo-return-reason-tracker' ),
			array( $this, 'render_metabox' ),
			$post_type,
			'side',
			'default'
		);
	}

	/**
	 * Renders the panel.
	 *
	 * @param WP_Post|WC_Order $post_or_order Current post or order object.
	 * @return void
	 */
	public function render_metabox( $post_or_order ) {
		$order = $this->get_order_from_context( $post_or_order );

		if ( ! $order ) {
			echo '<p>' . esc_html__( 'Order unavailable.', 'evo-return-reason-tracker' ) . '</p>';
			return;
		}

		$order_id = $order->get_id();
		$events   = $this->get_visible_events( WCRRT_Events_Repository::get_order_events( $order_id ) );

		printf(
			'<div class="wcrrt-order-panel" data-order-id="%1$d">',
			esc_attr( $order_id )
		);

		echo '<div class="wcrrt-order-panel-events-wrap">';
		$this->render_events_list( $events );
		echo '</div>';

		$this->render_add_form( $order_id );

		echo '<div class="wcrrt-panel-message" role="alert" aria-live="polite" style="display:none;"></div>';
		echo '</div>';
	}

	/**
	 * Removes voided events from normal panel display.
	 *
	 * @param array<int,array<string,mixed>> $events Event rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function get_visible_events( $events ) {
		$output = array();

		foreach ( $events as $event ) {
			$status = ! empty( $event['status'] ) ? sanitize_key( $event['status'] ) : '';

			if ( WCRRT_Events_Repository::STATUS_VOID === $status ) {
				continue;
			}

			$output[] = $event;
		}

		return $output;
	}

	/**
	 * Renders the event list.
	 *
	 * @param array<int,array<string,mixed>> $events Event rows.
	 * @return void
	 */
	private function render_events_list( $events ) {
		if ( empty( $events ) ) {
			echo '<p class="wcrrt-order-panel-empty">' . esc_html__( 'No return reason events have been recorded for this order yet.', 'evo-return-reason-tracker' ) . '</p>';
			echo '<ul class="wcrrt-order-events" style="display:none;"></ul>';
			return;
		}

		echo '<ul class="wcrrt-order-events">';
		foreach ( $events as $event ) {
			$this->render_event_item( $event );
		}
		echo '</ul>';
	}

	/**
	 * Renders one event.
	 *
	 * @param array<string,mixed> $event Event row.
	 * @return void
	 */
	private function render_event_item( $event ) {
		$event_id     = ! empty( $event['id'] ) ? absint( $event['id'] ) : 0;
		$order_id     = ! empty( $event['order_id'] ) ? absint( $event['order_id'] ) : 0;
		$event_type   = ! empty( $event['event_type'] ) ? sanitize_key( $event['event_type'] ) : 'manual';
		$status       = ! empty( $event['status'] ) ? sanitize_key( $event['status'] ) : WCRRT_Events_Repository::STATUS_NEEDS_REASON;
		$reason_label = $this->get_reason_label( $event );

		printf(
			'<li class="wcrrt-order-event" data-event-id="%1$d" data-order-id="%2$d">',
			esc_attr( $event_id ),
			esc_attr( $order_id )
		);
		echo '<div class="wcrrt-order-event-header">';
		echo '<span class="wcrrt-order-event-type">' . esc_html( $this->get_event_type_label( $event_type ) ) . '</span>';
		echo '<span class="wcrrt-order-event-status wcrrt-status-' . esc_attr( $status ) . '">' . esc_html( $this->get_status_label( $status ) ) . '</span>';
		echo '</div>';
		echo '<div class="wcrrt-order-event-reason"><strong>' . esc_html__( 'Reason:', 'evo-return-reason-tracker' ) . '</strong> ' . esc_html( $reason_label ) . '</div>';

		if ( ! empty( $event['amount'] ) ) {
			echo '<div class="wcrrt-order-event-meta"><strong>' . esc_html__( 'Amount:', 'evo-return-reason-tracker' ) . '</strong> ' . esc_html( $this->format_amount( $event ) ) . '</div>';
		}

		if ( ! empty( $event['note'] ) ) {
			echo '<div class="wcrrt-order-event-note"><strong>' . esc_html__( 'Note:', 'evo-return-reason-tracker' ) . '</strong> ' . esc_html( $event['note'] ) . '</div>';
		}

		if ( ! empty( $event['created_at'] ) ) {
			echo '<div class="wcrrt-order-event-footer">' . esc_html( $this->format_datetime( $event['created_at'] ) ) . '</div>';
		}

		if ( $event_id && $order_id ) {
			echo '<div class="wcrrt-order-event-actions" style="display:flex;justify-content:flex-end;width:100%;text-align:right;">';
			printf(
				'<button type="button" class="button button-primary wcrrt-delete-event-button" style="margin-left:auto;" data-event-id="%1$d" data-order-id="%2$d">%3$s</button>',
				esc_attr( $event_id ),
				esc_attr( $order_id ),
				esc_html__( 'Void reason event', 'evo-return-reason-tracker' )
			);
			echo '</div>';
		}

		echo '</li>';
	}

	/**
	 * Renders the add-event form.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	private function render_add_form( $order_id ) {
		$reasons = WCRRT_Reasons::get_active();

		echo '<div class="wcrrt-order-panel-form">';
		echo '<h4>' . esc_html__( 'Add reason event', 'evo-return-reason-tracker' ) . '</h4>';

		printf(
			'<input type="hidden" class="wcrrt-panel-order-id" value="%1$d" />',
			esc_attr( absint( $order_id ) )
		);

		echo '<label class="wcrrt-panel-field">';
		echo '<span>' . esc_html__( 'Event type', 'evo-return-reason-tracker' ) . '</span>';
		echo '<select class="wcrrt-panel-event-type">';
		foreach ( $this->get_event_type_options() as $event_type => $label ) {
			printf(
				'<option value="%1$s">%2$s</option>',
				esc_attr( $event_type ),
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '</label>';

		echo '<label class="wcrrt-panel-field">';
		echo '<span>' . esc_html__( 'Reason', 'evo-return-reason-tracker' ) . '</span>';
		echo '<select class="wcrrt-panel-reason-id">';
		echo '<option value="">' . esc_html__( 'Choose a reason', 'evo-return-reason-tracker' ) . '</option>';
		foreach ( $reasons as $reason_id => $reason ) {
			$label = isset( $reason['label'] ) ? $reason['label'] : $reason_id;
			printf(
				'<option value="%1$s">%2$s</option>',
				esc_attr( sanitize_key( $reason_id ) ),
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '</label>';

		echo '<label class="wcrrt-panel-field">';
		echo '<span>' . esc_html__( 'Internal note', 'evo-return-reason-tracker' ) . '</span>';
		echo '<textarea class="wcrrt-panel-note" rows="3" placeholder="' . esc_attr__( 'Optional staff note.', 'evo-return-reason-tracker' ) . '"></textarea>';
		echo '</label>';

		echo '<button type="button" class="button button-primary wcrrt-panel-save-event">' . esc_html__( 'Add event', 'evo-return-reason-tracker' ) . '</button>';
		echo '</div>';
	}

	/**
	 * Gets an order object from current context.
	 *
	 * @param WP_Post|WC_Order $post_or_order Current post or order object.
	 * @return WC_Order|false
	 */
	private function get_order_from_context( $post_or_order ) {
		if ( $post_or_order instanceof WC_Order ) {
			return $post_or_order;
		}

		if ( $post_or_order instanceof WP_Post ) {
			return wc_get_order( $post_or_order->ID );
		}

		if ( isset( $_GET['id'] ) && is_scalar( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only context.
			return wc_get_order( absint( wp_unslash( $_GET['id'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only context.
		}

		return false;
	}

	/**
	 * Gets event reason label.
	 *
	 * @param array<string,mixed> $event Event row.
	 * @return string
	 */
	private function get_reason_label( $event ) {
		if ( ! empty( $event['reason_label'] ) ) {
			return $event['reason_label'];
		}

		if ( ! empty( $event['reason_id'] ) ) {
			return WCRRT_Reasons::get_label( $event['reason_id'] );
		}

		return __( 'Needs reason', 'evo-return-reason-tracker' );
	}

	/**
	 * Gets event type options.
	 *
	 * @return array<string,string>
	 */
	private function get_event_type_options() {
		return array(
			'refund'   => __( 'Refund', 'evo-return-reason-tracker' ),
			'return'   => __( 'Return', 'evo-return-reason-tracker' ),
			'exchange' => __( 'Exchange', 'evo-return-reason-tracker' ),
			'cancel'   => __( 'Cancel', 'evo-return-reason-tracker' ),
			'manual'   => __( 'Manual', 'evo-return-reason-tracker' ),
		);
	}

	/**
	 * Gets event type label.
	 *
	 * @param string $event_type Event type.
	 * @return string
	 */
	private function get_event_type_label( $event_type ) {
		$options = $this->get_event_type_options();

		return isset( $options[ $event_type ] ) ? $options[ $event_type ] : ucfirst( $event_type );
	}

	/**
	 * Gets status label.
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

		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( $status );
	}

	/**
	 * Formats an event amount.
	 *
	 * @param array<string,mixed> $event Event row.
	 * @return string
	 */
	private function format_amount( $event ) {
		$amount   = isset( $event['amount'] ) ? (float) $event['amount'] : 0;
		$currency = ! empty( $event['currency'] ) ? $event['currency'] : get_woocommerce_currency();

		return html_entity_decode( wp_strip_all_tags( wc_price( $amount, array( 'currency' => $currency ) ) ) );
	}

	/**
	 * Formats a stored datetime.
	 *
	 * @param string $datetime Stored datetime.
	 * @return string
	 */
	private function format_datetime( $datetime ) {
		$timestamp = strtotime( $datetime );

		return $timestamp ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) : sanitize_text_field( $datetime );
	}
}

