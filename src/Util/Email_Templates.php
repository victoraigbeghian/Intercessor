<?php
/**
 * Plain-text customization for core prayer emails.
 *
 * @package Intercessor
 */

declare(strict_types=1);

namespace Intercessor\Util;

use Intercessor\Admin\Settings;

defined( 'ABSPATH' ) || exit;

final class Email_Templates {
	private static function types(): array {
		return array(
			'admin_new_request' => __( 'New request alert', 'intercessor' ),
			'admin_praise_report' => __( 'Testimony review alert', 'intercessor' ),
			'requester_received' => __( 'Requester confirmation', 'intercessor' ),
			'requester_status_change' => __( 'Requester status update', 'intercessor' ),
			'requester_new_code' => __( 'Replacement receipt code', 'intercessor' ),
		);
	}

	/**
	 * Customize the message using non-content tokens. Credentials and required
	 * links are added by the caller outside the editable text.
	 *
	 * @return array{string, string} Subject and message.
	 */
	public static function customize( string $type, string $subject, string $body, int $request_id, string $status = '' ): array {
		$tokens = array(
			'{site_name}' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'{request_id}' => (string) $request_id,
		);
		if ( 'requester_status_change' === $type ) {
			$tokens['{status}'] = $status;
		}
		$custom_subject = sanitize_text_field( (string) Settings::get( "tpl_{$type}_subject", '' ) );
		$custom_body = sanitize_textarea_field( (string) Settings::get( "tpl_{$type}_body", '' ) );
		return array(
			'' === $custom_subject ? $subject : sanitize_text_field( strtr( $custom_subject, $tokens ) ),
			'' === $custom_body ? $body : strtr( $custom_body, $tokens ),
		);
	}

	public static function schema_section(): array {
		$fields = array();
		foreach ( self::types() as $key => $label ) {
			$help = 'requester_status_change' === $key
				? __( 'Available placeholders: {site_name}, {request_id}, {status}.', 'intercessor' )
				: __( 'Available placeholders: {site_name}, {request_id}.', 'intercessor' );
			$fields[] = array(
				'id' => "tpl_{$key}_subject",
				/* translators: %s: notification type. */
				'label' => sprintf( __( '%s — subject', 'intercessor' ), $label ),
				'type' => 'text',
				'desc' => $help,
			);
			$fields[] = array(
				'id' => "tpl_{$key}_body",
				/* translators: %s: notification type. */
				'label' => sprintf( __( '%s — message', 'intercessor' ), $label ),
				'type' => 'textarea',
				'desc' => __( 'Plain text. Leave blank to use the standard message. Receipt codes and essential links are added automatically.', 'intercessor' ),
			);
		}
		$fields[] = array(
			'id' => 'intercessor_email_preview',
			'label' => __( 'Preview saved templates', 'intercessor' ),
			'type' => 'email_preview',
		);
		return array( 'title' => __( 'Email Templates', 'intercessor' ), 'fields' => $fields );
	}

	public static function render_preview(): void {
		foreach ( self::types() as $key => $label ) {
			$default = __( 'Standard text', 'intercessor' );
			[ $subject, $body ] = self::customize( $key, $default, $default, 123, Request_Self_Service::status_label( 'approved' ) );
			printf(
				'<details><summary>%1$s</summary><p><strong>%2$s</strong></p><p>%3$s</p></details>',
				esc_html( $label ),
				esc_html( $subject ),
				nl2br( esc_html( $body ) )
			);
		}
	}
}
