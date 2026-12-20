<?php
/**
 * Prayer History block render callback.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Block;

defined( 'ABSPATH' ) || exit;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Prayed_Count_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Http\Request;
use Intercessor\Http\Private_Response;

/**
 * Server-side render callback for the intercessor/prayer-history Gutenberg block.
 *
 * Renders a user-facing dashboard of the logged-in user's own prayer requests.
 * Guests see a combined login / register prompt and are redirected back after
 * authentication. Authenticated users can view, edit, and delete their requests.
 * Edits reset status to 'pending' for admin re-moderation.
 *
 * @since   1.1.0 Redesigned from a single-request timeline to the user history dashboard.
 * @package Intercessor
 */
final class Prayer_History_Block {

	public static function default_attributes(): array {
		return array();
	}

	public function render( array $attributes, string $content ): string {
		Private_Response::protect_page();
		$history = $this->render_history();
		// Older pages may already contain the individual receipt block.
		if ( has_block( 'intercessor/manage-request' ) ) {
			return $history;
		}
		$receipt = ( new Manage_Request_Block() )->render();
		if ( ! is_user_logged_in() ) {
			return '<div class="intercessor-request-access">'
				. $history
				. '<section class="intercessor-guest-prompt">'
				. '<div class="intercessor-guest-prompt__intro"><h2 class="intercessor-guest-prompt__title">'
				. esc_html__( 'Guest request lookup', 'intercessor' )
				. '</h2></div><div class="intercessor-guest-prompt__receipt">'
				. $receipt
				. '</div></section></div>';
		}

		return $history . '<details class="intercessor-receipt-access">'
			. '<summary>' . esc_html__( 'Use a receipt code', 'intercessor' ) . '</summary>'
			. $receipt . '</details>';
	}

	private function render_history(): string {
		// ── Assets ────────────────────────────────────────────────────────
		if ( ! wp_script_is( 'intercessor-public', 'registered' ) ) {
			wp_register_script( 'intercessor-public', '', array(), INTERCESSOR_VERSION, true );
		}
		if ( ! wp_script_is( 'intercessor-prayer-history', 'registered' ) ) {
			wp_register_script(
				'intercessor-prayer-history',
				INTERCESSOR_URL . 'assets/js/public/prayer-history.js',
				array( 'intercessor-public' ),
				INTERCESSOR_VERSION,
				true
			);
		}
		wp_enqueue_style( 'intercessor-public' );
		wp_enqueue_script( 'intercessor-public' );

		// ── Guest: login + register prompt ────────────────────────────────
		if ( ! is_user_logged_in() ) {
			return $this->render_guest_prompt();
		}

		// ── JS config (once per page) ──────────────────────────────────────
		if ( ! defined( 'INTERCESSOR_HISTORY_CONFIG_PRINTED' ) ) {
			define( 'INTERCESSOR_HISTORY_CONFIG_PRINTED', true );

			$cfg = wp_json_encode( array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'intercessor_history' ),
				'updateAction' => 'intercessor_update_own_request',
				'deleteAction' => 'intercessor_delete_own_request',
				'answerAction' => 'intercessor_answer_own_request',
				'i18n'         => array(
					'edit'          => esc_html__( 'Edit',     'intercessor' ),
					'cancelEdit'    => esc_html__( 'Cancel',   'intercessor' ),
					'pendingLabel'  => esc_html__( 'Pending review', 'intercessor' ),
					'updateSuccess' => esc_html__( 'Saved — your request will be reviewed shortly.', 'intercessor' ),
					'error'         => esc_html__( 'An error occurred. Please try again.', 'intercessor' ),
					'networkError'  => esc_html__( 'Network error. Please try again.', 'intercessor' ),
					'confirmDelete' => esc_html__( 'Are you sure you want to delete this prayer request? This cannot be undone.', 'intercessor' ),
					'deleteError'   => esc_html__( 'Could not delete the prayer request.', 'intercessor' ),
					'markAnswered'  => esc_html__( 'Mark as answered', 'intercessor' ),
					'praiseReport'  => esc_html__( 'Praise report', 'intercessor' ),
				),
			) );

			wp_add_inline_script( 'intercessor-public', 'window.intercessorHistory = ' . $cfg . ';', 'before' );
		}

		wp_enqueue_script( 'intercessor-prayer-history' );

		// ── Requester lookup ───────────────────────────────────────────────
		$requester_query = new Requester_Query();
		$requester       = $requester_query->find_by_wp_user( get_current_user_id() );

		if ( ! $requester ) {
			return '<div class="intercessor-user-history wp-block-intercessor-prayer-history">'
				. '<p class="intercessor-empty">'
				. esc_html__( "You haven't submitted any prayer requests yet.", 'intercessor' )
				. '</p></div>';
		}

		// Read one page of requests owned by this requester.
		$request = Request::capture();
		$older = $request->get_int( 'ipr_history_before' );
		$newer = $request->get_int( 'ipr_history_after' );
		$page = ( new Prayer_Request_Query() )->get_history_page( $requester->id, $older ?: $newer, ! $older && $newer > 0 );
		$items = $page['items'];
		$totals = ( new Prayed_Count_Query() )->get_totals_for_requests( array_column( $items, 'id' ) );
		$pagination_url = remove_query_arg( array( 'ipr_history_before', 'ipr_history_after' ) );

		ob_start();
		require INTERCESSOR_DIR . 'templates/blocks/user-prayer-history.php';
		return ob_get_clean() ?: '';
	}

	/**
	 * Render the login + register prompt for guests.
	 *
	 * @since  1.1.0
	 */
	private function render_guest_prompt(): string {
		$current_url  = $this->current_url();
		$login_form   = wp_login_form( array(
			'echo'           => false,
			'redirect'       => $current_url,
			'form_id'        => wp_unique_id( 'intercessor-history-loginform-' ),
			'id_username'    => wp_unique_id( 'intercessor-history-login-' ),
			'id_password'    => wp_unique_id( 'intercessor-history-password-' ),
			'id_remember'    => wp_unique_id( 'intercessor-history-remember-' ),
			'id_submit'      => wp_unique_id( 'intercessor-history-submit-' ),
			'label_username' => esc_html__( 'Username or Email Address', 'intercessor' ),
			'label_password' => esc_html__( 'Password', 'intercessor' ),
			'label_remember' => esc_html__( 'Remember Me', 'intercessor' ),
			'label_log_in'   => esc_html__( 'Log In', 'intercessor' ),
			'remember'       => true,
		) );

		$register_url = add_query_arg(
			'redirect_to',
			rawurlencode( $current_url ),
			wp_registration_url()
		);

		ob_start();
		?>
		<section class="intercessor-guest-prompt wp-block-intercessor-prayer-history">

			<div class="intercessor-guest-prompt__intro">
				<h2 class="intercessor-guest-prompt__title">
					<?php esc_html_e( 'Sign in', 'intercessor' ); ?>
				</h2>
				<p class="intercessor-guest-prompt__message">
					<?php esc_html_e( 'View and manage your prayer requests.', 'intercessor' ); ?>
				</p>
			</div>

			<div class="intercessor-guest-prompt__login">
				<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_login_form returns escaped WP core markup.
				echo $login_form; ?>
			</div>

			<?php if ( get_option( 'users_can_register' ) ) : ?>
				<div class="intercessor-guest-prompt__register">
					<p>
						<a href="<?php echo esc_url( $register_url ); ?>"><?php esc_html_e( 'Create an account', 'intercessor' ); ?></a>
					</p>
				</div>
			<?php endif; ?>

		</section>
		<?php
		return ob_get_clean() ?: '';
	}

	/**
	 * Return the current frontend URL for login redirect.
	 */
	private function current_url(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] )
			? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';
		return home_url( $request_uri );
	}
}
