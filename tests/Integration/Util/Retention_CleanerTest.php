<?php
/**
 * Integration tests for the retention cleanup (1.2.0).
 *
 * @package Intercessor\Tests\Integration\Util
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Util;

use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Util\Retention_Cleaner;
use WP_UnitTestCase;

/**
 * Expired requests and orphaned guest requesters are found and deleted.
 */
class Retention_CleanerTest extends WP_UnitTestCase {

	private function request( int $requester_id, string $status, string $modified ): int {
		return (int) ( new Prayer_Request_Query() )->add_item(
			array( 'requester_id' => $requester_id, 'subject' => 'S', 'content' => 'C', 'status' => $status, 'date_modified' => $modified )
		);
	}

	public function test_off_by_default(): void {
		delete_option( 'intercessor_settings' );
		$this->assertSame( array(), ( new Retention_Cleaner() )->run() );
	}

	public function test_enabled_cleanup_reports_a_missing_schedule(): void {
		update_option( 'intercessor_settings', array( 'retention_enabled' => '1' ) );
		Retention_Cleaner::unschedule();
		$this->assertStringContainsString( 'no run is scheduled', Retention_Cleaner::last_run_summary() );
	}

	public function test_deletes_only_expired_requests_in_chosen_statuses(): void {
		$rq    = new Requester_Query();
		$guest = (int) $rq->add_item( array( 'first_name' => 'G', 'email' => 'g@example.org', 'date_modified' => '2020-01-01 00:00:00' ) );
		$other = (int) $rq->add_item( array( 'first_name' => 'O', 'email' => 'o@example.org', 'date_modified' => '2020-01-01 00:00:00' ) );

		$old_rejected = $this->request( $guest, 'rejected', '2020-01-01 00:00:00' );
		$old_pending  = $this->request( $other, 'pending', '2020-01-01 00:00:00' );
		$new_rejected = $this->request( $other, 'rejected', gmdate( 'Y-m-d H:i:s' ) );
		$old_approved = $this->request( $other, 'approved', '2020-01-01 00:00:00' );

		update_option( 'intercessor_settings', array( 'retention_enabled' => '1', 'retention_months' => 12 ) );

		$summary = ( new Retention_Cleaner() )->run();

		$query = new Prayer_Request_Query();
		$this->assertSame( 1, $summary['requests'] );
		$this->assertFalse( $query->get_item( $old_rejected ) );
		$this->assertNotFalse( $query->get_item( $old_pending ), 'Pending is never deleted.' );
		$this->assertNotFalse( $query->get_item( $new_rejected ), 'Recent requests are kept.' );
		$this->assertNotFalse( $query->get_item( $old_approved ), 'Approved is not in the default statuses.' );

		$this->assertSame( 1, $summary['requesters'] );
		$this->assertFalse( $rq->get_item( $guest ), 'Guest left with no requests is deleted.' );
		$this->assertNotFalse( $rq->get_item( $other ), 'Requester with requests is kept.' );
	}
}
