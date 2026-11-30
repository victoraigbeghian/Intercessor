<?php
/**
 * Requester meta table.
 *
 * @package Intercessor
 * @since   1.2.0
 */

declare(strict_types=1);

namespace Intercessor\Database\Table;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\BerlinDB\Table;
use Intercessor\Database\Schema\Requester_Meta_Schema;

/**
 * Registers and creates {prefix}intercessor_requester_meta.
 *
 * @since   1.2.0
 * @package Intercessor
 */
final class Requester_Meta_Table extends Table {

	/** @var string Table name without the WordPress prefix. */
	protected string $name = 'intercessor_requester_meta';

	/** @var string Schema version. */
	protected string $version = '1.0.0';

	/** @var string Schema class. */
	protected string $schema = Requester_Meta_Schema::class;
}
