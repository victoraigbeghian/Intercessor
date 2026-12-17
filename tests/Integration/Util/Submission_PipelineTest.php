<?php
/**
 * Integration tests for Submission_Pipeline changes in 1.2.0.
 *
 * @package Intercessor\Tests\Integration\Util
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Util;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Util\Receipt_Code;
use Intercessor\Util\Submission_Pipeline;
use WP_UnitTestCase;

/**
 * Private requests start pending; guests get a receipt code.
 */
class Submission_PipelineTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		update_option( 'intercessor_settings', array( 'prevent_duplicate_requests' => '0', 'max_requests_per_day' => 0 ) );
		wp_set_current_user( 0 );
	}

	private function submit( bool $private, ?string &$code = null ): int {
		$id = Submission_Pipeline::run( 'guest' . wp_rand() . '@example.org', 'Ann', 'B', 'Subject ' . wp_rand(), 'Please pray.', false, $private, $code );
		$this->assertIsInt( $id );
		return $id;
	}

	public function test_private_request_starts_pending_and_not_public(): void {
		$row = ( new Prayer_Request_Query() )->get_item( $this->submit( true ) );

		$this->assertSame( 'pending', $row->status );
		$this->assertSame( 0, $row->is_public );
	}

	public function test_private_request_with_auto_approve_is_private_at_once(): void {
		update_option( 'intercessor_settings', array( 'auto_approve' => '1', 'prevent_duplicate_requests' => '0', 'max_requests_per_day' => 0 ) );

		$row = ( new Prayer_Request_Query() )->get_item( $this->submit( true ) );

		$this->assertSame( 'private', $row->status );
	}

	public function test_profanity_keeps_a_private_request_pending_even_with_auto_approve(): void {
		update_option(
			'intercessor_settings',
			array( 'auto_approve' => '1', 'profanity_filter' => '1', 'profanity_words' => 'badword', 'prevent_duplicate_requests' => '0', 'max_requests_per_day' => 0 )
		);

		\Intercessor\Util\Profanity_Filter::clear_cache(); // the word list is cached per request

		$id  = Submission_Pipeline::run( 'p@example.org', 'Ann', '', 'Hello', 'This has badword in it.', false, true );
		$row = ( new Prayer_Request_Query() )->get_item( $id );

		$this->assertSame( 'pending', $row->status );
		$this->assertNotSame( '', $row->moderator_note );
	}

	public function test_guest_gets_a_working_receipt_code_and_it_is_emailed(): void {
		reset_phpmailer_instance();

		$code = '';
		$id   = $this->submit( false, $code );

		$this->assertNotSame( '', $code );
		$this->assertSame( $id, Receipt_Code::verify( $code )->id );

		$mailer = tests_retrieve_phpmailer_instance();
		$bodies = implode( "\n", array_map( static fn( $m ) => is_array( $m ) ? $m['body'] : $m->body, $mailer->mock_sent ) );
		$this->assertStringContainsString( $code, $bodies );
	}

	public function test_logged_in_submitter_gets_no_code(): void {
		wp_set_current_user( self::factory()->user->create() );

		$code = 'unset';
		$this->submit( false, $code );

		$this->assertSame( '', $code );
	}

	public function test_invalid_required_fields_are_refused_before_persistence(): void {
		foreach (
			array(
				array( 'not-email', 'Sam', 'Synthetic subject', 'Synthetic content' ),
				array( 'sam@example.org', ' ', 'Synthetic subject', 'Synthetic content' ),
				array( 'sam@example.org', 'Sam', ' ', 'Synthetic content' ),
				array( 'sam@example.org', 'Sam', 'Synthetic subject', " \t\n" ),
			) as list( $email, $name, $subject, $content )
		) {
			$result = Submission_Pipeline::run( $email, $name, '', $subject, $content );
			$this->assertWPError( $result );
			$this->assertSame( 'intercessor_required_fields', $result->get_error_code() );
		}
		$this->assertSame( 0, ( new Prayer_Request_Query() )->count_items( array( 'subject' => 'Synthetic subject' ) ) );
	}
}
