<?php
/**
 * Requester meta table schema.
 *
 * @package Intercessor
 * @since   1.2.0
 */

declare(strict_types=1);

namespace Intercessor\Database\Schema;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\BerlinDB\Schema;

/**
 * Column definitions for intercessor_requester_meta.
 *
 * One row per recorded fact about a requester, most importantly each consent
 * they gave (GDPR Art. 7(1): the controller must be able to show who agreed
 * to what, and when). Rows are append-only: a new submission adds rows, it
 * never overwrites earlier ones. Successor of the requestermeta table used
 * up to version 1.1.0.
 *
 * @since   1.2.0
 * @package Intercessor
 */
final class Requester_Meta_Schema extends Schema {

	/**
	 * Column definitions.
	 *
	 * @since 1.2.0
	 * @var   array<int, array<string, mixed>>
	 */
	public array $columns = array(
		array(
			'name'     => 'id',
			'type'     => 'bigint',
			'length'   => '20',
			'unsigned' => true,
			'extra'    => 'auto_increment',
			'primary'  => true,
			'sortable' => true,
		),
		array(
			'name'     => 'requester_id',
			'type'     => 'bigint',
			'length'   => '20',
			'unsigned' => true,
			'default'  => '0',
			'sortable' => true,
		),
		// The request the fact was recorded with; 0 when not tied to one.
		array(
			'name'     => 'prayer_request_id',
			'type'     => 'bigint',
			'length'   => '20',
			'unsigned' => true,
			'default'  => '0',
			'sortable' => true,
		),
		array(
			'name'     => 'meta_key',
			'type'     => 'varchar',
			'length'   => '64',
			'default'  => '',
			'sortable' => true,
		),
		// JSON object. longtext cannot carry a plain KEY index, so it is not
		// searchable (that would make dbDelta fail).
		array(
			'name'    => 'meta_value',
			'type'    => 'longtext',
			'default' => '',
		),
		array(
			'name'       => 'date_created',
			'type'       => 'datetime',
			'default'    => '0000-00-00 00:00:00',
			'created'    => true,
			'date_query' => true,
			'sortable'   => true,
		),
	);
}
