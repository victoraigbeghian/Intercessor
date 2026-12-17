<?php
/**
 * Release regression coverage for permissions, public visibility and durable writes.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration;

use Intercessor\Block\Prayer_Wall_Block;
use Intercessor\Database\Query\Prayer_History_Query;
use Intercessor\Database\Query\Prayer_Note_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Meta_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Database\Table_Registry;
use Intercessor\Roles;
use Intercessor\Util\Consent;
use Intercessor\Util\Request_Self_Service;
use Intercessor\Util\Submission_Pipeline;
use WP_UnitTestCase;

class Release_GuardsTest extends WP_UnitTestCase {

	public function test_prayer_managers_keep_moderation_without_account_editing(): void {
		$role = get_role( Roles::ROLE_PRAYER_MANAGER );
		$this->assertFalse( $role->has_cap( 'edit_users' ) );
		$role->add_cap( 'edit_users' );
		try {
			Roles::remove_legacy_account_capability();
			Roles::remove_legacy_account_capability();
			$manager = self::factory()->user->create( array( 'role' => Roles::ROLE_PRAYER_MANAGER ) );
			$admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );

			$this->assertTrue( user_can( $manager, Roles::CAP_EDIT_PRAYERS ) );
			$this->assertFalse( user_can( $manager, 'edit_users' ) );
			$this->assertFalse( user_can( $manager, 'edit_user', $admin ) );
		} finally {
			$role->remove_cap( 'edit_users' );
		}
	}

	public function test_public_surfaces_share_the_approved_audience_policy(): void {
		$query = new Prayer_Request_Query();
		$visible = $query->add_item( array( 'subject' => 'Public fixture', 'content' => 'Sample', 'status' => 'approved' ) );
		$query->add_item( array( 'subject' => 'Pending fixture', 'content' => 'Sample', 'status' => 'pending' ) );
		$query->add_item( array( 'subject' => 'Team fixture', 'content' => 'Sample', 'status' => 'approved', 'is_team_only' => 1 ) );
		$this->assertSame( array( $visible ), array_column( $query->get_public_approved( array( 'status' => 'pending' ) ), 'id' ) );

		$manager = self::factory()->user->create( array( 'role' => Roles::ROLE_PRAYER_MANAGER ) );
		foreach ( array( 0, $manager ) as $actor ) {
			wp_set_current_user( $actor );
			$html = ( new Prayer_Wall_Block() )->render( array( 'status' => 'pending', 'limit' => 0 ), '' );
			$this->assertStringContainsString( 'Public fixture', $html );
			$this->assertStringNotContainsString( 'Pending fixture', $html );
			$this->assertStringNotContainsString( 'Team fixture', $html );
		}
	}

	public function test_legacy_private_consent_is_migrated_and_survives_moderation(): void {
		$query     = new Prayer_Request_Query();
		$requester = ( new Requester_Query() )->find_or_create( 'private@example.test', 'Example', '' );
		$id        = $query->add_item( array(
			'requester_id' => $requester,
			'subject'      => 'Team-only fixture',
			'content'      => 'Sample',
			'status'       => 'approved',
		) );
		$this->assertTrue( Consent::record( $requester, $id, array(
			array( 'type' => 'share', 'choice' => 'private', 'text' => 'Prayer team only' ),
		) ) );

		delete_option( Table_Registry::AUDIENCE_VERSION_OPTION );
		Table_Registry::register();
		Table_Registry::register();
		$this->assertTrue( Table_Registry::is_audience_ready() );
		$this->assertTrue( $query->get_item( $id )->is_team_only() );
		$this->assertTrue( $query->update_status( $id, 'pending' ) );
		$this->assertTrue( $query->update_status( $id, 'approved' ) );
		$this->assertTrue( $query->update_status( $id, 'approved' ) );
		$this->assertSame( 'private', $query->get_item( $id )->status );
		$this->assertFalse( $query->get_item( $id )->is_publicly_visible() );
	}

	public function test_partial_consent_write_rolls_back_the_whole_submission(): void {
		global $wpdb;

		wp_set_current_user( 0 );
		update_option( 'intercessor_settings', array( 'auto_approve' => true, 'max_requests_per_day' => 0 ) );
		$meta_writes = 0;
		$fail = static function ( string $sql ) use ( &$meta_writes, $wpdb ): string {
			if ( str_starts_with( $sql, 'INSERT INTO `' . $wpdb->prefix . 'intercessor_requester_meta`' ) && 2 === ++$meta_writes ) {
				return '';
			}
			return $sql;
		};

		add_filter( 'query', $fail );
		try {
			$code = '';
			$result = Submission_Pipeline::run(
				'rollback@example.test', 'Example', '', 'Rollback fixture', 'Sample', false, false, $code,
				array( array( 'type' => 'share', 'choice' => 'public' ), array( 'type' => 'privacy' ) )
			);
		} finally {
			remove_filter( 'query', $fail );
		}

		$this->assertWPError( $result );
		$this->assertSame( 2, $meta_writes );
		$this->assertSame( '', $code );
		$this->assertSame( array(), ( new Requester_Query() )->get_items( array( 'email' => 'rollback@example.test' ) ) );
		$this->assertSame( array(), ( new Prayer_Request_Query() )->get_items( array( 'subject' => 'Rollback fixture' ) ) );
		$this->assertSame( array(), ( new Requester_Meta_Query() )->get_items( array( 'meta_key' => Consent::META_KEY ) ) );
	}

	public function test_failed_history_insert_keeps_previous_moderated_content(): void {
		global $wpdb;
		$query = new Prayer_Request_Query();
		$id    = $query->add_item( array( 'subject' => 'Reviewed fixture', 'content' => 'Reviewed text', 'status' => 'approved' ) );
		$fail  = static fn( string $sql ): string => str_starts_with( $sql, 'INSERT INTO `' . $wpdb->prefix . 'intercessor_prayer_history`' ) ? '' : $sql;

		add_filter( 'query', $fail );
		try {
			$result = Request_Self_Service::edit( $query->get_item( $id ), 'Updated fixture', 'Updated text' );
		} finally {
			remove_filter( 'query', $fail );
		}

		$this->assertWPError( $result );
		$this->assertSame( 'approved', $query->get_item( $id )->status );
		$this->assertSame( 'Reviewed text', $query->get_item( $id )->content );
		$this->assertSame( array(), ( new Prayer_History_Query() )->get_for_request( $id ) );
	}

	public function test_failed_child_delete_preserves_the_request_and_its_history(): void {
		global $wpdb;
		$query   = new Prayer_Request_Query();
		$history = new Prayer_History_Query();
		$notes   = new Prayer_Note_Query();
		$id      = $query->add_item( array( 'subject' => 'Delete fixture', 'content' => 'Sample' ) );
		$this->assertTrue( $query->update_status( $id, 'approved' ) );
		$notes->add_note( $id, 'A sample note.', true );
		$fail = static fn( string $sql ): string => str_starts_with( $sql, 'DELETE FROM `' . $wpdb->prefix . 'intercessor_prayer_notes`' ) ? '' : $sql;

		add_filter( 'query', $fail );
		try {
			$this->assertSame( 0, $query->bulk_delete( array( $id ) ) );
		} finally {
			remove_filter( 'query', $fail );
		}

		$this->assertSame( $id, $query->get_item( $id )->id );
		$this->assertCount( 1, $history->get_for_request( $id ) );
		$this->assertCount( 1, $notes->get_for_request( $id ) );
		$this->assertSame( 1, $query->bulk_delete( array( $id ) ) );
		$this->assertFalse( $query->get_item( $id ) );
		$this->assertSame( 0, $query->bulk_delete( array( $id ) ) );
	}
}
