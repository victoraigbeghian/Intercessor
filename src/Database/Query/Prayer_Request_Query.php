<?php
/**
 * Query class for the prayer_requests table.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Database\Query;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\BerlinDB\Query;
use Intercessor\Database\Row\Prayer_Request;
use Intercessor\Database\Schema\Prayer_Requests_Schema;

/**
 * Provides CRUD and domain-specific query methods for the prayer_requests table.
 *
 * Inherits all BerlinDB base CRUD methods. The @method tags below expose the
 * correctly typed signatures for IDE autocompletion and static analysis.
 *
 * @since   1.0.0
 * @package Intercessor
 *
 * @method Prayer_Request|false get_item( int $id )
 * @method PrayerRequest[]     get_items( array $args = [] )
 * @method int|false           add_item( array $data )
 * @method bool                update_item( int $id, array $data )
 * @method bool                delete_item( int $id )
 * @method int                 count_items( array $args = [] )
 */
final class Prayer_Request_Query extends Query {

	/**
	 * The complete set of valid prayer_requests.status values.
	 *
	 * @since 1.0.2
	 * @var   string[]
	 */
	public const VALID_STATUSES = array( 'pending', 'approved', 'rejected', 'archived', 'private' );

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
	protected string $table_name = 'prayer_requests';

	/**
	 * Short SQL alias used in query fragments.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $table_alias = 'pr';

	/**
	 * Fully-qualified Schema subclass name.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $table_schema = Prayer_Requests_Schema::class;

	/**
	 * Singular item label used for cache keys and hook names.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $item_name = 'prayer_request';

	/**
	 * Plural item label used for cache keys and hook names.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $item_name_plural = 'prayer_requests';

	/**
	 * Fully-qualified Row subclass instantiated for each result.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $item_shape = Prayer_Request::class;

	/**
	 * Count all prayer requests currently awaiting moderation.
	 *
	 * Lightweight single-column COUNT — safe to call on every page load.
	 *
	 * @since  1.0.2
	 * @return int Total number of pending prayer requests.
	 */
	public function count_pending(): int {
		return $this->count_items( array( 'status' => 'pending' ) );
	}

	/**
	 * Count approved prayer requests created within a given calendar period.
	 *
	 * BerlinDB's buildWhere() only recognises exact schema column names and
	 * silently ignores any key it cannot map to a column — including the
	 * 'date_query' array that WP_Query / WP_Date_Query support. Passing
	 * 'date_query' to count_items() therefore has no effect and would return
	 * all approved prayers regardless of date.
	 *
	 * This method bypasses the BerlinDB query layer and issues a direct
	 * $wpdb prepared statement with a BETWEEN clause so the date boundary
	 * is actually enforced.
	 *
	 * Dates are calculated in the site timezone (via wp_timezone()) so that
	 * "today" and "this week" honour the site's configured UTC offset rather
	 * than the server's system timezone.
	 *
	 * @since  1.0.2
	 * @param  string $period One of 'today', 'week', 'month', or 'year'.
	 * @return int            Number of approved prayers in the given period.
	 */
	public function count_approved_for_period( string $period ): int {
		global $wpdb;

		[ $after, $before ] = $this->build_date_range( $period );

		$sql = $wpdb->prepare(
			'SELECT COUNT(*)
			FROM %i
			WHERE status = %s
			AND date_created >= %s
			AND date_created < %s',
			$this->fq_table_name,
			'approved',
			$after,
			$before
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Build the after/before datetime strings for a named calendar period.
	 *
	 * Delegates to Date::period_boundaries_utc() so that the single canonical
	 * implementation is used everywhere (Date.php, Prayer_Request_Stats,
	 * and here), including its half-open interval convention:
	 * $after is inclusive, $before is the start of the next period (exclusive).
	 *
	 * @since  1.0.2
	 * @since  1.0.1 Delegates to Date::period_boundaries() — no longer duplicates logic.
	 * @since  1.1.3 Returns UTC boundaries, matching the stored UTC column.
	 * @param  string $period One of 'today', 'week', 'month', or 'year'.
	 * @return array{0: string, 1: string} [ $after, $before ] as 'Y-m-d H:i:s' strings in UTC.
	 */
	private function build_date_range( string $period ): array {
		return \Intercessor\Database\Queries\Date::period_boundaries_utc( $period );
	}
	/**
	 * Retrieve approved, publicly visible prayer requests.
	 *
	 * Merges caller-supplied $args on top of sensible defaults so the caller
	 * can override pagination, ordering, or add extra filters.
	 *
	 * @since  1.0.0
	 * @param  array<string, mixed> $args {
	 *     Optional. Override arguments merged on top of defaults.
	 *
	 *     @type string $status    Request status filter. Default 'approved'.
	 *     @type int    $is_public Visibility flag filter. Default 1.
	 *     @type string $orderby   Column to sort by. Default 'date_created'.
	 *     @type string $order     Sort direction, 'ASC' or 'DESC'. Default 'DESC'.
	 *     @type int    $number    Maximum rows to return. Default 20.
	 *     @type int    $offset    Rows to skip for pagination. Default 0.
	 * }
	 * @return PrayerRequest[] Array of hydrated PrayerRequest row objects.
	 */
	public function get_public_approved( array $args = [] ): array {
		$defaults = array(
			'status'    => 'approved',
			'is_public' => 1,
			'orderby'   => 'date_created',
			'order'     => 'DESC',
		);

		return $this->get_items( array_merge( $defaults, $args ) );
	}

	/**
	 * Retrieve all prayer requests awaiting moderation, oldest first.
	 *
	 * @since  1.0.0
	 * @return PrayerRequest[] Array of pending prayer request row objects.
	 */
	public function get_pending(): array {
		return $this->get_items(
			array(
				'status'  => 'pending',
				'orderby' => 'date_created',
				'order'   => 'ASC',
			)
		);
	}

	/**
	 * Update a prayer request's status and record an immutable history entry.
	 *
	 * Fetches the current row first to capture the old status, updates the
	 * status column, then writes a PrayerHistory record capturing the
	 * transition details and the acting user's ID. Returns false without
	 * writing history if the request ID does not exist.
	 *
	 * @since  1.0.0
	 * @param  int    $id        Primary key of the prayer request to update.
	 * @param  string $newStatus New status value to apply (e.g. 'approved').
	 * @param  string $note      Optional moderator note to store with the history entry.
	 * @return bool              True when the update succeeded; false otherwise.
	 */
	public function update_status( int $id, string $newStatus, string $note = '' ): bool {
		$item = $this->get_item( $id );

		if ( ! $item ) {
			return false;
		}

		$newStatus = self::resolve_status( $item, $newStatus );
		$fields    = array( 'status' => $newStatus );

		// is_public = 0 records that the request is to be kept private. A
		// private request is submitted as pending with is_public = 0 (1.2.0),
		// and the flag must survive moderation so approval can make it
		// private (resolve_status()). So:
		//  - moving to private always clears it;
		//  - only a moderator's explicit move from private to approved sets
		//    it again, which publishes the request;
		//  - every other move (pending, rejected, archived) leaves it as is.
		if ( 'private' === $newStatus ) {
			$fields['is_public'] = 0;
		} elseif ( 'approved' === $newStatus && 'private' === $item->status ) {
			$fields['is_public'] = 1;
		}

		$updated = $this->update_item( $id, $fields );

		if ( $updated ) {
			$historyQuery = new Prayer_History_Query();
			$historyQuery->add_item(
				array(
					'prayer_request_id' => $id,
					'old_status'        => $item->status,
					'new_status'        => $newStatus,
					'actor_user_id'     => get_current_user_id(),
					'note'              => $note,
				)
			);
		}

		return $updated;
	}

	/**
	 * The status a requested status change really produces.
	 *
	 * Approving a request that is to be kept private (is_public = 0) makes
	 * it private, not approved: a requester's wish for privacy is honoured
	 * by every approval path (single, bulk, REST, auto-approve). Moving a
	 * request that is already private to approved is a moderator's
	 * deliberate choice to publish it and is left alone.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $item      Request as it is now.
	 * @param  string         $requested Status asked for.
	 * @return string                    Status to store.
	 */
	public static function resolve_status( Prayer_Request $item, string $requested ): string {
		if ( 'approved' === $requested && ! $item->is_private_status() && ! $item->is_public() ) {
			return 'private';
		}

		return $requested;
	}

	/**
	 * Update the status of multiple prayer requests in a single operation.
	 *
	 * Iterates the supplied IDs and calls update_status() for each one, which
	 * writes a PrayerHistory entry per transition. Silently skips IDs that
	 * do not correspond to existing rows or are already in the target status.
	 *
	 * @since  1.0.0
	 * @since  1.1.2 Returns the IDs that were actually updated instead of a
	 *               bare count, so callers can notify only affected requesters.
	 * @since  1.1.3 Actually skips requests already in the target status.
	 *               update_status() reports success for a no-op write, so
	 *               the current status is compared here before calling it.
	 * @since  1.1.3 Also toggles is_public on moves into and out of 'private',
	 *               so the visibility flag never contradicts the status.
	 * @param  int[]  $ids       Primary keys of the requests to update.
	 * @param  string $newStatus New status to apply to all selected requests.
	 * @param  string $note      Optional moderator note recorded in each history entry.
	 * @return int[]             IDs of the requests that were successfully updated.
	 */
	public function bulk_update_status( array $ids, string $newStatus, string $note = '' ): array {
		$updated_ids = array();

		foreach ( $ids as $id ) {
			$id = absint( $id );

			if ( $id === 0 ) {
				continue;
			}

			$item = $this->get_item( $id );

			// Skip missing rows and rows that would not change. Without this
			// check every selected ID is reported as updated, because
			// update_item() returns true for a write that changes nothing.
			if ( ! $item || $item->status === self::resolve_status( $item, $newStatus ) ) {
				continue;
			}

			// Bulk approve never publishes a private request: a selection can
			// sweep one in by accident. Publishing is done one request at a
			// time ("Make public"). (1.2.0)
			if ( 'approved' === $newStatus && $item->is_private_status() ) {
				continue;
			}

			if ( $this->update_status( $id, $newStatus, $note ) ) {
				$updated_ids[] = $id;
			}
		}

		return $updated_ids;
	}

	/**
	 * Permanently delete multiple prayer requests and all their child records.
	 *
	 * Cascades to prayer_history, prayer_notes, and prayed_counts rows for
	 * each request ID before deleting the parent prayer_requests row. The
	 * plugin does not use database-level foreign key constraints, so this
	 * manual cascade is required to keep the database consistent.
	 *
	 * @since  1.0.0
	 * @param  int[] $ids Primary keys of the requests to delete.
	 * @return int        Number of requests successfully deleted.
	 */
	public function bulk_delete( array $ids ): int {
		$historyQuery = new Prayer_History_Query();
		$noteQuery    = new \Intercessor\Database\Query\Prayer_Note_Query();
		$countQuery   = new \Intercessor\Database\Query\Prayed_Count_Query();

		$deleted = 0;

		foreach ( $ids as $id ) {
			$id = absint( $id );

			if ( $id === 0 ) {
				continue;
			}

			// Delete child records before the parent to avoid orphans.
			$historyQuery->delete_all_for_request( $id );
			$noteQuery->delete_all_for_request( $id );
			$countQuery->delete_all_for_request( $id );

			if ( $this->delete_item( $id ) ) {
				$deleted++;
			}
		}

		return $deleted;
	}

	/**
	 * IDs of requests in the given statuses not changed since a cutoff.
	 *
	 * Used by the retention cleanup. Age is measured on date_modified, so a
	 * request that was edited or moderated recently is kept. Direct query
	 * because BerlinDB's where builder does not support date comparisons.
	 *
	 * @since  1.2.0
	 * @param  string[] $statuses   Statuses to include. Empty returns no IDs.
	 * @param  string   $cutoff_utc 'Y-m-d H:i:s' in UTC; rows modified before it are returned.
	 * @param  int      $limit      Maximum number of IDs.
	 * @return int[]                Request IDs, oldest first.
	 */
	public function get_expired_ids( array $statuses, string $cutoff_utc, int $limit ): array {
		global $wpdb;

		$statuses = array_values( array_filter( array_map( 'sanitize_key', $statuses ) ) );

		if ( empty( $statuses ) || $limit < 1 ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE status IN ( {$placeholders} ) AND date_modified < %s ORDER BY date_modified ASC, id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$this->fq_table_name,
				...$statuses,
				...array( $cutoff_utc, $limit )
			)
		);

		return array_map( 'intval', (array) $ids );
	}

}
