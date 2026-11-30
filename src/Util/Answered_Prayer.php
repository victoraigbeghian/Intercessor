<?php
/**
 * Answered prayers and praise reports.
 *
 * @package Intercessor
 * @since   1.2.0
 */

declare(strict_types=1);

namespace Intercessor\Util;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;
use Intercessor\Database\Query\Prayer_History_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Row\Prayer_Request;

/**
 * Mark a request answered and keep its praise report.
 *
 * Brings back 1.1.0's "Answered Prayer?" and praise report, stored on the
 * request row instead of in meta. Requesters (logged in, or with a receipt
 * code) and moderators go through this class, so the rules are the same on
 * every path:
 *
 * - Marking answered needs no review: it only adds a badge.
 * - A praise report is free text shown on the Prayer Wall, so it waits for
 *   a moderator ('pending') unless Auto-Approve is on and the profanity
 *   filter passes it. A moderator's own report is approved at once.
 * - Changing a report sends it back for review. Clearing it removes it.
 * - Marking a request not answered keeps the report text but hides it.
 *
 * Each change is written to the request's status history.
 *
 * @since 1.2.0
 */
final class Answered_Prayer {

	/** Longest praise report accepted, in characters. */
	public const MAX_LENGTH = 5000;

	public const PRAISE_NONE     = '';
	public const PRAISE_PENDING  = 'pending';
	public const PRAISE_APPROVED = 'approved';

	/**
	 * Mark a request answered (or not) and set its praise report.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $prayer      Request, ownership or capability already checked.
	 * @param  bool           $answered    Whether it is answered.
	 * @param  string|null    $praise      New praise report text; null leaves it unchanged, '' removes it.
	 * @param  bool           $by_moderator True when a moderator makes the change.
	 * @return array{message: string, answered: bool, praise_status: string}|\WP_Error
	 */
	public static function update( Prayer_Request $prayer, bool $answered, ?string $praise = null, bool $by_moderator = false ): array|\WP_Error {
		$changes = array();
		$notes   = array();

		if ( $answered && ! $prayer->is_answered() ) {
			$changes['answered_at'] = time();
			$notes[]                = $by_moderator
				? __( 'Marked as answered by a moderator.', 'intercessor' )
				: __( 'Marked as answered by the requester.', 'intercessor' );
		} elseif ( ! $answered && $prayer->is_answered() ) {
			$changes['answered_at'] = 0;
			$notes[]                = $by_moderator
				? __( 'Marked as not answered by a moderator.', 'intercessor' )
				: __( 'Marked as not answered by the requester.', 'intercessor' );
		}

		$praise_pending = false;

		if ( null !== $praise ) {
			$praise = trim( sanitize_textarea_field( $praise ) );

			if ( mb_strlen( $praise ) > self::MAX_LENGTH ) {
				return new \WP_Error(
					'intercessor_praise_too_long',
					sprintf(
						/* translators: %d: maximum number of characters */
						__( 'The praise report can be at most %d characters long.', 'intercessor' ),
						self::MAX_LENGTH
					),
					array( 'status' => 400 )
				);
			}

			if ( '' !== $praise && ! $answered ) {
				return new \WP_Error(
					'intercessor_praise_not_answered',
					__( 'A praise report can only be added to an answered prayer request.', 'intercessor' ),
					array( 'status' => 400 )
				);
			}

			if ( '' === $praise && '' !== $prayer->praise_report ) {
				$changes['praise_report'] = '';
				$changes['praise_status'] = self::PRAISE_NONE;
				$notes[]                  = __( 'Praise report removed.', 'intercessor' );
			} elseif ( '' !== $praise && $praise !== $prayer->praise_report ) {
				$status = self::initial_status( $praise, $by_moderator );

				$changes['praise_report'] = $praise;
				$changes['praise_status'] = $status;
				$praise_pending           = self::PRAISE_PENDING === $status;
				$notes[]                  = $praise_pending
					? __( 'Praise report added; awaiting review.', 'intercessor' )
					: __( 'Praise report added.', 'intercessor' );
			}
		}

		if ( empty( $changes ) ) {
			return self::result( $prayer, __( 'Nothing to change.', 'intercessor' ) );
		}

		$query = new Prayer_Request_Query();

		if ( ! $query->update_item( (int) $prayer->id, $changes ) ) {
			return new \WP_Error(
				'intercessor_answer_failed',
				__( 'Could not update the prayer request.', 'intercessor' ),
				array( 'status' => 500 )
			);
		}

		self::log( $prayer, implode( ' ', $notes ) );

		$updated = $query->get_item( (int) $prayer->id );
		$updated = $updated instanceof Prayer_Request ? $updated : $prayer;

		if ( isset( $changes['answered_at'] ) && $changes['answered_at'] > 0 ) {
			/**
			 * Fires when a prayer request is marked answered.
			 *
			 * @since 1.2.0
			 * @param Prayer_Request $prayer       The request, after the change.
			 * @param bool           $by_moderator Whether a moderator marked it.
			 */
			do_action( 'intercessor_prayer_answered', $updated, $by_moderator );
		}

		if ( $praise_pending ) {
			Notifier::notify_admin_praise_report( (int) $prayer->id );

			/**
			 * Fires when a praise report is waiting for a moderator.
			 *
			 * @since 1.2.0
			 * @param Prayer_Request $prayer The request, after the change.
			 */
			do_action( 'intercessor_praise_report_submitted', $updated );
		}

		if ( $praise_pending ) {
			$message = __( 'Thank you for sharing! Your praise report will be reviewed before it is shown.', 'intercessor' );
		} elseif ( $updated->is_answered() ) {
			$message = __( 'Praise God! Your prayer request is marked as answered.', 'intercessor' );
		} else {
			$message = __( 'Your prayer request is no longer marked as answered.', 'intercessor' );
		}

		if ( $by_moderator ) {
			$message = __( 'Answered prayer updated.', 'intercessor' );
		}

		return self::result( $updated, $message );
	}

	/**
	 * Moderator decision on a pending praise report.
	 *
	 * Approving makes it public; rejecting removes the text.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $prayer  Request.
	 * @param  bool           $approve True to approve, false to reject.
	 * @return bool
	 */
	public static function moderate( Prayer_Request $prayer, bool $approve ): bool {
		if ( '' === $prayer->praise_report ) {
			return false;
		}

		$changes = $approve
			? array( 'praise_status' => self::PRAISE_APPROVED )
			: array( 'praise_status' => self::PRAISE_NONE, 'praise_report' => '' );

		if ( ! ( new Prayer_Request_Query() )->update_item( (int) $prayer->id, $changes ) ) {
			return false;
		}

		self::log(
			$prayer,
			$approve ? __( 'Praise report approved.', 'intercessor' ) : __( 'Praise report rejected and removed.', 'intercessor' )
		);

		return true;
	}

	/**
	 * Fields describing the answered state, for JSON responses.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $prayer Request.
	 * @return array{is_answered: bool, answered_date: string, praise_report: string, praise_status: string, praise_status_label: string}
	 */
	public static function fields( Prayer_Request $prayer ): array {
		return array(
			'is_answered'         => $prayer->is_answered(),
			'answered_date'       => $prayer->is_answered() ? wp_date( (string) get_option( 'date_format', 'Y-m-d' ), $prayer->answered_at ) : '',
			'praise_report'       => $prayer->praise_report,
			'praise_status'       => $prayer->praise_status,
			'praise_status_label' => self::praise_status_label( $prayer ),
		);
	}

	/**
	 * What the requester is told about their praise report.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $prayer Request.
	 * @return string
	 */
	public static function praise_status_label( Prayer_Request $prayer ): string {
		if ( '' === $prayer->praise_report ) {
			return '';
		}

		if ( $prayer->is_private() ) {
			return __( 'Shared with the prayer team only', 'intercessor' );
		}

		if ( self::PRAISE_PENDING === $prayer->praise_status ) {
			return __( 'Awaiting review', 'intercessor' );
		}

		return $prayer->is_answered() ? __( 'Shown with your request', 'intercessor' ) : __( 'Hidden while not marked answered', 'intercessor' );
	}

	/**
	 * Default text shown for an answered request without a praise report.
	 *
	 * @since  1.2.0
	 * @return string
	 */
	public static function default_message(): string {
		/**
		 * Filters the message shown on the Prayer Wall for an answered request
		 * without an approved praise report.
		 *
		 * @since 1.2.0
		 * @param string $message Message.
		 */
		return (string) apply_filters(
			'intercessor_answered_prayer_message',
			__( 'This prayer request has been answered! Thanks for praying.', 'intercessor' )
		);
	}

	/**
	 * Status of a new or changed praise report.
	 *
	 * @since  1.2.0
	 * @param  string $praise       Report text.
	 * @param  bool   $by_moderator Whether a moderator wrote it.
	 * @return string               PRAISE_PENDING or PRAISE_APPROVED.
	 */
	private static function initial_status( string $praise, bool $by_moderator ): string {
		if ( $by_moderator ) {
			return self::PRAISE_APPROVED;
		}

		if ( ! (bool) Settings::get( 'auto_approve', false ) ) {
			return self::PRAISE_PENDING;
		}

		if ( Profanity_Filter::is_enabled() && ! empty( Profanity_Filter::get_matched_words( $praise ) ) ) {
			return self::PRAISE_PENDING;
		}

		return self::PRAISE_APPROVED;
	}

	/**
	 * Write a history entry without changing the status.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $prayer Request.
	 * @param  string         $note   What happened.
	 * @return void
	 */
	private static function log( Prayer_Request $prayer, string $note ): void {
		( new Prayer_History_Query() )->add_item(
			array(
				'prayer_request_id' => (int) $prayer->id,
				'old_status'        => $prayer->status,
				'new_status'        => $prayer->status,
				'actor_user_id'     => get_current_user_id(),
				'note'              => $note,
			)
		);
	}

	/**
	 * Build the success result.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $prayer  Request.
	 * @param  string         $message Message.
	 * @return array{message: string, answered: bool, praise_status: string}
	 */
	private static function result( Prayer_Request $prayer, string $message ): array {
		return array_merge(
			array( 'message' => $message ),
			self::fields( $prayer )
		);
	}
}
