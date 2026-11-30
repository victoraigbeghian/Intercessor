<?php
/**
 * Integration tests for the Prayer Form block's sharing choice (1.2.0).
 *
 * @package Intercessor\Tests\Integration\Block
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Block;

use WP_UnitTestCase;

/**
 * Radio buttons by default, a dropdown with "Show as dropdown"; no default
 * choice either way, and no hint paragraph.
 */
class Prayer_Form_BlockTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		update_option( 'intercessor_settings', array( 'allow_private_requests' => '1' ) );
	}

	public function test_radio_buttons_by_default(): void {
		$html = do_blocks( '<!-- wp:intercessor/prayer-form /-->' );

		$this->assertSame( 3, preg_match_all( '/<input type="radio" name="share"[^>]*required/', $html ) );
		$this->assertStringNotContainsString( '<select', $html );
		$this->assertStringNotContainsString( 'checked', substr( $html, strpos( $html, 'name="share"' ), 600 ) );
		$this->assertStringNotContainsString( 'moderators first', $html );
	}

	public function test_dropdown_when_enabled(): void {
		$html = do_blocks( '<!-- wp:intercessor/prayer-form {"shareAsDropdown":true} /-->' );

		$this->assertMatchesRegularExpression( '/<select id="(intercessor-share-\d+)" name="share"[^>]*required>\s*<option value="">Please choose…<\/option>/', $html );
		preg_match( '/<select id="(intercessor-share-\d+)"/', $html, $m );
		$this->assertStringContainsString( '<label for="' . $m[1] . '">', $html );
		$this->assertSame( 3, preg_match_all( '/<option value="(public|anonymous|private)">/', $html ) );
		$this->assertStringNotContainsString( 'type="radio" name="share"', $html );
		$this->assertStringNotContainsString( 'selected', $html );
		$this->assertStringNotContainsString( 'moderators first', $html );
	}

	public function test_dropdown_follows_the_options(): void {
		$html = do_blocks( '<!-- wp:intercessor/prayer-form {"shareAsDropdown":true,"showAnonymousOption":false} /-->' );

		$this->assertStringContainsString( '<option value="public">', $html );
		$this->assertStringContainsString( '<option value="private">', $html );
		$this->assertStringNotContainsString( '<option value="anonymous">', $html );
	}
}
