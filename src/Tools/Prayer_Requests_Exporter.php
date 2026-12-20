<?php
/**
 * Prayer requests CSV exporter.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Tools;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Admin\Settings;
use Intercessor\Database\Query\Prayer_Request_Query;
use Intercessor\Database\Query\Requester_Query;

/**
 * Exports all prayer requests to a timestamped CSV file.
 *
 * Column set: ID, Subject, Status, [Prayer Content], Requester Name,
 * Requester Email, Anonymous, Public, Moderator Note, Date Submitted,
 * Date Modified. The Prayer Content column is included or omitted based
 * on the 'export_include_content' plugin setting. The 'export_status_filter'
 * setting restricts the export to a single status when set.
 *
 * Anonymous requests display '[Anonymous]' in the name column and an
 * empty string in the email column regardless of what is stored.
 *
 * Private requests are left out unless the user has export_private_prayers
 * (1.2.0).
 *
 * @since   1.0.0
 * @package Intercessor
 */
final class Prayer_Requests_Exporter extends Abstract_Exporter {

	/**
	 * Return the timestamped CSV download filename.
	 *
	 * @since  1.0.0
	 * @return string Filename in the format 'intercessor-prayer-requests-YYYY-MM-DD.csv'.
	 */
	protected function get_filename(): string {
		return sprintf( 'intercessor-prayer-requests-%s.csv', gmdate( 'Y-m-d' ) );
	}

	/**
	 * Return the ordered column header labels for the CSV.
	 *
	 * When the 'export_include_content' setting is enabled, a 'Prayer Content'
	 * column is spliced in at position 3 (after Status, before Requester Name).
	 *
	 * @since  1.0.0
	 * @return string[] Ordered list of translated column header labels.
	 */
	protected function get_headers(): array {
		$headers = array(
			__( 'ID',             'intercessor' ),
			__( 'Subject',        'intercessor' ),
			__( 'Status',         'intercessor' ),
			__( 'Requester Name', 'intercessor' ),
			__( 'Requester Email','intercessor' ),
			__( 'Anonymous',      'intercessor' ),
			__( 'Public',         'intercessor' ),
			__( 'Moderator Note', 'intercessor' ),
			__( 'Date Submitted', 'intercessor' ),
			__( 'Date Modified',  'intercessor' ),
			__( 'Answered',       'intercessor' ),
			__( 'Praise Report',  'intercessor' ),
			__( 'Praise Report Status', 'intercessor' ),
			'Category ID',
		);

		if ( Settings::get( 'export_include_content', true ) ) {
			array_splice( $headers, 3, 0, array( __( 'Prayer Content', 'intercessor' ) ) );
		}

		return $headers;
	}

	/**
	 * Stream request rows without buffering the full result.
	 *
	 * @return \Generator<int, array<int, scalar>>
	 */
	protected function get_rows_stream(): \Generator {
		$requests = new Prayer_Request_Query();
		$requesters = new Requester_Query();
		$status = Settings::get( 'export_status_filter', '' );
		$filters = '' !== $status && 'all' !== $status ? array( 'status' => $status ) : array();
		$include_content = (bool) Settings::get( 'export_include_content', true );
		$include_private = self::can_export_private();

		foreach ( $requests->iterate_batches( $filters, 50 ) as $batch ) {
			$visible = array_filter( $batch, static fn( $request ): bool => $include_private || ! $request->is_private() );
			$ids = array();
			foreach ( $visible as $request ) {
				if ( ! $request->is_anonymous() && $request->requester_id > 0 ) {
					$ids[ $request->requester_id ] = $request->requester_id;
				}
			}
			$contacts = $requesters->get_items_by_ids( $ids );

			foreach ( $visible as $request ) {
				$anonymous = $request->is_anonymous();
				$contact = $anonymous ? null : ( $contacts[ $request->requester_id ] ?? null );
				$row = array( $request->id, $request->subject, $request->status );
				if ( $include_content ) {
					$row[] = wp_strip_all_tags( $request->content );
				}
				yield array_merge(
					$row,
					array(
						$anonymous || $request->requester_id <= 0 ? __( '[Anonymous]', 'intercessor' ) : ( $contact ? $contact->get_display_name() : '' ),
						$contact ? $contact->email : '',
						$anonymous ? __( 'Yes', 'intercessor' ) : __( 'No', 'intercessor' ),
						$request->is_public() ? __( 'Yes', 'intercessor' ) : __( 'No', 'intercessor' ),
						$request->moderator_note,
						$request->date_created,
						$request->date_modified,
						$request->is_answered() ? gmdate( 'Y-m-d H:i:s', $request->answered_at ) : '',
						$include_content ? $request->praise_report : '',
						$request->praise_status,
						$request->category,
					)
				);
			}
		}
	}
}
