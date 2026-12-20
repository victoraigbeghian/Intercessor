<?php
/**
 * BerlinDB table definition for prayer_requests.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Database\Table;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\BerlinDB\Table;
use Intercessor\Database\Schema\Prayer_Requests_Schema;

/**
 * BerlinDB Table definition for `{prefix}intercessor_prayer_requests`.
 *
 * BerlinDB calls upgrade() when the stored schema version is behind $version.
 * To add a migration: bump $version, add ALTER TABLE logic before parent::upgrade().
 *
 * @since   1.0.0
 * @package Intercessor
 */
final class Prayer_Requests_Table extends Table {

	/**
	 * Table name without the global $wpdb->prefix.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $name = 'intercessor_prayer_requests';

	/**
	 * Semver string; bump to trigger upgrade().
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $version = '1.0.6';

	/**
	 * Fully-qualified Schema subclass that defines the column set.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $schema = Prayer_Requests_Schema::class;

	/**
	 * Index the public wall, requester history and retention scans.
	 */
	protected function additional_indexes(): array {
		return array(
			'public_wall'    => array( 'status', 'is_public', 'is_team_only', 'date_created', 'id' ),
			'requester_date' => array( 'requester_id', 'date_created' ),
			'retention_date' => array( 'status', 'date_modified', 'id' ),
			'category_status' => array( 'category', 'status', 'id' ),
		);
	}
}
