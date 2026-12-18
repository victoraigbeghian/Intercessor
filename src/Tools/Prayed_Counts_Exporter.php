<?php
/**
 * Prayed counts CSV exporter.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Tools;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;
use Intercessor\Database\Query\Prayed_Count_Query;
use Intercessor\Database\Query\Prayer_Request_Query;

/**
 * Exports prayed_counts data to a timestamped CSV file in one of two modes.
 *
 * Mode is controlled by the 'export_prayed_mode' plugin setting:
 *
 * Aggregated rows follow request ID order. Detailed rows follow actor record ID order.
 * Detailed exports keep anonymous visitor keys out of the CSV.
 *
 * @since   1.0.0
 * @package Intercessor
 */
final class Prayed_Counts_Exporter extends Abstract_Exporter {

	/**
	 * Return the timestamped CSV download filename.
	 *
	 * @since  1.0.0
	 * @return string Filename in the format 'intercessor-prayed-counts-YYYY-MM-DD.csv'.
	 */
	protected function get_filename(): string {
		return sprintf( 'intercessor-prayed-counts-%s.csv', gmdate( 'Y-m-d' ) );
	}

	/**
	 * Return the ordered column header labels appropriate for the current export mode.
	 *
	 * Returns a four-column set in aggregated mode and an eight-column set in
	 * detailed mode to match the differing row structures produced by get_rows_stream().
	 *
	 * @since  1.0.0
	 * @return string[] Ordered list of translated column header labels.
	 */
	protected function get_headers(): array {
		if ( $this->is_aggregated_mode() ) {
			return array(
				__( 'Prayer Request ID', 'intercessor' ),
				__( 'Subject',           'intercessor' ),
				__( 'Status',            'intercessor' ),
				__( 'Total Prayers',     'intercessor' ),
			);
		}

		return array(
			__( 'ID',                     'intercessor' ),
			__( 'Prayer Request ID',      'intercessor' ),
			__( 'Prayer Request Subject', 'intercessor' ),
			__( 'User ID',                'intercessor' ),
			__( 'Username',               'intercessor' ),
			__( 'Prayer Count',           'intercessor' ),
			__( 'First Prayed',           'intercessor' ),
			__( 'Last Prayed',            'intercessor' ),
		);
	}

	/** @return \Generator<int, array<int, scalar>> */
	protected function get_rows_stream(): \Generator {
		$counts = new Prayed_Count_Query();
		$requests = new Prayer_Request_Query();
		$include_private = self::can_export_private();

		if ( $this->is_aggregated_mode() ) {
			foreach ( $counts->iterate_aggregated_batches() as $batch ) {
				$parents = $requests->get_items_by_ids( array_column( $batch, 'prayer_request_id' ) );
				foreach ( $batch as $record ) {
					$id = (int) $record->prayer_request_id;
					$request = $parents[ $id ] ?? null;
					yield array( $id, $this->subject_for( $request, $include_private ), $request ? $request->status : '', (int) $record->total );
				}
			}
			return;
		}

		foreach ( $counts->iterate_batches() as $batch ) {
			$parents = $requests->get_items_by_ids( array_column( $batch, 'prayer_request_id' ) );
			$usernames = $this->get_usernames( array_column( $batch, 'user_id' ) );
			foreach ( $batch as $record ) {
				yield array(
					$record->id,
					$record->prayer_request_id,
					$this->subject_for( $parents[ $record->prayer_request_id ] ?? null, $include_private ),
					$record->user_id > 0 ? $record->user_id : '',
					$record->user_id > 0 ? ( $usernames[ $record->user_id ] ?? __( '[deleted]', 'intercessor' ) ) : '',
					$record->count,
					$record->date_created,
					$record->date_modified,
				);
			}
		}
	}

	private function is_aggregated_mode(): bool {
		return 'detailed' !== Settings::get( 'export_prayed_mode', 'aggregated' );
	}

	private function subject_for( ?\Intercessor\Database\Row\Prayer_Request $request, bool $include_private ): string {
		if ( ! $request ) {
			return '';
		}
		return $request->is_private() && ! $include_private ? __( '[Private]', 'intercessor' ) : $request->subject;
	}
}
