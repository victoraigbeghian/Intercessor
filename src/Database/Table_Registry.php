<?php
/**
 * Database table registry.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Database;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Database\Table\Prayer_Requests_Table;
use Intercessor\Database\Table\Requesters_Table;
use Intercessor\Database\Table\Prayer_History_Table;
use Intercessor\Database\Table\Prayer_Notes_Table;
use Intercessor\Database\Table\Prayed_Counts_Table;
use Intercessor\Database\Table\Requester_Notes_Table;
use Intercessor\Database\Table\Requester_Meta_Table;
use Intercessor\Util\Consent;

/**
 * Registers and installs all BerlinDB-managed database tables.
 *
 * Every Table subclass must be listed in $tables. register() is called on
 * 'init' priority 5 so tables are available before any query class runs.
 * install() is called explicitly during activation to guarantee all tables
 * exist before any other activation code (options, capabilities, etc.) runs.
 *
 * Table installation order matters when rows in one table reference another
 * (logical FK relationships). Parent tables are listed before child tables.
 *
 * @since   1.0.0
 * @package Intercessor
 */
final class Table_Registry {

	public const AUDIENCE_VERSION_OPTION = 'intercessor_audience_version';

	/**
	 * Ordered list of all BerlinDB Table subclass FQCNs.
	 *
	 * Order: requesters and prayer_requests first (parent tables),
	 * then child tables (prayer_history, prayer_notes, prayed_counts).
	 *
	 * @since 1.0.0
	 * @var   list<class-string<\Intercessor\BerlinDB\Table>>
	 */
	private static array $tables = array(
		Requesters_Table::class,
		Prayer_Requests_Table::class,
		Prayer_History_Table::class,
		Prayer_Notes_Table::class,
		Prayed_Counts_Table::class,
		Requester_Notes_Table::class,
		Requester_Meta_Table::class,
	);

	/**
	 * Instantiate each table class to register it with $wpdb.
	 *
	 * Constructing a Table sets $wpdb->{name} and appends to $wpdb->tables.
	 * The constructor also calls maybeUpgrade() which runs dbDelta automatically
	 * when the stored schema version is behind the declared $version.
	 *
	 * @since  1.0.0
	 * @return bool Whether all tables and audience data are ready.
	 */
	public static function register(): bool {
		$ready = true;
		foreach ( self::$tables as $tableClass ) {
			$table = new $tableClass();
			$ready = $table->is_current() && $ready;
		}

		if ( $ready ) {
			self::migrate_audiences();
		}
		return $ready && self::is_audience_ready();
	}

	/**
	 * Force a synchronous upgrade pass on all registered tables.
	 *
	 * Called during activation to guarantee tables exist before any other
	 * activation code runs. Instantiates each Table and explicitly calls
	 * upgrade() to run dbDelta regardless of the stored version, ensuring
	 * a clean install on a fresh WordPress site.
	 *
	 * This is the definitive table-creation path on first activation.
	 *
	 * @since  1.0.0
	 * @return bool Whether all tables and audience data are ready.
	 */
	public static function install(): bool {
		$ready = true;
		foreach ( self::$tables as $tableClass ) {
			$table = new $tableClass( false );
			$table->upgrade();
			$ready = $table->is_current() && $ready;
		}
		if ( $ready ) {
			self::migrate_audiences();
		}
		return $ready && self::is_audience_ready();
	}

	public static function is_audience_ready(): bool {
		return '1' === (string) get_option( self::AUDIENCE_VERSION_OPTION, '' );
	}

	/**
	 * Recover private choices from the old visibility flag and consent records.
	 * The latter cover requests that were already made public by moderation.
	 */
	private static function migrate_audiences(): void {
		if ( self::is_audience_ready() ) {
			return;
		}

		global $wpdb;

		$requests = $wpdb->prefix . 'intercessor_prayer_requests';
		$meta     = $wpdb->prefix . 'intercessor_requester_meta';
		// Consent::record_entry() emitted these two JSON keys first, in this order.
		$private_share = $wpdb->esc_like( '{"type":"share","choice":"private",' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time data migration on plugin tables.
		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i AS request
				 SET request.is_team_only = 1, request.is_public = 0,
				     request.status = IF(request.status = 'approved', 'private', request.status)
				 WHERE request.is_public = 0 OR request.status = 'private'
				    OR EXISTS (
				        SELECT 1 FROM %i AS consent
				         WHERE consent.prayer_request_id = request.id
				           AND consent.meta_key = %s AND consent.meta_value LIKE %s
				    )",
				$requests,
				$meta,
				Consent::META_KEY,
				$private_share
			)
		);

		if ( false !== $result ) {
			update_option( self::AUDIENCE_VERSION_OPTION, '1' );
		}
	}
}
