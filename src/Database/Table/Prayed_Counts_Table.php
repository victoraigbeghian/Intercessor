<?php
/**
 * BerlinDB table definition for prayed_counts.
 *
 * @package Intercessor
 * @since   1.1.0
 */
declare(strict_types=1);

namespace Intercessor\Database\Table;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\BerlinDB\Table;
use Intercessor\Database\Prayed_Count_Migration;
use Intercessor\Database\Schema\Prayed_Counts_Schema;

/**
 * BerlinDB Table definition for `{prefix}intercessor_prayed_counts`.
 *
 * Registers the prayed_counts interaction table with $wpdb and manages its
 * schema via dbDelta. To add or modify columns in a future release, bump
 * $version and add ALTER TABLE statements in upgrade() before the parent call.
 *
 * @since   1.1.0
 * @package Intercessor
 */
final class Prayed_Counts_Table extends Table {

	/**
	 * Table name without the global $wpdb->prefix.
	 *
	 * @since 1.1.0
	 * @var   string
	 */
	protected string $name = 'intercessor_prayed_counts';

	/**
	 * Semver string; bump to trigger a schema upgrade via upgrade().
	 *
	 * @since 1.1.0
	 * @var   string
	 */
	protected string $version = '1.0.2';

	/**
	 * Fully-qualified Schema subclass that defines the column set.
	 *
	 * @since 1.1.0
	 * @var   string
	 */
	protected string $schema = Prayed_Counts_Schema::class;

	/**
	 * Index the locking read for an actor on a specific prayer request.
	 */
	protected function additional_indexes(): array {
		return array(
			'request_actor' => array( 'prayer_request_id', 'user_id', 'anonymous_key' ),
		);
	}

	protected function complete_upgrade(): bool {
		global $wpdb;

		$create = function () use ( $wpdb ): bool {
			return false !== $wpdb->query(
				$wpdb->prepare(
					"ALTER TABLE %i ADD COLUMN guest_actor varbinary(256) GENERATED ALWAYS AS (
						CASE WHEN user_id > 0 THEN '' WHEN anonymous_key <> '' THEN CAST(anonymous_key AS BINARY) ELSE NULL END
					) STORED",
					$this->table_name
				)
			);
		};
		if ( ! $this->ensure_generated_column( 'guest_actor', $create ) ) {
			return false;
		}

		$columns = array( 'prayer_request_id', 'user_id', 'guest_actor' );
		$existing = $this->has_unique_index( 'request_actor_unique', $columns );
		return $existing ?? ( Prayed_Count_Migration::clean( $this->table_name )
			&& false !== $wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD UNIQUE INDEX request_actor_unique (prayer_request_id, user_id, guest_actor)',
					$this->table_name
				)
			)
			&& true === $this->has_unique_index( 'request_actor_unique', $columns ) );
	}
}
