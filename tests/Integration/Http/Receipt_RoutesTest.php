<?php
/**
 * Integration tests for the receipt REST routes (1.2.0).
 *
 * @package Intercessor\Tests\Integration\Http
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Http;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Util\Receipt_Code;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * View, edit and withdraw a request with its code over REST, as a guest.
 */
class Receipt_RoutesTest extends WP_UnitTestCase {

	private int $id;

	private string $code;

	protected function setUp(): void {
		parent::setUp();
		wp_set_current_user( 0 );

		$this->id   = (int) ( new Prayer_Request_Query() )->add_item(
			array( 'requester_id' => 1, 'subject' => 'Exam', 'content' => 'Pray for my exam.', 'status' => 'approved', 'moderator_note' => 'internal' )
		);
		$this->code = Receipt_Code::issue( $this->id );
	}

	private function post( string $action, array $body ) {
		$request = new WP_REST_Request( 'POST', '/intercessor/v1/receipt/' . $action );
		foreach ( $body as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	public function test_view_returns_the_request_without_internal_fields(): void {
		$response = $this->post( 'view', array( 'code' => $this->code ) );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data()['request'];
		$this->assertSame( 'Exam', $data['subject'] );
		$this->assertArrayNotHasKey( 'moderator_note', $data );
		$this->assertArrayNotHasKey( 'receipt_hash', $data );
	}

	public function test_every_failure_answers_the_same_404(): void {
		$wrong   = $this->post( 'view', array( 'code' => 'IR-' . $this->id . '-' . str_repeat( 'Z', 22 ) ) );
		$unknown = $this->post( 'view', array( 'code' => 'IR-999999-' . str_repeat( 'Z', 22 ) ) );
		$garbage = $this->post( 'view', array( 'code' => 'hello' ) );

		foreach ( array( $wrong, $unknown, $garbage ) as $response ) {
			$this->assertSame( 404, $response->get_status() );
			$this->assertSame( $wrong->get_data()['message'], $response->get_data()['message'] );
		}
	}

	public function test_update_returns_the_request_to_pending(): void {
		$response = $this->post( 'update', array( 'code' => $this->code, 'subject' => 'Exam result', 'content' => 'Thank you.' ) );

		$this->assertSame( 200, $response->get_status() );
		$row = ( new Prayer_Request_Query() )->get_item( $this->id );
		$this->assertSame( 'Exam result', $row->subject );
		$this->assertSame( 'pending', $row->status );
	}

	public function test_withdraw_deletes_the_request(): void {
		$response = $this->post( 'withdraw', array( 'code' => $this->code ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( ( new Prayer_Request_Query() )->get_item( $this->id ) );
		$this->assertSame( 404, $this->post( 'view', array( 'code' => $this->code ) )->get_status() );
	}

	public function test_code_in_query_string_is_not_accepted_even_on_a_post(): void {
		$request = new WP_REST_Request( 'POST', '/intercessor/v1/receipt/view' );
		$request->set_query_params( array( 'code' => $this->code ) );

		$this->assertSame( 404, rest_get_server()->dispatch( $request )->get_status() );
	}

	public function test_json_post_body_uses_the_receipt_and_is_private(): void {
		$request = new WP_REST_Request( 'POST', '/intercessor/v1/receipt/view' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'code' => $this->code ) ) );
		$server = rest_get_server();
		$result = apply_filters( 'rest_post_dispatch', $server->dispatch( $request ), $server, $request );

		$this->assertSame( 200, $result->get_status() );
		$this->assertSame( 'private, no-store, max-age=0', $result->get_headers()['Cache-Control'] );
		$this->assertSame( 'no-referrer', $result->get_headers()['Referrer-Policy'] );
	}
}
