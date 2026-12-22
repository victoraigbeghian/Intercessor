<?php
/**
 * Requesters CSV exporter.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Tools;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Database\Query\Requester_Query;
use Intercessor\Database\Query\Prayer_Request_Query;

/**
 * Exports the full requester database to a timestamped CSV file.
 *
 * Column set: ID, Name, Email, Status, WP User ID, WP Username,
 * Total Requests, Date Registered, Date Modified.
 *
 * Request totals and WordPress usernames are loaded once per batch.
 *
 * @since   1.0.0
 * @package Intercessor
 */
final class Requesters_Exporter extends Abstract_Exporter {

	/**
	 * Return the timestamped CSV download filename.
	 *
	 * @since  1.0.0
	 * @return string Filename in the format 'intercessor-requesters-YYYY-MM-DD.csv'.
	 */
	protected function get_filename(): string {
		return sprintf( 'intercessor-requesters-%s.csv', gmdate( 'Y-m-d' ) );
	}

	/**
	 * Return the ordered column header labels for the CSV.
	 *
	 * @since  1.0.0
	 * @return string[] Ordered list of translated column header labels.
	 */
	protected function get_headers(): array {
		return array(
			__( 'ID',               'intercessor' ),
			__( 'First Name',       'intercessor' ),
			__( 'Last Name',        'intercessor' ),
			__( 'Display Name',     'intercessor' ),
			__( 'Email',            'intercessor' ),
			__( 'Status',           'intercessor' ),
			__( 'WP User ID',       'intercessor' ),
			__( 'WP Username',      'intercessor' ),
			__( 'Total Requests',   'intercessor' ),
			__( 'Date Registered',  'intercessor' ),
			__( 'Date Modified',    'intercessor' ),
		);
	}

	/**
	 * Stream requester rows with one grouped request count per batch.
	 *
	 * @return \Generator<int, array<int, scalar>>
	 */
	protected function get_rows_stream(): \Generator {
		$requesters = new Requester_Query();
		$requests = new Prayer_Request_Query();

		foreach ( $requesters->iterate_batches() as $batch ) {
			$counts = $requests->count_by_requester( array_column( $batch, 'id' ) );
			$usernames = $this->get_usernames( array_column( $batch, 'wp_user_id' ) );
			foreach ( $batch as $requester ) {
				yield array(
					$requester->id,
					$requester->get_first_name(),
					$requester->get_last_name(),
					$requester->get_display_name(),
					$requester->email,
					$requester->status,
					$requester->wp_user_id > 0 ? $requester->wp_user_id : '',
					$requester->wp_user_id > 0 ? ( $usernames[ $requester->wp_user_id ] ?? __( '[deleted]', 'intercessor' ) ) : '',
					$counts[ $requester->id ] ?? 0,
					$requester->date_created,
					$requester->date_modified,
				);
			}
		}
	}
}
