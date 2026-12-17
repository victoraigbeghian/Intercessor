<?php
/**
 * Front-end public loader.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Public;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;
use Intercessor\Database\Query\Prayed_Count_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Http\Request;
use Intercessor\Util\Consent;
use Intercessor\Util\Privacy;
use Intercessor\Util\Submission_Pipeline;
use Intercessor\Util\Notifier;
use Intercessor\Util\Profanity_Filter;
use Intercessor\Util\Rate_Limiter;
use Intercessor\Util\Receipt_Code;
use Intercessor\Util\Recaptcha;
use Intercessor\Util\Request_Self_Service;
use Intercessor\Util\Registration_Handler;

/**
 * Handles all front-end (public) concerns for the Intercessor plugin.
 *
 * All superglobal access is centralised through a Request instance created
 * via Request::capture() at the top of each AJAX handler so every input is
 * unslashed and typed before use.
 *
 * Submission validation order:
 *   1. Nonce verification.
 *   2. Login gate (if require_login is enabled).
 *   3. reCAPTCHA token verification (if enabled for the form).
 *   4. Field presence / format validation.
 *   5. Daily rate limit check per email address (HTTP 429 on breach).
 *   6. Profanity filter — flags matching requests to 'pending' with a
 *      moderator note; does NOT block the submission.
 *   7. DB insert + email notifications.
 *
 * @since   1.0.0
 * @package Intercessor
 */
final class Public_Loader {

	/**
	 * Register all front-end WordPress hooks.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'protect_prayer_pages' ), 0 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		add_action( 'wp_ajax_intercessor_submit_request',        array( $this, 'handle_form_submission' ) );
		add_action( 'wp_ajax_nopriv_intercessor_submit_request', array( $this, 'handle_form_submission' ) );

		add_action( 'wp_ajax_intercessor_record_prayer',        array( $this, 'handle_record_prayer' ) );
		add_action( 'wp_ajax_nopriv_intercessor_record_prayer', array( $this, 'handle_record_prayer' ) );

		add_action( 'wp_ajax_intercessor_update_own_request', array( $this, 'handle_update_own_request' ) );
		add_action( 'wp_ajax_intercessor_delete_own_request', array( $this, 'handle_delete_own_request' ) );
		add_action( 'wp_ajax_intercessor_answer_own_request', array( $this, 'handle_answer_own_request' ) );
	}

	public function protect_prayer_pages(): void {
		if ( has_block( 'intercessor/manage-request' ) || has_block( 'intercessor/prayer-history' ) ||
			has_block( 'intercessor/prayer-team' ) ||
			( is_user_logged_in() && ( has_block( 'intercessor/prayer-form' ) || has_block( 'intercessor/prayer-wall' ) ) ) ) {
			\Intercessor\Http\Private_Response::protect_page();
		}
	}

	/**
	 * Enqueue the front-end stylesheet and register scripts.
	 *
	 * Assets are only enqueued when at least one Intercessor block is
	 * present on the current page, avoiding unnecessary HTTP requests on
	 * unrelated pages.
	 *
	 * @since  1.0.0
	 * @since  1.0.1 Conditional enqueue — skips pages with no Intercessor blocks.
	 * @return void
	 */
	public function enqueue_assets(): void {
		// Only load assets on pages that actually render an Intercessor block.
		if (
			! has_block( 'intercessor/prayer-form' ) &&
			! has_block( 'intercessor/prayer-wall' ) &&
			! has_block( 'intercessor/prayer-history' ) &&
			! has_block( 'intercessor/prayer-team' )
		) {
			// Still register scripts/styles so block render callbacks can
			// enqueue them on-demand (e.g. via wp_enqueue_script inside render()).
			$this->register_assets();
			return;
		}

		$this->register_assets();
		$this->enqueue_registered_assets();
	}

	/**
	 * Register (but do not enqueue) all front-end scripts and styles.
	 *
	 * @since  1.0.1
	 * @return void
	 */
	private function register_assets(): void {
		wp_register_style(
			'intercessor-iconfont',
			INTERCESSOR_URL . 'assets/css/iconfont.css',
			array(),
			INTERCESSOR_VERSION
		);

		wp_register_style(
			'intercessor-public',
			INTERCESSOR_URL . 'assets/css/public.css',
			array( 'intercessor-iconfont' ),
			(string) ( filemtime( INTERCESSOR_DIR . 'assets/css/public.css' ) ?: INTERCESSOR_VERSION )
		);

		wp_register_script(
			'intercessor-prayer-form',
			INTERCESSOR_URL . 'assets/js/public/prayer-form.js',
			array( 'intercessor-public' ),
			(string) ( filemtime( INTERCESSOR_DIR . 'assets/js/public/prayer-form.js' ) ?: INTERCESSOR_VERSION ),
			true
		);

		wp_register_script(
			'intercessor-prayer-wall',
			INTERCESSOR_URL . 'assets/js/public/prayer-wall.js',
			array( 'intercessor-public' ),
			INTERCESSOR_VERSION,
			true
		);

		// Data-carrier handle for wp_add_inline_script() calls from blocks.
		if ( ! wp_script_is( 'intercessor-public', 'registered' ) ) {
			wp_register_script(
				'intercessor-public',
				'',
				array(),
				INTERCESSOR_VERSION,
				true
			);
		}
	}

	/**
	 * Enqueue all registered front-end assets.
	 *
	 * @since  1.0.1
	 * @return void
	 */
	private function enqueue_registered_assets(): void {
		wp_enqueue_style( 'intercessor-iconfont' );
		wp_enqueue_style( 'intercessor-public' );
		wp_enqueue_script( 'intercessor-public' );
	}

	// -------------------------------------------------------------------------
	// AJAX: prayer form submission
	// -------------------------------------------------------------------------

	/**
	 * AJAX handler for prayer form block submissions.
	 *
	 * Handles nonce, login gate, and reCAPTCHA — concerns that are
	 * specific to the web form. The shared submission pipeline
	 * (rate limit, duplicate-subject check, profanity filter, DB insert,
	 * notifications) is delegated to Submission_Pipeline::run().
	 *
	 * @since  1.0.0
	 * @since  1.0.1 Delegates persistence to Submission_Pipeline::run().
	 * @return void
	 */
	public function handle_form_submission(): void {
		$req = Request::capture();

		// Verify nonce.
		if ( ! $req->verify_nonce( 'intercessor_submit', 'nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'intercessor' ) ), 403 );
		}

		// Verify login gate.
		if ( Settings::get( 'require_login', false ) && ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in to submit a prayer request.', 'intercessor' ) ), 401 );
		}

		// Verify reCAPTCHA (form-specific; REST endpoint has its own auth model).
		if ( Recaptcha::is_enabled_for_form() ) {
			$token = $req->get_string( 'g-recaptcha-response' );
			if ( ! Recaptcha::verify( $token, $req->get_remote_addr() ) ) {
				wp_send_json_error( array( 'message' => __( 'reCAPTCHA verification failed. Please try again.', 'intercessor' ) ), 403 );
			}
		}

		// Read and validate fields.
		$first_name = $req->get_string( 'first_name' );
		$last_name  = $req->get_string( 'last_name' );
		$email      = $req->get_email( 'requester_email' );
		$subject    = $req->get_string( 'subject' );
		$content    = $req->get_textarea( 'content' );

		$errors = array();
		if ( $first_name === '' )    { $errors[] = __( 'First name is required.', 'intercessor' ); }
		if ( ! is_email( $email ) )  { $errors[] = __( 'A valid email address is required.', 'intercessor' ); }
		if ( $subject === '' )       { $errors[] = __( 'Subject is required.', 'intercessor' ); }
		if ( $content === '' )       { $errors[] = __( 'Prayer request content is required.', 'intercessor' ); }

		// Sharing choice and agreements, checked on the server (1.2.0).
		$consent = Consent::collect( static fn( string $key ) => $req->input( $key, null ), 'form' );

		if ( is_wp_error( $consent ) ) {
			$errors[] = $consent->get_error_message();
		}

		if ( ! empty( $errors ) ) {
			wp_send_json_error( array( 'message' => implode( ' ', $errors ) ), 422 );
		}

		[ $anonymous, $is_private ] = Consent::share_flags( $consent['share'] );

		// Rate limit, profanity filter, DB insert, consent records, notifications.
		$receipt_code = '';
		$result       = Submission_Pipeline::run( $email, $first_name, $last_name, $subject, $content, $anonymous, $is_private, $receipt_code, $consent['records'], $req->get_string( 'category' ) );

		if ( is_wp_error( $result ) ) {
			$status = (int) ( $result->get_error_data()['status'] ?? 500 );
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $status );
		}

		$new_id = $result;

		// Optional WP account registration (form-specific).
		$reg_errors = Registration_Handler::maybe_create_account(
			$email,
			$first_name,
			$last_name,
			$_POST // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified at step 1.
		);

		$success_message = __( 'Thank you. Your prayer request has been received.', 'intercessor' );

		if ( empty( $reg_errors ) && ! empty( $_POST['create_account'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$success_message .= ' ' . __( 'We have emailed you a link to confirm your address and choose your password.', 'intercessor' );
		} elseif ( ! empty( $reg_errors ) ) {
			$success_message .= ' ' . implode( ' ', $reg_errors );
		}

		wp_send_json_success( array(
			'message'      => $success_message,
			'id'           => $new_id,
			// Shown once by prayer-form.js; '' for logged-in submitters.
			'receipt_code' => $receipt_code,
			'manage_url'   => Receipt_Code::manage_url(),
		) );
	}

	// -------------------------------------------------------------------------
	// AJAX: "I prayed for this" interaction
	// -------------------------------------------------------------------------

	/**
	 * AJAX handler that records a "prayed for" interaction on a prayer request.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function handle_record_prayer(): void {
		$req = Request::capture();

		if ( ! $req->verify_nonce( 'intercessor_record_prayer', 'nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'intercessor' ) ), 403 );
		}

		$requestId = $req->get_int( 'request_id' );

		if ( $requestId === 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'intercessor' ) ), 400 );
		}

		$prayerQuery = new Prayer_Request_Query();
		$request     = $prayerQuery->get_item( $requestId );

		if ( ! $request || ! $request->is_publicly_visible() ) {
			wp_send_json_error( array( 'message' => __( 'Prayer request not found.', 'intercessor' ) ), 404 );
		}
		if ( $request->is_answered() ) {
			wp_send_json_error( array( 'message' => __( 'Prayer request answered', 'intercessor' ) ), 409 );
		}

		$userId       = get_current_user_id();
		$anonymousKey = '';

		if ( $userId === 0 ) {
			// 1.2.0: keyed with a salt that changes daily and is then discarded.
			$anonymousKey = Privacy::visitor_key( $req->get_remote_addr(), $req->get_user_agent() );
		}

		$countQuery = new Prayed_Count_Query();
		$recorded   = $countQuery->record_prayer( $requestId, $userId, $anonymousKey, true );

		if ( ! $recorded ) {
			wp_send_json_error( array( 'message' => __( 'Could not record your prayer.', 'intercessor' ) ), 500 );
		}

		$total = $countQuery->get_total_for_request( $requestId );

		wp_send_json_success( array(
			'message' => __( 'Your prayer has been recorded. Thank you!', 'intercessor' ),
			'total'   => $total,
		) );
	}

	// -------------------------------------------------------------------------
	// AJAX: user editing their own prayer request
	// -------------------------------------------------------------------------

	/**
	 * AJAX handler: update the subject/content of the current user's own request.
	 *
	 * Returns the request to 'pending' so the edit goes through moderation,
	 * except for private requests, which stay private. Requires login;
	 * ownership is verified against the wp_user_id on the requester record.
	 *
	 * @since 1.1.0
	 * @since 1.1.3 Private requests keep their status, the return to pending
	 *              is written to the history, and edited text is run through
	 *              the profanity filter.
	 */
	public function handle_update_own_request(): void {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in.', 'intercessor' ) ), 401 );
		}

		$req = Request::capture();

		if ( ! $req->verify_nonce( 'intercessor_history', 'nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'intercessor' ) ), 403 );
		}

		$request_id = $req->get_int( 'request_id' );
		if ( $request_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'intercessor' ) ), 400 );
		}

		$prayer_query = new Prayer_Request_Query();
		$prayer       = $prayer_query->get_item( $request_id );

		if ( ! $prayer ) {
			wp_send_json_error( array( 'message' => __( 'Prayer request not found.', 'intercessor' ) ), 404 );
		}

		// Ownership check: the logged-in user must own the requester record.
		$requester_query = new Requester_Query();
		$requester       = $requester_query->find_by_wp_user( get_current_user_id() );

		if ( ! $requester || $requester->id !== $prayer->requester_id ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to edit this request.', 'intercessor' ) ), 403 );
		}

		$result = Request_Self_Service::edit(
			$prayer,
			$req->get_string( 'subject' ),
			$req->get_textarea( 'content' )
		);

		if ( is_wp_error( $result ) ) {
			$status = (int) ( $result->get_error_data()['status'] ?? 500 );
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $status );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX handler: permanently delete the current user's own prayer request.
	 *
	 * Cascades to prayer_history, prayer_notes, and prayed_counts child records
	 * via Prayer_Request_Query::bulk_delete(). Ownership is verified against the
	 * wp_user_id on the requester record before any deletion takes place.
	 *
	 * @since 1.1.0
	 */
	public function handle_delete_own_request(): void {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in.', 'intercessor' ) ), 401 );
		}

		$req = Request::capture();

		if ( ! $req->verify_nonce( 'intercessor_history', 'nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'intercessor' ) ), 403 );
		}

		$request_id = $req->get_int( 'request_id' );
		if ( $request_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'intercessor' ) ), 400 );
		}

		$prayer_query = new Prayer_Request_Query();
		$prayer       = $prayer_query->get_item( $request_id );

		if ( ! $prayer ) {
			wp_send_json_error( array( 'message' => __( 'Prayer request not found.', 'intercessor' ) ), 404 );
		}

		// Ownership check.
		$requester_query = new Requester_Query();
		$requester       = $requester_query->find_by_wp_user( get_current_user_id() );

		if ( ! $requester || $requester->id !== $prayer->requester_id ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to delete this request.', 'intercessor' ) ), 403 );
		}

		if ( ! Request_Self_Service::withdraw( $prayer ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not delete the prayer request.', 'intercessor' ) ), 500 );
		}

		wp_send_json_success( array(
			'message' => __( 'Prayer request deleted.', 'intercessor' ),
		) );
	}

	/**
	 * AJAX handler: mark the current user's own request answered, or not,
	 * and save its praise report (1.2.0).
	 *
	 * @since 1.2.0
	 */
	public function handle_answer_own_request(): void {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in.', 'intercessor' ) ), 401 );
		}

		$req = Request::capture();

		if ( ! $req->verify_nonce( 'intercessor_history', 'nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'intercessor' ) ), 403 );
		}

		$prayer = ( new Prayer_Request_Query() )->get_item( $req->get_int( 'request_id' ) );

		if ( ! $prayer ) {
			wp_send_json_error( array( 'message' => __( 'Prayer request not found.', 'intercessor' ) ), 404 );
		}

		$requester = ( new Requester_Query() )->find_by_wp_user( get_current_user_id() );

		if ( ! $requester || $requester->id !== $prayer->requester_id ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to edit this request.', 'intercessor' ) ), 403 );
		}

		$praise = $req->has( 'praise_report' ) ? $req->get_textarea( 'praise_report' ) : null;
		$result = Request_Self_Service::answer( $prayer, $req->get_bool( 'answered' ), $praise );

		if ( is_wp_error( $result ) ) {
			$status = (int) ( $result->get_error_data()['status'] ?? 500 );
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $status );
		}

		wp_send_json_success( $result );
	}
}
