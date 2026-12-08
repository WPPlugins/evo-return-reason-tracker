<?php
/**
 * WooCommerce event listeners.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Auto-logs WooCommerce refund and cancellation events.
 */
class WCRRT_Event_Listeners {
	/**
	 * Registers WooCommerce event hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'woocommerce_refund_created', array( $this, 'log_refund_event' ), 20, 2 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'log_cancelled_order_event' ), 20, 4 );
	}

	/**
	 * Logs a needs-reason event when a WooCommerce refund is created.
	 *
	 * @param int                 $refund_id Refund ID.
	 * @param array<string,mixed> $args      Refund creation args.
	 * @return void
	 */
	public function log_refund_event( $refund_id, $args = array() ) {
		$refund_id = absint( $refund_id );

		if ( ! $refund_id || WCRRT_Events_Repository::get_event_by_refund_id( $refund_id ) ) {
			return;
		}

		$refund = wc_get_order( $refund_id );

		if ( ! $refund || ! is_a( $refund, 'WC_Order_Refund' ) ) {
			return;
		}

		$order_id = absint( $refund->get_parent_id() );
		$order    = $order_id ? wc_get_order( $order_id ) : false;

		if ( ! $order ) {
			return;
		}

		WCRRT_Events_Repository::create_event(
			array(
				'order_id'   => $order_id,
				'refund_id'  => $refund_id,
				'event_type' => 'refund',
				'status'     => WCRRT_Events_Repository::STATUS_NEEDS_REASON,
				'amount'     => $refund->get_amount(),
				'currency'   => $order->get_currency(),
				'note'       => __( 'Refund created in WooCommerce. Reason still needs assignment.', 'evo-return-reason-tracker' ),
				'source'     => 'auto_refund',
				'metadata'   => array(
					'refund_reason' => $refund->get_reason(),
					'line_items'    => $this->get_refund_line_item_metadata( $refund ),
					'args'          => is_array( $args ) ? $this->sanitize_metadata_array( $args ) : array(),
				),
			)
		);
	}

	/**
	 * Logs a needs-reason event when an order is cancelled.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $old_status Previous order status.
	 * @param string   $new_status New order status.
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	public function log_cancelled_order_event( $order_id, $old_status, $new_status, $order ) {
		$order_id = absint( $order_id );

		if ( ! $order_id || 'cancelled' !== $new_status || 'cancelled' === $old_status ) {
			return;
		}

		if ( $this->has_existing_auto_cancel_event( $order_id ) ) {
			return;
		}

		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		WCRRT_Events_Repository::create_event(
			array(
				'order_id'   => $order_id,
				'event_type' => 'cancel',
				'status'     => WCRRT_Events_Repository::STATUS_NEEDS_REASON,
				'amount'     => $order->get_total(),
				'currency'   => $order->get_currency(),
				'note'       => __( 'Order cancelled in WooCommerce. Reason still needs assignment.', 'evo-return-reason-tracker' ),
				'source'     => 'auto_cancel',
				'metadata'   => array(
					'old_status' => sanitize_key( $old_status ),
					'new_status' => sanitize_key( $new_status ),
				),
			)
		);
	}

	/**
	 * Checks whether an automatic cancellation event already exists for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	private function has_existing_auto_cancel_event( $order_id ) {
		$events = WCRRT_Events_Repository::query_events(
			array(
				'order_id'   => absint( $order_id ),
				'event_type' => 'cancel',
				'source'     => 'auto_cancel',
				'limit'      => 1,
			)
		);

		return ! empty( $events );
	}

	/**
	 * Returns lightweight refund line item metadata without making it the source of truth.
	 *
	 * @param WC_Order_Refund $refund Refund object.
	 * @return array<int,array<string,mixed>>
	 */
	private function get_refund_line_item_metadata( $refund ) {
		$items = array();

		foreach ( $refund->get_items() as $item_id => $item ) {
			if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
				continue;
			}

			$items[] = array(
				'item_id'      => absint( $item_id ),
				'product_id'   => absint( $item->get_product_id() ),
				'variation_id' => absint( $item->get_variation_id() ),
				'quantity'     => abs( (float) $item->get_quantity() ),
				'total'        => wc_format_decimal( $item->get_total(), 4 ),
			);
		}

		return $items;
	}

	/**
	 * Sanitizes metadata arrays enough for safe storage.
	 *
	 * @param array<string,mixed> $value Raw metadata.
	 * @return array<string,mixed>
	 */
	private function sanitize_metadata_array( $value ) {
		$clean = array();

		foreach ( $value as $key => $item ) {
			$key = sanitize_key( $key );

			if ( '' === $key ) {
				continue;
			}

			if ( is_scalar( $item ) ) {
				$clean[ $key ] = sanitize_text_field( (string) $item );
			} elseif ( is_array( $item ) ) {
				$clean[ $key ] = $this->sanitize_metadata_array( $item );
			}
		}

		return $clean;
	}
}

