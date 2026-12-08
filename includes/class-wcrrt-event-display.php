<?php
/**
 * Event display helpers.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves event display values without mutating stored event history.
 */
class WCRRT_Event_Display {
	/**
	 * Gets the display label for an event reason.
	 *
	 * Current active Reason Library labels take precedence so existing order
	 * badges and reports reflect edited reason names. The stored event label is
	 * kept as a fallback for deleted/inactive reasons and historical context.
	 *
	 * @param array<string,mixed> $event Event row.
	 * @return string
	 */
	public static function get_reason_label( $event ) {
		$reason_id = ! empty( $event['reason_id'] ) ? sanitize_key( $event['reason_id'] ) : '';

		if ( '' !== $reason_id && WCRRT_Reasons::is_active_reason( $reason_id ) ) {
			return WCRRT_Reasons::get_label( $reason_id );
		}

		if ( ! empty( $event['reason_label'] ) ) {
			return sanitize_text_field( $event['reason_label'] );
		}

		if ( '' !== $reason_id ) {
			return WCRRT_Reasons::get_label( $reason_id );
		}

		return __( 'Needs reason', 'evo-return-reason-tracker' );
	}
}

