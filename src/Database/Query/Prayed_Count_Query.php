<?php
/**
 * Query class for the prayed_counts table.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Database\Query;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\BerlinDB\Query;
use Intercessor\Database\Row\Prayed_Count;
use Intercessor\Database\Schema\Prayed_Counts_Schema;
use Intercessor\Database\Transaction;

/**
 * Provides CRUD and domain-specific query methods for the prayed_counts table.
 *
 * The primary entry point for recording prayer interactions is recordPrayer(),
 * which performs an upsert (insert on first interaction, increment on repeats).
 * Aggregate and per-request retrieval methods support dashboard displays and
 * CSV export.
 *
 * @since   1.0.0
 * @package Intercessor
 *
 * @method Prayed_Count|false get_item( int $id )
 * @method PrayedCount[]     get_items( array $args = [] )
 * @method int|false         add_item( array $data )
 * @method bool              update_item( int $id, array $data )
 * @method bool              delete_item( int $id )
 * @method int               count_items( array $args = [] )
 */
final class Prayed_Count_Query extends Query {

	/**
	 * Shared prefix for all Intercessor table names.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $prefix = 'intercessor';

	/**
	 * Table name segment (appended to prefix + $wpdb->prefix).
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $table_name = 'prayed_counts';

	/**
	 * Short SQL alias used in query fragments.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $table_alias = 'pc';

	/**
	 * Fully-qualified Schema subclass name.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $table_schema = Prayed_Counts_Schema::class;

	/**
	 * Singular item label used for cache keys and hook names.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $item_name = 'prayed_count';

	/**
	 * Plural item label used for cache keys and hook names.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $item_name_plural = 'prayed_counts';

	/**
	 * Fully-qualified Row subclass instantiated for each result.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $item_shape = Prayed_Count::class;

	// -------------------------------------------------------------------------
	// Domain-specific methods
	// -------------------------------------------------------------------------

	/**
	 * Record or increment a "prayed for" interaction for a specific actor.
	 *
	 * Performs an upsert: when a row already exists for the actor+request
	 * pair, its count is incremented by 1. When no row exists, a new row
	 * with count = 1 is inserted. Actor identity is determined by $user_id
	 * for authenticated users or $anonymous_key for guests.
	 *
	 * @since  1.0.0
	 * @param  int    $prayer_id Primary key of the prayer request being prayed for.
	 * @param  int    $user_id          WordPress user ID; pass 0 for guest visitors.
	 * @param  string $anonymous_key    Hashed guest fingerprint; empty for logged-in users.
	 * @param  bool   $public_only     Require a public, approved, unanswered request at write time.
	 * @return bool                    True on success (insert or update), false on failure.
	 */
	public function record_prayer( int $prayer_id, int $user_id = 0, string $anonymous_key = '', bool $public_only = false ): bool {
		global $wpdb;

		$anonymous_key = $user_id > 0 ? '' : $anonymous_key;
		if ( $prayer_id <= 0 || $user_id < 0 || ( 0 === $user_id && '' === trim( $anonymous_key ) ) || strlen( $anonymous_key ) > 64 ) {
			return false;
		}
		return true === Transaction::run(
			array( 'prayer_requests', 'prayed_counts' ),
			function () use ( $wpdb, $prayer_id, $user_id, $anonymous_key, $public_only ): bool {
				// Lock the parent first, in the same order used by permanent deletion.
				$requests = $wpdb->prefix . 'intercessor_prayer_requests';
				if ( $public_only ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
					$parent = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT id FROM %i WHERE id = %d AND status = 'approved' AND is_public = 1 AND is_team_only = 0 AND answered_at = 0 FOR UPDATE",
							$requests,
							$prayer_id
						)
					);
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
					$parent = $wpdb->get_var(
						$wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', $requests, $prayer_id )
					);
				}
				if ( null === $parent ) {
					return false;
				}

				$now = gmdate( 'Y-m-d H:i:s' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
				return false !== $wpdb->query(
					$wpdb->prepare(
						'INSERT INTO %i (prayer_request_id, user_id, anonymous_key, `count`, date_created, date_modified)
						 VALUES (%d, %d, %s, 1, %s, %s)
						 ON DUPLICATE KEY UPDATE `count` = `count` + 1, date_modified = %s',
						$this->fq_table_name, $prayer_id, $user_id, $anonymous_key, $now, $now, $now
					)
				);
			}
		);
	}

	/** Yield aggregates ordered by request ID within the actor-row boundary. */
	public function iterate_aggregated_batches(): \Generator {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
		$through = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', $this->fq_table_name ) );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not read the prayer-count export boundary.' );
		}

		$after = -1;
		while ( $through ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
			$batch = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT prayer_request_id, SUM(`count`) AS total FROM %i
					 WHERE prayer_request_id > %d AND id <= %d
					 GROUP BY prayer_request_id ORDER BY prayer_request_id ASC LIMIT 100',
					$this->fq_table_name,
					$after,
					$through
				)
			);
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'Could not read a prayer-count export batch.' );
			}
			if ( ! $batch ) {
				break;
			}
			$after = (int) end( $batch )->prayer_request_id;
			yield $batch;
		}
	}

	/**
	 * Return the aggregate total of all prayers recorded for a single request.
	 */
	public function get_total_for_request( int $prayer_id ): int {
		global $wpdb;

		$query = $wpdb->prepare(
			'SELECT SUM(`count`)
			FROM %i
			WHERE prayer_request_id = %d',
			$this->fq_table_name,
			$prayer_id
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $query );
	}

	/**
	 * Return counts for the requests displayed on a page, indexed by request ID.
	 *
	 * @param list<int> $request_ids Prayer request IDs.
	 * @return array<int, int>
	 */
	public function get_totals_for_requests( array $request_ids ): array {
		global $wpdb;

		if ( empty( $request_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $request_ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table; reads and writes here must not be stale. Only generated placeholders are interpolated; values go through prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT prayer_request_id, SUM(`count`) AS total FROM %i
				 WHERE prayer_request_id IN ({$placeholders}) GROUP BY prayer_request_id",
				array_merge( array( $this->fq_table_name ), $request_ids )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$totals = array();
		foreach ( $rows as $row ) {
			$totals[ (int) $row->prayer_request_id ] = (int) $row->total;
		}
		return $totals;
	}

	/**
	 * One member's prayer activity (1.3.0).
	 *
	 * @param  int    $user_id   WordPress user ID.
	 * @param  string $since_gmt Start of "today", as a GMT datetime string.
	 * @return array{total:int, requests:int, today:int} Prayers recorded, requests prayed for, requests prayed for since $since_gmt.
	 */
	public function get_user_summary( int $user_id, string $since_gmt ): array {
		global $wpdb;

		if ( $user_id <= 0 ) {
			return array( 'total' => 0, 'requests' => 0, 'today' => 0 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(`count`), 0) AS total, COUNT(*) AS requests, COALESCE(SUM(date_modified >= %s), 0) AS today
				 FROM %i WHERE user_id = %d',
				$since_gmt,
				$this->fq_table_name,
				$user_id
			)
		);

		return array(
			'total'    => $row ? (int) $row->total : 0,
			'requests' => $row ? (int) $row->requests : 0,
			'today'    => $row ? (int) $row->today : 0,
		);
	}

	/**
	 * When a member last prayed for each of the given requests (1.3.0).
	 *
	 * @param  int       $user_id     WordPress user ID.
	 * @param  list<int> $request_ids Prayer request IDs.
	 * @return array<int, string> Request ID => GMT datetime of the last prayer; requests never prayed for are absent.
	 */
	public function get_user_last_prayed( int $user_id, array $request_ids ): array {
		global $wpdb;

		if ( $user_id <= 0 || empty( $request_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $request_ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only generated placeholders are interpolated; values go through prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT prayer_request_id, date_modified FROM %i WHERE user_id = %d AND prayer_request_id IN ({$placeholders})",
				array_merge( array( $this->fq_table_name, $user_id ), array_map( 'intval', $request_ids ) )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->prayer_request_id ] = (string) $row->date_modified;
		}
		return $out;
	}

	/**
	 * Return per-request aggregate prayer totals, ordered by total descending.
	 *
	 * Groups all prayed_counts rows by prayer_request_id and sums the count
	 * column. Useful for dashboard leaderboards and CSV export.
	 *
	 * @since  1.0.0
	 * @param  int $limit Maximum rows to return; pass 0 for no limit.
	 * @return array<int, array{prayer_request_id: int, total: int}>
	 *     List of associative arrays, each with:
	 *     - prayer_request_id (int): the request primary key.
	 *     - total (int): summed prayer count across all actors.
	 */
	public function get_aggregated_totals( int $limit = 0 ): array {
		global $wpdb;

		$limit = max( 0, $limit );

		$sql = $wpdb->prepare(
			'SELECT
				prayer_request_id,
				SUM(`count`) AS total
			FROM %i
			GROUP BY prayer_request_id
			ORDER BY total DESC',
			$this->fq_table_name
		);

		if ( $limit > 0 ) {
			$sql .= $wpdb->prepare(
				' LIMIT %d',
				$limit
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $sql, ARRAY_A );

		if ( empty( $rows ) ) {
			return array();
		}

		foreach ( $rows as $index => $row ) {
			$rows[ $index ]['prayer_request_id'] = (int) $row['prayer_request_id'];
			$rows[ $index ]['total']             = (int) $row['total'];
		}

		return $rows;
	}

	/**
	 * Retrieve all prayed_count rows associated with a single prayer request.
	 *
	 * Returns every actor record (user + anonymous) in chronological order.
	 * Pass the result to PrayedCountsExporter for detailed CSV output.
	 *
	 * @since  1.0.0
	 * @param  int           $prayer_id Primary key of the parent prayer request.
	 * @return Prayed_Count[]                  All actor rows for the request, oldest first.
	 */
	public function get_for_request( int $prayer_id ): array {
		return $this->get_items(
			array(
				'prayer_request_id' => $prayer_id,
				'orderby'           => 'date_created',
				'order'             => 'ASC',
				'number'            => 0,
			)
		);
	}

	/**
	 * Find the existing record for a specific actor and prayer request combination.
	 *
	 * Used by recordPrayer() to determine whether to insert or increment. When
	 * $user_id is greater than zero, matches on user_id; otherwise matches on
	 * anonymous_key.
	 *
	 * @since  1.0.0
	 * @param  int           $prayer_id Primary key of the prayer request.
	 * @param  int           $user_id          WordPress user ID (0 for guests).
	 * @param  string        $anonymous_key    Hashed guest fingerprint.
	 * @return Prayed_Count|null               Existing row, or null when not found.
	 */
	public function find_by_actor( int $prayer_id, int $user_id, string $anonymous_key ): ?Prayed_Count {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE prayer_request_id = %d AND user_id = %d AND guest_actor = %s',
				$this->fq_table_name, $prayer_id, $user_id, $user_id > 0 ? '' : $anonymous_key
			)
		);
		return $row ? new Prayed_Count( $row ) : null;
	}

	/**
	 * Delete all prayed_count rows associated with a given prayer request.
	 *
	 * Should be called when hard-deleting a prayer request to maintain
	 * referential integrity, as the plugin does not use foreign key constraints.
	 *
	 * @since  1.0.0
	 * @param  int  $prayer_id Primary key of the prayer request being deleted.
	 * @return bool                  True on success; false on DB error.
	 */
	public function delete_all_for_request( int $prayer_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->delete(
			$this->fq_table_name,
			array( 'prayer_request_id' => $prayer_id ),
			array( '%d' )
		);

		return $result !== false;
	}
}
