<?php
/**
 * Integration tests for Intercessor\Database\Query\Requester_Query.
 *
 * @package Intercessor\Tests\Integration\Database
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Database;

use Intercessor\Database\Query\Requester_Query;
use Intercessor\Database\Row\Requester;
use WP_UnitTestCase;

class Requester_QueryTest extends WP_UnitTestCase {

	/** @var Requester_Query */
	private Requester_Query $query;

	protected function setUp(): void {
		parent::setUp();
		$this->query = new Requester_Query();
	}

	// -------------------------------------------------------------------------
	// add_item / get_item
	// -------------------------------------------------------------------------

	public function test_add_and_get_item_roundtrip(): void {
		$id   = (int) $this->query->add_item( [
			'name'  => 'Alice Smith',
			'email' => 'alice@example.com',
		] );
		$item = $this->query->get_item( $id );

		$this->assertInstanceOf( Requester::class, $item );
		$this->assertSame( 'Alice Smith',         $item->name );
		$this->assertSame( 'alice@example.com',   $item->email );
	}

	// -------------------------------------------------------------------------
	// find_or_create()
	// -------------------------------------------------------------------------

	public function test_find_or_create_creates_new_requester(): void {
		$id = $this->query->find_or_create( 'new@example.com', 'New User' );
		$this->assertGreaterThan( 0, $id );

		$item = $this->query->get_item( $id );
		$this->assertSame( 'new@example.com', $item->email );
	}

	public function test_find_or_create_returns_existing_id_for_known_email(): void {
		$first  = $this->query->find_or_create( 'same@example.com', 'First Name' );
		$second = $this->query->find_or_create( 'same@example.com', 'Different Name' );

		$this->assertSame( $first, $second );
	}

	public function test_find_or_create_does_not_create_duplicate(): void {
		$this->query->find_or_create( 'unique@example.com', 'User A' );
		$this->query->find_or_create( 'unique@example.com', 'User B' );

		$items = $this->query->get_items( [ 'email' => 'unique@example.com' ] );
		$this->assertCount( 1, $items );
	}

	public function test_delegated_submission_cannot_link_the_actor_to_another_email(): void {
		$actor = self::factory()->user->create( array( 'role' => 'administrator', 'user_email' => 'actor@example.org' ) );
		wp_set_current_user( $actor );
		$other = $this->query->find_or_create( 'other@example.org', 'Other' );
		$own   = $this->query->find_or_create( 'ACTOR@example.org', 'Actor' );

		$this->assertSame( 0, $this->query->get_item( $other )->wp_user_id );
		$this->assertSame( $actor, $this->query->get_item( $own )->wp_user_id );
		$this->assertFalse( $this->query->link_to_user( 'other@example.org', $actor ) );
	}

	public function test_database_rejects_duplicate_guest_and_account_keys(): void {
		global $wpdb;

		$guest = $this->query->find_or_create( 'Mailbox@example.org', 'Guest' );
		$this->assertSame( $guest, $this->query->find_or_create( ' mailbox@example.org ', 'Alternate' ) );
		$account = self::factory()->user->create( array( 'user_email' => 'mailbox@example.org' ) );
		$linked = $this->query->add_item( array( 'email' => 'mailbox@example.org', 'wp_user_id' => $account ) );
		$this->assertIsInt( $linked );
		$this->assertNotSame( $guest, $linked );

		$previous = $wpdb->suppress_errors( true );
		try {
			$this->assertFalse( $wpdb->insert( $wpdb->prefix . 'intercessor_requesters', array( 'email' => 'MAILBOX@example.org' ) ) );
			$this->assertFalse( $wpdb->insert( $wpdb->prefix . 'intercessor_requesters', array( 'email' => 'changed@example.org', 'wp_user_id' => $account ) ) );
		} finally {
			$wpdb->suppress_errors( $previous );
		}
		$this->assertSame( $linked, $this->query->find_by_wp_user( $account )->id );
	}

	public function test_guest_submission_does_not_use_an_account_row_for_the_same_mailbox(): void {
		$email = 'shared@example.org';
		$id = self::factory()->user->create( array( 'user_email' => $email ) );
		$account_requester = $this->query->add_item( array( 'wp_user_id' => $id, 'email' => $email ) );

		wp_set_current_user( 0 );
		$guest_requester = $this->query->find_or_create( $email, 'Guest' );
		$this->assertNotSame( $account_requester, $guest_requester );
		$this->assertSame( 0, $this->query->get_item( $guest_requester )->wp_user_id );

		wp_set_current_user( $id );
		$this->assertSame( $account_requester, $this->query->find_or_create( $email, 'Member' ) );
	}

	// -------------------------------------------------------------------------
	// get_items()
	// -------------------------------------------------------------------------

	public function test_get_items_filters_by_email(): void {
		$this->query->add_item( [ 'name' => 'Bob',   'email' => 'bob@example.com' ] );
		$this->query->add_item( [ 'name' => 'Carol', 'email' => 'carol@example.com' ] );

		$items = $this->query->get_items( [ 'email' => 'bob@example.com' ] );
		$this->assertCount( 1, $items );
		$this->assertSame( 'bob@example.com', $items[0]->email );
	}

	// -------------------------------------------------------------------------
	// delete_item()
	// -------------------------------------------------------------------------

	public function test_delete_item_removes_requester(): void {
		$id = (int) $this->query->add_item( [
			'name'  => 'Delete Me',
			'email' => 'deleteme@example.com',
		] );
		$this->query->delete_item( $id );

		$this->assertFalse( $this->query->get_item( $id ) );
	}

	// -------------------------------------------------------------------------
	// count_items()
	// -------------------------------------------------------------------------

	public function test_count_items_increases_after_add(): void {
		$before = $this->query->count_items( [] );
		$this->query->add_item( [ 'name' => 'Counter', 'email' => 'counter@example.com' ] );
		$after = $this->query->count_items( [] );

		$this->assertSame( $before + 1, $after );
	}
}
