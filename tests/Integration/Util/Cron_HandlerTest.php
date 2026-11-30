<?php
/**
 * Integration tests for the prayed-for notification run (1.2.0).
 *
 * @package Intercessor\Tests\Integration\Util
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Util;

use Intercessor\Database\Query\Prayed_Count_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Util\Cron_Handler;
use WP_UnitTestCase;

/**
 * Emails go out once per new count, even when a run is cut short.
 */
class Cron_HandlerTest extends WP_UnitTestCase {

	/** @var string[] Recipients, in order. */
	private array $sent = array();

	protected function setUp(): void {
		parent::setUp();
		update_option( 'intercessor_settings', array( 'cron_notify_prayed' => '1' ) );
		delete_option( Cron_Handler::NOTIFIED_OPTION );
		delete_transient( Cron_Handler::LOCK_TRANSIENT );
		wp_clear_scheduled_hook( Cron_Handler::CONTINUE_HOOK );
		$this->sent = array();
		add_filter( 'pre_wp_mail', function ( $r, $atts ) { $this->sent[] = $atts['to']; return true; }, 10, 2 );
	}

	/** Create an approved request for a new requester and pray for it $times times. */
	private function request( string $who, int $times ): int {
		$rid = ( new Requester_Query() )->find_or_create( "$who@example.org", $who, '' );
		$id  = (int) ( new Prayer_Request_Query() )->add_item( array( 'requester_id' => $rid, 'subject' => $who, 'content' => 'x', 'status' => 'approved' ) );
		for ( $i = 0; $i < $times; $i++ ) {
			( new Prayed_Count_Query() )->record_prayer( $id, 0, "$who-$i" );
		}
		return $id;
	}

	public function test_only_prayed_for_requests_are_emailed_and_only_once_per_count(): void {
		$this->request( 'none', 0 );
		$eight = $this->request( 'eight', 8 );

		( new Cron_Handler() )->run();
		( new Cron_Handler() )->run();
		$this->assertSame( array( 'eight@example.org' ), $this->sent, 'no repeat while the count stays 8' );

		( new Prayed_Count_Query() )->record_prayer( $eight, 0, 'new' );
		( new Cron_Handler() )->run();
		$this->assertSame( array( 'eight@example.org', 'eight@example.org' ), $this->sent, 'emailed again at 9' );
	}

	public function test_progress_is_saved_after_each_email(): void {
		$ids  = array( 'first@example.org' => $this->request( 'first', 2 ), 'second@example.org' => $this->request( 'second', 3 ) );
		$seen = null;
		$n    = 0;

		// When the second email goes out, the first must already be saved:
		// a run that dies here must not send the first email again next time.
		add_filter( 'pre_wp_mail', function ( $r, $atts ) use ( &$seen, &$n, &$first_to ) {
			if ( 1 === ++$n ) {
				$first_to = $atts['to'];
			} else {
				$seen = json_decode( (string) get_option( Cron_Handler::NOTIFIED_OPTION ), true );
			}
			return $r;
		}, 5, 2 );

		( new Cron_Handler() )->run();

		$this->assertSame( 2, $n );
		$this->assertSame( array( (string) $ids[ $first_to ] ), array_map( 'strval', array_keys( $seen ) ) );
	}

	public function test_a_failing_email_does_not_stop_the_rest(): void {
		$this->request( 'broken', 1 );
		$this->request( 'fine', 1 );
		add_filter( 'intercessor_pray_notification_to', static function ( $to ) {
			if ( 'broken@example.org' === $to ) {
				throw new \RuntimeException( 'mail plugin error' );
			}
			return $to;
		} );

		( new Cron_Handler() )->run();

		$this->assertSame( array( 'fine@example.org' ), $this->sent );
	}

	public function test_large_runs_continue_in_batches(): void {
		add_filter( 'intercessor_pray_notification_batch_size', static fn() => 2 );
		foreach ( array( 'a', 'b', 'c' ) as $who ) {
			$this->request( $who, 1 );
		}

		( new Cron_Handler() )->run();
		$this->assertCount( 2, $this->sent );
		$this->assertNotFalse( wp_next_scheduled( Cron_Handler::CONTINUE_HOOK ) );

		( new Cron_Handler() )->continue_run();
		$sent = $this->sent;
		sort( $sent );
		$this->assertSame( array( 'a@example.org', 'b@example.org', 'c@example.org' ), $sent, 'each one once' );

		( new Cron_Handler() )->run();
		$this->assertCount( 3, $this->sent, 'nothing left to send' );
	}

	public function test_only_one_run_at_a_time(): void {
		$this->request( 'locked', 1 );
		set_transient( Cron_Handler::LOCK_TRANSIENT, time(), 60 );

		( new Cron_Handler() )->run();
		$this->assertSame( array(), $this->sent );

		delete_transient( Cron_Handler::LOCK_TRANSIENT );
		( new Cron_Handler() )->run();
		$this->assertSame( array( 'locked@example.org' ), $this->sent );
	}
}
