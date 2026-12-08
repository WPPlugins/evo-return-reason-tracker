<?php
/**
 * Reason taxonomy defaults and helpers.
 *
 * @package WooCommerceReturnReasonTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides reason definitions used by return/refund/cancellation events.
 */
class WCRRT_Reasons {
	const OPTION_KEY = 'wcrrt_reason_library';

	/**
	 * Returns all stored reason definitions, merged with defaults for stability.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function get_all() {
		$stored   = get_option( self::OPTION_KEY, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = self::get_default_reasons();

		return array_replace_recursive( $defaults, $stored );
	}

	/**
	 * Returns active reason definitions.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function get_active() {
		return array_filter(
			self::get_all(),
			function ( $reason ) {
				return ! empty( $reason['is_active'] );
			}
		);
	}

	/**
	 * Saves the reason library option after sanitizing submitted rows.
	 *
	 * @param array<string,mixed> $raw_reasons Raw reason rows keyed by reason ID.
	 * @return true|WP_Error
	 */
	public static function save_library( $raw_reasons ) {
		if ( ! is_array( $raw_reasons ) ) {
			return new WP_Error( 'wcrrt_invalid_reasons', __( 'Invalid reason data.', 'evo-return-reason-tracker' ) );
		}

		$defaults = self::get_default_reasons();
		$clean    = array();

		foreach ( $raw_reasons as $raw_id => $raw_reason ) {
			if ( ! is_array( $raw_reason ) ) {
				continue;
			}

			$reason_id = sanitize_key( $raw_id );
			$label     = isset( $raw_reason['label'] ) && is_scalar( $raw_reason['label'] ) ? sanitize_text_field( wp_unslash( $raw_reason['label'] ) ) : '';

			if ( '' === $reason_id || '' === $label ) {
				continue;
			}

			$is_default = isset( $defaults[ $reason_id ] );

			$clean[ $reason_id ] = array(
				'id'          => $reason_id,
				'label'       => $label,
				'description' => isset( $raw_reason['description'] ) && is_scalar( $raw_reason['description'] ) ? sanitize_textarea_field( wp_unslash( $raw_reason['description'] ) ) : '',
				'is_default'  => $is_default,
				'is_active'   => ! empty( $raw_reason['is_active'] ),
			);
		}

		update_option( self::OPTION_KEY, $clean, false );

		return true;
	}

	/**
	 * Builds a stable custom reason ID from a label.
	 *
	 * @param string $label Reason label.
	 * @param array<string,array<string,mixed>> $existing Existing reasons.
	 * @return string
	 */
	public static function generate_custom_id( $label, $existing = array() ) {
		$base = sanitize_key( $label );

		if ( '' === $base ) {
			$base = 'custom_reason';
		}

		if ( 0 !== strpos( $base, 'custom_' ) ) {
			$base = 'custom_' . $base;
		}

		$id      = $base;
		$suffix  = 2;
		$reasons = is_array( $existing ) && ! empty( $existing ) ? $existing : self::get_all();

		while ( isset( $reasons[ $id ] ) ) {
			$id = $base . '_' . $suffix;
			$suffix++;
		}

		return $id;
	}

	/**
	 * Checks whether a reason ID is active.
	 *
	 * @param string $reason_id Reason ID.
	 * @return bool
	 */
	public static function is_active_reason( $reason_id ) {
		$reason_id = sanitize_key( $reason_id );
		$reasons   = self::get_active();

		return isset( $reasons[ $reason_id ] );
	}

	/**
	 * Gets a reason label.
	 *
	 * @param string $reason_id Reason ID.
	 * @return string
	 */
	public static function get_label( $reason_id ) {
		$reason_id = sanitize_key( $reason_id );
		$reasons   = self::get_all();

		return isset( $reasons[ $reason_id ]['label'] ) ? (string) $reasons[ $reason_id ]['label'] : $reason_id;
	}

	/**
	 * Returns default reason definitions. IDs are intended to remain stable.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function get_default_reasons() {
		return array(
			'damaged_item'    => self::reason( 'damaged_item', __( 'Damaged item', 'evo-return-reason-tracker' ) ),
			'wrong_item'      => self::reason( 'wrong_item', __( 'Incorrect item', 'evo-return-reason-tracker' ) ),
			'size_or_fit'     => self::reason( 'size_or_fit', __( 'Size or fit issue', 'evo-return-reason-tracker' ) ),
			'quality_issue'   => self::reason( 'quality_issue', __( 'Quality issue', 'evo-return-reason-tracker' ) ),
			'late_delivery'   => self::reason( 'late_delivery', __( 'Late delivery', 'evo-return-reason-tracker' ) ),
			'changed_mind'    => self::reason( 'changed_mind', __( 'Changed mind', 'evo-return-reason-tracker' ) ),
			'duplicate_order' => self::reason( 'duplicate_order', __( 'Duplicate order', 'evo-return-reason-tracker' ) ),
			'out_of_stock'    => self::reason( 'out_of_stock', __( 'Out of stock', 'evo-return-reason-tracker' ) ),
			'address_issue'   => self::reason( 'address_issue', __( 'Address issue', 'evo-return-reason-tracker' ) ),
			'other'           => self::reason( 'other', __( 'Other', 'evo-return-reason-tracker' ) ),
		);
	}

	/**
	 * Builds one reason definition.
	 *
	 * @param string $id    Reason ID.
	 * @param string $label Reason label.
	 * @return array<string,mixed>
	 */
	private static function reason( $id, $label ) {
		return array(
			'id'          => sanitize_key( $id ),
			'label'       => sanitize_text_field( $label ),
			'description' => '',
			'is_default'  => true,
			'is_active'   => true,
		);
	}
}

