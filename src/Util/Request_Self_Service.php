<?php
/**
 * What a requester may do with their own prayer request.
 *
 * @package Intercessor
 * @since   1.2.0
 */
declare(strict_types=1);

namespace Intercessor\Util;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Database\Query\Prayed_Count_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Row\Prayer_Request;

/**
 * View, edit and withdraw rules shared by every self-service path.
 *
 * A requester reaches their own request two ways: logged in, through the
 * Prayer History block (Public_Loader), or as a guest with a receipt code,
 * through the Manage My Request block (Rest_Api receipt routes). Both call
 * this class, so an edit or a withdrawal behaves the same whichever way the
 * requester proved they own the request. Callers do the ownership check.
 *
 * @since   1.2.0
 * @package Intercessor
 */
final class Request_Self_Service {

	/**
	 * Fields a requester sees about their own request.
	 *
	 * The moderator note and requester details are left out.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $prayer Request row.
	 * @return array<string, mixed>
	 */
	public static function view( Prayer_Request $prayer ): array {
		return array(
			'id'            => (int) $prayer->id,
			'subject'       => $prayer->subject,
			'content'       => $prayer->content,
			'status'        => $prayer->status,
			'status_label'  => self::status_label( $prayer->status ),
			'is_anonymous'  => $prayer->is_anonymous(),
			'prayed_count'  => ( new Prayed_Count_Query() )->get_total_for_request( (int) $prayer->id ),
			'date_created'  => Local_Time::format( (string) get_option( 'date_format', 'Y-m-d' ), $prayer->date_created ),
		) + Answered_Prayer::fields( $prayer );
	}

	/**
	 * Mark a requester's own request answered, or not, with a praise report.
	 *
	 * @since  1.2.0
	 * @param  Prayer_Request $prayer   Request row, ownership already checked.
	 * @param  bool           $answered Whether it is answered.
	 * @param  string|null    $praise   Praise report; null leaves it unchanged.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function answer( Prayer_Request $prayer, bool $answered, ?string $praise ): array|\WP_Error {
		if ( in_array( $prayer->status, array( 'rejected' ), true ) ) {
			return new \WP_Error(
				'intercessor_answer_not_allowed',
				__( 'This prayer request was not published, so it cannot be marked as answered.', 'intercessor' ),
				array( 'status' => 400 )
			);
		}

		return Answered_Prayer::update( $prayer, $answered, $praise, false );
	}

	/**
	 * Save a requester's edit to their own request.
	 *
	 * Edited text runs through the profanity filter like a new submission,
	 * and the request returns to pending through update_status(), so the
	 * change is in the history and a moderator reads the new text before
	 * anyone else does. A private request keeps is_public = 0 while
	 * pending, so approving it makes it private again (1.2.0).
	 *
	 * @since  1.2.0 Moved from Public_Loader::handle_update_own_request().
	 * @param  Prayer_Request $prayer  Request row, ownership already checked.
	 * @param  string         $subject Sanitized new subject.
	 * @param  string         $content Sanitized new text.
	 * @return array{message: string, status: string}|\WP_Error
	 */
	public static function edit( Prayer_Request $prayer, string $subject, string $content ): array|\WP_Error {
		if ( '' === $subject || '' === $content ) {
			return new \WP_Error(
				'intercessor_edit_empty',
				__( 'Subject and prayer request are required.', 'intercessor' ),
				array( 'status' => 400 )
			);
		}

		$changes = array(
			'subject' => $subject,
			'content' => $content,
		);

		// Edited text goes through the same check as a new submission, so an
		// edit cannot be used to get wording past the profanity filter.
		if ( Profanity_Filter::is_enabled() ) {
			$matched = array_unique(
				array_merge(
					Profanity_Filter::get_matched_words( $subject ),
					Profanity_Filter::get_matched_words( $content )
				)
			);

			if ( ! empty( $matched ) ) {
				$changes['moderator_note'] = Profanity_Filter::build_moderator_note( $matched );
			}
		}

		$prayer_query = new Prayer_Request_Query();

		if ( ! $prayer_query->update_item( (int) $prayer->id, $changes ) ) {
			return new \WP_Error(
				'intercessor_edit_failed',
				__( 'Could not update the prayer request.', 'intercessor' ),
				array( 'status' => 500 )
			);
		}

		// Back to pending for review, through update_status() so the change
		// is in the history. Since 1.2.0 this includes private requests:
		// prayer warriors see them, so edited text is moderated first. They
		// keep is_public = 0, so approval returns them to private.
		if ( ! $prayer->is_pending() ) {
			$prayer_query->update_status(
				(int) $prayer->id,
				'pending',
				__( 'Edited by the requester; returned to pending for review.', 'intercessor' )
			);
		}

		return array(
			'message' => __( 'Saved — your request will be reviewed shortly.', 'intercessor' ),
			'status'  => 'pending',
		);
	}

	/**
	 * Withdraw (permanently delete) a requester's own request.
	 *
	 * Deletes its notes, history and prayer counts with it.
	 *
	 * @since  1.2.0 Moved from Public_Loader::handle_delete_own_request().
	 * @param  Prayer_Request $prayer Request row, ownership already checked.
	 * @return bool                   True when deleted.
	 */
	public static function withdraw( Prayer_Request $prayer ): bool {
		/**
		 * Fires before a requester withdraws their own prayer request.
		 *
		 * @since 1.2.0
		 * @param Prayer_Request $prayer Request about to be deleted.
		 */
		do_action( 'intercessor_before_request_withdrawn', $prayer );

		return ( new Prayer_Request_Query() )->bulk_delete( array( (int) $prayer->id ) ) > 0;
	}

	/**
	 * Translated label for a status.
	 *
	 * @since  1.2.0
	 * @param  string $status Status slug.
	 * @return string
	 */
	public static function status_label( string $status ): string {
		$labels = array(
			'pending'  => __( 'Awaiting review', 'intercessor' ),
			'approved' => __( 'Approved', 'intercessor' ),
			'private'  => __( 'Private (prayer team only)', 'intercessor' ),
			'rejected' => __( 'Not published', 'intercessor' ),
			'archived' => __( 'Archived', 'intercessor' ),
		);

		return $labels[ $status ] ?? $status;
	}
}
