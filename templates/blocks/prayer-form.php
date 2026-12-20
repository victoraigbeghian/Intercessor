<?php
/**
 * Front-end template: Prayer Form block.
 *
 * Variables provided by Prayer_Form_Block::render():
 *
 * @var bool   $show_anon           Whether to offer the "share without my name" option.
 * @var bool   $share_dropdown      Show the sharing choice as a dropdown instead of radio buttons (1.2.0).
 * @var string $submitLabel         Localised submit button label.
 * @var bool   $recaptchaEnabled    Whether reCAPTCHA is active for this form.
 * @var string $recaptchaWidgetHtml HTML for the v2 checkbox widget (may be empty).
 * @var string $recaptchaTokenInput HTML hidden input for v3 token (may be empty).
 *
 * @package Intercessor
 * @since   1.0.0
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables included via require, not true globals

declare(strict_types=1);

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;

// ── Account confirmation status notices ──────────────────────────────────────
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$account_status = isset( $_GET['intercessor_account'] ) ? sanitize_key( $_GET['intercessor_account'] ) : '';

// Pre-fill name and email for logged-in users.
$current_user  = wp_get_current_user();
$is_logged_in  = is_user_logged_in();
$first_name_value = $is_logged_in ? $current_user->first_name : '';
$last_name_value  = $is_logged_in ? $current_user->last_name  : '';
$email_value      = $is_logged_in ? $current_user->user_email  : '';

// Terms and privacy settings — correct keys matching Display_Page::get_schema().
$show_terms   = (bool) Settings::get( 'show_site_terms', false );
$terms_label  = (string) Settings::get( 'terms_label', '' );
$terms_url    = (string) Settings::get( 'terms_url', '' );
$show_privacy = (bool) Settings::get( 'show_privacy_policy', false );
$privacy_label = (string) Settings::get( 'privacy_label', '' );
$privacy_url  = (string) Settings::get( 'privacy_url', '' );
$show_private_option = (bool) Settings::get( 'allow_private_requests', false );
?>
<div class="intercessor-prayer-form wp-block-intercessor-prayer-form" data-intercessor-form>

	<?php if ( $account_status === 'confirmed' ) : ?>
		<div class="intercessor-alert intercessor-alert--success">
			<?php esc_html_e( 'Your email has been confirmed. To log in, set your password with the "Lost your password?" link on the login page.', 'intercessor' ); ?>
		</div>
	<?php elseif ( $account_status === 'expired' ) : ?>
		<div class="intercessor-alert intercessor-alert--error">
			<?php
			printf(
				/* translators: %s: lost-password URL */
				wp_kses( __( 'This confirmation link has expired. You can still activate your account: <a href="%s">set a password</a> using your email address.', 'intercessor' ), array( 'a' => array( 'href' => array() ) ) ),
				esc_url( wp_lostpassword_url() )
			);
			?>
		</div>
	<?php elseif ( $account_status === 'invalid' ) : ?>
		<div class="intercessor-alert intercessor-alert--error">
			<?php esc_html_e( 'This confirmation link is invalid. Please check your email or try again.', 'intercessor' ); ?>
		</div>
	<?php endif; ?>

	<div class="intercessor-form-messages" aria-live="polite"></div>

	<?php $form_id = wp_unique_id( 'intercessor-form-' ); ?>
	<form class="intercessor-form" method="post">

		<div class="intercessor-field-row">
			<div class="intercessor-field">
				<label for="<?php echo esc_attr( $form_id . '-first-name' ); ?>">
					<?php esc_html_e( 'First Name', 'intercessor' ); ?>
					<span aria-hidden="true">*</span>
				</label>
				<input type="text" id="<?php echo esc_attr( $form_id . '-first-name' ); ?>" name="first_name"
					   required autocomplete="given-name" maxlength="100"
					   value="<?php echo esc_attr( $first_name_value ); ?>"
					   <?php echo $is_logged_in ? 'readonly' : ''; ?>>
			</div>

			<div class="intercessor-field">
				<label for="<?php echo esc_attr( $form_id . '-last-name' ); ?>">
					<?php esc_html_e( 'Last Name', 'intercessor' ); ?>
				</label>
				<input type="text" id="<?php echo esc_attr( $form_id . '-last-name' ); ?>" name="last_name"
					   autocomplete="family-name" maxlength="100"
					   value="<?php echo esc_attr( $last_name_value ); ?>"
					   <?php echo $is_logged_in ? 'readonly' : ''; ?>>
			</div>
		</div>

		<div class="intercessor-field">
			<label for="<?php echo esc_attr( $form_id . '-email' ); ?>">
				<?php esc_html_e( 'Email Address', 'intercessor' ); ?>
				<span aria-hidden="true">*</span>
			</label>
			<input type="email" id="<?php echo esc_attr( $form_id . '-email' ); ?>" name="requester_email"
				   required autocomplete="email" maxlength="255"
				   value="<?php echo esc_attr( $email_value ); ?>"
				   <?php echo $is_logged_in ? 'readonly' : ''; ?>>
		</div>

		<div class="intercessor-field">
			<label for="<?php echo esc_attr( $form_id . '-subject' ); ?>">
				<?php esc_html_e( 'Subject', 'intercessor' ); ?>
				<span aria-hidden="true">*</span>
			</label>
			<input type="text" id="<?php echo esc_attr( $form_id . '-subject' ); ?>" name="subject"
				   required maxlength="255">
		</div>

		<?php if ( \Intercessor\Util\Prayer_Categories::enabled() ) : ?>
		<div class="intercessor-field">
			<label for="<?php echo esc_attr( $form_id . '-category' ); ?>">
				<?php esc_html_e( 'Category', 'intercessor' ); ?>
			</label>
			<div class="intercessor-form-select">
				<select id="<?php echo esc_attr( $form_id . '-category' ); ?>" name="category">
					<option value=""><?php esc_html_e( 'Choose a category (optional)', 'intercessor' ); ?></option>
					<?php foreach ( \Intercessor\Util\Prayer_Categories::all() as $cat_slug => $cat_label ) : ?>
						<option value="<?php echo esc_attr( $cat_slug ); ?>"><?php echo esc_html( $cat_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<?php endif; ?>

		<div class="intercessor-field">
			<label for="<?php echo esc_attr( $form_id . '-content' ); ?>">
				<?php esc_html_e( 'Prayer Request', 'intercessor' ); ?>
				<span aria-hidden="true">*</span>
			</label>
			<textarea id="<?php echo esc_attr( $form_id . '-content' ); ?>" name="content" rows="6" required></textarea>
		</div>

		<?php
		// Sharing choice (1.2.0): required, with no default, so a request is
		// published only when the requester chose that (GDPR Art. 9(2)(a)).
		// Options follow the anonymous / private settings; the block's
		// "Show anonymous option" attribute can hide the anonymous one, and
		// "Show as dropdown" shows a select instead of radio buttons.
		$share_options = \Intercessor\Util\Consent::share_options();
		if ( ! $show_anon ) {
			unset( $share_options[ \Intercessor\Util\Consent::SHARE_ANONYMOUS ] );
		}
		?>
		<?php if ( ! empty( $share_dropdown ) ) :
			$share_select_id = wp_unique_id( 'intercessor-share-' );
			?>
			<div class="intercessor-field intercessor-field--share intercessor-field--share-select">
				<label for="<?php echo esc_attr( $share_select_id ); ?>">
					<?php esc_html_e( 'How may we share your prayer request?', 'intercessor' ); ?>
					<span aria-hidden="true">*</span>
				</label>
				<div class="intercessor-form-select">
					<select id="<?php echo esc_attr( $share_select_id ); ?>" name="share" class="intercessor-input" required>
						<option value=""><?php esc_html_e( 'Please choose…', 'intercessor' ); ?></option>
						<?php foreach ( $share_options as $share_value => $share_label ) : ?>
							<option value="<?php echo esc_attr( $share_value ); ?>"><?php echo esc_html( $share_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
		<?php else : ?>
			<fieldset class="intercessor-field intercessor-field--share">
				<legend>
					<?php esc_html_e( 'How may we share your prayer request?', 'intercessor' ); ?>
					<span aria-hidden="true">*</span>
				</legend>
				<?php foreach ( $share_options as $share_value => $share_label ) : ?>
					<label class="intercessor-share-option">
						<input type="radio" name="share" value="<?php echo esc_attr( $share_value ); ?>" required>
						<?php echo esc_html( $share_label ); ?>
					</label>
				<?php endforeach; ?>
			</fieldset>
		<?php endif; ?>

		<?php
		/**
		 * "Create an account?" section — only for guests when enable_registration
		 * is on. The visibility of the username field is toggled by JS. No
		 * password is asked for here: it is chosen after the email address is
		 * confirmed (Registration_Handler::handle_confirmation()).
		 * The fieldset is always rendered when enableRegistration is true so
		 * it works without JS (fields shown by default, hidden progressively).
		 */
		$enable_registration = ! $is_logged_in && (bool) \Intercessor\Admin\Settings::get( 'enable_registration', false );
		$generate_username   = (bool) \Intercessor\Admin\Settings::get( 'generate_username', false );
		$need_username       = ! $generate_username;
		?>

		<?php if ( $enable_registration ) : ?>
		<div class="intercessor-field intercessor-field--checkbox intercessor-field--register-toggle">
			<label>
				<input type="checkbox" name="create_account" value="1"
				       id="<?php echo esc_attr( $form_id . '-create-account' ); ?>"
				       aria-controls="<?php echo esc_attr( $form_id . '-register-fields' ); ?>"
				       aria-expanded="false">
				<?php esc_html_e( 'Create an account?', 'intercessor' ); ?>
			</label>
		</div>

		<div id="<?php echo esc_attr( $form_id . '-register-fields' ); ?>" data-intercessor-register-fields
		     class="intercessor-register-fields"
		     aria-hidden="true"
		     hidden>

			<?php if ( $need_username ) : ?>
			<div class="intercessor-field">
				<label for="<?php echo esc_attr( $form_id . '-username' ); ?>">
					<?php esc_html_e( 'Username', 'intercessor' ); ?>
					<span aria-hidden="true">*</span>
				</label>
				<input type="text" id="<?php echo esc_attr( $form_id . '-username' ); ?>" name="username"
				       autocomplete="username" maxlength="60"
				       placeholder="<?php esc_attr_e( 'Choose a username', 'intercessor' ); ?>">
			</div>
			<?php endif; ?>

			<p class="intercessor-register-hint">
				<span class="dashicons dashicons-info" aria-hidden="true"></span>
				<?php esc_html_e( 'After submitting, we will email you a link to confirm your address and choose your password.', 'intercessor' ); ?>
			</p>

		</div><!-- #intercessor-register-fields -->
		<?php endif; ?>

		<?php
		// Agreements (1.2.0): wording comes from Consent so the record stored
		// with the request matches what was shown; `required` follows the
		// "Require Acceptance of Terms" setting, which the server enforces too.
		$agreement_required = \Intercessor\Util\Consent::agreements_required() ? ' required' : '';
		?>
		<?php if ( $show_terms ) :
			$terms = \Intercessor\Util\Consent::terms_text();
			?>
		<div class="intercessor-field intercessor-field--checkbox">
			<label>
				<input type="checkbox" name="accept_terms" value="1"<?php echo $agreement_required; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>>
				<?php echo wp_kses_post( $terms['text'] ); ?>
				<?php if ( $terms['url'] !== '' ) : ?>
					<a href="<?php echo esc_url( $terms['url'] ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Read Terms', 'intercessor' ); ?>
					</a>
				<?php endif; ?>
			</label>
		</div>
		<?php endif; ?>

		<?php if ( $show_privacy ) :
			$privacy = \Intercessor\Util\Consent::privacy_text();
			?>
		<div class="intercessor-field intercessor-field--checkbox">
			<label>
				<input type="checkbox" name="accept_privacy" value="1"<?php echo $agreement_required; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>>
				<?php echo wp_kses_post( $privacy['text'] ); ?>
				<?php if ( $privacy['url'] !== '' ) : ?>
					<a href="<?php echo esc_url( $privacy['url'] ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Read Privacy Policy', 'intercessor' ); ?>
					</a>
				<?php endif; ?>
			</label>
		</div>
		<?php endif; ?>

		<?php
		// reCAPTCHA — only shown to guests; logged-in users are already verified.
		// Recaptcha::widget_html() / token_input_html() produce plugin-controlled
		// HTML with all dynamic values escaped — safe to output directly.
		if ( ! $is_logged_in ) :
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $recaptchaWidgetHtml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped HTML returned by Recaptcha::widget_html()
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $recaptchaTokenInput; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped HTML returned by Recaptcha::token_input_html()
		endif;
		?>

		<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'intercessor_submit' ) ); ?>">
		<input type="hidden" name="source_url" value="<?php echo esc_url( home_url( add_query_arg( array() ) ) ); ?>">

		<div class="intercessor-field">
			<button type="submit" class="intercessor-submit wp-element-button" disabled>
				<?php echo esc_html( $submitLabel ); ?>
			</button>
		</div>

	</form>
	<noscript><p><?php esc_html_e( 'Submitting a prayer request requires JavaScript. Enable it and reload the page.', 'intercessor' ); ?></p></noscript>

</div>
