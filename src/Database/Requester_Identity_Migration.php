<?php
/**
 * Consolidate equivalent requester rows and isolate ambiguous legacy links.
 *
 * @package Intercessor
 */

declare(strict_types=1);

namespace Intercessor\Database;

defined( 'ABSPATH' ) || exit;

final class Requester_Identity_Migration {

	private const GROUPS_PER_UPGRADE = 25;

	/**
	 * Commit one identity group at a time. An interrupted upgrade starts from
	 * the groups still present, leaving completed groups and their data intact.
	 */
	public static function clean( string $table ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
		$groups = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT HEX(requester_identity) FROM %i WHERE requester_identity IS NOT NULL
				 GROUP BY requester_identity HAVING COUNT(*) > 1 ORDER BY requester_identity LIMIT %d',
				$table, self::GROUPS_PER_UPGRADE
			)
		);
		if ( $wpdb->last_error ) {
			return false;
		}

		foreach ( $groups as $identity ) {
			if ( ! Transaction::run(
				array( 'requesters', 'prayer_requests', 'requester_notes', 'requester_meta' ),
				static fn(): bool => self::reconcile_group( $table, $identity )
			) ) {
				return false;
			}
		}
		return count( $groups ) < self::GROUPS_PER_UPGRADE;
	}

	private static function reconcile_group( string $table, string $identity ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
		$group = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT MIN(id) AS survivor, COUNT(*) AS members, MIN(wp_user_id) AS account,
				        MIN(BINARY LOWER(TRIM(email))) AS address, MIN(date_created) AS created, MAX(date_modified) AS modified,
				        MIN(wp_user_id) = MAX(wp_user_id) AND MIN(BINARY LOWER(TRIM(email))) = MAX(BINARY LOWER(TRIM(email)))
				          AND MIN(BINARY first_name) = MAX(BINARY first_name) AND MIN(BINARY last_name) = MAX(BINARY last_name)
				          AND MIN(BINARY name) = MAX(BINARY name) AND MIN(BINARY status) = MAX(BINARY status) AS equivalent
				   FROM %i WHERE requester_identity = UNHEX(%s) FOR UPDATE',
				$table, $identity
			)
		);
		if ( ! $group ) {
			return false;
		}
		if ( (int) $group->members < 2 ) {
			return true;
		}

		$compatible = (bool) $group->equivalent && (bool) is_email( $group->address );
		if ( $compatible && (int) $group->account > 0 ) {
			// A stale or previously misassigned account association cannot
			// establish ownership of legacy prayer text.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
			$address = $wpdb->get_var(
				$wpdb->prepare( 'SELECT user_email FROM %i WHERE ID = %d FOR UPDATE', $wpdb->users, $group->account )
			);
			if ( $wpdb->last_error ) {
				return false;
			}
			$compatible = is_string( $address ) && 0 === strcasecmp( $address, $group->address );
		}
		if ( ! $compatible ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
			return (int) $group->members === $wpdb->query(
				$wpdb->prepare( 'UPDATE %i SET identity_conflict = 1 WHERE requester_identity = UNHEX(%s)', $table, $identity )
			);
		}

		$survivor = (int) $group->survivor;
		foreach ( array( 'prayer_requests', 'requester_notes', 'requester_meta' ) as $suffix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
			$changed = $wpdb->query(
				$wpdb->prepare(
					'UPDATE %i AS child INNER JOIN %i AS duplicate ON child.requester_id = duplicate.id
					 SET child.requester_id = %d WHERE duplicate.requester_identity = UNHEX(%s) AND duplicate.id <> %d',
					$wpdb->prefix . 'intercessor_' . $suffix, $table, $survivor, $identity, $survivor
				)
			);
			if ( false === $changed ) {
				return false;
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
		if ( false === $wpdb->update(
			$table,
			array( 'date_created' => $group->created, 'date_modified' => $group->modified ),
			array( 'id' => $survivor ),
			array( '%s', '%s' ),
			array( '%d' )
		) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
		return (int) $group->members - 1 === $wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE requester_identity = UNHEX(%s) AND id <> %d', $table, $identity, $survivor )
		);
	}
}
