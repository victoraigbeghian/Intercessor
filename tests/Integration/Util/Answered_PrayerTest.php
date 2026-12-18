<?php
/**
 * Integration tests for answered prayers and praise reports (1.2.0).
 *
 * @package Intercessor\Tests\Integration\Util
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Util;

use Intercessor\Database\Query\Prayer_History_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Row\Prayer_Request;
use Intercessor\Util\Answered_Prayer;
use Intercessor\Util\Receipt_Code;
use Intercessor\Util\Request_Self_Service;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Marking answered, praise report moderation, and the guest route.
 */
class Answered_PrayerTest extends WP_UnitTestCase {

	private int $id;

	protected function setUp(): void {
		parent::setUp();
		update_option( 'intercessor_settings', array() );
		wp_set_current_user( 0 );
		reset_phpmailer_instance();
		\Intercessor\Util\Profanity_Filter::clear_cache();

		$this->id = (int) ( new Prayer_Request_Query() )->add_item(
			array( 'requester_id' => 1, 'subject' => 'Job', 'content' => 'Pray for a job.', 'status' => 'approved' )
		);
	}

	private function row(): Prayer_Request {
		return ( new Prayer_Request_Query() )->get_item( $this->id );
	}

	public function test_marking_answered_without_praise_needs_no_review(): void {
		$result = Answered_Prayer::update( $this->row(), true );

		$this->assertIsArray( $result );
		$row = $this->row();
		$this->assertTrue( $row->is_answered() );
		$this->assertSame( '', $row->praise_status );
		$this->assertTrue( intercessor_is_answered_prayer( $this->id ) );
		$this->assertFalse( intercessor_is_answered_prayer( 999999 ) );
		$this->assertSame( 'approved', $row->status, 'status is unchanged' );
	}

	public function test_requester_praise_waits_for_review_and_admin_is_emailed(): void {
		Answered_Prayer::update( $this->row(), true, 'I got the job!' );

		$row = $this->row();
		$this->assertTrue( $row->has_pending_praise() );
		$this->assertSame( '', $row->published_praise() );
		$this->assertSame( '', intercessor_get_praise_report( $this->id ) );
		$this->assertSame( 'I got the job!', intercessor_get_praise_report( $this->id, false ) );
		$this->assertStringContainsString( 'Praise report to review', tests_retrieve_phpmailer_instance()->get_sent()->subject );
	}

	public function test_auto_approve_publishes_unless_the_filter_flags_it(): void {
		update_option( 'intercessor_settings', array( 'auto_approve' => '1', 'profanity_filter' => '1', 'profanity_words' => 'badword' ) );

		Answered_Prayer::update( $this->row(), true, 'Thank God!' );
		$this->assertSame( 'Thank God!', $this->row()->published_praise() );

		Answered_Prayer::update( $this->row(), true, 'Thank God, badword' );
		$this->assertSame( 'pending', $this->row()->praise_status );
	}

	public function test_moderator_praise_is_approved_at_once(): void {
		Answered_Prayer::update( $this->row(), true, 'Answered.', true );

		$this->assertSame( 'Answered.', $this->row()->published_praise() );
		$this->assertSame( '', tests_retrieve_phpmailer_instance()->get_sent() ? 'sent' : '' );
	}

	public function test_moderation_approves_or_removes(): void {
		Answered_Prayer::update( $this->row(), true, 'First' );
		$this->assertTrue( Answered_Prayer::moderate( $this->row(), true ) );
		$this->assertSame( 'First', $this->row()->published_praise() );

		Answered_Prayer::update( $this->row(), true, 'Changed text' );
		$this->assertSame( 'pending', $this->row()->praise_status, 'a changed report is reviewed again' );

		$this->assertTrue( Answered_Prayer::moderate( $this->row(), false ) );
		$this->assertSame( '', $this->row()->praise_report );
		$this->assertFalse( Answered_Prayer::moderate( $this->row(), true ), 'nothing left to moderate' );
	}

	public function test_unmarking_hides_the_report_and_keeps_its_text(): void {
		Answered_Prayer::update( $this->row(), true, 'Yes!', true );
		Answered_Prayer::update( $this->row(), false );

		$row = $this->row();
		$this->assertFalse( $row->is_answered() );
		$this->assertSame( 'Yes!', $row->praise_report );
		$this->assertSame( '', $row->published_praise() );
	}

	public function test_rules_and_history(): void {
		$this->assertWPError( Answered_Prayer::update( $this->row(), false, 'Praise without answer' ) );
		$this->assertWPError( Answered_Prayer::update( $this->row(), true, str_repeat( 'a', Answered_Prayer::MAX_LENGTH + 1 ) ) );

		Answered_Prayer::update( $this->row(), true, 'Praise' );

		$notes = array_map( static fn( $h ) => $h->note, ( new Prayer_History_Query() )->get_for_request( $this->id ) );
		$this->assertContains( 'Marked as answered by the requester. Praise report added; awaiting review.', $notes );
	}

	public function test_rejected_request_cannot_be_answered_by_requester(): void {
		( new Prayer_Request_Query() )->update_item( $this->id, array( 'status' => 'rejected' ) );

		$this->assertWPError( Request_Self_Service::answer( $this->row(), true, null ) );
	}

	public function test_guest_answers_with_receipt_code(): void {
		$code    = Receipt_Code::issue( $this->id );
		$request = new WP_REST_Request( 'POST', '/intercessor/v1/receipt/answer' );
		$request->set_param( 'code', $code );
		$request->set_param( 'answered', true );
		$request->set_param( 'praise_report', 'Praise the Lord' );

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data()['request'];
		$this->assertTrue( $data['is_answered'] );
		$this->assertSame( 'pending', $data['praise_status'] );
		$this->assertSame( 'Awaiting review', $data['praise_status_label'] );
	}

	public function test_public_rest_shows_only_an_approved_report(): void {
		Answered_Prayer::update( $this->row(), true, 'Pending text' );
		$request = new WP_REST_Request( 'GET', '/intercessor/v1/requests/' . $this->id );

		$data = rest_get_server()->dispatch( $request )->get_data();
		$this->assertTrue( $data['is_answered'] );
		$this->assertSame( '', $data['praise_report'] );

		Answered_Prayer::moderate( $this->row(), true );
		$this->assertSame( 'Pending text', rest_get_server()->dispatch( $request )->get_data()['praise_report'] );
	}

	public function test_prayer_wall_disables_the_button_and_discloses_approved_praise(): void {
		Answered_Prayer::update( $this->row(), true );
		$html = do_blocks( '<!-- wp:intercessor/prayer-wall /-->' );

		$this->assertMatchesRegularExpression( '/<button\b[^>]*\bdisabled\b[^>]*>/s', $html );
		$this->assertStringContainsString( 'Prayer request answered', $html );
		$this->assertStringNotContainsString( 'View praise report', $html );

		Answered_Prayer::update( $this->row(), true, 'Got the <b>job</b>', true );
		$html = do_blocks( '<!-- wp:intercessor/prayer-wall /-->' );
		$this->assertStringContainsString( '<details class="intercessor-answered">', $html );
		$this->assertStringContainsString( '<summary>View praise report</summary>', $html );
		$this->assertStringContainsString( 'Got the job', $html );
		$this->assertStringNotContainsString( '<b>job</b>', $html );
	}
}
