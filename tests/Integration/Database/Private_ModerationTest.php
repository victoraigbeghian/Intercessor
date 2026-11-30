<?php
/**
 * Integration tests for moderating private requests (1.2.0).
 *
 * @package Intercessor\Tests\Integration\Database
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Database;

use Intercessor\Database\Query\Prayer_Request_Query;
use WP_UnitTestCase;

/**
 * A request to be kept private (is_public = 0) waits as pending; approval
 * makes it private; only an explicit private -> approved publishes it.
 */
class Private_ModerationTest extends WP_UnitTestCase {

	private Prayer_Request_Query $query;

	protected function setUp(): void {
		parent::setUp();
		$this->query = new Prayer_Request_Query();
	}

	private function make( string $status, int $is_public ): int {
		return (int) $this->query->add_item(
			array(
				'requester_id' => 1,
				'subject'      => 'S',
				'content'      => 'C',
				'status'       => $status,
				'is_public'    => $is_public,
			)
		);
	}

	public function test_approving_a_keep_private_request_makes_it_private(): void {
		$id = $this->make( 'pending', 0 );

		$this->query->update_status( $id, 'approved' );

		$row = $this->query->get_item( $id );
		$this->assertSame( 'private', $row->status );
		$this->assertSame( 0, $row->is_public );
	}

	public function test_ordinary_request_is_approved_and_public(): void {
		$id = $this->make( 'pending', 1 );

		$this->query->update_status( $id, 'approved' );

		$this->assertSame( 'approved', $this->query->get_item( $id )->status );
	}

	public function test_private_to_pending_keeps_the_wish_and_reapproval_is_private(): void {
		$id = $this->make( 'private', 0 );

		$this->query->update_status( $id, 'pending' );
		$this->assertSame( 0, $this->query->get_item( $id )->is_public );

		$this->query->update_status( $id, 'approved' );
		$this->assertSame( 'private', $this->query->get_item( $id )->status );
	}

	public function test_explicit_private_to_approved_publishes(): void {
		$id = $this->make( 'private', 0 );

		$this->query->update_status( $id, 'approved' );

		$row = $this->query->get_item( $id );
		$this->assertSame( 'approved', $row->status );
		$this->assertSame( 1, $row->is_public );
	}

	public function test_bulk_approve_never_publishes_a_private_request(): void {
		$keep    = $this->make( 'pending', 0 );
		$plain   = $this->make( 'pending', 1 );
		$private = $this->make( 'private', 0 );

		$updated = $this->query->bulk_update_status( array( $keep, $plain, $private ), 'approved' );

		$this->assertSame( array( $keep, $plain ), $updated );
		$this->assertSame( 'private', $this->query->get_item( $keep )->status );
		$this->assertSame( 'approved', $this->query->get_item( $plain )->status );
		$this->assertSame( 'private', $this->query->get_item( $private )->status );
	}

	public function test_history_records_the_resolved_status(): void {
		global $wpdb;

		$id = $this->make( 'pending', 0 );
		$this->query->update_status( $id, 'approved' );

		$new_status = $wpdb->get_var(
			$wpdb->prepare( 'SELECT new_status FROM %i WHERE prayer_request_id = %d ORDER BY id DESC LIMIT 1', $wpdb->prefix . 'intercessor_prayer_history', $id )
		);
		$this->assertSame( 'private', $new_status );
	}
}
