<?php
/**
 * Admin actions for receipt codes.
 *
 * @package Intercessor
 * @since   1.2.0
 */
declare(strict_types=1);

namespace Intercessor\Admin;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Util\Notifier;
use Intercessor\Util\Receipt_Code;

/**
 * Handles the admin-post actions around receipt codes.
 *
 *  - Revoke a request's code (request detail screen).
 *  - Send the requester a new code by email (request detail screen). The new
 *    code goes only to the requester; the moderator never sees it.
 *  - Create the "Manage My Request" page (Settings → General).
 *
 * @since   1.2.0
 * @package Intercessor
 */
final class Receipt_Admin_Handler {

	/**
	 * Attach the admin-post actions.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_post_intercessor_revoke_receipt', array( self::class, 'handle_revoke' ) );
		add_action( 'admin_post_intercessor_send_new_receipt', array( self::class, 'handle_send_new' ) );
		add_action( 'admin_post_intercessor_create_manage_page', array( self::class, 'handle_create_page' ) );
		add_action( 'admin_notices', array( self::class, 'page_notice' ) );
	}

	/**
	 * Notice on the settings screen after "Create page".
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function page_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$result = isset( $_GET['receipt_page'] ) ? sanitize_key( wp_unslash( $_GET['receipt_page'] ) ) : '';
		// phpcs:enable

		if ( $page !== 'intercessor-settings' || $result === '' ) {
			return;
		}

		if ( $result === 'created' ) {
			$url = Receipt_Code::manage_url();
			printf(
				'<div class="notice notice-success is-dismissible"><p>%1$s %2$s</p></div>',
				esc_html__( 'The "Manage My Prayer Request" page was created and selected.', 'intercessor' ),
				$url !== '' ? '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View page', 'intercessor' ) . '</a>' : ''
			);
		} else {
			printf(
				'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
				esc_html__( 'The page could not be created. Please try again, or create a page with the "Manage My Request" block yourself and select it here.', 'intercessor' )
			);
		}
	}

	/**
	 * Revoke the code of one request.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function handle_revoke(): void {
		$request_id = self::checked_request_id( 'intercessor_revoke_receipt' );
		$ok         = Receipt_Code::revoke( $request_id );

		self::back_to_request( $request_id, $ok ? 'revoked' : 'failed' );
	}

	/**
	 * Replace a request's code with a new one and email it to the requester.
	 *
	 * The old code stops working at once. The new code is never shown to
	 * the moderator.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function handle_send_new(): void {
		$request_id = self::checked_request_id( 'intercessor_send_new_receipt' );
		$code       = Receipt_Code::issue( $request_id );
		$sent       = $code !== '' && Notifier::send_new_receipt_code( $request_id, $code );

		self::back_to_request( $request_id, $sent ? 'sent' : 'failed' );
	}

	/**
	 * Create a published "Manage My Request" page holding the block, and
	 * select it in the settings.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function handle_create_page(): void {
		if ( ! current_user_can( 'manage_prayer_settings' ) || ! current_user_can( 'publish_pages' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'intercessor' ) );
		}

		check_admin_referer( 'intercessor_create_manage_page' );

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Manage My Prayer Request', 'intercessor' ),
				'post_content' => '<!-- wp:intercessor/manage-request /-->',
			),
			true
		);

		$settings_url = admin_url( 'admin.php?page=intercessor-settings&tab=general' );

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			wp_safe_redirect( add_query_arg( 'receipt_page', 'failed', $settings_url ) );
			exit;
		}

		$settings = get_option( 'intercessor_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();

		$settings[ Receipt_Code::PAGE_SETTING ] = (string) $page_id;

		// Write the one key directly. The settings form's sanitize callback
		// treats every general-tab checkbox missing from its input as
		// unticked, which would switch off defaults this site never saved.
		remove_all_filters( 'sanitize_option_intercessor_settings' );
		update_option( 'intercessor_settings', $settings );

		wp_safe_redirect( add_query_arg( 'receipt_page', 'created', $settings_url ) );
		exit;
	}

	/**
	 * Check capability and nonce, and return the posted request ID.
	 *
	 * @since  1.2.0
	 * @param  string $action Nonce action.
	 * @return int            Request ID (dies when invalid).
	 */
	private static function checked_request_id( string $action ): int {
		if ( ! current_user_can( 'edit_prayers' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'intercessor' ) );
		}

		check_admin_referer( $action );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$request_id = isset( $_POST['request_id'] ) ? absint( $_POST['request_id'] ) : 0;

		if ( $request_id <= 0 || ! ( new Prayer_Request_Query() )->get_item( $request_id ) ) {
			wp_die( esc_html__( 'Prayer request not found.', 'intercessor' ) );
		}

		return $request_id;
	}

	/**
	 * Redirect to the request detail screen with a result flag.
	 *
	 * @since  1.2.0
	 * @param  int    $request_id Request ID.
	 * @param  string $result     revoked | sent | failed.
	 * @return void
	 */
	private static function back_to_request( int $request_id, string $result ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => 'intercessor-requests',
					'view'           => $request_id,
					'receipt_result' => $result,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
