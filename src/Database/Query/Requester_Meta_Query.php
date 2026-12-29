<?php
/**
 * Requester meta query.
 *
 * @package Intercessor
 * @since   1.2.0
 */

declare(strict_types=1);

namespace Intercessor\Database\Query;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\BerlinDB\Query;
use Intercessor\Database\Row\Requester_Meta;
use Intercessor\Database\Schema\Requester_Meta_Schema;

/**
 * Reads and writes intercessor_requester_meta.
 *
 * @since   1.2.0
 * @package Intercessor
 */
final class Requester_Meta_Query extends Query {

	protected string $prefix = 'intercessor';

	protected string $table_name = 'requester_meta';

	protected string $table_alias = 'rm';

	protected string $table_schema = Requester_Meta_Schema::class;

	protected string $item_name = 'requester_meta';

	protected string $item_name_plural = 'requester_metas';

	protected string $item_shape = Requester_Meta::class;

	/**
	 * Append a row.
	 *
	 * @since  1.2.0
	 * @param  int                  $requester_id      Requester ID.
	 * @param  string               $key               Meta key.
	 * @param  array<string, mixed> $value             Value, stored as JSON.
	 * @param  int                  $prayer_request_id Request it was recorded with, or 0.
	 * @return int|false                               New row ID, or false.
	 */
	public function add_meta( int $requester_id, string $key, array $value, int $prayer_request_id = 0 ): int|false {
		$key = sanitize_key( $key );
		$json = wp_json_encode( $value );
		if ( $requester_id <= 0 || $key === '' || false === $json ) {
			return false;
		}

		return $this->add_item(
			array(
				'requester_id'      => $requester_id,
				'prayer_request_id' => $prayer_request_id,
				// Columns of Intercessor's own indexed table, not WordPress meta tables.
				'meta_key'          => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'        => $json, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}

	/**
	 * All rows for a requester, oldest first, optionally for one key.
	 *
	 * @since  1.2.0
	 * @param  int         $requester_id Requester ID.
	 * @param  string|null $key          Meta key, or null for every key.
	 * @return Requester_Meta[]
	 */
	public function get_for_requester( int $requester_id, ?string $key = null ): array {
		$args = array(
			'requester_id' => $requester_id,
			'orderby'      => 'id',
			'order'        => 'ASC',
			'number'       => 0,
		);

		if ( $key !== null ) {
			// Indexed column of Intercessor's own table, not a WordPress meta query.
			$args['meta_key'] = $key; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}

		return $this->get_items( $args );
	}

	/**
	 * Delete every row of a requester.
	 *
	 * @since  1.2.0
	 * @param  int $requester_id Requester ID.
	 * @return bool              True on success.
	 */
	public function delete_all_for_requester( int $requester_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->delete( $this->fq_table_name, array( 'requester_id' => $requester_id ), array( '%d' ) );
	}

	public function delete_all_for_request( int $request_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; reads and writes here must not be stale.
		return false !== $wpdb->delete( $this->fq_table_name, array( 'prayer_request_id' => $request_id ), array( '%d' ) );
	}
}
