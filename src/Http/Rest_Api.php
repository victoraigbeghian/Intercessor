<?php
/**
 * REST API endpoint registration.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Http;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;
use Intercessor\Database\Query\Prayer_History_Query;
use Intercessor\Database\Query\Prayer_Note_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Database\Row\Prayer_Note;
use Intercessor\Database\Row\Prayer_Request;
use Intercessor\Database\Row\Requester;
use Intercessor\Roles;
use Intercessor\Util\Consent;
use Intercessor\Util\Notifier;
use Intercessor\Util\Receipt_Code;
use Intercessor\Util\Recaptcha;
use Intercessor\Util\Request_Self_Service;
use Intercessor\Util\Submission_Pipeline;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Registers and handles all Intercessor REST API endpoints.
 *
 * Base namespace: /wp-json/intercessor/v1/
 *
 * Public endpoints (no auth required):
 *   GET  /requests                    — list approved requests
 *   GET  /requests/{id}               — single request
 *   GET  /requests/{id}/history       — status timeline
 *
 * Authenticated (canSubmit):
 *   POST /requests                    — submit new prayer request
 *
 * Moderator only (canModerate checks edit_prayers capability):
 *   POST  /requests/{id}/status       — update request status
 *   GET   /requesters                 — list all requesters
 *   GET   /requests/{id}/notes        — list notes on a request
 *   POST  /requests/{id}/notes        — create a note
 *   DELETE /requests/{id}/notes/{nid} — delete a note
 *
 * @since   1.0.0
 * @package Intercessor
 */
final class Rest_Api {

	/**
	 * REST API namespace for all Intercessor routes.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	private const NAMESPACE = 'intercessor/v1';

	/**
	 * History columns returned to callers without the edit_prayers capability.
	 *
	 * Everything else (actor_user_id, note) is moderator-only.
	 *
	 * @since 1.1.3
	 * @var   string[]
	 */
	private const PUBLIC_HISTORY_FIELDS = array( 'id', 'prayer_request_id', 'old_status', 'new_status', 'date_created' );

	/**
	 * Register the 'rest_api_init' hook.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'prevent_sensitive_caching' ), 10, 3 );
	}

	public function prevent_sensitive_caching( \WP_HTTP_Response $response, \WP_REST_Server $server, WP_REST_Request $request ): \WP_HTTP_Response {
		$route = $request->get_route();
		if ( str_starts_with( $route, '/' . self::NAMESPACE . '/' ) ) {
			$response->header( 'Cache-Control', Private_Response::CACHE_CONTROL );
			$response->header( 'Referrer-Policy', 'no-referrer' );
		}

		return $response;
	}

	/**
	 * Register all REST routes.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function register_routes(): void {

		// ── GET  /requests ────────────────────────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/requests',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_requests' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'per_page' => array(
						'type'              => 'integer',
						'default'           => 10,
						'minimum'           => 1,
						'maximum'           => 100,
						'sanitize_callback' => 'absint',
					),
					'page'     => array(
						'type'              => 'integer',
						'default'           => 1,
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					),
					'status'   => array(
						'type'              => 'string',
						'default'           => 'approved',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		// ── GET  /requests/{id} ───────────────────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/requests/(?P<id>[\d]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_request' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		// ── POST /requests ────────────────────────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/requests',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_request' ),
				'permission_callback' => array( $this, 'can_submit' ),
				'args'                => $this->submission_args(),
			)
		);

		// ── POST /requests/{id}/status ────────────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/requests/(?P<id>[\d]+)/status',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_status' ),
				'permission_callback' => array( $this, 'can_moderate' ),
				'args'                => array(
					'id'     => array( 'type' => 'integer', 'required' => true,  'sanitize_callback' => 'absint' ),
					'status' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
						'enum'              => Prayer_Request_Query::VALID_STATUSES,
					),
					'note'   => array( 'type' => 'string',  'default'  => '',    'sanitize_callback' => 'sanitize_textarea_field' ),
				),
			)
		);

		// ── GET /requesters ───────────────────────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/requesters',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_requesters' ),
				'permission_callback' => array( $this, 'can_moderate' ),
			)
		);

		// ── GET /requests/{id}/history ────────────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/requests/(?P<id>[\d]+)/history',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_history' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
				),
			)
		);

		// ── GET  /requests/{id}/notes ─────────────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/requests/(?P<id>[\d]+)/notes',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_notes' ),
				'permission_callback' => array( $this, 'can_moderate' ),
				'args'                => array(
					'id'         => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
					'private'    => array(
						'type'              => 'string',
						'default'           => 'all',
						'enum'              => array( 'all', 'private', 'shared' ),
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		// ── POST /requests/{id}/notes ─────────────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/requests/(?P<id>[\d]+)/notes',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_note' ),
				'permission_callback' => array( $this, 'can_moderate' ),
				'args'                => array(
					'id'         => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'content'    => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_textarea_field',
						'validate_callback' => static fn( $v ) => is_string( $v ) && trim( $v ) !== '',
					),
					'is_private' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);

		// ── DELETE /requests/{id}/notes/{nid} ────────────────────────────
		register_rest_route(
			self::NAMESPACE,
			'/requests/(?P<id>[\d]+)/notes/(?P<nid>[\d]+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_note' ),
				'permission_callback' => array( $this, 'can_moderate' ),
				'args'                => array(
					'id'  => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
					'nid' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
				),
			)
		);

		// ── POST /receipt/{view|update|withdraw} (1.2.0) ──────────────────
		// A guest manages their own request with its receipt code. The code
		// travels in the POST body, never the URL, and is the only
		// credential: Receipt_Code::verify() checks it in the callback so a
		// wrong code, expiry and throttling all answer alike.
		register_rest_route(
			self::NAMESPACE,
			'/receipt/(?P<action>view|update|withdraw|answer)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_receipt' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'code'    => array( 'type' => 'string', 'required' => true ),
					'subject' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'content' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field' ),
					// answer (1.2.0)
					'answered'      => array( 'type' => 'boolean' ),
					'praise_report' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field' ),
				),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Callbacks — receipt codes
	// -------------------------------------------------------------------------

	/**
	 * View, edit or withdraw a request with its receipt code.
	 *
	 * @since  1.2.0
	 * @param  WP_REST_Request $request REST request with action, code, and subject/content for update.
	 * @return WP_REST_Response         200 with the request (view, update) or a message (withdraw); 404 for any code failure.
	 */
	public function handle_receipt( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->is_json_content_type() ? $request->get_json_params() : $request->get_body_params();
		$code = $body['code'] ?? null;
		$prayer = is_string( $code ) ? Receipt_Code::verify( $code ) : null;

		if ( ! $prayer ) {
			return new WP_REST_Response(
				array( 'message' => __( 'That receipt code was not recognised, or the request has been withdrawn. Check the code and try again later.', 'intercessor' ) ),
				404
			);
		}

		switch ( (string) $request->get_param( 'action' ) ) {
			case 'update':
				$result = Request_Self_Service::edit(
					$prayer,
					(string) $request->get_param( 'subject' ),
					(string) $request->get_param( 'content' )
				);

				if ( is_wp_error( $result ) ) {
					$status = (int) ( $result->get_error_data()['status'] ?? 500 );
					return new WP_REST_Response( array( 'message' => $result->get_error_message() ), $status );
				}

				$updated = ( new Prayer_Request_Query() )->get_item( (int) $prayer->id );

				return new WP_REST_Response(
					array(
						'message' => $result['message'],
						'request' => $updated ? Request_Self_Service::view( $updated ) : null,
					),
					200
				);

			case 'answer':
				$praise = $request->has_param( 'praise_report' ) ? (string) $request->get_param( 'praise_report' ) : null;
				$result = Request_Self_Service::answer( $prayer, (bool) $request->get_param( 'answered' ), $praise );

				if ( is_wp_error( $result ) ) {
					$status = (int) ( $result->get_error_data()['status'] ?? 500 );
					return new WP_REST_Response( array( 'message' => $result->get_error_message() ), $status );
				}

				$updated = ( new Prayer_Request_Query() )->get_item( (int) $prayer->id );

				return new WP_REST_Response(
					array(
						'message' => $result['message'],
						'request' => $updated ? Request_Self_Service::view( $updated ) : null,
					),
					200
				);

			case 'withdraw':
				if ( ! Request_Self_Service::withdraw( $prayer ) ) {
					return new WP_REST_Response( array( 'message' => __( 'Could not delete the prayer request.', 'intercessor' ) ), 500 );
				}

				return new WP_REST_Response( array( 'message' => __( 'Your prayer request has been withdrawn and deleted.', 'intercessor' ) ), 200 );

			default:
				return new WP_REST_Response( array( 'request' => Request_Self_Service::view( $prayer ) ), 200 );
		}
	}

	// -------------------------------------------------------------------------
	// Callbacks — requests
	// -------------------------------------------------------------------------

	/**
	 * Return a paginated list of prayer requests.
	 *
	 * Non-admin callers are always forced to status=approved to prevent
	 * information disclosure.
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request REST request with per_page, page, status.
	 * @return WP_REST_Response
	 */
	public function get_requests( WP_REST_Request $request ): WP_REST_Response {
		$query   = new Prayer_Request_Query();
		$perPage = $request->get_param( 'per_page' );
		$page    = $request->get_param( 'page' );
		$status  = $request->get_param( 'status' );

		$args = array(
			'number'    => $perPage,
			'offset'    => ( $page - 1 ) * $perPage,
			'orderby'   => 'date_created',
			'order'     => 'DESC',
		);
		$items = current_user_can( 'edit_prayers' )
			? $query->get_items( $args + array( 'status' => $status ) )
			: $query->get_public_approved( $args );

		return new WP_REST_Response(
			array_map( array( $this, 'prepare_request_item' ), $items ),
			200
		);
	}

	/**
	 * Return a single prayer request by primary key.
	 *
	 * Callers without the edit_prayers capability only ever receive requests
	 * that are approved and public. Anything else answers 404, not 403, so
	 * the response does not confirm that an unpublished request exists.
	 *
	 * @since  1.0.0
	 * @since  1.1.3 Requires approved status for non-moderators. Pending,
	 *               rejected and archived requests were previously returned
	 *               to anyone because only is_public and the private status
	 *               were checked.
	 * @param  WP_REST_Request $request REST request with id.
	 * @return WP_REST_Response         200 or 404.
	 */
	public function get_request( WP_REST_Request $request ): WP_REST_Response {
		$query = new Prayer_Request_Query();
		$item  = $query->get_item( $request->get_param( 'id' ) );

		// Check existence.
		if ( ! $item ) {
			return new WP_REST_Response( array( 'message' => __( 'Not found.', 'intercessor' ) ), 404 );
		}

		if ( ! $this->can_view_request( $item ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Not found.', 'intercessor' ) ), 404 );
		}

		return new WP_REST_Response( $this->prepare_request_item( $item ), 200 );
	}

	/**
	 * Create a new prayer request via the REST API.
	 *
	 * Delegates to Submission_Pipeline::run() so that the same rate-limiting,
	 * duplicate-subject check, profanity filtering, and email notifications
	 * that the AJAX form handler applies are enforced here as well.
	 *
	 * reCAPTCHA is enforced here too when enabled for the form. Previously
	 * this endpoint had no bot-protection of its own, so anyone could bypass
	 * the AJAX form's reCAPTCHA check entirely by posting straight to this
	 * route — the shared pipeline's rate limit and profanity filter still
	 * ran, but the CAPTCHA-specific defense did not.
	 *
	 * @since  1.0.0
	 * @since  1.0.1 Delegates to Submission_Pipeline::run() (was duplicating logic).
	 * @since  1.0.2 Enforces reCAPTCHA when enabled, matching the AJAX form
	 *               handler. This endpoint previously bypassed it entirely.
	 * @param  WP_REST_Request $request REST request with email, first_name, last_name,
	 *                                  subject, content, is_anonymous, is_private,
	 *                                  g-recaptcha-response.
	 * @return WP_REST_Response         201 with new ID, or 4xx/500 on failure.
	 */
	public function create_request( WP_REST_Request $request ): WP_REST_Response {
		// reCAPTCHA — same check the AJAX form handler performs. Must run
		// before the submission pipeline so a bot cannot skip it by calling
		// this endpoint directly instead of submitting the block's form.
		if ( Recaptcha::is_enabled_for_form() ) {
			$token = (string) $request->get_param( 'g-recaptcha-response' );

			$remote_ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
			if ( ! Recaptcha::verify( $token, $remote_ip ) ) {
				return new WP_REST_Response(
					array( 'message' => __( 'reCAPTCHA verification failed. Please try again.', 'intercessor' ) ),
					403
				);
			}
		}

		// Sharing choice and agreements (1.2.0). Callers send `share`
		// (public | anonymous | private) plus accept_terms / accept_privacy
		// when the site shows them; is_anonymous / is_private are still
		// accepted as a sharing choice for clients written before 1.2.0.
		// Moderators entering a request on someone's behalf are exempt and
		// no consent is recorded for them.
		$consent_records = array();

		if ( current_user_can( 'edit_prayers' ) ) {
			$share = sanitize_key( (string) $request->get_param( 'share' ) );
			$share = $share !== '' ? $share : Consent::share_from_flags( (bool) $request->get_param( 'is_anonymous' ), (bool) $request->get_param( 'is_private' ) );
		} else {
			$consent = Consent::collect(
				static function ( string $key ) use ( $request ) {
					$value = $request->get_param( $key );

					// Pre-1.2.0 clients: explicit flags stand for a sharing choice.
					if ( 'share' === $key && ( $value === null || $value === '' )
						&& ( $request->has_param( 'is_private' ) || $request->has_param( 'is_anonymous' ) ) ) {
						return Consent::share_from_flags( (bool) $request->get_param( 'is_anonymous' ), (bool) $request->get_param( 'is_private' ) );
					}

					return $value;
				},
				'rest'
			);

			if ( is_wp_error( $consent ) ) {
				return new WP_REST_Response( array( 'message' => $consent->get_error_message() ), 422 );
			}

			$share           = $consent['share'];
			$consent_records = $consent['records'];
		}

		[ $is_anonymous, $is_private ] = Consent::share_flags( $share );
		if ( $is_private && ! Settings::get( 'allow_private_requests', false ) ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Private prayer requests are currently unavailable.', 'intercessor' ) ),
				422
			);
		}

		$receipt_code = '';
		$result       = Submission_Pipeline::run(
			(string) $request->get_param( 'email' ),
			(string) ( $request->get_param( 'first_name' ) ?? '' ),
			(string) ( $request->get_param( 'last_name' )  ?? '' ),
			(string) $request->get_param( 'subject' ),
			(string) $request->get_param( 'content' ),
			$is_anonymous,
			$is_private,
			$receipt_code,
			$consent_records,
			(string) ( $request->get_param( 'category' ) ?? '' )
		);

		// The pipeline returns a WP_Error on any failure, with an appropriate message and status code.
		if ( is_wp_error( $result ) ) {
			$status = (int) ( $result->get_error_data()['status'] ?? 500 );
			return new WP_REST_Response( array( 'message' => $result->get_error_message() ), $status );
		}

		$body = array( 'id' => $result );

		// Guest submissions get their receipt code once, here (1.2.0).
		if ( $receipt_code !== '' ) {
			$body['receipt_code'] = $receipt_code;
		}

		return new WP_REST_Response( $body, 201 );
	}

	/**
	 * Update the status of a prayer request.
	 *
	 * Also writes a PrayerHistory entry via Prayer_Request_Query::update_status()
	 * and notifies the requester when the status changed.
	 *
	 * @since  1.0.0
	 * @since  1.1.3 Sends the status-change notification, as the admin
	 *               screens do, and answers 404 for an unknown request.
	 * @param  WP_REST_Request $request REST request with id, status, note.
	 * @return WP_REST_Response         200, 404, or 500.
	 */
	public function update_status( WP_REST_Request $request ): WP_REST_Response {
		$query      = new Prayer_Request_Query();
		$id         = (int) $request->get_param( 'id' );
		$new_status = (string) $request->get_param( 'status' );

		$current = $query->get_item( $id );

		if ( ! $current ) {
			return new WP_REST_Response( array( 'message' => __( 'Not found.', 'intercessor' ) ), 404 );
		}

		// Approving a request to be kept private makes it private (1.2.0).
		$resolved       = Prayer_Request_Query::resolve_status( $current, $new_status );
		$status_changed = $current->status !== $resolved;

		$updated = $query->update_status( $id, $new_status, (string) $request->get_param( 'note' ) );

		// update_status() returns false on failure, true on success.
		if ( ! $updated ) {
			return new WP_REST_Response( array( 'message' => __( 'Update failed.', 'intercessor' ) ), 500 );
		}

		// Same rule as the admin status form: tell the requester, but only
		// when the status really changed.
		if ( $status_changed ) {
			Notifier::notify_status_change( $id, $resolved );
		}

		return new WP_REST_Response( array( 'updated' => true, 'status' => $resolved ), 200 );
	}

	/**
	 * Return a requester summary, with contact information limited by capability.
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request REST request (no params).
	 * @return WP_REST_Response         200 with requester rows.
	 */
	public function get_requesters( WP_REST_Request $request ): WP_REST_Response {
		$query = new Requester_Query();
		$items = $query->get_items( array( 'orderby' => 'date_created', 'order' => 'DESC' ) );

		$can_see_contact = current_user_can( Roles::CAP_VIEW_SENSITIVE );
		$data = array_map(
			static function ( Requester $requester ) use ( $can_see_contact ): array {
				$item = array(
					'id'           => $requester->id,
					'status'       => $requester->status,
					'date_created' => $requester->date_created,
				);
				if ( $can_see_contact ) {
					$item += array(
						'name'       => $requester->get_display_name(),
						'first_name' => $requester->first_name,
						'last_name'  => $requester->last_name,
						'email'      => $requester->email,
					);
				}
				return $item;
			},
			$items
		);

		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Return the status-change history timeline for a prayer request.
	 *
	 * Follows the same visibility rule as get_request(). Callers without
	 * edit_prayers receive only the fields listed in PUBLIC_HISTORY_FIELDS.
	 *
	 * @since  1.0.0
	 * @since  1.1.3 Requires approved status for non-moderators, and builds
	 *               the public response from an allow-list. The previous
	 *               unset() named a moderator_id key that does not exist,
	 *               so actor_user_id was exposed.
	 * @param  WP_REST_Request $request REST request with id.
	 * @return WP_REST_Response         200 or 404.
	 */
	public function get_history( WP_REST_Request $request ): WP_REST_Response {
		$pqQuery = new Prayer_Request_Query();
		$parent  = $pqQuery->get_item( $request->get_param( 'id' ) );

		if ( ! $parent ) {
			return new WP_REST_Response( array( 'message' => __( 'Not found.', 'intercessor' ) ), 404 );
		}

		if ( ! $this->can_view_request( $parent ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Not found.', 'intercessor' ) ), 404 );
		}

		$historyQuery = new Prayer_History_Query();
		$history      = $historyQuery->get_for_request( $request->get_param( 'id' ) );

		// Moderators get every column. Everyone else gets an allow-list, so a
		// column added to the history table later is private by default.
		$can_moderate  = current_user_can( 'edit_prayers' );
		$public_fields = array_flip( self::PUBLIC_HISTORY_FIELDS );

		$sanitized = array_map(
			static function ( $row ) use ( $can_moderate, $public_fields ) {
				$data = (array) $row;

				return $can_moderate ? $data : array_intersect_key( $data, $public_fields );
			},
			$history
		);

		return new WP_REST_Response( $sanitized, 200 );
	}

	// -------------------------------------------------------------------------
	// Callbacks — notes
	// -------------------------------------------------------------------------

	/**
	 * Return all notes for a given prayer request.
	 *
	 * Supports an optional 'private' filter: 'all' (default), 'private', 'shared'.
	 * Only moderators can call this endpoint.
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request REST request with id and optional private filter.
	 * @return WP_REST_Response         200 with note array, or 404 if request not found.
	 */
	public function get_notes( WP_REST_Request $request ): WP_REST_Response {
		$requestId = $request->get_param( 'id' );
		$filter    = $request->get_param( 'private' );

		// Verify the parent prayer request exists.
		$pqQuery = new Prayer_Request_Query();
		if ( ! $pqQuery->get_item( $requestId ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Prayer request not found.', 'intercessor' ) ), 404 );
		}

		$noteQuery = new Prayer_Note_Query();

		$notes = match ( $filter ) {
			'private' => $noteQuery->get_private_for_request( $requestId ),
			'shared'  => $noteQuery->get_items( array(
				'prayer_request_id' => $requestId,
				'is_private'        => 0,
				'orderby'           => 'date_created',
				'order'             => 'ASC',
				'number'            => 0,
			) ),
			default   => $noteQuery->get_for_request( $requestId ),
		};

		return new WP_REST_Response(
			$this->prepare_note_items( $notes ),
			200
		);
	}

	/**
	 * Create a new internal note on a prayer request.
	 *
	 * Only moderators can create notes. The author is always set to the
	 * currently authenticated WordPress user.
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request REST request with id, content, is_private.
	 * @return WP_REST_Response         201 with new note data, 404, or 500.
	 */
	public function create_note( WP_REST_Request $request ): WP_REST_Response {
		$requestId = $request->get_param( 'id' );
		$content   = trim( (string) $request->get_param( 'content' ) );
		$private   = (bool) $request->get_param( 'is_private' );

		// Verify the parent prayer request exists.
		$pqQuery = new Prayer_Request_Query();
		if ( ! $pqQuery->get_item( $requestId ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Prayer request not found.', 'intercessor' ) ), 404 );
		}

		$noteQuery = new Prayer_Note_Query();
		$newId     = $noteQuery->add_note( $requestId, $content, $private );

		if ( ! $newId ) {
			return new WP_REST_Response( array( 'message' => __( 'Could not save note.', 'intercessor' ) ), 500 );
		}

		$note = $noteQuery->get_item( $newId );

		return new WP_REST_Response(
			$note ? $this->prepare_note_item( $note ) : array( 'id' => $newId ),
			201
		);
	}

	/**
	 * Delete a single note by its ID.
	 *
	 * Validates that the note belongs to the stated prayer request (IDOR guard)
	 * before deleting.
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request REST request with id (request) and nid (note).
	 * @return WP_REST_Response         200, 403, or 404.
	 */
	public function delete_note( WP_REST_Request $request ): WP_REST_Response {
		$requestId = $request->get_param( 'id' );
		$noteId    = $request->get_param( 'nid' );

		$noteQuery = new Prayer_Note_Query();
		$note      = $noteQuery->get_item( $noteId );

		if ( ! $note ) {
			return new WP_REST_Response( array( 'message' => __( 'Note not found.', 'intercessor' ) ), 404 );
		}

		// IDOR guard: the note must belong to the stated prayer request.
		if ( $note->prayer_request_id !== $requestId ) {
			return new WP_REST_Response( array( 'message' => __( 'Note does not belong to this request.', 'intercessor' ) ), 403 );
		}

		$deleted = $noteQuery->delete_item( $noteId );

		if ( ! $deleted ) {
			return new WP_REST_Response( array( 'message' => __( 'Could not delete note.', 'intercessor' ) ), 500 );
		}

		return new WP_REST_Response( array( 'deleted' => true, 'id' => $noteId ), 200 );
	}

	// -------------------------------------------------------------------------
	// Permission callbacks
	// -------------------------------------------------------------------------

	/**
	 * Check whether the current caller may submit a prayer request.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public function can_submit(): bool {
		if ( Settings::get( 'require_login', false ) ) {
			return is_user_logged_in();
		}

		return true;
	}

	/**
	 * Check whether the current caller may perform moderation actions.
	 *
	 * Used for status changes, note creation/deletion, and requester listing.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public function can_moderate(): bool {
		return current_user_can( 'edit_prayers' );
	}

	/**
	 * Whether the current caller may read the given prayer request.
	 *
	 * Moderators may read every request. Everyone else may read a request
	 * only when it is both public and approved, which is the same rule the
	 * Prayer Wall and the GET /requests collection apply.
	 *
	 * @since  1.1.3
	 * @param  Prayer_Request $item Prayer request row.
	 * @return bool                 True when the caller may read the request.
	 */
	private function can_view_request( Prayer_Request $item ): bool {
		if ( current_user_can( 'edit_prayers' ) ) {
			return true;
		}

		return $item->is_publicly_visible();
	}

	// -------------------------------------------------------------------------
	// Response shape helpers
	// -------------------------------------------------------------------------

	/**
	 * Shape a prayer request row into a REST-safe array.
	 *
	 * Sensitive fields (requester_id, moderator_note) are included only for
	 * callers with the edit_prayers capability.
	 *
	 * @since  1.0.0
	 * @param  object               $item Prayer request row.
	 * @return array<string, mixed>
	 */
	private function prepare_request_item( object $item ): array {
		$isAdmin = current_user_can( 'edit_prayers' );

		return array(
			'id'             => (int) $item->id,
			'subject'        => $item->subject,
			'content'        => $item->content,
			'status'         => $item->status,
			'is_anonymous'   => (bool) $item->is_anonymous,
			'category'       => \Intercessor\Util\Prayer_Categories::enabled() ? (string) ( $item->category ?? '' ) : '',
			'date_created'   => $item->date_created,
			'requester_id'   => $isAdmin ? (int) $item->requester_id : null,
			'moderator_note' => $isAdmin ? $item->moderator_note     : null,
			// 1.2.0: public callers see only an approved praise report.
			'is_answered'    => $item instanceof Prayer_Request && $item->is_answered(),
			'praise_report'  => $item instanceof Prayer_Request ? ( $isAdmin ? $item->praise_report : $item->published_praise() ) : '',
			'praise_status'  => $isAdmin && $item instanceof Prayer_Request ? $item->praise_status : null,
		);
	}

	/**
	 * Shape a collection of Prayer_Note rows into REST-safe arrays.
	 *
	 * Pre-fetches all unique note authors in a single WP object-cache
	 * warm-up pass, avoiding an N+1 get_user_by() call per note.
	 *
	 * @since  1.0.1
	 * @param  Prayer_Note[] $notes Array of note row objects.
	 * @return array<int, array<string, mixed>>
	 */
	private function prepare_note_items( array $notes ): array {
		if ( empty( $notes ) ) {
			return array();
		}

		// Collect unique author IDs and resolve them in one pass.
		$author_ids = array_unique(
			array_map( static fn( Prayer_Note $n ) => (int) $n->author_user_id, $notes )
		);

		$author_names = array();
		foreach ( $author_ids as $uid ) {
			if ( $uid > 0 ) {
				$user                  = get_user_by( 'id', $uid );
				$author_names[ $uid ]  = $user ? $user->display_name : __( 'Unknown', 'intercessor' );
			}
		}

		return array_map(
			function ( Prayer_Note $note ) use ( $author_names ): array {
				$uid = (int) $note->author_user_id;
				return array(
					'id'                => $note->id,
					'prayer_request_id' => $note->prayer_request_id,
					'author_user_id'    => $uid,
					'author_name'       => $author_names[ $uid ] ?? __( 'Unknown', 'intercessor' ),
					'content'           => $note->content,
					'is_private'        => (bool) $note->is_private,
					'date_created'      => $note->date_created,
					'date_modified'     => $note->date_modified,
				);
			},
			$notes
		);
	}

	/**
	 * Shape a PrayerNote row into a REST-safe array.
	 *
	 * Resolves the author's display name from the WordPress users table.
	 * The raw author_user_id is included so the client can link to user profiles.
	 *
	 * @since  1.0.0
	 * @param  Prayer_Note           $note Note row object.
	 * @return array<string, mixed>
	 */
	private function prepare_note_item( Prayer_Note $note ): array {
		$author     = get_user_by( 'id', $note->author_user_id );
		$authorName = $author ? $author->display_name : __( 'Unknown', 'intercessor' );

		return array(
			'id'                => $note->id,
			'prayer_request_id' => $note->prayer_request_id,
			'author_user_id'    => $note->author_user_id,
			'author_name'       => $authorName,
			'content'           => $note->content,
			'is_private'        => (bool) $note->is_private,
			'date_created'      => $note->date_created,
			'date_modified'     => $note->date_modified,
		);
	}

	/**
	 * Return the REST argument schema for the prayer request creation endpoint.
	 *
	 * @since  1.0.0
	 * @return array<string, array<string, mixed>>
	 */
	private function submission_args(): array {
		return array(
			'first_name'   => array( 'type' => 'string',  'required' => true,  'sanitize_callback' => 'sanitize_text_field' ),
			'last_name'    => array( 'type' => 'string',  'required' => false, 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ),
			'email'        => array( 'type' => 'string',  'required' => true,  'sanitize_callback' => 'sanitize_email', 'validate_callback' => static fn( $value ) => (bool) is_email( (string) $value ) ),
			'subject'      => array( 'type' => 'string',  'required' => true,  'sanitize_callback' => 'sanitize_text_field' ),
			'content'      => array( 'type' => 'string',  'required' => true,  'sanitize_callback' => 'sanitize_textarea_field' ),
			'category'     => array( 'type' => 'string',  'required' => false, 'default' => '', 'sanitize_callback' => 'sanitize_key' ),
			// 1.2.0: public | anonymous | private. Required unless the caller can edit prayers.
			'share'          => array( 'type' => 'string', 'required' => false, 'enum' => array( Consent::SHARE_PUBLIC, Consent::SHARE_ANONYMOUS, Consent::SHARE_PRIVATE ) ),
			'accept_terms'   => array( 'type' => 'boolean', 'required' => false ),
			'accept_privacy' => array( 'type' => 'boolean', 'required' => false ),
			// Pre-1.2.0 sharing flags, still read when `share` is absent. No defaults,
			// so an omitted flag is distinguishable from an explicit false.
			'is_anonymous'   => array( 'type' => 'boolean', 'required' => false ),
			'is_private'     => array( 'type' => 'boolean', 'required' => false ),
			'g-recaptcha-response' => array(
				'type'              => 'string',
				'required'          => false,
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}
}
