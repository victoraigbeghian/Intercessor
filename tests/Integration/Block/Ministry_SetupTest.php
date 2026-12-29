<?php
/**
 * Integration coverage for ministry onboarding and testimony pages.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);
namespace Intercessor\Tests\Integration\Block;

use Intercessor\Admin\Setup_Wizard;
use Intercessor\Block\Prayer_Wall_Block;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Util\Receipt_Code;
use WP_UnitTestCase;

class Ministry_SetupTest extends WP_UnitTestCase {
	public function test_setup_rejects_a_missing_nonce_before_creating_any_pages(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$before = get_pages();
		$previous = array( $_POST, $_REQUEST, $_SERVER['REQUEST_METHOD'] ?? null );
		$stop = static function () {
			return static function () {
				throw new \RuntimeException( 'Setup denied' );
			};
		};
		add_filter( 'wp_die_handler', $stop, PHP_INT_MAX );
		try {
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST = $_REQUEST = array( 'pages' => array( 'team' ) );
			( new Setup_Wizard() )->handle_run();
			$this->fail( 'Setup accepted a missing nonce.' );
		} catch ( \RuntimeException $error ) {
			$this->assertSame( 'Setup denied', $error->getMessage() );
		} finally {
			remove_filter( 'wp_die_handler', $stop, PHP_INT_MAX );
			list( $_POST, $_REQUEST, $_SERVER['REQUEST_METHOD'] ) = $previous;
			if ( null === $previous[2] ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			}
		}
		$this->assertSame( wp_list_pluck( $before, 'ID' ), wp_list_pluck( get_pages(), 'ID' ) );
	}

	public function test_setup_reuses_pages_preserves_settings_and_connects_receipt_fallback(): void {
		$submit = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:intercessor/prayer-form /--></div><!-- /wp:group -->',
			)
		);
		$blocked = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_password' => 'fixture-only',
				'post_content' => '<!-- wp:intercessor/manage-request /-->',
			)
		);
		$settings = array( Receipt_Code::PAGE_SETTING => $blocked, 'allow_private_requests' => '1', 'auto_approve' => '0' );
		update_option( 'intercessor_settings', $settings );
		$pages = Setup_Wizard::provision_pages( array( 'testimonies', 'manage' ) );
		$this->assertSame( array( 'submit', 'wall', 'history' ), array_keys( $pages ) );
		$this->assertSame( $submit, $pages['submit'] );
		$this->assertNotContains( $blocked, $pages );
		$this->assertNotContains( 0, $pages );
		$this->assertSame( 'Prayer Dashboard', get_the_title( $pages['history'] ) );
		$this->assertSame( 'prayer-dashboard', get_post_field( 'post_name', $pages['history'] ) );
		$this->assertTrue( has_block( 'intercessor/prayer-history', $pages['history'] ) );
		$this->assertSame( $pages, Setup_Wizard::provision_pages( array() ) );
		$this->assertSame( $pages['history'], Receipt_Code::manage_page_id() );
		$this->assertSame( $settings, get_option( 'intercessor_settings' ) );
	}

	public function test_existing_dashboard_keeps_its_page_id_and_receipt_url(): void {
		$content = '<!-- wp:group --><div class="wp-block-group"><!-- wp:intercessor/prayer-history /--></div><!-- /wp:group -->';
		$dashboard = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Prayer Dashboard',
				'post_name'    => 'my-prayer-requests',
				'post_content' => $content,
			)
		);
		update_option( 'intercessor_settings', array( Receipt_Code::PAGE_SETTING => $dashboard ) );
		$receipt_url = Receipt_Code::manage_url( 'synthetic-receipt' );

		$pages = Setup_Wizard::provision_pages( array() );

		$this->assertSame( $dashboard, $pages['history'] );
		$this->assertSame( 'my-prayer-requests', get_post_field( 'post_name', $dashboard ) );
		$this->assertSame( $content, get_post_field( 'post_content', $dashboard ) );
		$this->assertSame( $dashboard, Receipt_Code::manage_page_id() );
		$this->assertSame( get_permalink( $dashboard ) . '#receipt=synthetic-receipt', $receipt_url );
		$this->assertSame( $receipt_url, Receipt_Code::manage_url( 'synthetic-receipt' ) );
	}

	public function test_existing_receipt_and_testimony_pages_survive_setup(): void {
		$legacy = self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => '<!-- wp:intercessor/manage-request /-->' ) );
		$testimonies = self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => '<!-- wp:intercessor/prayer-wall {"answeredOnly":true} /-->' ) );
		$this->assertSame( $legacy, Receipt_Code::manage_page_id() );
		$pages = Setup_Wizard::provision_pages( array() );
		$this->assertNotSame( $testimonies, $pages['wall'] );
		$this->assertSame( 'publish', get_post_status( $testimonies ) );
		$this->assertTrue( has_block( 'intercessor/manage-request', $legacy ) );
		$this->assertSame( $pages['history'], Receipt_Code::manage_page_id() );
		update_option( 'intercessor_settings', array( Receipt_Code::PAGE_SETTING => $legacy ) );
		$this->assertSame( $legacy, Receipt_Code::manage_page_id() );
	}

	public function test_onboarding_is_restricted_and_does_not_redirect_on_an_existing_install(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( Setup_Wizard::can_run() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( Setup_Wizard::can_run() );
		delete_option( Setup_Wizard::STATE_OPTION );
		delete_transient( 'intercessor_activation_redirect' );
		update_option( 'intercessor_version', '1.2.0' );
		Setup_Wizard::on_activate();
		$this->assertFalse( get_transient( 'intercessor_activation_redirect' ) );
	}

	public function test_answered_prayers_keep_the_public_scope_and_hide_unapproved_reports(): void {
		$query = new Prayer_Request_Query();
		$public = $query->add_item( array( 'subject' => 'Public answered fixture', 'content' => 'Public', 'status' => 'approved', 'answered_at' => time(), 'praise_report' => 'Approved testimony fixture', 'praise_status' => 'approved' ) );
		$query->add_item( array( 'subject' => 'Unanswered fixture', 'content' => 'Waiting', 'status' => 'approved' ) );
		$query->add_item( array( 'subject' => 'Private answered fixture', 'content' => 'Private', 'status' => 'private', 'is_public' => 0, 'is_team_only' => 1, 'answered_at' => time() ) );
		$pending = $query->add_item( array( 'subject' => 'Another public answered fixture', 'content' => 'Public', 'status' => 'approved', 'answered_at' => time(), 'praise_report' => 'Unapproved testimony fixture', 'praise_status' => 'pending' ) );
		$this->assertSame( 2, $query->count_public_approved( true ) );
		$this->assertEqualsCanonicalizing( array( $public, $pending ), array_column( $query->get_public_approved( array( 'answered' => true ) ), 'id' ) );
		$html = ( new Prayer_Wall_Block() )->render( array(), '' );
		$this->assertStringContainsString( 'Approved testimony fixture', $html );
		$this->assertStringContainsString( '<details class="intercessor-answered">', $html );
		$this->assertStringContainsString( '<summary>View praise report</summary>', $html );
		$this->assertStringContainsString( 'Prayer request answered', $html );
		$this->assertStringNotContainsString( 'Unapproved testimony fixture', $html );
		$this->assertStringNotContainsString( 'Private answered fixture', $html );
		$this->assertStringContainsString( 'Unanswered fixture', $html );
	}
}
