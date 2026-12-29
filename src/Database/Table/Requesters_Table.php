<?php
/**
 * BerlinDB table definition for requesters.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Database\Table;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\BerlinDB\Table;
use Intercessor\Database\Requester_Identity_Migration;
use Intercessor\Database\Schema\Requesters_Schema;

/**
 * BerlinDB Table definition for `{prefix}intercessor_requesters`.
 *
 * @since   1.0.0
 * @package Intercessor
 */
final class Requesters_Table extends Table {

	/**
	 * Table name without the global $wpdb->prefix.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $name = 'intercessor_requesters';

	/**
	 * Semver string; bump to trigger upgrade().
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $version = '1.0.3';

	/**
	 * Fully-qualified Schema subclass that defines the column set.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $schema = Requesters_Schema::class;

	/**
	 * Run schema migrations and call dbDelta via parent.
	 *
	 * parent::upgrade() MUST be called to run dbDelta and persist the version.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	protected function complete_upgrade(): bool {
		global $wpdb;

		$create = function () use ( $wpdb ): bool {
			return false !== $wpdb->query(
				$wpdb->prepare(
					"ALTER TABLE %i ADD COLUMN requester_identity binary(32) GENERATED ALWAYS AS (
						CASE
							WHEN identity_conflict <> 0 THEN NULL
							WHEN wp_user_id > 0 THEN UNHEX(SHA2(CONCAT('u:', wp_user_id), 256))
							WHEN TRIM(email) <> '' THEN UNHEX(SHA2(CONCAT('g:', LOWER(TRIM(email))), 256))
							ELSE NULL
						END
					) STORED",
					$this->table_name
				)
			);
		};
		if ( ! $this->ensure_generated_column( 'requester_identity', $create ) ) {
			return false;
		}

		$columns = array( 'requester_identity' );
		$existing = $this->has_unique_index( 'requester_identity_unique', $columns );
		return $existing ?? ( Requester_Identity_Migration::clean( $this->table_name )
			&& false !== $wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD UNIQUE INDEX requester_identity_unique (requester_identity)',
					$this->table_name
				)
			)
			&& true === $this->has_unique_index( 'requester_identity_unique', $columns ) );
	}
}
