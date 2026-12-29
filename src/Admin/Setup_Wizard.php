<?php
/**
 * First-run page setup for a prayer ministry.
 *
 * @package Intercessor
 */

declare(strict_types=1);
namespace Intercessor\Admin;

use Intercessor\Block\Block_Patterns;
use Intercessor\Database\Advisory_Lock;

defined( 'ABSPATH' ) || exit;

final class Setup_Wizard {
	public const STATE_OPTION = 'intercessor_setup_state';
	private const REDIRECT = 'intercessor_activation_redirect';

	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
		add_action( 'admin_post_intercessor_setup_run', array( $this, 'handle_run' ) );
		add_action( 'admin_post_intercessor_setup_test_email', array( $this, 'handle_test_email' ) );
	}

	public static function on_activate(): void {
		// Existing sites can open setup manually from the dashboard.
		if ( ! get_option( self::STATE_OPTION )
			&& ! get_option( 'intercessor_version' )
			&& false === get_option( 'intercessor_settings', false ) ) {
			update_option( self::STATE_OPTION, 'pending' );
			set_transient( self::REDIRECT, 1, MINUTE_IN_SECONDS );
		}
	}

	public static function can_run(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'publish_pages' );
	}

	public function maybe_redirect(): void {
		if ( ! self::can_run() || is_network_admin() || wp_doing_ajax() || wp_doing_cron()
			|| ( defined( 'WP_CLI' ) && WP_CLI ) || 'get' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing; nothing is changed.
			|| 'plugins.php' !== ( $GLOBALS['pagenow'] ?? '' ) || ! isset( $_GET['activate'] )
			|| ! get_transient( self::REDIRECT ) ) {
			return;
		}
		delete_transient( self::REDIRECT );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function url(): string {
		return admin_url( 'admin.php?page=intercessor&setup=1' );
	}

	/** @return array<string, array{title: string, block: string, required: bool}> */
	private static function pages(): array {
		return array(
			'submit' => array( 'title' => __( 'Submit a Prayer Request', 'intercessor' ), 'block' => 'intercessor/prayer-form', 'required' => true ),
			'wall' => array( 'title' => __( 'Prayer Wall', 'intercessor' ), 'block' => 'intercessor/prayer-wall', 'required' => true ),
			'history' => array( 'title' => __( 'Prayer Dashboard', 'intercessor' ), 'block' => 'intercessor/prayer-history', 'required' => true ),
			'team' => array( 'title' => __( 'Prayer Team', 'intercessor' ), 'block' => 'intercessor/prayer-team', 'required' => false ),
		);
	}

	private static function find_page( string $block ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off lookup of existing pages by block markup; results must be current.
		$page_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish'
				 AND post_password = '' AND post_content LIKE %s ORDER BY ID",
				'%' . $wpdb->esc_like( '<!-- wp:' . $block ) . '%'
			)
		);
		foreach ( $page_ids as $id ) {
			$post = get_post( (int) $id );
			if ( $post && self::has_page_block( parse_blocks( $post->post_content ), $block ) ) {
				return (int) $id;
			}
		}
		return 0;
	}

	private static function has_page_block( array $blocks, string $name ): bool {
		foreach ( $blocks as $block ) {
			if ( $name === $block['blockName']
				&& ( 'intercessor/prayer-wall' !== $name || empty( $block['attrs']['answeredOnly'] ) ) ) {
				return true;
			}
			if ( self::has_page_block( $block['innerBlocks'], $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reuse existing public pages and provision the selected additions.
	 *
	 * @param string[] $selected Selected page keys.
	 * @return array<string, int>|null Page IDs (zero means failed), or null when another setup holds the lock.
	 */
	public static function provision_pages( array $selected ): ?array {
		return Advisory_Lock::run(
			'setup-pages',
			2,
			static function () use ( $selected ): array {
				$result = array();
				foreach ( self::pages() as $key => $page ) {
					if ( ! $page['required'] && ! in_array( $key, $selected, true ) ) {
						continue;
					}
					$id = self::find_page( $page['block'] );
					if ( ! $id ) {
						$id = wp_insert_post(
							wp_slash(
								array(
									'post_type' => 'page',
									'post_status' => 'publish',
									'post_title' => $page['title'],
									'post_content' => Block_Patterns::page_content( $key ),
								)
							),
							true
						);
					}
					$result[ $key ] = is_wp_error( $id ) ? 0 : (int) $id;
				}
				if ( ! in_array( 0, $result, true ) ) {
					update_option( self::STATE_OPTION, 'completed' );
				}
				return $result;
			}
		);
	}

	private static function guard( string $action ): void {
		if ( 'post' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) || ! self::can_run() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'intercessor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action, '_' . $action . '_nonce' );
	}

	public function handle_run(): void {
		self::guard( 'intercessor_setup_run' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- self::guard() runs check_admin_referer() above.
		$selected = isset( $_POST['pages'] ) && is_array( $_POST['pages'] )
			? array_map( 'sanitize_key', (array) wp_unslash( $_POST['pages'] ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$result = self::provision_pages( $selected );
		set_transient( 'intercessor_setup_result_' . get_current_user_id(), $result ?? array(), 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url() );
		exit;
	}

	public function handle_test_email(): void {
		self::guard( 'intercessor_setup_test_email' );
		$recipient = (string) Settings::get( 'admin_email', '' );
		if ( ! is_email( $recipient ) ) {
			$recipient = (string) get_option( 'admin_email' );
		}
		$sent = is_email( $recipient ) && wp_mail(
			$recipient,
			__( 'Intercessor test email', 'intercessor' ),
			__( 'This is a test of your prayer ministry’s email delivery.', 'intercessor' )
		);
		set_transient( 'intercessor_setup_mail_' . get_current_user_id(), $sent ? 'sent' : 'failed', MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function render_screen(): void {
		if ( ! self::can_run() ) {
			return;
		}
		$uid = get_current_user_id();
		$result = get_transient( 'intercessor_setup_result_' . $uid );
		$mail = get_transient( 'intercessor_setup_mail_' . $uid );
		delete_transient( 'intercessor_setup_mail_' . $uid );
		$pages = self::pages();
		?>
		<div class="wrap intercessor-setup">
			<h1><?php esc_html_e( 'Set up your prayer ministry', 'intercessor' ); ?></h1>
			<?php if ( array() === $result ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Another setup is running. Please try again in a moment.', 'intercessor' ); ?></p></div>
			<?php elseif ( is_array( $result ) ) : ?>
				<h2><?php esc_html_e( 'Your ministry pages', 'intercessor' ); ?></h2>
				<ul class="ul-disc">
					<?php foreach ( $result as $key => $id ) : ?>
						<?php if ( $id ) : ?>
							<li><a href="<?php echo esc_url( (string) get_permalink( $id ) ); ?>"><?php echo esc_html( get_the_title( $id ) ); ?></a></li>
						<?php else : ?>
							<li>
								<?php
								/* translators: %s: title of the page that could not be created. */
								printf( esc_html__( 'Could not create %s. Try setup again.', 'intercessor' ), esc_html( $pages[ $key ]['title'] ) );
								?>
							</li>
						<?php endif; ?>
					<?php endforeach; ?>
				</ul>
				<p><?php esc_html_e( 'Add the request form and Prayer Wall to your site navigation so your congregation can find them.', 'intercessor' ); ?></p>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Create ministry pages', 'intercessor' ); ?></h2>
			<p><?php esc_html_e( 'Setup publishes the request form, Prayer Wall, and Prayer Dashboard for signed-in users and receipt codes. It reuses existing published pages and keeps your current settings.', 'intercessor' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="intercessor_setup_run" />
				<?php wp_nonce_field( 'intercessor_setup_run', '_intercessor_setup_run_nonce', false ); ?>
				<fieldset>
					<legend><?php esc_html_e( 'Optional pages', 'intercessor' ); ?></legend>
					<?php foreach ( $pages as $key => $page ) : ?>
						<?php if ( ! $page['required'] ) : ?>
							<p><label><input type="checkbox" name="pages[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( ! empty( $result[ $key ] ) ); ?> /> <?php echo esc_html( $page['title'] ); ?></label></p>
						<?php endif; ?>
					<?php endforeach; ?>
				</fieldset>
				<?php submit_button( __( 'Create ministry pages', 'intercessor' ), 'primary', 'intercessor_setup_create' ); ?>
			</form>
			<h2><?php esc_html_e( 'Check email delivery', 'intercessor' ); ?></h2>
			<p><?php esc_html_e( 'The test uses the notification address in Intercessor settings or the site administrator address.', 'intercessor' ); ?></p>
			<?php if ( 'sent' === $mail ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'WordPress accepted the test email. Check the recipient’s inbox and spam folder.', 'intercessor' ); ?></p></div>
			<?php elseif ( 'failed' === $mail ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'WordPress could not send the test email. Check the notification address and mail configuration.', 'intercessor' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="intercessor_setup_test_email" />
				<?php wp_nonce_field( 'intercessor_setup_test_email', '_intercessor_setup_test_email_nonce', false ); ?>
				<?php submit_button( __( 'Send test email', 'intercessor' ), 'secondary', 'intercessor_setup_send_test' ); ?>
			</form>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=intercessor-settings' ) ); ?>"><?php esc_html_e( 'Review moderation, privacy, and notification settings', 'intercessor' ); ?></a></p>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=intercessor' ) ); ?>"><?php esc_html_e( 'Back to Intercessor dashboard', 'intercessor' ); ?></a></p>
		</div>
		<?php
	}
}
