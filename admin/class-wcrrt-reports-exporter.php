<?php
/**
 * Return Reports CSV export handler.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCRRT_Reports_Exporter {
	const ACTION = 'wcrrt_export_return_report';

	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'export_csv' ) );
	}

	public function export_csv() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You do not have permission to export return reports.', 'evo-return-reason-tracker' ) );
		}

		check_admin_referer( self::ACTION );

		$args   = $this->get_filter_args();
		$events = WCRRT_Events_Repository::query_events( array_merge( $args, array( 'limit' => 500 ) ) );
		$events = $this->remove_void_events( $events );
		$csv    = $this->build_csv( $events );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="return-reason-report-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download content.
		exit;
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

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_from ) ) {
			$args['date_from'] = $date_from;
		}

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to ) ) {
			$args['date_to'] = $date_to;
		}

		return $args;
	}

	private function remove_void_events( $events ) {
		return array_values(
			array_filter(
				$events,
				function ( $event ) {
					return empty( $event['status'] ) || WCRRT_Events_Repository::STATUS_VOID !== $event['status'];
				}
			)
		);
	}

	private function build_csv( $events ) {
		$rows = array();
		$rows[] = array( 'Event ID', 'Order ID', 'Order Number', 'Event Type', 'Status', 'Reason ID', 'Reason Label', 'Amount', 'Currency', 'Source', 'Created At', 'Note' );

		foreach ( $events as $event ) {
			$order = ! empty( $event['order_id'] ) ? wc_get_order( absint( $event['order_id'] ) ) : false;

			$rows[] = array(
				! empty( $event['id'] ) ? absint( $event['id'] ) : '',
				! empty( $event['order_id'] ) ? absint( $event['order_id'] ) : '',
				$order ? $order->get_order_number() : '',
				! empty( $event['event_type'] ) ? $event['event_type'] : '',
				! empty( $event['status'] ) ? $event['status'] : '',
				! empty( $event['reason_id'] ) ? $event['reason_id'] : '',
				! empty( $event['reason_label'] ) ? $event['reason_label'] : '',
				isset( $event['amount'] ) ? $event['amount'] : '',
				! empty( $event['currency'] ) ? $event['currency'] : '',
				! empty( $event['source'] ) ? $event['source'] : '',
				! empty( $event['created_at'] ) ? $event['created_at'] : '',
				! empty( $event['note'] ) ? $event['note'] : '',
			);
		}

		$output = '';

		foreach ( $rows as $row ) {
			$escaped = array();

			foreach ( $row as $value ) {
				if ( is_string( $value ) && preg_match( '/^[=+\-@\t\r]/', $value ) ) {
					$value = "'" . $value;
				}

				$value = (string) $value;
				$value = str_replace( '"', '""', $value );
				$escaped[] = '"' . $value . '"';
			}

			$output .= implode( ',', $escaped ) . "\r\n";
		}

		return $output;
	}
}

