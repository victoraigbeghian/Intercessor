<?php
/**
 * Integration tests for sharing choice and consent records (1.2.0).
 *
 * @package Intercessor\Tests\Integration\Util
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Util;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Util\Consent;
use Intercessor\Util\Submission_Pipeline;
use WP_UnitTestCase;

/**
 * The sharing choice has no default, agreements are checked on the server,
 * and what was agreed to is stored with the request.
 */
class ConsentTest extends WP_UnitTestCase {

	private const BASE = array( 'prevent_duplicate_requests' => '0', 'max_requests_per_day' => 0 );

	protected function setUp(): void {
		parent::setUp();
		update_option( 'intercessor_settings', self::BASE );
		wp_set_current_user( 0 );
	}

	private function settings( array $extra ): void {
		update_option( 'intercessor_settings', array_merge( self::BASE, $extra ) );
	}

	private static function input( array $values ): callable {
		return static fn( string $key ) => $values[ $key ] ?? null;
	}

	public function test_options_follow_the_settings(): void {
		$this->assertSame( array( 'public', 'anonymous' ), array_keys( Consent::share_options() ) );

		$this->settings( array( 'allow_private_requests' => '1' ) );
		$this->assertSame( array( 'public', 'anonymous', 'private' ), array_keys( Consent::share_options() ) );

		$this->settings( array( 'allow_private_requests' => '1', 'allow_anonymous' => '0' ) );
		$this->assertSame( array( 'public', 'private' ), array_keys( Consent::share_options() ) );
	}

	public function test_a_missing_or_unavailable_choice_is_refused(): void {
		$this->assertWPError( Consent::collect( self::input( array() ), 'form' ) );
		$this->assertWPError( Consent::collect( self::input( array( 'share' => 'private' ) ), 'form' ) );
		$this->assertIsArray( Consent::collect( self::input( array( 'share' => 'anonymous' ) ), 'form' ) );
	}

	public function test_shown_agreements_are_required_on_the_server(): void {
		$this->settings( array( 'show_site_terms' => '1', 'show_privacy_policy' => '1', 'terms_url' => 'https://example.org/terms' ) );

		$missing = Consent::collect( self::input( array( 'share' => 'public', 'accept_terms' => '1' ) ), 'form' );
		$this->assertWPError( $missing );
		$this->assertSame( 422, $missing->get_error_data()['status'] );

		$ok = Consent::collect( self::input( array( 'share' => 'public', 'accept_terms' => '1', 'accept_privacy' => '1' ) ), 'form' );
		$this->assertSame( array( 'share', 'terms', 'privacy' ), array_column( $ok['records'], 'type' ) );
		$this->assertSame( 'https://example.org/terms', $ok['records'][1]['url'] );
	}

	public function test_agreements_are_optional_when_not_required(): void {
		$this->settings( array( 'show_site_terms' => '1', 'require_terms_acceptance' => '0' ) );

		$ok = Consent::collect( self::input( array( 'share' => 'public' ) ), 'form' );
		$this->assertSame( array( 'share' ), array_column( $ok['records'], 'type' ) );
	}

	public function test_pipeline_stores_records_with_the_request(): void {
		$this->settings( array( 'show_site_terms' => '1' ) );
		$consent = Consent::collect( self::input( array( 'share' => 'anonymous', 'accept_terms' => 'on' ) ), 'form' );
		[ $anonymous, $private ] = Consent::share_flags( $consent['share'] );

		$id = Submission_Pipeline::run( 'c@example.org', 'Cat', '', 'Hi', 'Please pray.', $anonymous, $private, $code, $consent['records'] );
		$this->assertIsInt( $id );

		$row     = ( new Prayer_Request_Query() )->get_item( $id );
		$history = Consent::history( $row->requester_id );

		$this->assertSame( 1, $row->is_anonymous );
		$this->assertCount( 2, $history );
		$this->assertSame( 'anonymous', $history[0]['choice'] );
		$this->assertSame( $id, $history[0]['prayer_request_id'] );
		$this->assertSame( 'I agree to the Terms of Service.', $history[1]['text'] );
		$this->assertSame( 64, strlen( $history[1]['text_hash'] ) );
	}
}
