<?php
/**
 * Atomic writes across plugin tables.
 *
 * @package Intercessor
 */

declare(strict_types=1);

namespace Intercessor\Database;

defined( 'ABSPATH' ) || exit;

final class Transaction {

	/**
	 * Commit a successful write, or roll back when the operation returns false.
	 *
	 * @param list<string>                  $tables    Plugin table suffixes.
	 * @param callable(): (int|bool)         $operation Database writes only.
	 * @return int|bool Result from the operation, or false on database failure.
	 */
	public static function run( array $tables, callable $operation ): int|bool {
		global $wpdb;

		if ( ! self::supports_rollback( $tables ) ) {
			return false;
		}

		// A savepoint in autocommit mode only survives if a caller already
		// opened a transaction. Detect that without committing its changes.
		$savepoint = wp_unique_id( 'intercessor_write_' );
		$previous  = $wpdb->suppress_errors( true );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control and engine checks have no WordPress API and must not be cached.
			$nested = false !== $wpdb->query( $wpdb->prepare( 'SAVEPOINT %i', $savepoint ) )
				&& false !== $wpdb->query( $wpdb->prepare( 'RELEASE SAVEPOINT %i', $savepoint ) );
		} finally {
			$wpdb->suppress_errors( $previous );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control and engine checks have no WordPress API and must not be cached.
		$begun = $nested
			? $wpdb->query( $wpdb->prepare( 'SAVEPOINT %i', $savepoint ) )
			: $wpdb->query( 'START TRANSACTION' );
		if ( false === $begun ) {
			return false;
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		$finished = false;
		try {
			$result = $operation();
			if ( false === $result ) {
				return false;
			}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control and engine checks have no WordPress API and must not be cached.
			$committed = $nested
				? $wpdb->query( $wpdb->prepare( 'RELEASE SAVEPOINT %i', $savepoint ) )
				: $wpdb->query( 'COMMIT' );
			$finished  = false !== $committed;
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return $finished ? $result : false;
		} finally {
			if ( ! $finished ) {
				if ( $nested ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control and engine checks have no WordPress API and must not be cached.
					$wpdb->query( $wpdb->prepare( 'ROLLBACK TO SAVEPOINT %i', $savepoint ) );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control and engine checks have no WordPress API and must not be cached.
					$wpdb->query( $wpdb->prepare( 'RELEASE SAVEPOINT %i', $savepoint ) );
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control and engine checks have no WordPress API and must not be cached.
					$wpdb->query( 'ROLLBACK' );
				}
			}
		}
	}

	private static function supports_rollback( array $tables ): bool {
		global $wpdb;

		static $verified = array();
		$prefix = $wpdb->prefix . 'intercessor_';
		$missing = array();

		foreach ( $tables as $suffix ) {
			$name = $prefix . $suffix;
			if ( empty( $verified[ $name ] ) ) {
				$missing[] = $name;
			}
		}

		if ( empty( $missing ) ) {
			return true;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $missing ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Transaction control and engine checks have no WordPress API and must not be cached. Only generated placeholders are interpolated; values go through prepare().
		$found = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT TABLE_NAME FROM information_schema.TABLES
				 WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
				   AND TABLE_NAME IN ({$placeholders})",
				$missing
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		if ( count( $found ) !== count( $missing ) ) {
			return false;
		}

		foreach ( $found as $name ) {
			$verified[ $name ] = true;
		}

		return true;
	}
}
