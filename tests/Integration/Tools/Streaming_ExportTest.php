<?php
/**
 * Integration coverage for the production CSV generators and writer.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);

namespace Intercessor\Tests\Integration\Tools;

use Intercessor\Database\Query\Prayed_Count_Query;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;
use Intercessor\Roles;
use Intercessor\Tools\Abstract_Exporter;
use Intercessor\Tools\Prayed_Counts_Exporter;
use Intercessor\Tools\Prayer_Requests_Exporter;
use Intercessor\Tools\Requesters_Exporter;
use ReflectionMethod;
use WP_UnitTestCase;

final class Streaming_ExportTest extends WP_UnitTestCase {

	private function rows( Abstract_Exporter $exporter ): \Generator {
		$method = new ReflectionMethod( $exporter, 'get_rows_stream' );
		$method->setAccessible( true );
		return $method->invoke( $exporter );
	}

	public function test_request_export_resumes_after_filtered_batches_and_keeps_csv_privacy(): void {
		$requests = new Prayer_Request_Query();
		$requester = ( new Requester_Query() )->add_item( array( 'name' => 'Synthetic name', 'email' => 'synthetic@example.test' ) );
		for ( $i = 0; $i < 52; ++$i ) {
			$requests->add_item( array( 'requester_id' => $requester, 'subject' => 'Team only', 'is_team_only' => 1, 'status' => 'private' ) );
		}
		$public = $requests->add_item( array(
			'requester_id' => $requester, 'subject' => '=1+1', 'status' => 'approved',
			'content' => 'Synthetic body', 'is_anonymous' => 1, 'praise_report' => 'Synthetic praise',
		) );
		$exporter = new Prayer_Requests_Exporter();
		update_option( 'intercessor_settings', array( 'export_include_content' => false ) );
		wp_set_current_user( 0 );

		$csv = new \SplTempFileObject();
		$writer = new ReflectionMethod( Abstract_Exporter::class, 'write_csv' );
		$writer->setAccessible( true );
		$writer->invoke( $exporter, $csv );
		$csv->rewind();
		$this->assertSame( "\xEF\xBB\xBF", $csv->fread( 3 ) );
		$headers = $csv->fgetcsv( ',', '"', '' );
		$row = $csv->fgetcsv( ',', '"', '' );
		$this->assertCount( count( $headers ), $row );
		$this->assertSame( (string) $public, $row[0] );
		$this->assertSame( "'=1+1", $row[1] );
		$this->assertSame( '[Anonymous]', $row[3] );
		$this->assertSame( '', $row[4] );
		$this->assertNotContains( 'Prayer Content', $headers );
		$this->assertNotContains( 'Synthetic praise', $row );
		// PHP 8.0 can return null at EOF. Check that no bytes remain after the public row.
		$this->assertSame( $csv->fstat()['size'], $csv->ftell(), 'Unexpected data after the public CSV row.' );

		update_option( 'intercessor_settings', array( 'export_status_filter' => 'approved', 'export_include_content' => true ) );
		$row = iterator_to_array( $this->rows( $exporter ), false )[0];
		$this->assertSame( 'Synthetic body', $row[3] );
		$this->assertSame( 'Synthetic praise', $row[12] );
	}

	public function test_requester_export_is_lazy_and_batches_related_queries(): void {
		$requesters = new Requester_Query();
		$requests = new Prayer_Request_Query();
		$ids = array();
		for ( $i = 0; $i < 103; ++$i ) {
			$ids[] = $requesters->add_item( array( 'email' => "batch-$i@example.test" ) );
		}
		$requests->add_item( array( 'requester_id' => $ids[0], 'subject' => 'First' ) );
		$requests->add_item( array( 'requester_id' => $ids[0], 'subject' => 'Second' ) );
		$requests->add_item( array( 'requester_id' => $ids[102], 'subject' => 'Third' ) );
		$selects = array();
		$observe = static function ( string $sql ) use ( &$selects ): string {
			if ( str_starts_with( ltrim( $sql ), 'SELECT' ) && str_contains( $sql, 'intercessor_' ) ) {
				$selects[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $observe );
		try {
			$stream = $this->rows( new Requesters_Exporter() );
			$this->assertSame( array(), $selects );
			$this->assertSame( 2, $stream->current()[8] );
			$this->assertCount( 3, $selects );
			// A new high ID may arrive while the download is already underway.
			$requesters->add_item( array( 'email' => 'late@example.test' ) );
			$rows = iterator_to_array( $stream, false );
			$this->assertSame( $ids, array_column( $rows, 0 ) );
			$this->assertSame( 1, $rows[102][8] );
			$this->assertCount( 5, $selects );
			$this->assertSame( 2, count( array_filter( $selects, static fn( $sql ) => str_contains( $sql, 'LIMIT 100' ) ) ) );
		} finally {
			remove_filter( 'query', $observe );
		}
	}

	public function test_both_count_modes_stream_across_boundaries_and_mask_private_subjects(): void {
		$requests = new Prayer_Request_Query();
		$counts = new Prayed_Count_Query();
		$ids = array();
		for ( $i = 0; $i < 103; ++$i ) {
			$id = $requests->add_item( array( 'subject' => "Request $i", 'is_team_only' => (int) ( 102 === $i ) ) );
			$ids[] = $id;
			$counts->add_item( array( 'prayer_request_id' => $id, 'anonymous_key' => 'synthetic-visitor-key', 'count' => 2 ) );
		}
		$counts->add_item( array( 'prayer_request_id' => $ids[102], 'anonymous_key' => 'second-visitor-key', 'count' => 3 ) );
		$exporter = new Prayed_Counts_Exporter();
		wp_set_current_user( 0 );

		$row = iterator_to_array( $this->rows( $exporter ), false );
		$this->assertSame( $ids, array_column( $row, 0 ) );
		$this->assertSame( '[Private]', $row[102][1] );
		$this->assertSame( 5, $row[102][3] );
		update_option( 'intercessor_settings', array( 'export_prayed_mode' => 'detailed' ) );
		$row = iterator_to_array( $this->rows( $exporter ), false );
		$this->assertCount( 104, $row );
		$this->assertSame( '[Private]', $row[103][2] );
		$this->assertCount( 8, $row[103] );
		$this->assertNotContains( 'second-visitor-key', $row[103] );

		$editor = self::factory()->user->create_and_get();
		$editor->add_cap( Roles::CAP_EXPORT_PRIVATE );
		wp_set_current_user( $editor->ID );
		$row = iterator_to_array( $this->rows( $exporter ), false );
		$this->assertSame( 'Request 102', $row[103][2] );
	}
}
