<?php
/**
 * Connection-scoped serialization for plugin operations.
 *
 * @package Intercessor
 */

declare(strict_types=1);

namespace Intercessor\Database;

defined( 'ABSPATH' ) || exit;

final class Advisory_Lock {

	/**
	 * Run an operation exclusively on this site, or return null if busy.
	 *
	 * @template T
	 * @param string        $scope     Site-local operation identifier.
	 * @param int           $seconds   Maximum time to wait for the lock.
	 * @param callable(): T $operation Work on the same database connection.
	 * @return T|null
	 */
	public static function run( string $scope, int $seconds, callable $operation ): mixed {
		global $wpdb;

		static $active = array();
		$key = hash( 'sha256', DB_NAME . ':' . $wpdb->prefix . ':intercessor:' . $scope );
		if ( isset( $active[ $key ] ) ) {
			return $operation();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named locks have no WordPress API and must never be cached.
		$held = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $key, $seconds ) );
		if ( 1 !== (int) $held ) {
			return null;
		}

		$active[ $key ] = true;
		try {
			return $operation();
		} finally {
			unset( $active[ $key ] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named locks have no WordPress API and must never be cached.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
	}
}
