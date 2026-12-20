<?php
/**
 * Prayer history navigation tests using synthetic accounts and requests.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Block;

use Intercessor\Block\Prayer_History_Block;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use WP_UnitTestCase;

final class Prayer_History_BlockTest extends WP_UnitTestCase {

	public function test_guest_layout_places_login_first_and_respects_registration_settings(): void {
		wp_set_current_user( 0 );
		update_option( 'users_can_register', '0' );
		$block = new Prayer_History_Block();
		$html = $block->render( array(), '' );
		$this->assertStringContainsString( 'class="intercessor-request-access"', $html );
		$this->assertStringContainsString( 'name="log"', $html );
		$this->assertStringContainsString( 'Guest request lookup', $html );
		$this->assertStringContainsString( 'name="code"', $html );
		$this->assertLessThan( strpos( $html, 'Guest request lookup' ), strpos( $html, 'Sign in' ) );
		$this->assertStringNotContainsString( 'Create an account', $html );

		update_option( 'users_can_register', '1' );
		$html = $block->render( array(), '' );
		$this->assertMatchesRegularExpression( '/<a href="[^"]*action=register[^"]*">Create an account<\/a>/', $html );
	}

	public function test_history_pages_are_stable_across_tied_dates_and_new_submissions(): void {
		$requesters = new Requester_Query();
		$requests = new Prayer_Request_Query();
		$owner = $requesters->add_item( array( 'email' => 'history@example.test' ) );
		$ids = array();
		for ( $i = 0; $i < 126; ++$i ) {
			$ids[] = $requests->add_item( array(
				'requester_id' => $owner, 'subject' => "History $i", 'date_created' => '2025-01-01 10:00:00',
			) );
		}
		$first = $requests->get_history_page( $owner );
		$this->assertSame( array_slice( array_reverse( $ids ), 0, 20 ), array_column( $first['items'], 'id' ) );
		$requests->add_item( array( 'requester_id' => $owner, 'subject' => 'Added after page one' ) );
		$second = $requests->get_history_page( $owner, $first['older'] );
		$third = $requests->get_history_page( $owner, $second['older'] );
		$all = array_merge( $first['items'], $second['items'], $third['items'] );
		$last = $third;
		while ( $last['older'] && count( $all ) <= count( $ids ) ) {
			$last = $requests->get_history_page( $owner, $last['older'] );
			$all = array_merge( $all, $last['items'] );
		}
		$this->assertSame( array_reverse( $ids ), array_column( $all, 'id' ) );
		$this->assertSame( 0, $last['older'] );
		$this->assertSame( array_column( $second['items'], 'id' ), array_column( $requests->get_history_page( $owner, $third['newer'], true )['items'], 'id' ) );
		$requests->delete_item( $first['older'] );
		$this->assertSame( 'Added after page one', $requests->get_history_page( $owner, $first['older'] )['items'][0]->subject );
	}

	public function test_rendered_navigation_keeps_the_page_and_ignores_a_foreign_cursor(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		$requesters = new Requester_Query();
		$owner = $requesters->add_item( array( 'wp_user_id' => $user, 'email' => 'owner@example.test' ) );
		$other = $requesters->add_item( array( 'email' => 'other@example.test' ) );
		$requests = new Prayer_Request_Query();
		$outside = $requests->add_item( array( 'requester_id' => $other, 'subject' => 'Outside identity', 'is_team_only' => 1 ) );
		for ( $i = 0; $i < 21; ++$i ) {
			$requests->add_item( array( 'requester_id' => $owner, 'subject' => "Owned fixture [$i]" ) );
		}

		$previous_get = $_GET;
		$previous_uri = $_SERVER['REQUEST_URI'] ?? '/';
		try {
			$_SERVER['REQUEST_URI'] = '/?page_id=123&ipr_history_before=' . $outside;
			$_GET = array( 'page_id' => '123', 'ipr_history_before' => (string) $outside );
			$first = ( new Prayer_History_Block() )->render( array(), '' );
			$this->assertStringNotContainsString( 'Outside identity', $first );
			$this->assertStringNotContainsString( 'Owned fixture [0]', $first );
			$this->assertStringContainsString( 'Older requests', $first );
			$this->assertMatchesRegularExpression( '/page_id=123(?:&#038;|&amp;)ipr_history_before=\d+/', $first );

			$_GET['ipr_history_before'] = (string) $requests->get_history_page( $owner )['older'];
			$older = ( new Prayer_History_Block() )->render( array(), '' );
			$this->assertStringContainsString( 'Owned fixture [0]', $older );
			$this->assertStringContainsString( 'Newer requests', $older );
			$this->assertStringNotContainsString( 'Outside identity', $older );
		} finally {
			$_GET = $previous_get;
			$_SERVER['REQUEST_URI'] = $previous_uri;
			wp_set_current_user( 0 );
		}
	}
}
