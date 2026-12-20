<?php
/**
 * Integration tests for Intercessor\Util\Rate_Limiter.
 *
 * @package Intercessor\Tests\Integration\Util
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Util;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Util\Rate_Limiter;
use WP_UnitTestCase;

/**
 * Tests rate limiting against real DB rows and real settings storage.
 */
class Rate_LimiterTest extends WP_UnitTestCase {

	/** @var Requester_Query */
	private Requester_Query $requester_query;

	/** @var Prayer_Request_Query */
	private Prayer_Request_Query $prayer_query;

	protected function setUp(): void {
		parent::setUp();
		$this->requester_query = new Requester_Query();
		$this->prayer_query    = new Prayer_Request_Query();
	}

	// -------------------------------------------------------------------------
	// is_allowed() — disabled (limit = 0)
	// -------------------------------------------------------------------------

	public function test_is_allowed_returns_true_when_limit_is_zero(): void {
		update_option( 'intercessor_settings', [ 'max_requests_per_day' => 0 ] );
		$this->assertTrue( Rate_Limiter::is_allowed( 'any@example.com' ) );
	}

	// -------------------------------------------------------------------------
	// is_allowed() — new requester
	// -------------------------------------------------------------------------

	public function test_is_allowed_returns_true_for_unknown_email(): void {
		update_option( 'intercessor_settings', [ 'max_requests_per_day' => 3 ] );
		$this->assertTrue( Rate_Limiter::is_allowed( 'brandnew@example.com' ) );
	}

	// -------------------------------------------------------------------------
	// is_allowed() — below limit
	// -------------------------------------------------------------------------

	public function test_is_allowed_returns_true_below_limit(): void {
		update_option( 'intercessor_settings', [ 'max_requests_per_day' => 3 ] );

		$email        = 'below@example.com';
		$requester_id = $this->requester_query->find_or_create( $email, 'Below User' );

		// Insert 2 requests (below limit of 3).
		$this->prayer_query->add_item( [
			'requester_id' => $requester_id,
			'subject'      => 'Request 1',
			'content'      => 'Content.',
			'status'       => 'pending',
			'is_public'    => 1,
		] );
		$this->prayer_query->add_item( [
			'requester_id' => $requester_id,
			'subject'      => 'Request 2',
			'content'      => 'Content.',
			'status'       => 'pending',
			'is_public'    => 1,
		] );

		$this->assertTrue( Rate_Limiter::is_allowed( $email ) );
	}

	// -------------------------------------------------------------------------
	// is_allowed() — at/over limit
	// -------------------------------------------------------------------------

	public function test_is_allowed_returns_false_at_limit(): void {
		update_option( 'intercessor_settings', [ 'max_requests_per_day' => 2 ] );

		$email        = 'atlimit@example.com';
		$requester_id = $this->requester_query->find_or_create( $email, 'At Limit User' );

		// Insert exactly 2 requests (equals limit of 2).
		for ( $i = 0; $i < 2; $i++ ) {
			$this->prayer_query->add_item( [
				'requester_id' => $requester_id,
				'subject'      => "Request {$i}",
				'content'      => 'Content.',
				'status'       => 'pending',
				'is_public'    => 1,
			] );
		}

		$this->assertFalse( Rate_Limiter::is_allowed( $email ) );
	}

	public function test_guest_and_account_history_share_the_email_submission_limit(): void {
		$email = 'limit@example.org';
		$user = self::factory()->user->create( array( 'user_email' => $email ) );
		$guest = $this->requester_query->add_item( array( 'email' => $email ) );
		$account = $this->requester_query->add_item( array( 'email' => $email, 'wp_user_id' => $user ) );
		$this->prayer_query->add_item( array( 'requester_id' => $guest, 'subject' => 'Guest fixture' ) );
		$this->prayer_query->add_item( array( 'requester_id' => $account, 'subject' => 'Account fixture' ) );

		update_option( 'intercessor_settings', array( 'max_requests_per_day' => 2 ) );
		$this->assertFalse( Rate_Limiter::is_allowed( strtoupper( $email ) ) );
		$this->assertTrue( $this->requester_query->has_duplicate_subject( $email, 'Account fixture' ) );
	}

	// -------------------------------------------------------------------------
	// get_limit()
	// -------------------------------------------------------------------------

	public function test_get_limit_returns_configured_value(): void {
		update_option( 'intercessor_settings', [ 'max_requests_per_day' => 5 ] );
		$this->assertSame( 5, Rate_Limiter::get_limit() );
	}

	public function test_get_limit_returns_default_when_not_set(): void {
		delete_option( 'intercessor_settings' );
		$this->assertSame( 3, Rate_Limiter::get_limit() );
	}
}
