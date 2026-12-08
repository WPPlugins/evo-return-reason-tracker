<?php
/**
 * Return Reason Reports admin page.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCRRT_Reports_Page {
	const PAGE_SLUG = 'wcrrt-return-reports';

	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 32 );
	}

	public function register_menu() {
		add_submenu_page(
			null,
			esc_html__( 'Return Reports', 'evo-return-reason-tracker' ),
			esc_html__( 'Return Reports', 'evo-return-reason-tracker' ),
			'edit_shop_orders',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function render_page() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You do not have permission to view return reports.', 'evo-return-reason-tracker' ) );
		}

		$args          = $this->get_filter_args();
		$events        = $this->remove_void_events( WCRRT_Events_Repository::query_events( array_merge( $args, array( 'limit' => 100 ) ) ) );
		$reason_totals = $this->remove_empty_groups( WCRRT_Events_Repository::aggregate_by_reason( $args ) );
		$type_totals   = WCRRT_Events_Repository::aggregate_by_event_type( $args );

		echo '<div class="wrap wcrrt-reports-page">';
		echo '<h1>' . esc_html__( 'Return Reports', 'evo-return-reason-tracker' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Review return reason trends by date range, event type, status, and reason. The table shows the first 100 matching events.', 'evo-return-reason-tracker' ) . '</p>';

		$this->render_filters( $args );
		$this->render_summary_cards( $events );
		$this->render_aggregate_table( __( 'Reasons', 'evo-return-reason-tracker' ), $reason_totals, 'reason' );
		$this->render_aggregate_table( __( 'Event Types', 'evo-return-reason-tracker' ), $type_totals, 'event_type' );
		$this->render_events_table( $events );

		echo '</div>';
	}

	private function get_filter_args() {
		$args = array();

		$event_type = isset( $_GET['event_type'] ) && is_scalar( $_GET['event_type'] ) ? sanitize_key( wp_unslash( $_GET['event_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin filter/navigation input.
		$status     = isset( $_GET['event_status'] ) && is_scalar( $_GET['event_status'] ) ? sanitize_key( wp_unslash( $_GET['event_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin filter/navigation input.
		$reason_id  = isset( $_GET['reason_id'] ) && is_scalar( $_GET['reason_id'] ) ? sanitize_key( wp_unslash( $_GET['reason_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin filter/navigation input.
		$date_from  = isset( $_GET['date_from'] ) && is_scalar( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin filter/navigation input.
		$date_to    = isset( $_GET['date_to'] ) && is_scalar( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin filter/navigation input.

		if ( in_array( $event_type, array( 'refund', 'return', 'exchange', 'cancel', 'manual' ), true ) ) {
			$args['event_type'] = $event_type;
		}

		if ( in_array( $status, array( WCRRT_Events_Repository::STATUS_NEEDS_REASON, WCRRT_Events_Repository::STATUS_ASSIGNED, WCRRT_Events_Repository::STATUS_RESOLVED ), true ) ) {
			$args['status'] = $status;
		}

		if ( '' !== $reason_id && WCRRT_Reasons::is_active_reason( $reason_id ) ) {
			$args['reason_id'] = $reason_id;
		}

		if ( $this->is_valid_date( $date_from ) ) {
			$args['date_from'] = $date_from;
		}

		if ( $this->is_valid_date( $date_to ) ) {
			$args['date_to'] = $date_to;
		}

		return $args;
	}

	private function is_valid_date( $date ) {
		if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}

		$parts = array_map( 'absint', explode( '-', $date ) );
		return 3 === count( $parts ) && checkdate( $parts[1], $parts[2], $parts[0] );
	}

	private function render_filters( $args ) {
		$export_url = wp_nonce_url(
			add_query_arg(
				array_merge(
					array(
						'action' => WCRRT_Reports_Exporter::ACTION,
					),
					$args
				),
				admin_url( 'admin-post.php' )
			),
			WCRRT_Reports_Exporter::ACTION
		);

		echo '<form method="get" class="wcrrt-report-filters" aria-labelledby="wcrrt-report-filters-title">';
		echo '<h2 id="wcrrt-report-filters-title">' . esc_html__( 'Filter report', 'evo-return-reason-tracker' ) . '</h2>';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE_SLUG ) . '" />';
		echo '<div class="wcrrt-filter-grid">';
		echo '<label><span>' . esc_html__( 'From', 'evo-return-reason-tracker' ) . '</span><input type="date" name="date_from" value="' . esc_attr( isset( $args['date_from'] ) ? $args['date_from'] : '' ) . '" /></label>';
		echo '<label><span>' . esc_html__( 'To', 'evo-return-reason-tracker' ) . '</span><input type="date" name="date_to" value="' . esc_attr( isset( $args['date_to'] ) ? $args['date_to'] : '' ) . '" /></label>';
		$this->render_select( 'event_type', __( 'Event type', 'evo-return-reason-tracker' ), __( 'All event types', 'evo-return-reason-tracker' ), array( 'refund' => __( 'Refund', 'evo-return-reason-tracker' ), 'return' => __( 'Return', 'evo-return-reason-tracker' ), 'exchange' => __( 'Exchange', 'evo-return-reason-tracker' ), 'cancel' => __( 'Cancel', 'evo-return-reason-tracker' ), 'manual' => __( 'Manual', 'evo-return-reason-tracker' ) ), isset( $args['event_type'] ) ? $args['event_type'] : '' );
		$this->render_select( 'event_status', __( 'Status', 'evo-return-reason-tracker' ), __( 'All statuses', 'evo-return-reason-tracker' ), array( 'needs_reason' => __( 'Needs reason', 'evo-return-reason-tracker' ), 'assigned' => __( 'Assigned', 'evo-return-reason-tracker' ), 'resolved' => __( 'Resolved', 'evo-return-reason-tracker' ) ), isset( $args['status'] ) ? $args['status'] : '' );
		$this->render_reason_select( isset( $args['reason_id'] ) ? $args['reason_id'] : '' );
		echo '</div><div class="wcrrt-filter-actions">';
		submit_button( __( 'Filter', 'evo-return-reason-tracker' ), 'secondary', '', false );
		if ( ! empty( $args ) ) {
			echo ' <a class="button-link" href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) . '">' . esc_html__( 'Clear filters', 'evo-return-reason-tracker' ) . '</a>';
		}
		echo ' <a class="button" href="' . esc_url( $export_url ) . '">' . esc_html__( 'Export CSV', 'evo-return-reason-tracker' ) . '</a>';
		echo '</div><p class="description">' . esc_html__( 'The report displays up to 100 events. CSV exports include up to 500 matching events.', 'evo-return-reason-tracker' ) . '</p>';
		echo '</form>';
	}

	private function render_select( $name, $label, $empty, $options, $selected ) {
		echo '<label><span>' . esc_html( $label ) . '</span><select name="' . esc_attr( $name ) . '">';
		echo '<option value="">' . esc_html( $empty ) . '</option>';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $selected, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
	}

	private function render_reason_select( $selected ) {
		echo '<label><span>' . esc_html__( 'Reason', 'evo-return-reason-tracker' ) . '</span>';
		echo '<select name="reason_id">';
		echo '<option value="">' . esc_html__( 'All reasons', 'evo-return-reason-tracker' ) . '</option>';
		foreach ( WCRRT_Reasons::get_active() as $reason_id => $reason ) {
			$label = isset( $reason['label'] ) ? $reason['label'] : $reason_id;
			echo '<option value="' . esc_attr( $reason_id ) . '" ' . selected( $selected, $reason_id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
	}

	private function render_summary_cards( $events ) {
		$total_amount = 0;
		foreach ( $events as $event ) {
			$total_amount += isset( $event['amount'] ) ? (float) $event['amount'] : 0;
		}

		echo '<div class="wcrrt-report-summary">';
		echo '<div class="wcrrt-report-card"><strong>' . esc_html( count( $events ) ) . '</strong><span>' . esc_html__( 'Events shown', 'evo-return-reason-tracker' ) . '</span></div>';
		echo '<div class="wcrrt-report-card"><strong>' . esc_html( wp_strip_all_tags( wc_price( $total_amount ) ) ) . '</strong><span>' . esc_html__( 'Total amount shown', 'evo-return-reason-tracker' ) . '</span></div>';
		echo '</div>';
	}

	private function render_aggregate_table( $title, $rows, $type ) {
		echo '<h2>' . esc_html( $title ) . '</h2>';
		echo '<div class="wcrrt-table-scroll"><table class="widefat striped wcrrt-report-table"><thead><tr><th scope="col">' . esc_html__( 'Group', 'evo-return-reason-tracker' ) . '</th><th scope="col" class="wcrrt-numeric">' . esc_html__( 'Events', 'evo-return-reason-tracker' ) . '</th><th scope="col" class="wcrrt-numeric">' . esc_html__( 'Total amount', 'evo-return-reason-tracker' ) . '</th></tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="3">' . esc_html__( 'No data found.', 'evo-return-reason-tracker' ) . '</td></tr>';
		} else {
			foreach ( $rows as $row ) {
				$key = isset( $row['group_key'] ) ? (string) $row['group_key'] : '';
				if ( WCRRT_Events_Repository::STATUS_VOID === $key ) {
					continue;
				}
				echo '<tr><td>' . esc_html( $this->get_group_label( $type, $key ) ) . '</td><td class="wcrrt-numeric">' . esc_html( isset( $row['event_count'] ) ? absint( $row['event_count'] ) : 0 ) . '</td><td class="wcrrt-numeric">' . esc_html( wp_strip_all_tags( wc_price( isset( $row['total_amount'] ) ? (float) $row['total_amount'] : 0 ) ) ) . '</td></tr>';
			}
		}

		echo '</tbody></table></div>';
	}

	private function render_events_table( $events ) {
		echo '<h2>' . esc_html__( 'First 100 matching events', 'evo-return-reason-tracker' ) . '</h2>';
		echo '<div class="wcrrt-table-scroll"><table class="widefat striped wcrrt-report-table"><thead><tr><th scope="col">' . esc_html__( 'Order', 'evo-return-reason-tracker' ) . '</th><th scope="col">' . esc_html__( 'Event', 'evo-return-reason-tracker' ) . '</th><th scope="col">' . esc_html__( 'Reason', 'evo-return-reason-tracker' ) . '</th><th scope="col">' . esc_html__( 'Status', 'evo-return-reason-tracker' ) . '</th><th scope="col" class="wcrrt-numeric">' . esc_html__( 'Amount', 'evo-return-reason-tracker' ) . '</th><th scope="col">' . esc_html__( 'Created', 'evo-return-reason-tracker' ) . '</th></tr></thead><tbody>';

		if ( empty( $events ) ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No events match these filters.', 'evo-return-reason-tracker' ) . '</td></tr>';
		} else {
			foreach ( $events as $event ) {
				$order_id = ! empty( $event['order_id'] ) ? absint( $event['order_id'] ) : 0;
				echo '<tr><td>' . ( $order_id ? '<a href="' . esc_url( admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $order_id ) ) . '">#' . esc_html( $order_id ) . '</a>' : '&mdash;' ) . '</td><td>' . esc_html( $this->get_group_label( 'event_type', ! empty( $event['event_type'] ) ? $event['event_type'] : '' ) ) . '</td><td>' . esc_html( ! empty( $event['reason_label'] ) ? $event['reason_label'] : __( 'Not assigned', 'evo-return-reason-tracker' ) ) . '</td><td>' . esc_html( $this->get_status_label( ! empty( $event['status'] ) ? $event['status'] : '' ) ) . '</td><td class="wcrrt-numeric">' . esc_html( wp_strip_all_tags( wc_price( isset( $event['amount'] ) ? (float) $event['amount'] : 0 ) ) ) . '</td><td>' . esc_html( ! empty( $event['created_at'] ) ? $event['created_at'] : '' ) . '</td></tr>';
			}
		}

		echo '</tbody></table></div>';
	}

	private function remove_void_events( $events ) {
		return array_values( array_filter( $events, function ( $event ) { return empty( $event['status'] ) || WCRRT_Events_Repository::STATUS_VOID !== $event['status']; } ) );
	}

	private function remove_empty_groups( $rows ) {
		return array_values( array_filter( $rows, function ( $row ) { return ! empty( $row['group_key'] ); } ) );
	}

	private function get_group_label( $type, $key ) {
		$key = sanitize_key( $key );

		if ( 'reason' === $type ) {
			return $key ? WCRRT_Reasons::get_label( $key ) : __( 'Not assigned', 'evo-return-reason-tracker' );
		}

		if ( 'event_type' === $type ) {
			$labels = array( 'refund' => __( 'Refund', 'evo-return-reason-tracker' ), 'return' => __( 'Return', 'evo-return-reason-tracker' ), 'exchange' => __( 'Exchange', 'evo-return-reason-tracker' ), 'cancel' => __( 'Cancel', 'evo-return-reason-tracker' ), 'manual' => __( 'Manual', 'evo-return-reason-tracker' ) );
			return isset( $labels[ $key ] ) ? $labels[ $key ] : ucfirst( $key );
		}

		return $key;
	}

	private function get_status_label( $status ) {
		$status = sanitize_key( $status );
		$labels = array( 'needs_reason' => __( 'Needs reason', 'evo-return-reason-tracker' ), 'assigned' => __( 'Assigned', 'evo-return-reason-tracker' ), 'resolved' => __( 'Resolved', 'evo-return-reason-tracker' ) );
		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( str_replace( '_', ' ', $status ) );
	}
}

