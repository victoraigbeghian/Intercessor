<?php
/**
 * Sum duplicate prayer-count rows without changing aggregate totals.
 *
 * @package Intercessor
 */

declare(strict_types=1);

namespace Intercessor\Database;

defined( 'ABSPATH' ) || exit;

final class Prayed_Count_Migration {

	private const GROUPS_PER_UPGRADE = 50;

	public static function clean( string $table ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
		$groups = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT prayer_request_id, user_id, HEX(guest_actor) AS actor
				   FROM %i WHERE guest_actor IS NOT NULL
				  GROUP BY prayer_request_id, user_id, guest_actor HAVING COUNT(*) > 1
				  ORDER BY prayer_request_id, user_id, guest_actor LIMIT %d',
				$table, self::GROUPS_PER_UPGRADE
			)
		);
		if ( $wpdb->last_error ) {
			return false;
		}

		foreach ( $groups as $group ) {
			if ( ! Transaction::run(
				array( 'prayer_requests', 'prayed_counts' ),
				static fn(): bool => self::consolidate( $table, $group )
			) ) {
				return false;
			}
		}
		return count( $groups ) < self::GROUPS_PER_UPGRADE;
	}

	private static function consolidate( string $table, object $group ): bool {
		global $wpdb;

		// Record and delete operations also lock the parent before touching actors.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
		$wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE id = %d FOR UPDATE',
				$wpdb->prefix . 'intercessor_prayer_requests', $group->prayer_request_id
			)
		);
		if ( $wpdb->last_error ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
		$aggregate = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT MIN(id) AS survivor, COUNT(*) AS members, SUM(`count`) AS total,
				        MIN(date_created) AS created, MAX(date_modified) AS modified
				   FROM %i WHERE prayer_request_id = %d AND user_id = %d AND guest_actor = UNHEX(%s)
				 HAVING COUNT(*) = 0 OR SUM(`count`) <= 18446744073709551615 FOR UPDATE',
				$table,
				$group->prayer_request_id,
				$group->user_id,
				$group->actor
			)
		);
		// Keep the original data if the result exceeds the counter column's range.
		if ( ! $aggregate ) {
			return false;
		}
		if ( (int) $aggregate->members < 2 ) {
			return true;
		}

		$survivor = (int) $aggregate->survivor;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
		if ( false === $wpdb->update(
			$table,
			array( 'count' => $aggregate->total, 'date_created' => $aggregate->created, 'date_modified' => $aggregate->modified ),
			array( 'id' => $survivor ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration; it must read and write live rows.
		return (int) $aggregate->members - 1 === $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE prayer_request_id = %d AND user_id = %d AND guest_actor = UNHEX(%s) AND id <> %d',
				$table,
				$group->prayer_request_id,
				$group->user_id,
				$group->actor,
				$survivor
			)
		);
	}
}
