<?php
/**
 * Requester meta row.
 *
 * @package Intercessor
 * @since   1.2.0
 */

declare(strict_types=1);

namespace Intercessor\Database\Row;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\BerlinDB\Row;

/**
 * One row of intercessor_requester_meta.
 *
 * @since   1.2.0
 * @package Intercessor
 */
final class Requester_Meta extends Row {

	/** @var int Primary key. */
	public int $id = 0;

	/** @var int Requester the row belongs to. */
	public int $requester_id = 0;

	/** @var int Request the fact was recorded with; 0 when none. */
	public int $prayer_request_id = 0;

	/** @var string Key, e.g. 'consent'. */
	public string $meta_key = '';

	/** @var string JSON-encoded value. */
	public string $meta_value = '';

	/** @var string UTC datetime the row was written. */
	public string $date_created = '';

	/**
	 * Cast raw database values.
	 *
	 * @since 1.2.0
	 * @param object $item Raw row.
	 */
	public function __construct( object $item ) {
		parent::__construct( $item );

		$this->id                = (int) $this->id;
		$this->requester_id      = (int) $this->requester_id;
		$this->prayer_request_id = (int) $this->prayer_request_id;
	}

	/**
	 * The decoded value.
	 *
	 * @since  1.2.0
	 * @return array<string, mixed>
	 */
	public function value(): array {
		$decoded = json_decode( $this->meta_value, true );

		return is_array( $decoded ) ? $decoded : array();
	}
}
