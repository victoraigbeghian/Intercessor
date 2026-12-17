<?php
/**
 * Integration coverage for audience, REST field and cache boundaries.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Http;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Roles;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

final class Private_ResponsesTest extends WP_UnitTestCase {

	private function get( string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/intercessor/v1' . $route );
		$request->set_query_params( $params );
		$server = rest_get_server();
		$response = apply_filters( 'rest_post_dispatch', $server->dispatch( $request ), $server, $request );
		$this->assertSame( 'private, no-store, max-age=0', $response->get_headers()['Cache-Control'] );
		return $response;
	}

	public function test_requester_contact_requires_sensitive_data_permission(): void {
		( new Requester_Query() )->add_item( array( 'email' => 'contact@example.org', 'first_name' => 'Sam', 'wp_user_id' => 999 ) );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->get( '/requesters' )->get_status() );

		$actor = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$actor->add_cap( Roles::CAP_EDIT_PRAYERS );
		wp_set_current_user( $actor->ID );
		$limited = $this->get( '/requesters' );
		$this->assertSame( 200, $limited->get_status() );
		$this->assertSame( array( 'id', 'status', 'date_created' ), array_keys( $limited->get_data()[0] ) );

		$actor->add_cap( Roles::CAP_VIEW_SENSITIVE );
		wp_set_current_user( 0 );
		wp_set_current_user( $actor->ID );
		$contact = $this->get( '/requesters' )->get_data()[0];
		$this->assertSame( 'contact@example.org', $contact['email'] );
		$this->assertArrayNotHasKey( 'wp_user_id', $contact );
	}

	public function test_private_filter_is_for_moderators_only(): void {
		$query  = new Prayer_Request_Query();
		$shared = $query->add_item( array( 'subject' => 'Shared fixture', 'status' => 'approved' ) );
		$team   = $query->add_item( array( 'subject' => 'Team fixture', 'status' => 'private', 'is_public' => 0, 'is_team_only' => 1 ) );
		$params = array( 'status' => 'private' );

		wp_set_current_user( 0 );
		$this->assertSame( array( $shared ), array_column( $this->get( '/requests', $params )->get_data(), 'id' ) );
		$this->assertSame( 404, $this->get( '/requests/' . $team )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => Roles::ROLE_PRAYER_MANAGER ) ) );
		$this->assertSame( array( $team ), array_column( $this->get( '/requests', $params )->get_data(), 'id' ) );
	}
}
