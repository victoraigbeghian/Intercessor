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
use Intercessor\Database\Table_Registry;
use Intercessor\Database\Transaction;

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
	 * Get counts for one batch of requester IDs.
	 *
	 * @param int[] $ids Requester IDs.
	 * @return array<int, int>
	 */
	public function count_by_requester( array $ids ): array {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table; reads and writes here must not be stale. Only generated placeholders are interpolated; values go through prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT requester_id, COUNT(*) AS total FROM %i
				 WHERE requester_id IN ({$placeholders}) GROUP BY requester_id",
				array_merge( array( $this->fq_table_name ), $ids )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not count the requests in an export batch.' );
		}
		return array_map( 'intval', array_column( $rows, 'total', 'requester_id' ) );
	}

	/**
	 * Read one page of a requester's own history, newest first.
	 *
	 * @return array{items: Prayer_Request[], newer: int, older: int}
	 */
	public function get_history_page( int $requester_id, int $boundary_id = 0, bool $toward_newer = false ): array {
		global $wpdb;

		if ( $requester_id <= 0 ) {
			return array( 'items' => array(), 'newer' => 0, 'older' => 0 );
		}

		$size = 20;
		$anchor = $boundary_id > 0
			? ( $this->get_items( array( 'requester_id' => $requester_id, 'id' => $boundary_id, 'number' => 1 ) )[0] ?? null )
			: null;

		$ascending = $anchor && $toward_newer;
		// Bind the owner on every path. The ID breaks ties between identical timestamps.
		if ( ! $anchor ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE requester_id = %d ORDER BY date_created DESC, id DESC LIMIT %d',
					$this->fq_table_name, $requester_id, $size + 1
				)
			);
		} elseif ( $ascending ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE requester_id = %d
					 AND (date_created > %s OR (date_created = %s AND id > %d))
					 ORDER BY date_created ASC, id ASC LIMIT %d',
					$this->fq_table_name, $requester_id, $anchor->date_created, $anchor->date_created, $anchor->id, $size + 1
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE requester_id = %d
					 AND (date_created < %s OR (date_created = %s AND id < %d))
					 ORDER BY date_created DESC, id DESC LIMIT %d',
					$this->fq_table_name, $requester_id, $anchor->date_created, $anchor->date_created, $anchor->id, $size + 1
				)
			);
		}

		// If records disappeared between clicks, return to a navigable page.
		if ( ! $rows && $anchor && ! $wpdb->last_error ) {
			return $this->get_history_page( $requester_id );
		}
		$has_more = count( $rows ) > $size;
		$items = array_map( array( $this, 'shapeItem' ), array_slice( $rows, 0, $size ) );
		if ( $ascending ) {
			$items = array_reverse( $items );
		}
		return array(
			'items' => $items,
			'newer' => ( $ascending ? $has_more : (bool) $anchor ) ? ( $items[0]->id ?? 0 ) : 0,
			'older' => ( $ascending || $has_more ) && $items ? end( $items )->id : 0,
		);
	}

	/**
	 * The complete set of valid prayer_requests.status values.
	 *
	 * @since 1.0.2
	 * @var   string[]
	 */
	public const VALID_STATUSES = array( 'pending', 'approved', 'rejected', 'archived', 'private' );
	public const WARRIOR_STATUSES = array( 'approved', 'private' );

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
	 *     @type string $orderby   Column to sort by. Default 'date_created'.
	 *     @type string $order     Sort direction, 'ASC' or 'DESC'. Default 'DESC'.
	 *     @type int    $number    Maximum rows to return. Default 20.
	 *     @type int    $offset    Rows to skip for pagination. Default 0.
	 * }
	 * @return PrayerRequest[] Array of hydrated PrayerRequest row objects.
	 */
	public function get_public_approved( array $args = [] ): array {
		if ( ! Table_Registry::is_audience_ready() ) {
			return array();
		}

		$args = array_merge( array(
			'orderby'   => 'date_created',
			'order'     => 'DESC',
		), $args, self::public_scope() );

		return $this->get_items( $args );
	}

	public function count_public_approved( bool $answered_only = false, string $category = '' ): int {
		$filters = self::public_scope() + array( 'answered' => $answered_only );
		if ( '' !== $category ) {
			$filters['category'] = $category;
		}
		return Table_Registry::is_audience_ready()
			? $this->count_items( $filters )
			: 0;
	}

	protected function buildWhere( array $args, array $conditions = [] ): array {
		if ( ! empty( $args['answered'] ) ) {
			$conditions[] = '`answered_at` > 0';
		}
		return parent::buildWhere( $args, $conditions );
	}

	private static function public_scope(): array {
		return array( 'status' => 'approved', 'is_public' => 1, 'is_team_only' => 0 );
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
		if ( ! Table_Registry::is_audience_ready() || ! in_array( $newStatus, self::VALID_STATUSES, true ) ) {
			return false;
		}

		return Transaction::run(
			array( 'prayer_requests', 'prayer_history' ),
			function () use ( $id, $newStatus, $note ): bool {
				$item = $this->get_item_for_update( $id );
				return $item && $this->write_transition( $item, $newStatus, $note );
			}
		);
	}

	/**
	 * Save content and requeue moderation as a single write with its history.
	 */
	public function requeue_edit( int $id, array $changes, string $note ): bool {
		if ( ! Table_Registry::is_audience_ready() ) {
			return false;
		}

		$changes = array_intersect_key( $changes, array( 'subject' => true, 'content' => true, 'moderator_note' => true ) );
		return Transaction::run(
			array( 'prayer_requests', 'prayer_history' ),
			function () use ( $id, $changes, $note ): bool {
				$item = $this->get_item_for_update( $id );
				return $item && $this->write_transition( $item, 'pending', $note, $changes, false );
			}
		);
	}

	private function write_transition( Prayer_Request $item, string $requested, string $note, array $changes = array(), bool $record_unchanged = true ): bool {
		$newStatus = self::resolve_status( $item, $requested );
		$fields    = array( 'status' => $newStatus ) + $changes;
		if ( 'private' === $newStatus ) {
			$fields['is_public'] = 0;
		} elseif ( 'approved' === $newStatus && 'private' === $item->status ) {
			$fields['is_public'] = 1;
		}

		if ( ! $this->update_item( $item->id, $fields ) ) {
			return false;
		}

		if ( ! $record_unchanged && $newStatus === $item->status ) {
			return true;
		}

		return (bool) ( new Prayer_History_Query() )->add_item(
			array(
				'prayer_request_id' => $item->id,
				'old_status'        => $item->status,
				'new_status'        => $newStatus,
				'actor_user_id'     => get_current_user_id(),
				'note'              => $note,
			)
		);
	}

	/**
	 * Update a guest receipt without changing the request's content timestamp.
	 */
	public function write_receipt( int $id, string $hash, int $expires ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
		$changed = $wpdb->update(
			$this->fq_table_name,
			array(
				'receipt_hash'         => $hash,
				'receipt_expires_at'   => $expires,
				'receipt_failures'     => 0,
				'receipt_locked_until' => 0,
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%d', '%d' ),
			array( '%d' )
		);
		return 1 === $changed || ( 0 === $changed && '' === $hash && (bool) $this->get_item( $id ) );
	}

	private function get_item_for_update( int $id ): ?Prayer_Request {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $this->fq_table_name, $id )
		);
		return $row ? new Prayer_Request( $row ) : null;
	}

	/**
	 * The status a requested status change really produces.
	 *
	 * Honor the requester's audience even if the request has already been
	 * reviewed. A staff-only moderation hold on a public submission can
	 * still be lifted through individual approval.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $item      Request as it is now.
	 * @param  string         $requested Status asked for.
	 * @return string                    Status to store.
	 */
	public static function resolve_status( Prayer_Request $item, string $requested ): string {
		if ( 'approved' === $requested
			&& ( $item->is_team_only() || ( ! $item->is_private_status() && ! $item->is_public() ) ) ) {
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
		$noteQuery    = new Prayer_Note_Query();
		$countQuery   = new Prayed_Count_Query();
		$metaQuery    = new Requester_Meta_Query();

		$deleted = 0;

		foreach ( $ids as $id ) {
			$id = absint( $id );

			if ( $id === 0 ) {
				continue;
			}

			$result = Transaction::run(
				array( 'prayer_requests', 'prayer_history', 'prayer_notes', 'prayed_counts', 'requester_meta' ),
				function () use ( $id, $historyQuery, $noteQuery, $countQuery, $metaQuery ): bool {
					return $this->get_item_for_update( $id )
						&& $historyQuery->delete_all_for_request( $id )
						&& $noteQuery->delete_all_for_request( $id )
						&& $countQuery->delete_all_for_request( $id )
						&& $metaQuery->delete_all_for_request( $id )
						&& $this->delete_item( $id );
				}
			);
			if ( $result ) {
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
