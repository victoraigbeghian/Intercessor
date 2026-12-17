<?php
/**
 * Shared prayer request submission pipeline.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Util;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Database\Table_Registry;
use Intercessor\Database\Transaction;

/**
 * Runs the shared prayer request submission pipeline.
 *
 * Both the AJAX form handler (Public_Loader) and the REST endpoint
 * (Rest_Api::create_request) delegate to this class so that every
 * submission path enforces the same rules in the same order:
 *
 *   1. Rate limiting (per-email daily cap).
 *   2. Duplicate-subject check — blocks resubmission of the same subject
 *      when the "Prevent Duplicate Requests" setting is enabled.
 *   3. Profanity filter — flags matching requests to 'pending' with a
 *      moderator note; does NOT block the submission.
 *   4. Find or create a requester record by email.
 *   5. Insert the prayer request row.
 *   6. Receipt code for guest submitters (1.2.0).
 *   7. Email notifications (admin new-request, requester acknowledgement).
 *
 * Nonce/reCAPTCHA/login checks are transport-specific and remain in the
 * calling handler; they must be applied BEFORE calling run().
 *
 * @since   1.0.0
 * @package Intercessor
 */
final class Submission_Pipeline {

	/**
	 * Execute the submission pipeline.
	 *
	 * @since  1.0.0
	 * @since  1.1.3 Ignores the supplied email for logged-in submitters and
	 *               uses their account email instead.
	 *
	 * @param  string $email        Sanitized, validated email address.
	 * @param  string $first_name   Sanitized first name.
	 * @param  string $last_name    Sanitized last name (may be empty).
	 * @param  string $subject      Sanitized subject line.
	 * @param  string $content      Sanitized prayer request body.
	 * @param  bool   $is_anonymous Whether the requester wishes to remain anonymous.
	 * @param  bool   $is_private   Whether the request should be kept private (never shown on the Prayer Wall).
	 * @param  string|null $receipt_code Set to the new receipt code for a guest submission, '' otherwise (1.2.0).
	 * @param  array  $consent_records Consent records from Consent::collect(), stored with the request (1.2.0).
	 *
	 * @return int|\WP_Error  New prayer request ID on success; WP_Error on failure.
	 *                        The WP_Error data array always contains 'status' (HTTP
	 *                        status code) so callers can propagate an appropriate
	 *                        response without inspecting the error code.
	 */
	public static function run(
		string $email,
		string $first_name,
		string $last_name,
		string $subject,
		string $content,
		bool $is_anonymous = false,
		bool $is_private = false,
		?string &$receipt_code = null,
		array $consent_records = array(),
		string $category = ''
	): int|\WP_Error {
		$receipt_code = '';

		// ── 0. Logged-in submitters always use their own account email ─────
		// The form shows the email read-only for logged-in users, but that is
		// only a browser attribute; the posted value can be anything. Using
		// the account's address here covers the AJAX form and the REST route
		// alike. Moderators are exempt so they can still enter a request on
		// someone else's behalf through the REST API.
		if ( is_user_logged_in() && ! current_user_can( 'edit_prayers' ) ) {
			$account_email = (string) wp_get_current_user()->user_email;

			if ( '' !== $account_email ) {
				$email = $account_email;
			}
		}

		// ── 1. Rate limit ──────────────────────────────────────────────────
		if ( ! is_email( $email ) || '' === trim( $first_name ) || '' === trim( $subject ) || '' === trim( $content ) ) {
			return new \WP_Error(
				'intercessor_required_fields',
				__( 'Please provide your first name, a valid email address, a subject, and a prayer request.', 'intercessor' ),
				array( 'status' => 422 )
			);
		}

		// Per client first: it does not depend on anything the client sends.
		// Moderators entering requests on behalf of others are not limited.
		$limit_client = ! current_user_can( 'edit_prayers' );

		if ( $limit_client && ! Rate_Limiter::is_client_allowed() ) {
			return new \WP_Error(
				'intercessor_client_rate_limited',
				__( 'Too many prayer requests have been sent from your network. Please try again later.', 'intercessor' ),
				array( 'status' => 429 )
			);
		}

		if ( ! Rate_Limiter::is_allowed( $email ) ) {
			$limit = Rate_Limiter::get_limit();

			return new \WP_Error(
				'intercessor_rate_limited',
				sprintf(
					/* translators: %d: daily submission limit number */
					_n(
						'You may only submit %d prayer request per day. Please try again tomorrow.',
						'You may only submit %d prayer requests per day. Please try again tomorrow.',
						$limit,
						'intercessor'
					),
					$limit
				),
				array( 'status' => 429 )
			);
		}

		// ── 2. Duplicate-subject check ─────────────────────────────────────
		if ( (bool) Settings::get( 'prevent_duplicate_requests', true ) ) {
			$requester_query = new Requester_Query();
			if ( $requester_query->has_duplicate_subject( $email, $subject ) ) {
				return new \WP_Error(
					'intercessor_duplicate_request',
					__( 'You have already submitted a prayer request with this subject. Please use a different subject or update your existing request.', 'intercessor' ),
					array( 'status' => 409 )
				);
			}
		}

		// ── 3. Profanity filter ────────────────────────────────────────────
		$auto_approve   = (bool) Settings::get( 'auto_approve', false );
		$initial_status = $auto_approve ? 'approved' : 'pending';
		$moderator_note = '';

		if ( Profanity_Filter::is_enabled() ) {
			$matched = array_unique(
				array_merge(
					Profanity_Filter::get_matched_words( $subject ),
					Profanity_Filter::get_matched_words( $content )
				)
			);

			if ( ! empty( $matched ) ) {
				$initial_status = 'pending';
				$moderator_note = Profanity_Filter::build_moderator_note( $matched );
			}
		}

		$request = array(
			'subject'        => $subject,
			'content'        => $content,
			'status'         => $is_private && 'approved' === $initial_status ? 'private' : $initial_status,
			'is_anonymous'   => (int) $is_anonymous,
			'is_public'      => (int) ! $is_private,
			'is_team_only'   => (int) $is_private,
			'category'       => Prayer_Categories::sanitize( $category ),
			'moderator_note' => $moderator_note,
		);

		// Store the request and its consent before sending a receipt or mail.
		$new_id = Table_Registry::is_audience_ready() ? Requester_Query::with_email_lock(
			$email,
			static fn() => Transaction::run(
				array( 'requesters', 'prayer_requests', 'requester_meta' ),
				static function () use ( $email, $first_name, $last_name, $request, $consent_records ): int|false {
					$requesters   = new Requester_Query();
					$requester_id = $requesters->find_or_create( $email, $first_name, $last_name );
					if ( ! $requester_id || ! $requesters->lock_for_write( $requester_id ) ) {
						return false;
					}

					$id = ( new Prayer_Request_Query() )->add_item( $request + array( 'requester_id' => $requester_id ) );
					return $id && Consent::record( $requester_id, $id, $consent_records ) ? $id : false;
				}
			)
		) : false;

		if ( ! $new_id ) {
			return new \WP_Error(
				'intercessor_insert_failed',
				__( 'Could not save your prayer request.', 'intercessor' ),
				array( 'status' => 500 )
			);
		}

		if ( $limit_client ) {
			Rate_Limiter::record_client_submission();
		}

		// ── 6b. Receipt code (1.2.0) ───────────────────────────────────────
		// A guest has no Prayer History to manage the request from, so they
		// get a code instead. Logged-in submitters, moderators included,
		// use their account.
		if ( ! is_user_logged_in() ) {
			$receipt_code = Receipt_Code::issue( (int) $new_id );
		}

		// ── 7. Notifications ───────────────────────────────────────────────
		Notifier::notify_admin_new_request( $new_id );
		Notifier::notify_requester_received( $new_id, $receipt_code );

		return $new_id;
	}
}
