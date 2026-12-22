<?php
/**
 * Integration coverage for the prayer team, categories and basic email templates.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration;

use Intercessor\Block\Prayer_Team_Block;
use Intercessor\Block\Prayer_Wall_Block;
use Intercessor\Database\Query\Prayed_Count_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Roles;
use Intercessor\Tools\Prayer_Requests_Exporter;
use Intercessor\Tools\Prayer_Requests_Importer;
use Intercessor\Util\Notifier;
use Intercessor\Util\Prayer_Categories;
use Intercessor\Util\Receipt_Code;
use Intercessor\Util\Submission_Pipeline;
use ReflectionMethod;
use WP_UnitTestCase;

class Free_UxTest extends WP_UnitTestCase {
	public function test_team_queue_limits_roles_and_counts_only_the_member_activity(): void {
		update_option( 'intercessor_settings', array( 'enable_categories' => '1' ) );
		$requester = ( new Requester_Query() )->find_or_create( 'private-team@example.test', 'Hidden Identity', '' );
		$requests = new Prayer_Request_Query();
		$private = $requests->add_item( array( 'requester_id' => $requester, 'subject' => 'Private team fixture', 'content' => 'Synthetic team text', 'status' => 'private', 'is_public' => 0, 'is_team_only' => 1, 'is_anonymous' => 1, 'category' => 'healing' ) );
		$public = $requests->add_item( array( 'subject' => 'Family fixture', 'content' => 'Synthetic public text', 'status' => 'approved', 'category' => 'family' ) );
		$requests->add_item( array( 'subject' => 'Pending fixture', 'content' => 'Waiting for moderation', 'status' => 'pending', 'category' => 'healing' ) );
		$requests->add_item( array( 'subject' => 'Archived fixture', 'content' => 'Archived test content', 'status' => 'archived' ) );
		$team = new Prayer_Team_Block();
		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'log in', $team->render() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertStringContainsString( 'members of the prayer team', $team->render() );
		$warrior = self::factory()->user->create( array( 'role' => Roles::ROLE_PRAYER_WARRIOR ) );
		wp_set_current_user( $warrior );
		$counts = new Prayed_Count_Query();
		$this->assertTrue( $counts->record_prayer( $private, $warrior ) );
		$this->assertTrue( $counts->record_prayer( $public, $warrior ) );

		$other = self::factory()->user->create( array( 'role' => Roles::ROLE_PRAYER_WARRIOR ) );
		$this->assertTrue( $counts->record_prayer( $public, $other ) );
		$today = get_gmt_from_date( wp_date( 'Y-m-d 00:00:00' ) );
		$this->assertSame( 2, $counts->get_user_summary( $warrior, $today )['today'] );
		$this->assertSame( 2, $counts->get_user_summary( $warrior, $today )['total'] );
		$this->assertSame( array( $private ), array_keys( $counts->get_user_last_prayed( $warrior, array( $private ) ) ) );
		$this->assertSame( array( $private ), array_column( $requests->get_items( array( 'category' => 'healing', 'status' => Prayer_Request_Query::WARRIOR_STATUSES ) ), 'id' ) );
	}

	public function test_category_submission_wall_filter_and_stable_ids(): void {
		update_option( 'intercessor_settings', array(
			'enable_categories' => '1',
			'categories_list' => "family | Households\nhealing | Healing\nfamily | Duplicate",
			'notify_admin_new_request' => '0',
			'notify_requester_received' => '0',
		) );
		$this->assertSame( array( 'family' => 'Households', 'healing' => 'Healing' ), Prayer_Categories::all() );
		$this->assertSame( '', Prayer_Categories::sanitize( 'unknown' ) );
		$receipt = '';
		$id = Submission_Pipeline::run( 'category@example.test', 'Synthetic', 'Test', 'Household fixture', 'Synthetic request', false, false, $receipt, array(), 'family' );
		$query = new Prayer_Request_Query();
		$this->assertIsInt( $id );
		$this->assertSame( 'family', $query->get_item( $id )->category );
		$query->update_item( $id, array( 'status' => 'approved', 'answered_at' => time() ) );
		$query->add_item( array( 'subject' => 'Another category fixture', 'content' => 'Synthetic request', 'status' => 'approved', 'answered_at' => time(), 'category' => 'healing' ) );
		$query->add_item( array( 'subject' => 'Category team-only fixture', 'content' => 'Synthetic private request', 'status' => 'private', 'is_public' => 0, 'is_team_only' => 1, 'answered_at' => time(), 'category' => 'family' ) );
		$this->assertSame( 1, $query->count_public_approved( true, 'family' ) );
		$html = ( new Prayer_Wall_Block() )->render( array( 'answeredOnly' => true, 'categoryFilter' => 'family' ), '' );
		$this->assertStringContainsString( 'Household fixture', $html );
		$this->assertStringContainsString( 'Households', $html );
		$this->assertStringNotContainsString( 'Another category fixture', $html );
		$this->assertStringNotContainsString( 'Category team-only fixture', $html );
		update_option( 'intercessor_settings', array( 'enable_categories' => '1', 'categories_list' => 'family | Family care' ) );
		$this->assertSame( 'Family care', Prayer_Categories::label( $query->get_item( $id )->category ) );
	}

	public function test_category_csv_round_trips_retired_ids_without_affecting_visibility(): void {
		$importer = new Prayer_Requests_Importer();
		$import = new ReflectionMethod( $importer, 'process_row' );
		$import->setAccessible( true );
		$import->invoke( $importer, array( 'Subject' => 'Imported category fixture', 'Status' => 'approved', 'Requester Email' => 'category-import@example.test', 'Category ID' => 'retired-id' ), 2 );
		$query = new Prayer_Request_Query();
		$item = $query->get_items( array( 'category' => 'retired-id' ) )[0];
		$this->assertSame( 'retired-id', $item->category );
		$exporter = new Prayer_Requests_Exporter();
		$rows = new ReflectionMethod( $exporter, 'get_rows_stream' );
		$rows->setAccessible( true );
		$headers = new ReflectionMethod( $exporter, 'get_headers' );
		$headers->setAccessible( true );
		foreach ( $rows->invoke( $exporter ) as $row ) {
			if ( $row[0] === $item->id ) {
				$this->assertSame( 'retired-id', array_combine( $headers->invoke( $exporter ), $row )['Category ID'] );
				return;
			}
		}
		$this->fail( 'The imported row did not appear in the export.' );
	}

	public function test_template_overrides_keep_receipts_private_and_preserve_fallback(): void {
		$manage = self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => '<!-- wp:intercessor/manage-request /-->' ) );
		update_option( 'intercessor_settings', array(
			Receipt_Code::PAGE_SETTING => $manage,
			'tpl_admin_new_request_subject' => 'New request #{request_id}',
			'tpl_requester_received_body' => 'We received request {request_id}.',
			'tpl_requester_status_change_body' => 'Status is {status}.',
			'tpl_requester_new_code_body' => 'Ministry team issued a replacement.',
		) );
		$requester = ( new Requester_Query() )->find_or_create( 'private-mail@example.test', 'Synthetic', '' );
		$id = ( new Prayer_Request_Query() )->add_item( array(
			'requester_id' => $requester,
			'subject' => 'Sensitive subject fixture',
			'content' => 'Sensitive content fixture',
			'status' => 'private',
			'is_public' => 0,
			'is_team_only' => 1,
		) );
		$sent = array();
		$capture = static function ( $pre, array $mail ) use ( &$sent ): bool {
			$sent[] = $mail;
			return true;
		};
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			Notifier::notify_admin_new_request( $id );
			Notifier::notify_requester_received( $id, 'synthetic-receipt-one' );
			Notifier::notify_status_change( $id, 'private' );
			$this->assertTrue( Notifier::send_new_receipt_code( $id, 'synthetic-receipt-two' ) );
		} finally {
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}
		$this->assertCount( 4, $sent );
		$this->assertSame( 'New request #' . $id, $sent[0]['subject'] );
		$this->assertSame( 'We received your prayer request', $sent[1]['subject'] );
		$this->assertStringContainsString( 'We received request ' . $id, $sent[1]['message'] );
		$this->assertStringContainsString( '#receipt=synthetic-receipt-one', $sent[1]['message'] );
		$this->assertStringContainsString( 'Status is ', $sent[2]['message'] );
		$this->assertStringNotContainsString( '{status}', $sent[2]['message'] );
		$this->assertStringContainsString( '#receipt=synthetic-receipt-two', $sent[3]['message'] );
		foreach ( $sent as $mail ) {
			$this->assertStringNotContainsString( 'Sensitive subject fixture', $mail['subject'] . $mail['message'] );
			$this->assertStringNotContainsString( 'Sensitive content fixture', $mail['message'] );
			$this->assertStringNotContainsString( 'synthetic-receipt-', $mail['subject'] );
		}
		$this->assertStringNotContainsString( 'synthetic-receipt-', $sent[0]['message'] );
		$this->assertStringNotContainsString( 'synthetic-receipt-', $sent[2]['message'] );
	}
}
