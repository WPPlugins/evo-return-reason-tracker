<?php
/**
 * Return reason event repository.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles custom-table CRUD for reason events.
 */
class WCRRT_Events_Repository {
	const STATUS_NEEDS_REASON = 'needs_reason';
	const STATUS_ASSIGNED     = 'assigned';
	const STATUS_RESOLVED     = 'resolved';
	const STATUS_VOID         = 'void';

	/**
	 * Returns the event table name.
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;

		return $wpdb->prefix . 'wcrrt_events';
	}

	/**
	 * Creates a reason event.
	 *
	 * @param array<string,mixed> $data Event data.
	 * @return int|WP_Error
	 */
	public static function create_event( $data ) {
		global $wpdb;

		$clean = self::sanitize_event_data( $data, true );

		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Repository writes to its own custom table.
			self::get_table_name(),
			$clean,
			self::get_format_map( $clean )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'wcrrt_insert_failed', __( 'Could not create return reason event.', 'evo-return-reason-tracker' ) );
		}

		return absint( $wpdb->insert_id );
	}

	/**
	 * Updates a reason event.
	 *
	 * @param int                 $event_id Event ID.
	 * @param array<string,mixed> $data     Event data.
	 * @return true|WP_Error
	 */
	public static function update_event( $event_id, $data ) {
		global $wpdb;

		$event_id = absint( $event_id );

		if ( ! $event_id ) {
			return new WP_Error( 'wcrrt_invalid_event', __( 'Invalid return reason event.', 'evo-return-reason-tracker' ) );
		}

		$clean = self::sanitize_event_data( $data, false );

		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$clean['updated_at'] = current_time( 'mysql' );
		$clean['updated_by'] = get_current_user_id() ? get_current_user_id() : null;

		$updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Repository writes invalidate event state.
			self::get_table_name(),
			$clean,
			array( 'id' => $event_id ),
			self::get_format_map( $clean ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return new WP_Error( 'wcrrt_update_failed', __( 'Could not update return reason event.', 'evo-return-reason-tracker' ) );
		}

		return true;
	}

	/**
	 * Deletes a reason event.
	 *
	 * @param int $event_id Event ID.
	 * @return true|WP_Error
	 */
	public static function delete_event( $event_id ) {
		global $wpdb;

		$event_id = absint( $event_id );

		if ( ! $event_id ) {
			return new WP_Error( 'wcrrt_invalid_event', __( 'Invalid return reason event.', 'evo-return-reason-tracker' ) );
		}

		$deleted = $wpdb->delete( self::get_table_name(), array( 'id' => $event_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Repository deletes from its own custom table.

		if ( false === $deleted ) {
			return new WP_Error( 'wcrrt_delete_failed', __( 'Could not delete return reason event.', 'evo-return-reason-tracker' ) );
		}

		return true;
	}

	/**
	 * Gets one event by ID.
	 *
	 * @param int $event_id Event ID.
	 * @return array<string,mixed>|null
	 */
	public static function get_event( $event_id ) {
		global $wpdb;

		$event_id = absint( $event_id );

		if ( ! $event_id ) {
			return null;
		}

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom event table; single-record lookup.
			$wpdb->prepare( 'SELECT * FROM ' . esc_sql( self::get_table_name() ) . ' WHERE id = %d', $event_id ),
			ARRAY_A
		);

		return $row ? self::normalize_row( $row ) : null;
	}

	/**
	 * Gets events for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_order_events( $order_id ) {
		return self::query_events( array( 'order_id' => absint( $order_id ), 'limit' => 200 ) );
	}

	/**
	 * Gets unassigned events.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_unassigned_events( $args = array() ) {
		$args['status'] = self::STATUS_NEEDS_REASON;

		return self::query_events( $args );
	}

	/**
	 * Queries events with simple filters.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<int,array<string,mixed>>
	 */
	public static function query_events( $args = array() ) {
		global $wpdb;

		$where  = array( '1=1' );
		$values = array();

		// Operational reports exclude voided history unless a specific status is requested.
		if ( empty( $args['status'] ) ) {
			$where[]  = 'status <> %s';
			$values[] = self::STATUS_VOID;
		}

		foreach ( array( 'order_id', 'refund_id', 'product_id' ) as $int_key ) {
			if ( isset( $args[ $int_key ] ) && '' !== $args[ $int_key ] && null !== $args[ $int_key ] ) {
				$where[]  = $int_key . ' = %d';
				$values[] = absint( $args[ $int_key ] );
			}
		}

		foreach ( array( 'event_type', 'reason_id', 'status', 'source' ) as $string_key ) {
			if ( ! empty( $args[ $string_key ] ) && is_scalar( $args[ $string_key ] ) ) {
				$where[]  = $string_key . ' = %s';
				$values[] = sanitize_key( $args[ $string_key ] );
			}
		}

		self::append_date_filters( $where, $values, $args );

		$limit    = ! empty( $args['limit'] ) ? min( 500, max( 1, absint( $args['limit'] ) ) ) : 100;
		$offset   = ! empty( $args['offset'] ) ? absint( $args['offset'] ) : 0;
		$sql      = 'SELECT * FROM ' . self::get_table_name() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d';
		$values[] = $limit;
		$values[] = $offset;

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL identifiers come from internal allowlists; all values use placeholders.

		return array_map( array( __CLASS__, 'normalize_row' ), $rows ? $rows : array() );
	}

	/**
	 * Gets matching order IDs for an Orders list filter.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<int,int>
	 */
	public static function get_order_ids_for_filter( $args = array() ) {
		global $wpdb;

		$where  = array( '1=1' );
		$values = array();

		foreach ( array( 'event_type', 'reason_id', 'status' ) as $string_key ) {
			if ( ! empty( $args[ $string_key ] ) && is_scalar( $args[ $string_key ] ) ) {
				$where[]  = $string_key . ' = %s';
				$values[] = sanitize_key( $args[ $string_key ] );
			}
		}

		self::append_date_filters( $where, $values, $args );

		$limit    = ! empty( $args['limit'] ) ? min( 1000, max( 1, absint( $args['limit'] ) ) ) : 500;
		$sql      = 'SELECT DISTINCT order_id FROM ' . self::get_table_name() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY created_at DESC LIMIT %d';
		$values[] = $limit;

		$order_ids = $wpdb->get_col( $wpdb->prepare( $sql, $values ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL identifiers come from internal allowlists; all values use placeholders.

		return array_values( array_filter( array_map( 'absint', $order_ids ? $order_ids : array() ) ) );
	}

	/**
	 * Finds an event by refund ID.
	 *
	 * @param int $refund_id Refund ID.
	 * @return array<string,mixed>|null
	 */
	public static function get_event_by_refund_id( $refund_id ) {
		$events = self::query_events( array( 'refund_id' => absint( $refund_id ), 'limit' => 1 ) );

		return ! empty( $events[0] ) ? $events[0] : null;
	}

	/**
	 * Aggregates events by reason.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<int,array<string,mixed>>
	 */
	public static function aggregate_by_reason( $args = array() ) {
		return self::aggregate( 'reason_id', $args );
	}

	/**
	 * Aggregates events by product.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<int,array<string,mixed>>
	 */
	public static function aggregate_by_product( $args = array() ) {
		return self::aggregate( 'product_id', $args );
	}

	/**
	 * Aggregates events by event type.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<int,array<string,mixed>>
	 */
	public static function aggregate_by_event_type( $args = array() ) {
		return self::aggregate( 'event_type', $args );
	}

	/**
	 * Sanitizes event data for insert/update.
	 *
	 * @param array<string,mixed> $data      Raw event data.
	 * @param bool                $is_insert Whether this is an insert.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function sanitize_event_data( $data, $is_insert ) {
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'wcrrt_invalid_data', __( 'Invalid event data.', 'evo-return-reason-tracker' ) );
		}

		$clean = array();

		if ( $is_insert ) {
			$order_id = ! empty( $data['order_id'] ) ? absint( $data['order_id'] ) : 0;

			if ( ! $order_id ) {
				return new WP_Error( 'wcrrt_missing_order', __( 'A WooCommerce order is required for each reason event.', 'evo-return-reason-tracker' ) );
			}

			$clean['order_id']   = $order_id;
			$clean['created_at'] = ! empty( $data['created_at'] ) && is_scalar( $data['created_at'] ) ? sanitize_text_field( $data['created_at'] ) : current_time( 'mysql' );
			$clean['created_by'] = isset( $data['created_by'] ) ? absint( $data['created_by'] ) : ( get_current_user_id() ? get_current_user_id() : null );
		}

		$allowed_event_types = array( 'refund', 'return', 'exchange', 'cancel', 'manual' );
		$allowed_statuses    = array( self::STATUS_NEEDS_REASON, self::STATUS_ASSIGNED, self::STATUS_RESOLVED, self::STATUS_VOID );

		if ( isset( $data['event_type'] ) ) {
			$event_type          = sanitize_key( $data['event_type'] );
			$clean['event_type'] = in_array( $event_type, $allowed_event_types, true ) ? $event_type : 'manual';
		} elseif ( $is_insert ) {
			$clean['event_type'] = 'manual';
		}

		if ( isset( $data['reason_id'] ) ) {
			$reason_id             = sanitize_key( $data['reason_id'] );
			$clean['reason_id']    = $reason_id ? $reason_id : null;
			$clean['reason_label'] = $reason_id ? WCRRT_Reasons::get_label( $reason_id ) : null;
		} elseif ( $is_insert ) {
			$clean['reason_id']    = null;
			$clean['reason_label'] = null;
		}

		if ( isset( $data['status'] ) ) {
			$status          = sanitize_key( $data['status'] );
			$clean['status'] = in_array( $status, $allowed_statuses, true ) ? $status : self::STATUS_NEEDS_REASON;
		} elseif ( $is_insert ) {
			$clean['status'] = empty( $clean['reason_id'] ) ? self::STATUS_NEEDS_REASON : self::STATUS_ASSIGNED;
		}

		foreach ( array( 'refund_id', 'product_id', 'variation_id', 'order_item_id', 'updated_by' ) as $int_key ) {
			if ( array_key_exists( $int_key, $data ) ) {
				$clean[ $int_key ] = '' === $data[ $int_key ] || null === $data[ $int_key ] ? null : absint( $data[ $int_key ] );
			}
		}

		foreach ( array( 'quantity', 'amount' ) as $decimal_key ) {
			if ( array_key_exists( $decimal_key, $data ) ) {
				$clean[ $decimal_key ] = '' === $data[ $decimal_key ] || null === $data[ $decimal_key ] ? null : wc_format_decimal( $data[ $decimal_key ], 6 );
			}
		}

		if ( array_key_exists( 'currency', $data ) ) {
			$clean['currency'] = is_scalar( $data['currency'] ) ? substr( strtoupper( sanitize_text_field( $data['currency'] ) ), 0, 10 ) : null;
		}

		if ( array_key_exists( 'note', $data ) ) {
			$clean['note'] = is_scalar( $data['note'] ) ? sanitize_textarea_field( $data['note'] ) : null;
		}

		if ( array_key_exists( 'source', $data ) ) {
			$clean['source'] = is_scalar( $data['source'] ) ? sanitize_key( $data['source'] ) : 'manual';
		} elseif ( $is_insert ) {
			$clean['source'] = 'manual';
		}

		if ( array_key_exists( 'metadata', $data ) ) {
			$metadata          = is_array( $data['metadata'] ) ? $data['metadata'] : array();
			$clean['metadata'] = ! empty( $metadata ) ? wp_json_encode( $metadata ) : null;
		}

		return $clean;
	}

	/**
	 * Builds wpdb format list for provided data.
	 *
	 * @param array<string,mixed> $data Data to write.
	 * @return array<int,string>
	 */
	private static function get_format_map( $data ) {
		$formats = array(
			'order_id'      => '%d',
			'refund_id'     => '%d',
			'event_type'    => '%s',
			'reason_id'     => '%s',
			'reason_label'  => '%s',
			'status'        => '%s',
			'product_id'    => '%d',
			'variation_id'  => '%d',
			'order_item_id' => '%d',
			'quantity'      => '%f',
			'amount'        => '%f',
			'currency'      => '%s',
			'note'          => '%s',
			'source'        => '%s',
			'created_by'    => '%d',
			'created_at'    => '%s',
			'updated_by'    => '%d',
			'updated_at'    => '%s',
			'metadata'      => '%s',
		);

		$output = array();

		foreach ( array_keys( $data ) as $key ) {
			$output[] = isset( $formats[ $key ] ) ? $formats[ $key ] : '%s';
		}

		return $output;
	}

	/**
	 * Normalizes a DB row.
	 *
	 * @param array<string,mixed> $row Raw DB row.
	 * @return array<string,mixed>
	 */
	private static function normalize_row( $row ) {
		foreach ( array( 'id', 'order_id', 'refund_id', 'product_id', 'variation_id', 'order_item_id', 'created_by', 'updated_by' ) as $key ) {
			$row[ $key ] = isset( $row[ $key ] ) && null !== $row[ $key ] ? absint( $row[ $key ] ) : null;
		}

		foreach ( array( 'quantity', 'amount' ) as $key ) {
			$row[ $key ] = isset( $row[ $key ] ) && null !== $row[ $key ] ? (float) $row[ $key ] : null;
		}

		if ( isset( $row['metadata'] ) && is_string( $row['metadata'] ) && '' !== $row['metadata'] ) {
			$decoded         = json_decode( $row['metadata'], true );
			$row['metadata'] = is_array( $decoded ) ? $decoded : array();
		} else {
			$row['metadata'] = array();
		}

		return $row;
	}

	/**
	 * Appends created_at date filters to a query.
	 *
	 * @param array<int,string> $where  Where clauses.
	 * @param array<int,mixed>  $values Values.
	 * @param array<string,mixed> $args Query args.
	 * @return void
	 */
	private static function append_date_filters( &$where, &$values, $args ) {
		if ( ! empty( $args['date_from'] ) && is_scalar( $args['date_from'] ) ) {
			$from = sanitize_text_field( $args['date_from'] );
			$where[]  = 'created_at >= %s';
			$values[] = $from . ' 00:00:00';
		}

		if ( ! empty( $args['date_to'] ) && is_scalar( $args['date_to'] ) ) {
			$to = sanitize_text_field( $args['date_to'] );
			$where[]  = 'created_at <= %s';
			$values[] = $to . ' 23:59:59';
		}
	}

	/**
	 * Runs a basic aggregate query.
	 *
	 * @param string              $group_by Group field.
	 * @param array<string,mixed> $args     Query args.
	 * @return array<int,array<string,mixed>>
	 */
	private static function aggregate( $group_by, $args ) {
		global $wpdb;

		if ( ! in_array( $group_by, array( 'reason_id', 'product_id', 'event_type', 'status' ), true ) ) {
			return array();
		}

		$where  = array( '1=1' );
		$values = array();

		foreach ( array( 'event_type', 'status', 'reason_id' ) as $string_key ) {
			if ( ! empty( $args[ $string_key ] ) && is_scalar( $args[ $string_key ] ) ) {
				$where[]  = $string_key . ' = %s';
				$values[] = sanitize_key( $args[ $string_key ] );
			}
		}

		self::append_date_filters( $where, $values, $args );

		$sql = 'SELECT ' . $group_by . ' AS group_key, COUNT(*) AS event_count, SUM(COALESCE(amount, 0)) AS total_amount FROM ' . self::get_table_name() . ' WHERE ' . implode( ' AND ', $where ) . ' GROUP BY ' . $group_by . ' ORDER BY event_count DESC LIMIT 100';

		return ! empty( $values )
			? $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A ) // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL identifiers come from internal allowlists; all values use placeholders.
			: $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Query contains only allowlisted internal identifiers and constants.
	}
}

