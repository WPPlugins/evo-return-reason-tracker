<?php
/**
 * WooCommerce orders list return reason column.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds and renders the return reasons column in WooCommerce orders.
 */
class WCRRT_Orders_Column {
	const COLUMN_KEY   = 'wcrrt_reasons';
	const FILTER_PARAM = 'wcrrt_reason_filter';

	/**
	 * Registers column hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_shop_order_list_table_columns', array( $this, 'add_column' ), 20 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_column' ), 20 );
		add_filter( 'manage_shop_order_posts_columns', array( $this, 'add_column' ), 20 );
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_column' ), 20 );

		add_action( 'woocommerce_shop_order_list_table_custom_column', array( $this, 'render_hpos_column' ), 20, 2 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_legacy_column' ), 20, 2 );

		add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( $this, 'render_hpos_filter' ), 20, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'render_legacy_filter' ), 20 );

		add_filter( 'woocommerce_shop_order_list_table_prepare_items_query_args', array( $this, 'filter_hpos_query_args' ), 20 );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( $this, 'filter_hpos_query_args' ), 20 );
		add_action( 'pre_get_posts', array( $this, 'filter_legacy_query' ), 20 );
	}

	/**
	 * Adds the return reasons column after order status when possible.
	 *
	 * @param array<string,string> $columns Existing columns.
	 * @return array<string,string>
	 */
	public function add_column( $columns ) {
		if ( isset( $columns[ self::COLUMN_KEY ] ) ) {
			return $columns;
		}

		$new_columns = array();
		$inserted    = false;

		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;

			if ( in_array( $key, array( 'order_status', 'status' ), true ) ) {
				$new_columns[ self::COLUMN_KEY ] = esc_html__( 'Return Reasons', 'evo-return-reason-tracker' );
				$inserted                       = true;
			}
		}

		if ( ! $inserted ) {
			$new_columns[ self::COLUMN_KEY ] = esc_html__( 'Return Reasons', 'evo-return-reason-tracker' );
		}

		return $new_columns;
	}

	/**
	 * Renders HPOS list table column content.
	 *
	 * @param string       $column Column key.
	 * @param WC_Order|int $order  Order object or order ID.
	 * @return void
	 */
	public function render_hpos_column( $column, $order ) {
		if ( self::COLUMN_KEY !== $column ) {
			return;
		}

		$this->render_reasons( $order );
	}

	/**
	 * Renders legacy shop_order post table column content.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Order post ID.
	 * @return void
	 */
	public function render_legacy_column( $column, $post_id ) {
		if ( self::COLUMN_KEY !== $column ) {
			return;
		}

		$this->render_reasons( absint( $post_id ) );
	}

	/**
	 * Renders the HPOS orders list reason filter.
	 *
	 * @param string $order_type Current order type.
	 * @param string $which      Filter location.
	 * @return void
	 */
	public function render_hpos_filter( $order_type, $which ) {
		if ( 'shop_order' !== $order_type || 'top' !== $which ) {
			return;
		}

		$this->render_filter_dropdown();
	}

	/**
	 * Renders the legacy shop_order reason filter.
	 *
	 * @return void
	 */
	public function render_legacy_filter() {
		global $typenow;

		if ( 'shop_order' !== $typenow ) {
			return;
		}

		$this->render_filter_dropdown();
	}

	/**
	 * Filters HPOS order query args by selected reason state, type, or reason.
	 *
	 * @param array<string,mixed> $query_args Existing query args.
	 * @return array<string,mixed>
	 */
	public function filter_hpos_query_args( $query_args ) {
		$filter = $this->get_selected_filter();

		if ( '' === $filter ) {
			return $query_args;
		}

		$order_ids = array_map( 'absint', $this->get_order_ids_for_selected_filter( $filter ) );
		$order_ids = ! empty( $order_ids ) ? array_values( array_unique( array_filter( $order_ids ) ) ) : array( 0 );

		$query_args['include'] = $order_ids;
		$query_args['id']      = $order_ids;

		if ( empty( $query_args['field_query'] ) || ! is_array( $query_args['field_query'] ) ) {
			$query_args['field_query'] = array();
		}

		$query_args['field_query'][] = array(
			'field'   => 'id',
			'value'   => $order_ids,
			'compare' => 'IN',
		);

		return $query_args;
	}

	/**
	 * Filters legacy shop_order admin query by selected reason state, type, or reason.
	 *
	 * @param WP_Query $query Current query.
	 * @return void
	 */
	public function filter_legacy_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$post_type = $query->get( 'post_type' );

		if ( 'shop_order' !== $post_type ) {
			return;
		}

		$filter = $this->get_selected_filter();

		if ( '' === $filter ) {
			return;
		}

		$order_ids = $this->get_order_ids_for_selected_filter( $filter );

		$query->set( 'post__in', ! empty( $order_ids ) ? $order_ids : array( 0 ) );
	}

	/**
	 * Outputs reason controls for an order.
	 *
	 * @param int|WC_Order $order Order ID or order object.
	 * @return void
	 */
	private function render_reasons( $order ) {
		$order_object = $order instanceof WC_Order ? $order : wc_get_order( absint( $order ) );

		if ( ! $order_object ) {
			echo '<span class="wcrrt-empty-state">' . esc_html__( 'Unavailable', 'evo-return-reason-tracker' ) . '</span>';
			return;
		}

		$order_id = $order_object->get_id();
		$events   = $this->get_visible_order_events( $order_id );

		printf(
			'<div class="wcrrt-reasons-cell" data-order-id="%1$d">',
			esc_attr( $order_id )
		);

		echo '<div class="wcrrt-badges">';

		if ( empty( $events ) ) {
			echo '<span class="wcrrt-empty-state">' . esc_html__( 'No reason events', 'evo-return-reason-tracker' ) . '</span>';
		} else {
			foreach ( $events as $event ) {
				$this->render_event_badge( $event );
			}
		}

		echo '</div>';

		$this->render_add_control( $order_id );

		echo '<div class="wcrrt-inline-error" role="alert" aria-live="polite" style="display:none;"></div>';
		echo '</div>';
	}

	/**
	 * Gets visible non-void events for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return array<int,array<string,mixed>>
	 */
	private function get_visible_order_events( $order_id ) {
		$events = WCRRT_Events_Repository::get_order_events( $order_id );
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
	 * Renders one event badge.
	 *
	 * @param array<string,mixed> $event Event row.
	 * @return void
	 */
	private function render_event_badge( $event ) {
		$event_id   = ! empty( $event['id'] ) ? absint( $event['id'] ) : 0;
		$status     = ! empty( $event['status'] ) ? sanitize_key( $event['status'] ) : WCRRT_Events_Repository::STATUS_NEEDS_REASON;
		$event_type = ! empty( $event['event_type'] ) ? sanitize_key( $event['event_type'] ) : 'manual';
		$type_label = $this->get_event_type_label( $event_type );

		if ( WCRRT_Events_Repository::STATUS_NEEDS_REASON === $status || empty( $event['reason_id'] ) ) {
			printf(
				'<button type="button" class="wcrrt-badge wcrrt-badge-needs-reason wcrrt-assign-reason-button" data-event-id="%1$d" data-event-type="%2$s"><span class="wcrrt-badge-dot" aria-hidden="true"></span><span class="wcrrt-badge-label">%3$s</span></button>',
				esc_attr( $event_id ),
				esc_attr( $event_type ),
				esc_html__( 'Needs reason', 'evo-return-reason-tracker' )
			);
			return;
		}

		$reason_label = WCRRT_Event_Display::get_reason_label( $event );
		$label        = sprintf(
			/* translators: 1: event type label, 2: reason label. */
			__( '%1$s: %2$s', 'evo-return-reason-tracker' ),
			$type_label,
			$reason_label
		);

		printf(
			'<span class="wcrrt-badge wcrrt-badge-assigned" data-event-id="%1$d" data-event-type="%2$s"><span class="wcrrt-badge-dot" aria-hidden="true"></span><span class="wcrrt-badge-label">%3$s</span></span>',
			esc_attr( $event_id ),
			esc_attr( $event_type ),
			esc_html( $label )
		);
	}

	/**
	 * Renders the add reason control.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	private function render_add_control( $order_id ) {
		printf(
			'<button type="button" class="wcrrt-add-reason-button" data-order-id="%1$d"><span class="wcrrt-add-icon" aria-hidden="true">+</span><span class="wcrrt-add-text">%2$s</span></button>',
			esc_attr( absint( $order_id ) ),
			esc_html__( 'Add Reason', 'evo-return-reason-tracker' )
		);
	}

	/**
	 * Renders a native WooCommerce-compatible reason filter dropdown.
	 *
	 * @return void
	 */
	private function render_filter_dropdown() {
		$selected = $this->get_selected_filter();
		$reasons  = WCRRT_Reasons::get_active();

		echo '<select name="' . esc_attr( self::FILTER_PARAM ) . '" id="wcrrt-reason-filter" class="wcrrt-reason-filter">';
		echo '<option value="">' . esc_html__( 'All return reasons', 'evo-return-reason-tracker' ) . '</option>';
		echo '<option value="needs_reason" ' . selected( $selected, 'needs_reason', false ) . '>' . esc_html__( 'Needs reason', 'evo-return-reason-tracker' ) . '</option>';
		echo '<option value="has_reason" ' . selected( $selected, 'has_reason', false ) . '>' . esc_html__( 'Has reason event', 'evo-return-reason-tracker' ) . '</option>';
		echo '<option value="type_refund" ' . selected( $selected, 'type_refund', false ) . '>' . esc_html__( 'Refund events', 'evo-return-reason-tracker' ) . '</option>';
		echo '<option value="type_return" ' . selected( $selected, 'type_return', false ) . '>' . esc_html__( 'Return events', 'evo-return-reason-tracker' ) . '</option>';
		echo '<option value="type_exchange" ' . selected( $selected, 'type_exchange', false ) . '>' . esc_html__( 'Exchange events', 'evo-return-reason-tracker' ) . '</option>';
		echo '<option value="type_cancel" ' . selected( $selected, 'type_cancel', false ) . '>' . esc_html__( 'Cancellation events', 'evo-return-reason-tracker' ) . '</option>';

		if ( ! empty( $reasons ) ) {
			echo '<optgroup label="' . esc_attr__( 'Reasons', 'evo-return-reason-tracker' ) . '">';
			foreach ( $reasons as $reason_id => $reason ) {
				$filter_value = 'reason_' . sanitize_key( $reason_id );
				$label        = isset( $reason['label'] ) ? $reason['label'] : $reason_id;

				printf(
					'<option value="%1$s" %2$s>%3$s</option>',
					esc_attr( $filter_value ),
					selected( $selected, $filter_value, false ),
					esc_html( $label )
				);
			}
			echo '</optgroup>';
		}

		echo '</select>';
	}

	/**
	 * Gets and validates the selected filter from the request.
	 *
	 * @return string
	 */
	private function get_selected_filter() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list table filter.
		$filter = isset( $_GET[ self::FILTER_PARAM ] ) && is_scalar( $_GET[ self::FILTER_PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER_PARAM ] ) ) : '';

		if ( '' === $filter ) {
			return '';
		}

		$allowed = array( 'needs_reason', 'has_reason', 'type_refund', 'type_return', 'type_exchange', 'type_cancel' );

		if ( in_array( $filter, $allowed, true ) ) {
			return $filter;
		}

		if ( 0 === strpos( $filter, 'reason_' ) ) {
			$reason_id = substr( $filter, 7 );
			return WCRRT_Reasons::is_active_reason( $reason_id ) ? $filter : '';
		}

		return '';
	}

	/**
	 * Converts a selected filter into matching order IDs.
	 *
	 * @param string $filter Selected filter.
	 * @return array<int,int>
	 */
	private function get_order_ids_for_selected_filter( $filter ) {
		if ( 'needs_reason' === $filter ) {
			return WCRRT_Events_Repository::get_order_ids_for_filter(
				array(
					'status' => WCRRT_Events_Repository::STATUS_NEEDS_REASON,
					'limit'  => 1000,
				)
			);
		}

		if ( 'has_reason' === $filter ) {
			return $this->get_order_ids_for_active_event_filter( array( 'limit' => 1000 ) );
		}

		if ( 0 === strpos( $filter, 'type_' ) ) {
			return $this->get_order_ids_for_active_event_filter(
				array(
					'event_type' => substr( $filter, 5 ),
					'limit'      => 1000,
				)
			);
		}

		if ( 0 === strpos( $filter, 'reason_' ) ) {
			return $this->get_order_ids_for_active_event_filter(
				array(
					'reason_id' => substr( $filter, 7 ),
					'limit'     => 1000,
				)
			);
		}

		return array();
	}

	/**
	 * Gets matching order IDs while excluding voided events.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<int,int>
	 */
	private function get_order_ids_for_active_event_filter( $args ) {
		$events    = WCRRT_Events_Repository::query_events( $args );
		$order_ids = array();

		foreach ( $events as $event ) {
			$status = ! empty( $event['status'] ) ? sanitize_key( $event['status'] ) : '';

			if ( WCRRT_Events_Repository::STATUS_VOID === $status ) {
				continue;
			}

			if ( ! empty( $event['order_id'] ) ) {
				$order_ids[] = absint( $event['order_id'] );
			}
		}

		return array_values( array_unique( array_filter( $order_ids ) ) );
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
}

