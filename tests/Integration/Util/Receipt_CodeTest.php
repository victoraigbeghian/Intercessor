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
 * Issue, verify, lock and revoke codes against the real prayer_requests table.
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
	}

	public function test_issue_stores_only_a_hash_and_verify_finds_the_request(): void {
		$code = Receipt_Code::issue( $this->request_id );

		$this->assertMatchesRegularExpression( '/^IR-' . $this->request_id . '-[A-Za-z0-9_-]{22}$/', $code );

		$row = $this->query->get_item( $this->request_id );
		$this->assertSame( 64, strlen( $row->receipt_hash ) );
		$this->assertStringNotContainsString( substr( $code, -22 ), $row->receipt_hash );

		$this->assertSame( $this->request_id, Receipt_Code::verify( $code )->id );
	}

	public function test_wrong_code_is_refused_and_counted_without_touching_date_modified(): void {
		Receipt_Code::issue( $this->request_id );
		$before = $this->query->get_item( $this->request_id )->date_modified;

		$this->assertNull( Receipt_Code::verify( 'IR-' . $this->request_id . '-' . str_repeat( 'A', 22 ) ) );

		$row = $this->query->get_item( $this->request_id );
		$this->assertSame( 1, $row->receipt_failures );
		$this->assertSame( $before, $row->date_modified );
	}

	public function test_ten_wrong_codes_lock_the_request(): void {
		$code  = Receipt_Code::issue( $this->request_id );
		$wrong = 'IR-' . $this->request_id . '-' . str_repeat( 'B', 22 );

		for ( $i = 0; $i < Receipt_Code::MAX_FAILURES; $i++ ) {
			Receipt_Code::verify( $wrong );
		}

		$this->assertGreaterThan( time(), $this->query->get_item( $this->request_id )->receipt_locked_until );
		$this->assertNull( Receipt_Code::verify( $code ), 'A locked request refuses even the right code.' );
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
