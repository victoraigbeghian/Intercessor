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
			$nested = false !== $wpdb->query( "SAVEPOINT {$savepoint}" )
				&& false !== $wpdb->query( "RELEASE SAVEPOINT {$savepoint}" );
		} finally {
			$wpdb->suppress_errors( $previous );
		}

		if ( false === $wpdb->query( $nested ? "SAVEPOINT {$savepoint}" : 'START TRANSACTION' ) ) {
			return false;
		}

		$finished = false;
		try {
			$result = $operation();
			if ( false === $result ) {
				return false;
			}

			$finished = false !== $wpdb->query( $nested ? "RELEASE SAVEPOINT {$savepoint}" : 'COMMIT' );
			return $finished ? $result : false;
		} finally {
			if ( ! $finished ) {
				$wpdb->query( $nested ? "ROLLBACK TO SAVEPOINT {$savepoint}" : 'ROLLBACK' );
				if ( $nested ) {
					$wpdb->query( "RELEASE SAVEPOINT {$savepoint}" );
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
		$found = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT TABLE_NAME FROM information_schema.TABLES
				 WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
				   AND TABLE_NAME IN ({$placeholders})",
				$missing
			)
		);

		if ( count( $found ) !== count( $missing ) ) {
			return false;
		}

		foreach ( $found as $name ) {
			$verified[ $name ] = true;
		}

		return true;
	}
}
