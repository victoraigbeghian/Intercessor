<?php
/**
 * Unit tests for upgrades from WordPress.org Intercessor 1.2.0.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);
namespace Intercessor\Tests\Unit;

use Intercessor\Roles;
use Intercessor\Upgrader;
use PHPUnit\Framework\TestCase;

final class UpgraderTest extends TestCase {
	private ?array $previous_options;
	private ?object $previous_roles;

	protected function setUp(): void {
		parent::setUp();

		$this->previous_options = $GLOBALS['intercessor_test_options'] ?? null;
		$this->previous_roles   = $GLOBALS['wp_roles'] ?? null;
		$GLOBALS['intercessor_test_options'] = array();
		$GLOBALS['wp_roles'] = new class() {
			public array $roles = array(
				'administrator'            => array( 'manage_options' => true ),
				Roles::ROLE_PRAYER_MANAGER  => array( 'publish_pages' => true ),
				Roles::ROLE_PRAYER_WARRIOR  => array( 'read' => true, Roles::CAP_EDIT_PRAYERS => true ),
				Roles::ROLE_REQUESTER       => array( 'read' => true, Roles::CAP_VIEW_REPORTS => true ),
				'former_exporter'           => array( Roles::CAP_EXPORT_PRIVATE => true ),
			);

			public function add_cap( string $role, string $capability ): void {
				$this->roles[ $role ][ $capability ] = true;
			}

			public function remove_cap( string $role, string $capability ): void {
				unset( $this->roles[ $role ][ $capability ] );
			}

			public function is_role( string $role ): bool {
				return isset( $this->roles[ $role ] );
			}
		};
	}

	protected function tearDown(): void {
		$GLOBALS['intercessor_test_options'] = $this->previous_options;
		$GLOBALS['wp_roles'] = $this->previous_roles;
		parent::tearDown();
	}

	public function test_upgrade_resyncs_roles_and_preserves_receipt_and_notification_settings(): void {
		update_option( 'intercessor_version', '1.2.0' );
		$settings = array( 'receipt_manage_page' => 42, 'cron_send_hour' => 7, 'cron_send_minute' => 30 );
		update_option( 'intercessor_settings', $settings );
		update_option( 'intercessor_receipt_key', 'synthetic-receipt-key' );

		Upgrader::maybe_upgrade();

		$roles = $GLOBALS['wp_roles']->roles;
		$this->assertSame( INTERCESSOR_VERSION, get_option( 'intercessor_version' ) );
		$this->assertSame( $settings, get_option( 'intercessor_settings' ) );
		$this->assertSame( 'synthetic-receipt-key', get_option( 'intercessor_receipt_key' ) );
		$this->assertTrue( $roles['administrator'][ Roles::CAP_EXPORT_PRIVATE ] );
		$this->assertTrue( $roles[ Roles::ROLE_PRAYER_MANAGER ][ Roles::CAP_EDIT_PRAYERS ] );
		$this->assertTrue( $roles[ Roles::ROLE_PRAYER_MANAGER ]['publish_pages'] );
		$this->assertArrayNotHasKey( Roles::CAP_EXPORT_PRIVATE, $roles[ Roles::ROLE_PRAYER_MANAGER ] );
		$this->assertSame( array( 'read' => true, Roles::CAP_READ_PRIVATE_PRAYERS => true ), $roles[ Roles::ROLE_PRAYER_WARRIOR ] );
		$this->assertSame( array( 'read' => true ), $roles[ Roles::ROLE_REQUESTER ] );
		$this->assertArrayNotHasKey( Roles::CAP_EXPORT_PRIVATE, $roles['former_exporter'] );
	}

	public function test_a_request_on_the_current_version_does_not_repeat_the_upgrade(): void {
		update_option( 'intercessor_version', INTERCESSOR_VERSION );
		$roles = $GLOBALS['wp_roles']->roles;

		Upgrader::maybe_upgrade();

		$this->assertSame( $roles, $GLOBALS['wp_roles']->roles );
		$this->assertSame( INTERCESSOR_VERSION, get_option( 'intercessor_version' ) );
	}
}
