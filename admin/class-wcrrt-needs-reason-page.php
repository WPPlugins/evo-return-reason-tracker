<?php
/**
 * Return Tracker admin page.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Displays active return reason events and events that still need assignment.
 */
class WCRRT_Needs_Reason_Page {
	const PAGE_SLUG = 'wcrrt-needs-reason';

	/**
	 * Registers admin menu hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 30 );
	}

	/**
	 * Registers the tracker as a hidden admin page used by the Return Reasons tabs.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			null,
			esc_html__( 'Return Tracker', 'evo-return-reason-tracker' ),
			esc_html__( 'Return Tracker', 'evo-return-reason-tracker' ),
			'edit_shop_orders',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Renders the tracker page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'evo-return-reason-tracker' ) );
		}

		$event_type = $this->get_selected_event_type();
		$status     = $this->get_selected_status();
		$events     = $this->get_events( $event_type, $status );
		/* translators: %s: number of active return reason events. */
		$result_count = sprintf( _n( '%s active event', '%s active events', count( $events ), 'evo-return-reason-tracker' ), number_format_i18n( count( $events ) ) );

		echo '<div class="wrap wcrrt-needs-reason-page">';
		echo '<h1>' . esc_html__( 'Return Tracker', 'evo-return-reason-tracker' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Review tracked refund, return, exchange, cancellation, and manual reason events. Assign missing reasons from this screen when needed.', 'evo-return-reason-tracker' ) . '</p>';

		$this->render_filters( $event_type, $status );
		echo '<p class="wcrrt-result-count" aria-live="polite">' . esc_html( $result_count ) . '</p>';
		$this->render_table( $events );
		echo '<div class="screen-reader-text wcrrt-queue-announcer" role="status" aria-live="polite"></div>';

		echo '</div>';
	}

	/**
	 * Gets events for the tracker.
	 *
	 * @param string $event_type Optional event type filter.
	 * @param string $status     Optional status filter.
	 * @return array<int,array<string,mixed>>
	 */
	private function get_events( $event_type, $status ) {
		$args = array(
			'limit' => 200,
		);

		if ( '' !== $event_type ) {
			$args['event_type'] = $event_type;
		}

		if ( '' !== $status ) {
			$args['status'] = $status;
		}

		$events = WCRRT_Events_Repository::query_events( $args );
		$output = array();

		foreach ( $events as $event ) {
			$event_status = ! empty( $event['status'] ) ? sanitize_key( $event['status'] ) : '';

			if ( WCRRT_Events_Repository::STATUS_VOID === $event_status ) {
				continue;
			}

			$output[] = $event;
		}

		return $output;
	}

	/**
	 * Renders the tracker filters.
	 *
	 * @param string $selected_event_type Selected event type.
	 * @param string $selected_status     Selected status.
	 * @return void
	 */
	private function render_filters( $selected_event_type, $selected_status ) {
		$event_types = $this->get_event_type_labels();
		$statuses    = $this->get_status_labels();

		echo '<form method="get" class="wcrrt-queue-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE_SLUG ) . '" />';

		echo '<label for="wcrrt-status-filter" class="screen-reader-text">' . esc_html__( 'Filter by status', 'evo-return-reason-tracker' ) . '</label>';
		echo '<select name="event_status" id="wcrrt-status-filter" class="wcrrt-tracker-status-filter">';
		echo '<option value="">' . esc_html__( 'All active statuses', 'evo-return-reason-tracker' ) . '</option>';
		foreach ( $statuses as $status => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $status ),
				selected( $selected_status, $status, false ),
				esc_html( $label )
			);
		}
		echo '</select> ';

		echo '<label for="wcrrt-event-type-filter" class="screen-reader-text">' . esc_html__( 'Filter by event type', 'evo-return-reason-tracker' ) . '</label>';
		echo '<select name="event_type" id="wcrrt-event-type-filter">';
		echo '<option value="">' . esc_html__( 'All event types', 'evo-return-reason-tracker' ) . '</option>';

		foreach ( $event_types as $event_type => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $event_type ),
				selected( $selected_event_type, $event_type, false ),
				esc_html( $label )
			);
		}

		echo '</select> ';
		submit_button( __( 'Filter', 'evo-return-reason-tracker' ), 'secondary', '', false );
		echo '</form>';
	}

	/**
	 * Renders the tracker table.
	 *
	 * @param array<int,array<string,mixed>> $events Queue events.
	 * @return void
	 */
	private function render_table( $events ) {
		echo '<div class="wcrrt-empty-panel wcrrt-queue-empty" ' . ( empty( $events ) ? '' : 'style="display:none;"' ) . '><strong>' . esc_html__( 'No matching events', 'evo-return-reason-tracker' ) . '</strong><p>' . esc_html__( 'No active return reason events match the current filters. Clear or change the filters to review other events.', 'evo-return-reason-tracker' ) . '</p></div>';

		if ( empty( $events ) ) {
			return;
		}

		echo '<table class="widefat striped wcrrt-needs-reason-table">';
		echo '<thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Order', 'evo-return-reason-tracker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Event', 'evo-return-reason-tracker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Reason', 'evo-return-reason-tracker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Amount', 'evo-return-reason-tracker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Source', 'evo-return-reason-tracker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Created', 'evo-return-reason-tracker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Action', 'evo-return-reason-tracker' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $events as $event ) {
			$this->render_row( $event );
		}

		echo '</tbody></table>';
	}

	/**
	 * Renders one tracker row.
	 *
	 * @param array<string,mixed> $event Event row.
	 * @return void
	 */
	private function render_row( $event ) {
		$order_id   = ! empty( $event['order_id'] ) ? absint( $event['order_id'] ) : 0;
		$event_id   = ! empty( $event['id'] ) ? absint( $event['id'] ) : 0;
		$event_type = ! empty( $event['event_type'] ) ? sanitize_key( $event['event_type'] ) : 'manual';
		$status     = ! empty( $event['status'] ) ? sanitize_key( $event['status'] ) : WCRRT_Events_Repository::STATUS_NEEDS_REASON;
		$source     = ! empty( $event['source'] ) ? sanitize_key( $event['source'] ) : 'manual';

		printf(
			'<tr class="wcrrt-queue-row" data-order-id="%1$d" data-event-id="%2$d" data-event-type="%3$s">',
			esc_attr( $order_id ),
			esc_attr( $event_id ),
			esc_attr( $event_type )
		);
		echo '<td>' . wp_kses_post( $this->get_order_link_html( $order_id ) ) . '</td>';
		echo '<td><strong>' . esc_html( $this->get_event_type_label( $event_type ) ) . '</strong><br><span class="description wcrrt-queue-status-label">' . esc_html( $this->get_status_label( $status ) ) . '</span></td>';
		echo '<td class="wcrrt-queue-reason-cell">' . wp_kses_post( $this->get_reason_html( $event ) ) . '</td>';
		echo '<td>' . esc_html( $this->format_amount( $event ) ) . '</td>';
		echo '<td>' . esc_html( $this->get_source_label( $source ) ) . '</td>';
		echo '<td>' . esc_html( $this->format_datetime( ! empty( $event['created_at'] ) ? $event['created_at'] : '' ) ) . '</td>';
		echo '<td class="wcrrt-queue-action-cell">' . wp_kses_post( $this->get_row_action_html( $order_id, $event_id, $status ) ) . '</td>';
		echo '</tr>';
	}

	/**
	 * Gets selected event type from request.
	 *
	 * @return string
	 */
	private function get_selected_event_type() {
		$event_type = isset( $_GET['event_type'] ) && is_scalar( $_GET['event_type'] ) ? sanitize_key( wp_unslash( $_GET['event_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin filter/navigation input.
		$allowed    = array_keys( $this->get_event_type_labels() );

		return in_array( $event_type, $allowed, true ) ? $event_type : '';
	}

	/**
	 * Gets selected event status from request.
	 *
	 * @return string
	 */
	private function get_selected_status() {
		$status  = isset( $_GET['event_status'] ) && is_scalar( $_GET['event_status'] ) ? sanitize_key( wp_unslash( $_GET['event_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin filter/navigation input.
		$allowed = array_keys( $this->get_status_labels() );

		return in_array( $status, $allowed, true ) ? $status : '';
	}

	/**
	 * Gets event type labels.
	 *
	 * @return array<string,string>
	 */
	private function get_event_type_labels() {
		return array(
			'refund'   => __( 'Refund', 'evo-return-reason-tracker' ),
			'return'   => __( 'Return', 'evo-return-reason-tracker' ),
			'exchange' => __( 'Exchange', 'evo-return-reason-tracker' ),
			'cancel'   => __( 'Cancel', 'evo-return-reason-tracker' ),
			'manual'   => __( 'Manual', 'evo-return-reason-tracker' ),
		);
	}

	/**
	 * Gets event status labels.
	 *
	 * @return array<string,string>
	 */
	private function get_status_labels() {
		return array(
			WCRRT_Events_Repository::STATUS_NEEDS_REASON => __( 'Needs reason', 'evo-return-reason-tracker' ),
			WCRRT_Events_Repository::STATUS_ASSIGNED     => __( 'Assigned', 'evo-return-reason-tracker' ),
			WCRRT_Events_Repository::STATUS_RESOLVED     => __( 'Resolved', 'evo-return-reason-tracker' ),
		);
	}

	/**
	 * Gets one event type label.
	 *
	 * @param string $event_type Event type.
	 * @return string
	 */
	private function get_event_type_label( $event_type ) {
		$labels = $this->get_event_type_labels();

		return isset( $labels[ $event_type ] ) ? $labels[ $event_type ] : ucfirst( $event_type );
	}

	/**
	 * Gets one status label.
	 *
	 * @param string $status Event status.
	 * @return string
	 */
	private function get_status_label( $status ) {
		$labels = $this->get_status_labels();

		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( str_replace( '_', ' ', $status ) );
	}

	private function get_source_label( $source ) {
		$labels = array(
			'manual'      => __( 'Manual entry', 'evo-return-reason-tracker' ),
			'woocommerce' => __( 'WooCommerce', 'evo-return-reason-tracker' ),
			'refund'      => __( 'WooCommerce refund', 'evo-return-reason-tracker' ),
		);

		return isset( $labels[ $source ] ) ? $labels[ $source ] : ucwords( str_replace( array( '_', '-' ), ' ', $source ) );
	}

	/**
	 * Gets an order link.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	private function get_order_link_html( $order_id ) {
		if ( ! $order_id ) {
			return esc_html__( 'Unknown order', 'evo-return-reason-tracker' );
		}

		$order = wc_get_order( $order_id );
		$label = $order ? $order->get_order_number() : $order_id;
		$url   = $this->get_order_edit_url( $order_id );

		return '<a href="' . esc_url( $url ) . '">#' . esc_html( $label ) . '</a>';
	}

	/**
	 * Gets reason HTML.
	 *
	 * @param array<string,mixed> $event Event row.
	 * @return string
	 */
	private function get_reason_html( $event ) {
		if ( ! empty( $event['reason_label'] ) ) {
			return esc_html( $event['reason_label'] );
		}

		if ( ! empty( $event['reason_id'] ) ) {
			return esc_html( WCRRT_Reasons::get_label( $event['reason_id'] ) );
		}

		return '<span class="description">' . esc_html__( 'Not assigned', 'evo-return-reason-tracker' ) . '</span>';
	}

	/**
	 * Gets row action HTML.
	 *
	 * @param int    $order_id Order ID.
	 * @param int    $event_id Event ID.
	 * @param string $status   Event status.
	 * @return string
	 */
	private function get_row_action_html( $order_id, $event_id, $status ) {
		if ( WCRRT_Events_Repository::STATUS_NEEDS_REASON === $status ) {
			return $this->get_queue_assignment_html( $order_id, $event_id );
		}

		if ( ! $order_id ) {
			return '&mdash;';
		}

		return '<a class="button button-small" href="' . esc_url( $this->get_order_edit_url( $order_id ) ) . '">' . esc_html__( 'Open order', 'evo-return-reason-tracker' ) . '</a>';
	}

	/**
	 * Gets queue assignment HTML.
	 *
	 * @param int $order_id Order ID.
	 * @param int $event_id Event ID.
	 * @return string
	 */
	private function get_queue_assignment_html( $order_id, $event_id ) {
		if ( ! $order_id || ! $event_id ) {
			return '&mdash;';
		}

		$reasons = WCRRT_Reasons::get_active();
		$html    = '<div class="wcrrt-queue-assign" data-order-id="' . esc_attr( $order_id ) . '" data-event-id="' . esc_attr( $event_id ) . '">';
		$html   .= '<label class="screen-reader-text" for="wcrrt-queue-reason-' . esc_attr( $event_id ) . '">' . esc_html__( 'Reason', 'evo-return-reason-tracker' ) . '</label>';
		$html   .= '<select id="wcrrt-queue-reason-' . esc_attr( $event_id ) . '" class="wcrrt-queue-reason-id">';
		$html   .= '<option value="">' . esc_html__( 'Choose a reason', 'evo-return-reason-tracker' ) . '</option>';

		foreach ( $reasons as $reason_id => $reason ) {
			$label = isset( $reason['label'] ) ? $reason['label'] : $reason_id;
			$html .= sprintf(
				'<option value="%1$s">%2$s</option>',
				esc_attr( sanitize_key( $reason_id ) ),
				esc_html( $label )
			);
		}

		$html .= '</select>';
		$html .= '<label class="wcrrt-queue-note-label"><span>' . esc_html__( 'Internal note (optional)', 'evo-return-reason-tracker' ) . '</span><textarea class="wcrrt-queue-note" rows="2"></textarea></label>';
		$html .= '<div class="wcrrt-queue-actions">';
		$html .= '<button type="button" class="button button-primary wcrrt-queue-assign-button">' . esc_html__( 'Assign', 'evo-return-reason-tracker' ) . '</button> ';
		$html .= '<a class="button button-small" href="' . esc_url( $this->get_order_edit_url( $order_id ) ) . '">' . esc_html__( 'Open order', 'evo-return-reason-tracker' ) . '</a>';
		$html .= '</div>';
		$html .= '<div class="wcrrt-queue-message" role="alert" aria-live="polite" style="display:none;"></div>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Gets a WooCommerce order edit URL.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	private function get_order_edit_url( $order_id ) {
		return admin_url( 'admin.php?page=wc-orders&action=edit&id=' . absint( $order_id ) );
	}

	/**
	 * Formats amount.
	 *
	 * @param array<string,mixed> $event Event row.
	 * @return string
	 */
	private function format_amount( $event ) {
		if ( empty( $event['amount'] ) ) {
			return '—';
		}

		$amount   = (float) $event['amount'];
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
		if ( '' === $datetime ) {
			return '—';
		}

		$timestamp = strtotime( $datetime );

		return $timestamp ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) : sanitize_text_field( $datetime );
	}
}

