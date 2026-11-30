<?php
/**
 * Admin actions for answered prayers and praise reports.
 *
 * @package Intercessor
 * @since   1.2.0
 */

declare(strict_types=1);

namespace Intercessor\Admin;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Row\Prayer_Request;
use Intercessor\Util\Answered_Prayer;

/**
 * Moderators mark a request answered, write or edit its praise report, and
 * approve or reject one a requester wrote. Needs edit_prayers.
 *
 * @since 1.2.0
 */
final class Answered_Admin_Handler {

	/**
	 * Register the admin-post actions.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_post_intercessor_answered_prayer', array( self::class, 'handle_save' ) );
		add_action( 'admin_post_intercessor_moderate_praise', array( self::class, 'handle_moderate' ) );
	}

	/**
	 * Save the answered state and praise report.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function handle_save(): void {
		$prayer = self::checked_request( 'intercessor_answered_prayer' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in checked_request().
		$answered = ! empty( $_POST['answered'] );
		$praise   = isset( $_POST['praise_report'] ) ? sanitize_textarea_field( wp_unslash( $_POST['praise_report'] ) ) : null;
		// phpcs:enable

		$result = Answered_Prayer::update( $prayer, $answered, $answered ? $praise : null, true );

		self::back( (int) $prayer->id, is_wp_error( $result ) ? 'failed' : 'saved' );
	}

	/**
	 * Approve or reject a pending praise report.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function handle_moderate(): void {
		$prayer = self::checked_request( 'intercessor_moderate_praise' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in checked_request().
		$approve = isset( $_POST['decision'] ) && 'approve' === sanitize_key( wp_unslash( $_POST['decision'] ) );
		$ok      = Answered_Prayer::moderate( $prayer, $approve );

		self::back( (int) $prayer->id, $ok ? ( $approve ? 'approved' : 'rejected' ) : 'failed' );
	}

	/**
	 * Check capability and nonce, and load the request.
	 *
	 * @since  1.2.0
	 * @param  string $action Nonce action.
	 * @return Prayer_Request
	 */
	private static function checked_request( string $action ): Prayer_Request {
		if ( ! current_user_can( 'edit_prayers' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'intercessor' ) );
		}

		check_admin_referer( $action );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$id     = isset( $_POST['request_id'] ) ? absint( $_POST['request_id'] ) : 0;
		$prayer = $id > 0 ? ( new Prayer_Request_Query() )->get_item( $id ) : null;

		if ( ! $prayer instanceof Prayer_Request ) {
			wp_die( esc_html__( 'Prayer request not found.', 'intercessor' ) );
		}

		return $prayer;
	}

	/**
	 * Back to the request screen with a result flag.
	 *
	 * @since  1.2.0
	 * @param  int    $id     Request ID.
	 * @param  string $result saved | approved | rejected | failed.
	 * @return void
	 */
	private static function back( int $id, string $result ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => 'intercessor-requests',
					'view'            => $id,
					'answered_result' => $result,
				),
				admin_url( 'admin.php' )
			) . '#intercessor-answered'
		);
		exit;
	}
}
