<?php
/**
 * Integration tests for the privacy tools (1.2.0).
 *
 * @package Intercessor\Tests\Integration\Util
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Util;

use Intercessor\Database\Query\Prayed_Count_Query;
use Intercessor\Database\Query\Prayer_Note_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Note_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Util\Consent;
use Intercessor\Util\Privacy;
use WP_UnitTestCase;

/**
 * Exporters, eraser, deleted users and the "I prayed" visitor key.
 */
class PrivacyTest extends WP_UnitTestCase {

	private int $requester;

	private int $other;

	protected function setUp(): void {
		parent::setUp();
		update_option( 'intercessor_settings', array() );
		wp_set_current_user( 0 );

		$rq              = new Requester_Query();
		$this->requester = (int) $rq->add_item( array( 'email' => 'dana@example.org', 'first_name' => 'Dana', 'name' => 'Dana' ) );
		$this->other     = (int) $rq->add_item( array( 'email' => 'other@example.org', 'first_name' => 'Olu', 'name' => 'Olu' ) );
	}

	private function request( int $requester, string $status, string $subject = 'Healing' ): int {
		return (int) ( new Prayer_Request_Query() )->add_item(
			array( 'requester_id' => $requester, 'subject' => $subject, 'content' => 'Pray for ' . $subject, 'status' => $status )
		);
	}

	private static function values( array $items, string $group ): array {
		$out = array();
		foreach ( $items as $item ) {
			if ( $item['group_id'] === $group ) {
				$out[] = array_column( $item['data'], 'value', 'name' );
			}
		}
		return $out;
	}

	public function test_registered_with_wordpress(): void {
		$this->assertArrayHasKey( 'intercessor-requests', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'intercessor', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}

	public function test_export_keeps_requests_in_every_status_but_withholds_unreviewed_staff_notes(): void {
		$private = $this->request( $this->requester, 'private', 'Private one' );
		$this->request( $this->requester, 'rejected', 'Rejected one' );
		$this->request( $this->other, 'approved', 'Not hers' );
		( new Prayer_Note_Query() )->add_note( $private, 'Called her.' );
		( new Prayer_Request_Query() )->update_item( $private, array( 'moderator_note' => 'Internal note.' ) );

		$export   = Privacy::export_requests( 'dana@example.org', 1 );
		$requests = self::values( $export['data'], 'intercessor-requests' );

		$this->assertTrue( $export['done'] );
		$this->assertSame( array( 'Private one', 'Rejected one' ), array_column( $requests, 'Subject' ) );
		$this->assertSame( 'Pray for Private one', $requests[0]['Request'] );
		$this->assertSame( 'Prayer team only', $requests[0]['Sharing'] );
		$this->assertArrayNotHasKey( 'Note 1', $requests[0] );
		$this->assertArrayNotHasKey( 'Moderator note', $requests[0] );
	}

	public function test_export_requester_includes_consents_and_only_reviewed_notes(): void {
		Consent::record( $this->requester, 5, array( array( 'type' => 'terms', 'choice' => '', 'text' => 'I agree.', 'url' => 'https://example.org/t', 'text_hash' => 'x', 'source' => 'form' ) ) );
		$note_id = ( new Requester_Note_Query() )->add_note( $this->requester, 'Prefers email. Third party detail.' );
		( new Requester_Note_Query() )->add_note( $this->requester, 'Unreviewed.' );

		$data = Privacy::export_requester( 'dana@example.org' )['data'];

		$this->assertSame( 'dana@example.org', self::values( $data, 'intercessor-requester' )[0]['Email'] );
		$this->assertSame( 'I agree. (https://example.org/t)', self::values( $data, 'intercessor-consent' )[0]['Wording shown'] );
		$this->assertSame( array(), self::values( $data, 'intercessor-requester-notes' ) );

		$review = static fn( string $reviewed, string $text, string $kind, int $id, string $email ): string =>
			'requester' === $kind && $note_id === $id && 'dana@example.org' === $email ? 'Prefers email.' : $reviewed;
		add_filter( 'intercessor_reviewed_privacy_note', $review, 10, 5 );
		try {
			$notes = self::values( Privacy::export_requester( 'dana@example.org' )['data'], 'intercessor-requester-notes' );
			$this->assertSame( array( 'Prefers email.' ), array_column( $notes, 'Note' ) );
		} finally {
			remove_filter( 'intercessor_reviewed_privacy_note', $review );
		}
	}

	public function test_unknown_email_finds_nothing(): void {
		$this->request( 1, 'approved' );

		$this->assertSame( array(), Privacy::export_requests( 'nobody@example.org' )['data'] );
		$this->assertSame( array(), Privacy::export_requester( 'nobody@example.org' )['data'] );
		$this->assertFalse( Privacy::erase( 'nobody@example.org' )['items_removed'] );
	}

	public function test_ambiguous_requester_data_requires_privacy_review(): void {
		$query = new Requester_Query();
		$email = 'review@example.org';
		$user = self::factory()->user->create( array( 'user_email' => $email ) );
		$flagged = $query->add_item( array( 'email' => $email, 'wp_user_id' => $user, 'identity_conflict' => 1 ) );
		$private = $this->request( $flagged, 'private', 'Ambiguous synthetic request' );

		$this->assertNull( $query->find_by_wp_user( $user ) );
		$this->assertSame( array(), Privacy::export_requests( $email )['data'] );
		$result = Privacy::erase( $email );
		$this->assertTrue( $result['items_retained'] );
		$this->assertFalse( $result['items_removed'] );
		$this->assertNotFalse( ( new Prayer_Request_Query() )->get_item( $private ) );
	}

	public function test_deleting_an_account_does_not_merge_it_with_an_existing_guest(): void {
		$query = new Requester_Query();
		$email = 'deletion@example.org';
		$user = self::factory()->user->create( array( 'user_email' => $email ) );
		$guest = $query->add_item( array( 'email' => $email ) );
		$account = $query->add_item( array( 'email' => $email, 'wp_user_id' => $user ) );
		$request = $this->request( $account, 'private', 'Account synthetic request' );

		Privacy::on_deleted_user( $user );

		$this->assertSame( 0, $query->get_item( $account )->wp_user_id );
		$this->assertSame( 1, $query->get_item( $account )->identity_conflict );
		$this->assertSame( $guest, $query->find_guest_by_email( $email )->id );
		$this->assertSame( $account, ( new Prayer_Request_Query() )->get_item( $request )->requester_id );
	}

	public function test_erase_deletes_requests_requester_and_records(): void {
		$a = $this->request( $this->requester, 'pending' );
		$b = $this->request( $this->requester, 'approved' );
		$c = $this->request( $this->other, 'approved' );
		( new Prayed_Count_Query() )->record_prayer( $b, 0, 'k' );
		Consent::record( $this->requester, $a, array( array( 'type' => 'share', 'choice' => 'public', 'text' => 'x', 'url' => '', 'text_hash' => 'x', 'source' => 'form' ) ) );

		$result = Privacy::erase( 'dana@example.org' );

		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertTrue( $result['done'] );
		$query = new Prayer_Request_Query();
		$this->assertFalse( $query->get_item( $a ) );
		$this->assertFalse( $query->get_item( $b ) );
		$this->assertNotFalse( $query->get_item( $c ) );
		$this->assertSame( 0, ( new Prayed_Count_Query() )->get_total_for_request( $b ) );
		$this->assertFalse( ( new Requester_Query() )->get_item( $this->requester ) );
		$this->assertNotFalse( ( new Requester_Query() )->get_item( $this->other ) );
		$this->assertSame( array(), Consent::history( $this->requester ) );
	}

	public function test_erase_filter_can_keep_a_request(): void {
		$keep = $this->request( $this->requester, 'approved', 'Keep' );
		$drop = $this->request( $this->requester, 'approved', 'Drop' );
		add_filter( 'intercessor_privacy_erase_request', static fn( $erase, $request ) => $request->subject !== 'Keep', 10, 2 );

		$result = Privacy::erase( 'dana@example.org' );

		$this->assertTrue( $result['items_removed'] );
		$this->assertTrue( $result['items_retained'] );
		$this->assertCount( 1, $result['messages'] );
		$this->assertNotFalse( ( new Prayer_Request_Query() )->get_item( $keep ) );
		$this->assertFalse( ( new Prayer_Request_Query() )->get_item( $drop ) );
		$this->assertNotFalse( ( new Requester_Query() )->get_item( $this->requester ) );
	}

	public function test_erase_handles_more_than_one_page(): void {
		for ( $i = 0; $i < Privacy::PAGE_SIZE + 3; $i++ ) {
			$this->request( $this->requester, 'approved', 'R' . $i );
		}
		add_filter( 'intercessor_privacy_erase_request', static fn( $erase, $request ) => $request->subject !== 'R1', 10, 2 );

		$result = Privacy::erase( 'dana@example.org' );

		$this->assertTrue( $result['done'] );
		$this->assertCount( 1, ( new Prayer_Request_Query() )->get_items( array( 'requester_id' => $this->requester, 'number' => 0 ) ) );
	}

	public function test_account_holder_is_found_by_account_and_prayers_detached(): void {
		$user = self::factory()->user->create( array( 'user_email' => 'acct@example.org' ) );
		( new Requester_Query() )->update_item( $this->requester, array( 'wp_user_id' => $user ) );
		$req = $this->request( $this->requester, 'approved' );
		$other_req = $this->request( $this->other, 'approved' );
		( new Prayed_Count_Query() )->record_prayer( $other_req, $user );

		$this->assertCount( 1, self::values( Privacy::export_requests( 'acct@example.org' )['data'], 'intercessor-requests' ) );
		$this->assertCount( 1, Privacy::export_prayers( 'acct@example.org' )['data'] );

		Privacy::erase( 'acct@example.org' );

		$this->assertFalse( ( new Prayer_Request_Query() )->get_item( $req ) );
		$this->assertSame( array(), Privacy::export_prayers( 'acct@example.org' )['data'] );
		$this->assertSame( 1, ( new Prayed_Count_Query() )->get_total_for_request( $other_req ), 'totals are kept' );
	}

	public function test_deleting_a_user_unlinks_requester_and_prayers(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$user = self::factory()->user->create();
		( new Requester_Query() )->update_item( $this->requester, array( 'wp_user_id' => $user ) );
		$req = $this->request( $this->other, 'approved' );
		( new Prayed_Count_Query() )->record_prayer( $req, $user );

		wp_delete_user( $user );

		$this->assertSame( 0, ( new Requester_Query() )->get_item( $this->requester )->wp_user_id );
		$rows = ( new Prayed_Count_Query() )->get_for_request( $req );
		$this->assertSame( 0, $rows[0]->user_id );
		$this->assertSame( 64, strlen( $rows[0]->anonymous_key ) );
	}

	public function test_visitor_key_changes_with_the_daily_salt(): void {
		$first = Privacy::visitor_key( '203.0.113.5', 'UA' );
		$this->assertSame( $first, Privacy::visitor_key( '203.0.113.5', 'UA' ) );
		$this->assertNotSame( wp_hash( '203.0.113.5|UA' ), $first );

		update_option( Privacy::SALT_OPTION, array( 'date' => '2000-01-01', 'salt' => 'old' ) );

		$this->assertNotSame( $first, Privacy::visitor_key( '203.0.113.5', 'UA' ) );
		$this->assertNotSame( 'old', get_option( Privacy::SALT_OPTION )['salt'] );
	}

	public function test_legacy_keys_are_randomised_and_counts_kept(): void {
		$req    = $this->request( $this->other, 'approved' );
		$legacy = wp_hash( '203.0.113.5|UA' );
		$counts = new Prayed_Count_Query();
		$counts->record_prayer( $req, 0, $legacy );
		$counts->record_prayer( $req, 0, $legacy );

		$this->assertSame( 1, Privacy::randomise_legacy_visitor_keys() );

		$rows = $counts->get_for_request( $req );
		$this->assertNotSame( $legacy, $rows[0]->anonymous_key );
		$this->assertSame( 2, $counts->get_total_for_request( $req ) );
	}

	public function test_policy_text_mentions_recaptcha_only_when_used(): void {
		$this->assertStringNotContainsString( 'reCAPTCHA', Privacy::policy_text() );

		update_option( 'intercessor_settings', array( 'recaptcha_site_key' => 'a', 'recaptcha_secret_key' => 'b', 'recaptcha_enable_form' => '1' ) );

		$this->assertStringContainsString( 'reCAPTCHA', Privacy::policy_text() );
	}
}
