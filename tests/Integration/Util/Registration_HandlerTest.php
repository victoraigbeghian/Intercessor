<?php
/**
 * Integration coverage for email-confirmation token persistence.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Util;

use Intercessor\Util\Registration_Handler;
use WP_UnitTestCase;

final class Registration_HandlerTest extends WP_UnitTestCase {

	public function test_confirmation_email_contains_a_single_use_token_stored_as_a_digest(): void {
		update_option( 'intercessor_settings', array( 'enable_registration' => '1', 'generate_username' => '1' ) );
		$messages = array();
		$capture = static function ( $result, array $mail ) use ( &$messages ): bool {
			$messages[] = $mail['message'];
			return true;
		};
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			Registration_Handler::maybe_create_account( 'confirm@example.org', 'Sam', 'Tester', array( 'create_account' => '1' ) );
			$user_id = (int) email_exists( 'confirm@example.org' );
			$this->assertGreaterThan( 0, $user_id );
			$this->assertTrue( Registration_Handler::is_pending( $user_id ) );
			$this->assertSame( 1, preg_match( '/intercessor_confirm_email=([a-f0-9]{64})/', implode( "\n", $messages ), $matches ) );
			$first = $matches[1];
			$this->assertSame( 'sha256:' . hash( 'sha256', $first ), get_user_meta( $user_id, Registration_Handler::META_TOKEN, true ) );

			Registration_Handler::resend_confirmation( $user_id, 'confirm@example.org', 'Sam' );
			$this->assertSame( 1, preg_match( '/intercessor_confirm_email=([a-f0-9]{64})/', end( $messages ), $matches ) );
			$second = $matches[1];
			$this->assertSame( 'sha256:' . hash( 'sha256', $second ), get_user_meta( $user_id, Registration_Handler::META_TOKEN, true ) );
			$this->assertSame( 'invalid', Registration_Handler::consume_confirmation( $first )['status'] );
			$this->assertSame( $user_id, Registration_Handler::consume_confirmation( $second )['user_id'] );
			$this->assertSame( 'invalid', Registration_Handler::consume_confirmation( $second )['status'] );
			$this->assertFalse( Registration_Handler::is_pending( $user_id ) );
		} finally {
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}
	}

	public function test_legacy_confirmation_still_works_and_expired_tokens_get_removed(): void {
		$id = self::factory()->user->create();
		$token = str_repeat( 'b', 64 );
		update_user_meta( $id, Registration_Handler::META_PENDING, '1' );
		update_user_meta( $id, Registration_Handler::META_TOKEN, $token );
		update_user_meta( $id, Registration_Handler::META_EXPIRY, (string) ( time() + HOUR_IN_SECONDS ) );
		$this->assertSame( 'confirmed', Registration_Handler::consume_confirmation( $token )['status'] );

		update_user_meta( $id, Registration_Handler::META_PENDING, '1' );
		update_user_meta( $id, Registration_Handler::META_TOKEN, 'sha256:' . hash( 'sha256', $token ) );
		update_user_meta( $id, Registration_Handler::META_EXPIRY, (string) ( time() - 1 ) );
		$this->assertSame( 'expired', Registration_Handler::consume_confirmation( $token )['status'] );
		$this->assertTrue( Registration_Handler::is_pending( $id ) );
		$this->assertSame( '', get_user_meta( $id, Registration_Handler::META_TOKEN, true ) );
	}
}
