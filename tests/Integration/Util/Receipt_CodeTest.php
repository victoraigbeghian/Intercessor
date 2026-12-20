<?php
/**
 * Integration tests for receipt codes (1.2.0).
 *
 * @package Intercessor\Tests\Integration\Util
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Util;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Util\Receipt_Code;
use WP_UnitTestCase;

/**
 * Issue, verify, expire and revoke codes against the prayer_requests table.
 */
class Receipt_CodeTest extends WP_UnitTestCase {

	private Prayer_Request_Query $query;

	private int $request_id;

	protected function setUp(): void {
		parent::setUp();

		$this->query = new Prayer_Request_Query();

		$requester_id     = (int) ( new Requester_Query() )->add_item( array( 'first_name' => 'Ann', 'email' => 'ann@example.org' ) );
		$this->request_id = (int) $this->query->add_item(
			array(
				'requester_id' => $requester_id,
				'subject'      => 'Job',
				'content'      => 'Please pray.',
				'status'       => 'pending',
			)
		);
	}

	public function test_table_has_receipt_columns(): void {
		global $wpdb;

		$columns = $wpdb->get_col( 'SHOW COLUMNS FROM ' . $wpdb->prefix . 'intercessor_prayer_requests' );

		$this->assertContains( 'receipt_hash', $columns );
		$this->assertContains( 'receipt_failures', $columns );
		$this->assertContains( 'receipt_locked_until', $columns );
		$this->assertContains( 'receipt_expires_at', $columns );
	}

	public function test_issue_stores_only_a_hash_and_verify_finds_the_request(): void {
		$code = Receipt_Code::issue( $this->request_id );

		$this->assertMatchesRegularExpression( '/^IR-' . $this->request_id . '-[A-Za-z0-9_-]{22}$/', $code );

		$row = $this->query->get_item( $this->request_id );
		$this->assertSame( 64, strlen( $row->receipt_hash ) );
		$this->assertStringNotContainsString( substr( $code, -22 ), $row->receipt_hash );

		$this->assertSame( $this->request_id, Receipt_Code::verify( $code )->id );
	}

	public function test_wrong_code_is_refused_without_writing_to_the_request(): void {
		Receipt_Code::issue( $this->request_id );
		$before = $this->query->get_item( $this->request_id )->date_modified;

		$this->assertNull( Receipt_Code::verify( 'IR-' . $this->request_id . '-' . str_repeat( 'A', 22 ) ) );

		$row = $this->query->get_item( $this->request_id );
		$this->assertSame( 0, $row->receipt_failures );
		$this->assertSame( $before, $row->date_modified );
	}

	public function test_invalid_attempts_do_not_lock_the_request(): void {
		$code  = Receipt_Code::issue( $this->request_id );
		$wrong = 'IR-' . $this->request_id . '-' . str_repeat( 'B', 22 );

		for ( $i = 0; $i < 10; $i++ ) {
			$this->assertNull( Receipt_Code::verify( $wrong ) );
		}

		$this->assertSame( 0, $this->query->get_item( $this->request_id )->receipt_locked_until );
		$this->assertSame( $this->request_id, Receipt_Code::verify( $code )->id );
	}

	public function test_expired_codes_are_refused_and_legacy_codes_keep_working(): void {
		$code = Receipt_Code::issue( $this->request_id );
		$this->assertGreaterThan( time(), $this->query->get_item( $this->request_id )->receipt_expires_at );

		$this->query->update_item( $this->request_id, array( 'receipt_expires_at' => time() - 1 ) );
		$this->assertNull( Receipt_Code::verify( $code ) );

		$this->query->update_item( $this->request_id, array( 'receipt_expires_at' => 0 ) );
		$this->assertSame( $this->request_id, Receipt_Code::verify( $code )->id );
	}

	public function test_a_stale_option_read_cannot_replace_the_persisted_receipt_key(): void {
		$persisted = str_repeat( 'a', 64 );
		update_option( Receipt_Code::KEY_OPTION, $persisted, false );
		$option_filter = 'pre_option_' . Receipt_Code::KEY_OPTION;
		add_filter( $option_filter, '__return_empty_string' );
		try {
			$code = Receipt_Code::issue( $this->request_id );
		} finally {
			remove_filter( $option_filter, '__return_empty_string' );
		}

		$this->assertSame( $persisted, get_option( Receipt_Code::KEY_OPTION ) );
		$this->assertSame( $this->request_id, Receipt_Code::verify( $code )->id );
	}

	public function test_revoke_and_reissue(): void {
		$old = Receipt_Code::issue( $this->request_id );
		$new = Receipt_Code::issue( $this->request_id );

		$this->assertNull( Receipt_Code::verify( $old ), 'Reissuing invalidates the old code.' );
		$this->assertNotNull( Receipt_Code::verify( $new ) );

		Receipt_Code::revoke( $this->request_id );
		$this->assertNull( Receipt_Code::verify( $new ) );
	}
}
