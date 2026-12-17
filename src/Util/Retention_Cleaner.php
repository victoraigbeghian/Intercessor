<?php
/**
 * Data retention cleanup.
 *
 * @package Intercessor
 * @since   1.2.0
 */
declare(strict_types=1);

namespace Intercessor\Util;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;

/**
 * Deletes prayer requests older than the configured retention period.
 *
 * Runs once a day on the 'intercessor_retention_cleanup' cron event, and
 * does nothing unless "Delete Old Prayer Requests" is turned on. A request
 * expires when it has a status covered by the "Requests to Delete" setting
 * and has not been changed for the retention period. It is deleted with its
 * notes, history and prayer counts (Prayer_Request_Query::bulk_delete()).
 * Guest requesters (no WordPress account) left with no requests can be
 * deleted too.
 *
 * Work is done in batches so a site with a large backlog is cleaned up over
 * several nights rather than in one long request. Pending requests are never
 * deleted: they have not been seen by a moderator yet.
 *
 * @since   1.2.0
 * @package Intercessor
 */
final class Retention_Cleaner {

	/** @var string Cron hook name. */
	public const EVENT_HOOK = 'intercessor_retention_cleanup';

	/** @var string Option holding the summary of the last run. */
	public const LAST_RUN_OPTION = 'intercessor_retention_last_run';

	/** @var int Default number of rows deleted per batch. */
	private const DEFAULT_BATCH_SIZE = 200;

	/** @var int Default maximum number of batches per run. */
	private const DEFAULT_MAX_BATCHES = 10;

	/** @var int Hour of the day (site time) at which the cleanup runs. */
	private const RUN_HOUR = 3;

	/**
	 * Statuses covered by each "Requests to Delete" choice.
	 *
	 * @var array<string, string[]>
	 */
	private const STATUS_PRESETS = array(
		'rejected'          => array( 'rejected' ),
		'rejected_archived' => array( 'rejected', 'archived' ),
		'all_but_pending'   => array( 'approved', 'private', 'rejected', 'archived' ),
	);

	// ── Hooks and scheduling ─────────────────────────────────────────────────

	/**
	 * Attach the cron callback and make sure the event is scheduled.
	 *
	 * Scheduling on 'init' (not only on activation) covers sites that get
	 * this release as an update, where the activation hook never fires.
	 * wp_next_scheduled() is a lookup in the autoloaded cron option, so the
	 * check is cheap.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public function register(): void {
		add_action( self::EVENT_HOOK, array( $this, 'run' ) );
		add_action( 'init', array( self::class, 'schedule' ), 20 );
	}

	/**
	 * Schedule the daily cleanup event when it is not already scheduled.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function schedule(): void {
		if ( wp_next_scheduled( self::EVENT_HOOK ) ) {
			return;
		}

		wp_schedule_event( self::next_run_timestamp(), 'daily', self::EVENT_HOOK );
	}

	/**
	 * Remove the scheduled cleanup event. Called on deactivation.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::EVENT_HOOK );
	}

	/**
	 * Unix timestamp of the next 03:00 in the site's timezone.
	 *
	 * A quiet hour for most sites, so the deletes do not compete with visitors.
	 *
	 * @since  1.2.0
	 * @return int
	 */
	public static function next_run_timestamp(): int {
		$now  = new \DateTimeImmutable( 'now', wp_timezone() );
		$next = $now->setTime( self::RUN_HOUR, 0 );

		if ( $next <= $now ) {
			$next = $next->modify( '+1 day' );
		}

		return $next->getTimestamp();
	}

	// ── Settings ─────────────────────────────────────────────────────────────

	/**
	 * Whether the cleanup is turned on.
	 *
	 * @since  1.2.0
	 * @return bool
	 */
	public static function is_enabled(): bool {
		return (bool) Settings::get( 'retention_enabled', false );
	}

	/**
	 * Retention period in months, clamped to 1–120.
	 *
	 * @since  1.2.0
	 * @return int
	 */
	public static function months(): int {
		return max( 1, min( 120, (int) Settings::get( 'retention_months', 12 ) ) );
	}

	/**
	 * Statuses whose requests expire, from the "Requests to Delete" setting.
	 *
	 * 'pending' is always removed from the result, including from the filter.
	 *
	 * @since  1.2.0
	 * @return string[]
	 */
	public static function statuses(): array {
		$preset   = (string) Settings::get( 'retention_statuses', 'rejected_archived' );
		$statuses = self::STATUS_PRESETS[ $preset ] ?? self::STATUS_PRESETS['rejected_archived'];

		/**
		 * Filter the statuses whose prayer requests the retention cleanup deletes.
		 *
		 * 'pending' is removed from the returned list: a request no moderator
		 * has seen is never deleted for age.
		 *
		 * @since 1.2.0
		 * @param string[] $statuses Statuses from the "Requests to Delete" setting.
		 * @param string   $preset   Setting value.
		 */
		$statuses = (array) apply_filters( 'intercessor_retention_statuses', $statuses, $preset );

		return array_values( array_diff( array_map( 'strval', $statuses ), array( 'pending' ) ) );
	}

	/**
	 * Cutoff before which a request counts as expired, in UTC.
	 *
	 * @since  1.2.0
	 * @param  int|null $now Unix timestamp to count back from; defaults to now.
	 * @return string        'Y-m-d H:i:s' in UTC, comparable with the stored date columns.
	 */
	public static function cutoff_utc( ?int $now = null ): string {
		$from = new \DateTimeImmutable( '@' . ( $now ?? time() ) );

		return $from->modify( '-' . self::months() . ' months' )->format( 'Y-m-d H:i:s' );
	}

	// ── Cleanup run ──────────────────────────────────────────────────────────

	/**
	 * Delete expired requests, then orphaned guest requesters.
	 *
	 * Fires on the 'intercessor_retention_cleanup' cron event.
	 *
	 * @since  1.2.0
	 * @return array{time: int, cutoff: string, requests: int, requesters: int, complete: bool}|array{}
	 *         Summary of the run, or an empty array when the cleanup is off.
	 */
	public function run(): array {
		if ( ! self::is_enabled() ) {
			return array();
		}

		return \Intercessor\Database\Advisory_Lock::run( 'retention', 0, fn(): array => $this->clean_expired_data() ) ?? array();
	}

	private function clean_expired_data(): array {
		/**
		 * Filter the number of rows the retention cleanup deletes per batch.
		 *
		 * @since 1.2.0
		 * @param int $size Default 200.
		 */
		$batch_size = max( 1, (int) apply_filters( 'intercessor_retention_batch_size', self::DEFAULT_BATCH_SIZE ) );

		/**
		 * Filter the maximum number of batches per retention run.
		 *
		 * Anything left over is deleted on the next night's run.
		 *
		 * @since 1.2.0
		 * @param int $batches Default 10.
		 */
		$max_batches = max( 1, (int) apply_filters( 'intercessor_retention_max_batches', self::DEFAULT_MAX_BATCHES ) );

		$cutoff   = self::cutoff_utc();
		$complete = true;

		$requests = $this->delete_expired_requests( $cutoff, $batch_size, $max_batches, $complete );

		$requesters = 0;
		if ( (bool) Settings::get( 'retention_delete_orphan_requesters', true ) ) {
			$requesters = $this->delete_orphaned_requesters( $cutoff, $batch_size, $max_batches, $complete );
		}

		$summary = array(
			'time'       => time(),
			'cutoff'     => $cutoff,
			'requests'   => $requests,
			'requesters' => $requesters,
			'complete'   => $complete,
		);

		update_option( self::LAST_RUN_OPTION, $summary );

		/**
		 * Fires after a retention cleanup run.
		 *
		 * @since 1.2.0
		 * @param array $summary time, cutoff, requests, requesters, complete.
		 */
		do_action( 'intercessor_after_retention_cleanup', $summary );

		return $summary;
	}

	/**
	 * Delete expired prayer requests in batches.
	 *
	 * @since  1.2.0
	 * @param  string $cutoff      UTC cutoff.
	 * @param  int    $batch_size  Rows per batch.
	 * @param  int    $max_batches Batch limit for this run.
	 * @param  bool   $complete    Set to false when the batch limit was reached with rows left.
	 * @return int                 Number of requests deleted.
	 */
	private function delete_expired_requests( string $cutoff, int $batch_size, int $max_batches, bool &$complete ): int {
		$statuses = self::statuses();

		if ( empty( $statuses ) ) {
			return 0;
		}

		$query   = new Prayer_Request_Query();
		$deleted = 0;

		for ( $batch = 0; $batch < $max_batches; $batch++ ) {
			$ids = $query->get_expired_ids( $statuses, $cutoff, $batch_size );

			if ( empty( $ids ) ) {
				return $deleted;
			}

			/**
			 * Fires before the retention cleanup deletes a batch of prayer requests.
			 *
			 * Hook here to archive the requests elsewhere first.
			 *
			 * @since 1.2.0
			 * @param int[] $ids Prayer request IDs about to be deleted.
			 */
			do_action( 'intercessor_before_retention_delete', $ids );

			$count    = $query->bulk_delete( $ids );
			$deleted += $count;

			if ( $count < count( $ids ) ) {
				$complete = false;
				return $deleted;
			}
			if ( count( $ids ) < $batch_size ) {
				return $deleted;
			}
		}

		$complete = false;

		return $deleted;
	}

	/**
	 * Delete guest requesters left with no prayer requests, in batches.
	 *
	 * @since  1.2.0
	 * @param  string $cutoff      UTC cutoff.
	 * @param  int    $batch_size  Rows per batch.
	 * @param  int    $max_batches Batch limit for this run.
	 * @param  bool   $complete    Set to false when the batch limit was reached with rows left.
	 * @return int                 Number of requesters deleted.
	 */
	private function delete_orphaned_requesters( string $cutoff, int $batch_size, int $max_batches, bool &$complete ): int {
		$requester_query = new Requester_Query();
		$deleted         = 0;

		for ( $batch = 0; $batch < $max_batches; $batch++ ) {
			$ids = $requester_query->get_orphaned_guest_ids( $cutoff, $batch_size );

			if ( empty( $ids ) ) {
				return $deleted;
			}

			$count = 0;
			foreach ( $ids as $id ) {
				if ( $requester_query->delete_with_related( $id, 'require_empty', $cutoff ) ) {
					$count++;
				}
			}

			$deleted += $count;

			if ( $count < count( $ids ) ) {
				$complete = false;
				return $deleted;
			}
			if ( count( $ids ) < $batch_size ) {
				return $deleted;
			}
		}

		$complete = false;

		return $deleted;
	}

	// ── Admin display ────────────────────────────────────────────────────────

	/**
	 * One-line description of the last run, for the settings screen.
	 *
	 * @since  1.2.0
	 * @return string Translated sentence; says so when the cleanup has not run yet.
	 */
	public static function last_run_summary(): string {
		$last = get_option( self::LAST_RUN_OPTION, array() );
		$warning = '';
		if ( self::is_enabled() && ! wp_next_scheduled( self::EVENT_HOOK ) ) {
			$warning = ' ' . __( 'Cleanup is enabled but no run is scheduled. Check WordPress cron.', 'intercessor' );
		} elseif ( self::is_enabled() && ! empty( $last['time'] ) && time() - (int) $last['time'] > 2 * DAY_IN_SECONDS ) {
			$warning = ' ' . __( 'Cleanup has not run in more than two days. Check WordPress cron.', 'intercessor' );
		}

		if ( ! is_array( $last ) || empty( $last['time'] ) ) {
			return __( 'The cleanup has not run yet.', 'intercessor' ) . $warning;
		}

		$text = sprintf(
			/* translators: 1: date and time of the last run, 2: number of prayer requests, 3: number of requesters */
			__( 'Last run %1$s: deleted %2$d prayer requests and %3$d requesters.', 'intercessor' ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ),
			(int) ( $last['requests'] ?? 0 ),
			(int) ( $last['requesters'] ?? 0 )
		);

		if ( isset( $last['complete'] ) && ! $last['complete'] ) {
			$text .= ' ' . __( 'The cleanup did not finish. Expired data may remain.', 'intercessor' );
		}

		return $text . $warning;
	}
}
