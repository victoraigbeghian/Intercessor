<?php
/**
 * Template functions.
 *
 * Global helpers for themes and other plugins. Each one is wrapped in
 * function_exists() so a site that still carries a 1.1.0-era copy does not
 * fatal.
 *
 * @package Intercessor
 * @since   1.2.0
 */

declare(strict_types=1);

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'intercessor_is_answered_prayer' ) ) {
	/**
	 * Whether a prayer request has been marked answered.
	 *
	 * Returned in 1.1.0 from the request's answered_prayer meta; since 1.2.0
	 * from the request row.
	 *
	 * @since  1.1.0
	 * @since  1.2.0 Reads the answered_at column.
	 * @param  int $prayer_id Prayer request ID.
	 * @return bool           False for an unknown ID.
	 */
	function intercessor_is_answered_prayer( int $prayer_id ): bool {
		$prayer = ( new \Intercessor\Database\Query\Prayer_Request_Query() )->get_item( $prayer_id );

		return $prayer instanceof \Intercessor\Database\Row\Prayer_Request && $prayer->is_answered();
	}
}

if ( ! function_exists( 'intercessor_get_praise_report' ) ) {
	/**
	 * A prayer request's praise report.
	 *
	 * @since  1.2.0
	 * @param  int  $prayer_id      Prayer request ID.
	 * @param  bool $published_only True (default) for the text only once approved and the request is answered.
	 * @return string               '' when there is none.
	 */
	function intercessor_get_praise_report( int $prayer_id, bool $published_only = true ): string {
		$prayer = ( new \Intercessor\Database\Query\Prayer_Request_Query() )->get_item( $prayer_id );

		if ( ! $prayer instanceof \Intercessor\Database\Row\Prayer_Request ) {
			return '';
		}

		return $published_only ? $prayer->published_praise() : $prayer->praise_report;
	}
}
