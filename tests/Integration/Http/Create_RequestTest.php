<?php
/**
 * Integration tests for POST /requests with a sharing choice (1.2.0).
 *
 * @package Intercessor\Tests\Integration\Http
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Http;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Util\Consent;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * REST submissions need a sharing choice and the shown agreements.
 */
class Create_RequestTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		update_option( 'intercessor_settings', array( 'prevent_duplicate_requests' => '0', 'max_requests_per_day' => 0, 'show_site_terms' => '1' ) );
		wp_set_current_user( 0 );
	}

	private function post( array $body ) {
		$request = new WP_REST_Request( 'POST', '/intercessor/v1/requests' );
		foreach ( array_merge( array( 'first_name' => 'Ann', 'email' => 'ann' . wp_rand() . '@example.org', 'subject' => 'S' . wp_rand(), 'content' => 'Pray.' ), $body ) as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	private function created( $response ) {
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		return ( new Prayer_Request_Query() )->get_item( (int) $response->get_data()['id'] );
	}

	public function test_without_a_choice_or_agreement_it_is_refused(): void {
		$this->assertSame( 422, $this->post( array( 'accept_terms' => true ) )->get_status() );
		$this->assertSame( 422, $this->post( array( 'share' => 'public' ) )->get_status() );
	}

	public function test_share_and_agreement_create_the_request_and_records(): void {
		$row = $this->created( $this->post( array( 'share' => 'anonymous', 'accept_terms' => true ) ) );

		$this->assertSame( 1, $row->is_anonymous );
		$this->assertSame( array( 'share', 'terms' ), array_column( Consent::history( $row->requester_id ), 'type' ) );
		$this->assertSame( 'rest', Consent::history( $row->requester_id )[0]['source'] );
	}

	public function test_legacy_flags_count_as_a_choice(): void {
		$row = $this->created( $this->post( array( 'is_anonymous' => true, 'accept_terms' => true ) ) );

		$this->assertSame( 1, $row->is_anonymous );
	}

	public function test_moderators_are_exempt_and_record_nothing(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$row = $this->created( $this->post( array() ) );

		$this->assertSame( 0, $row->is_anonymous );
		$this->assertSame( array(), Consent::history( $row->requester_id ) );
	}
}
