<?php
/**
 * Manage My Request block.
 *
 * @package Intercessor
 * @since   1.2.0
 */
declare(strict_types=1);

namespace Intercessor\Block;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Server render for the intercessor/manage-request block.
 *
 * Prints a receipt-code form. Everything after that happens in
 * assets/js/public/manage-request.js, which talks to the receipt REST routes
 * (Rest_Api::handle_receipt()). The code arrives either typed in or in the
 * URL fragment of the link in the "received" email (#receipt=…), which the
 * script reads and then clears from the address bar.
 *
 * @since   1.2.0
 * @package Intercessor
 */
final class Manage_Request_Block {

	/**
	 * Attributes used when the block is registered without block.json.
	 *
	 * @since  1.2.0
	 * @return array<string, mixed>
	 */
	public static function default_attributes(): array {
		return array();
	}

	/**
	 * Render the block.
	 *
	 * @since  1.2.0
	 * @param  array  $attributes Block attributes (none used).
	 * @param  string $content    Inner content (unused).
	 * @return string             Block HTML.
	 */
	public function render( array $attributes = array(), string $content = '' ): string {
		\Intercessor\Http\Private_Response::protect_page();
		if ( ! wp_script_is( 'intercessor-public', 'registered' ) ) {
			wp_register_script( 'intercessor-public', '', array(), INTERCESSOR_VERSION, true );
		}

		if ( ! wp_script_is( 'intercessor-manage-request', 'registered' ) ) {
			wp_register_script(
				'intercessor-manage-request',
				INTERCESSOR_URL . 'assets/js/public/manage-request.js',
				array( 'intercessor-public' ),
				(string) ( filemtime( INTERCESSOR_DIR . 'assets/js/public/manage-request.js' ) ?: INTERCESSOR_VERSION ),
				true
			);
		}

		wp_enqueue_style( 'intercessor-public' );
		wp_enqueue_script( 'intercessor-public' );

		if ( ! defined( 'INTERCESSOR_MANAGE_CONFIG_PRINTED' ) ) {
			define( 'INTERCESSOR_MANAGE_CONFIG_PRINTED', true );

			$cfg = wp_json_encode( array(
				'restUrl' => esc_url_raw( rest_url( 'intercessor/v1/receipt/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'status'         => __( 'Status', 'intercessor' ),
					'submitted'      => __( 'Submitted', 'intercessor' ),
					'prayedFor'      => __( 'Prayed for', 'intercessor' ),
					/* translators: %d: number of times prayed for */
					'times'          => __( '%d times', 'intercessor' ),
					'edit'           => __( 'Edit', 'intercessor' ),
					'save'           => __( 'Save changes', 'intercessor' ),
					'cancel'         => __( 'Cancel', 'intercessor' ),
					'withdraw'       => __( 'Withdraw request', 'intercessor' ),
					'subject'        => __( 'Subject', 'intercessor' ),
					'request'        => __( 'Prayer request', 'intercessor' ),
					'editNote'       => __( 'After you save, your request is reviewed again before it is shown.', 'intercessor' ),
					'confirmWithdraw' => __( 'Withdraw this prayer request? It will be permanently deleted, with its prayer count. This cannot be undone.', 'intercessor' ),
					'otherCode'      => __( 'Use a different code', 'intercessor' ),
					'error'          => __( 'An error occurred. Please try again.', 'intercessor' ),
					'networkError'   => __( 'Network error. Please try again.', 'intercessor' ),
					// 1.2.0: answered prayer and praise report.
					'answered'       => __( 'Answered', 'intercessor' ),
					'markAnswered'   => __( 'Mark as answered', 'intercessor' ),
					'praiseReport'   => __( 'Praise report', 'intercessor' ),
					'praiseLabel'    => __( 'Praise report (optional)', 'intercessor' ),
					'praiseNote'     => __( 'Tell others how God answered your prayer. Your praise report is shown with your request once it has been reviewed.', 'intercessor' ),
					'notAnswered'    => __( 'Not answered yet', 'intercessor' ),
					'praiseMax'      => \Intercessor\Util\Answered_Prayer::MAX_LENGTH,
				),
			) );

			wp_add_inline_script( 'intercessor-public', 'window.intercessorManage = ' . $cfg . ';', 'before' );
		}

		wp_enqueue_script( 'intercessor-manage-request' );

		ob_start();
		require INTERCESSOR_DIR . 'templates/blocks/manage-request.php';
		return ob_get_clean() ?: '';
	}
}
