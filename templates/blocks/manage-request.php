<?php
/**
 * Template: Manage My Request block.
 *
 * Rendered by Manage_Request_Block::render(). The form works only with
 * JavaScript (assets/js/public/manage-request.js); the code is never sent
 * in a URL.
 *
 * @package Intercessor
 * @since   1.2.0
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables.

defined( 'ABSPATH' ) || exit;
$receipt_input_id = wp_unique_id( 'intercessor-receipt-code-' );
?>
<div class="intercessor-manage-request wp-block-intercessor-manage-request" data-intercessor-manage>

	<form class="intercessor-manage-request__lookup" method="post">
		<p class="intercessor-manage-request__intro">
			<?php esc_html_e( 'Enter the receipt code you were given when you submitted your prayer request. You can then see its status, change it, mark it as answered and share a praise report, or withdraw it.', 'intercessor' ); ?>
		</p>
		<div class="intercessor-field">
			<label for="<?php echo esc_attr( $receipt_input_id ); ?>"><?php esc_html_e( 'Receipt code', 'intercessor' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $receipt_input_id ); ?>" name="code"
			       autocomplete="off" autocapitalize="off" spellcheck="false"
			       placeholder="IR-1234-…" required>
		</div>
		<button type="submit" class="intercessor-submit" disabled><?php esc_html_e( 'Find my request', 'intercessor' ); ?></button>
	</form>

	<div class="intercessor-manage-request__messages" aria-live="polite"></div>
	<div class="intercessor-manage-request__result"></div>

	<noscript>
		<p class="intercessor-alert intercessor-alert--error"><?php esc_html_e( 'Managing a request needs JavaScript. Please enable it and reload the page.', 'intercessor' ); ?></p>
	</noscript>
</div>
