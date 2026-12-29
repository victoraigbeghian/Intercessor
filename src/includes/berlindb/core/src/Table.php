<?php
/**
 * Table base class of Intercessor's custom-table data layer.
 *
 * Written for Intercessor and modelled on the structure of BerlinDB
 * (https://github.com/berlindb/core). It is not a copy of that library and
 * does not share its API; see wiki/Architecture.md for the differences.
 *
 * License: GPL-2.0-or-later
 *
 * @package Intercessor
 * @since   1.0.0
 */

declare(strict_types=1);

namespace Intercessor\BerlinDB;

/**
 * Manages a single WordPress database table via dbDelta.
 *
 * Subclasses declare three properties to configure the table:
 * - $name    — table name without the global $wpdb->prefix
 * - $version — semver string; bump to trigger a schema upgrade
 * - $schema  — fully-qualified Schema subclass name
 *
 * On construction the class resolves the fully-qualified table name,
 * registers it as a named property on the global $wpdb object, and calls
 * upgrade() when the installed schema version stored in the WordPress options
 * table is behind the declared $version.
 *
 * @since   1.0.0
 * @package Intercessor
 */
abstract class Table {

	// -------------------------------------------------------------------------
	// Subclass-defined properties
	// -------------------------------------------------------------------------

	/**
	 * Table name without the global $wpdb->prefix.
	 *
	 * For example: 'intercessor_prayer_requests'. The global prefix is
	 * prepended automatically in __construct().
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $name = '';

	/**
	 * Semver string used to track the installed schema version.
	 *
	 * Bump this value whenever the column set changes. The constructor
	 * compares it against the stored option and calls upgrade() when behind.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $version = '1.0.0';

	/**
	 * Fully-qualified Schema subclass name describing this table's columns.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $schema = '';

	// -------------------------------------------------------------------------
	// Runtime state
	// -------------------------------------------------------------------------

	/**
	 * Fully-qualified table name including $wpdb->prefix.
	 *
	 * Populated in __construct() as $wpdb->prefix . $this->name.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected string $table_name = '';

	/**
	 * Lazily-resolved Schema instance, populated on first call to getSchema().
	 *
	 * @since 1.0.0
	 * @var   Schema|null
	 */
	private ?Schema $schema_instance = null;

	/**
	 * WordPress option key used to persist the currently-installed schema version.
	 *
	 * Derived from the table name as '{name}_db_version'. Because every table
	 * $name already begins with the plugin prefix (e.g. 'intercessor_prayer_requests'),
	 * the resulting option name is prefixed and collision-safe in wp_options.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	private string $db_version_key = '';

	// -------------------------------------------------------------------------
	// Constructor
	// -------------------------------------------------------------------------

	/**
	 * Resolve the full table name, register with $wpdb, and maybe upgrade the schema.
	 *
	 * Guards against duplicate $wpdb property and tables[] registration when
	 * the same table class is instantiated more than once per request (e.g.
	 * TableRegistry::register() followed by TableRegistry::install()).
	 *
	 * @since 1.0.0
	 */
	public function __construct( bool $auto_upgrade = true ) {
		global $wpdb;

		$this->table_name     = $wpdb->prefix . $this->name;
		$this->db_version_key = $this->name . '_db_version';

		// Register as a named property on $wpdb so that
		// $wpdb->intercessor_prayer_requests etc. resolve correctly.
		if ( ! isset( $wpdb->{$this->name} ) ) {
			$wpdb->{$this->name} = $this->table_name;
		}

		// Add to $wpdb->tables only once to avoid duplicate entries.
		if ( ! in_array( $this->name, $wpdb->tables, true ) ) {
			$wpdb->tables[] = $this->name;
		}

		if ( $auto_upgrade ) {
			$this->maybeUpgrade();
		}
	}

	// -------------------------------------------------------------------------
	// Schema helpers
	// -------------------------------------------------------------------------

	/**
	 * Return the lazily-resolved Schema instance for this table.
	 *
	 * Constructs the class declared in $schema on the first call and caches
	 * it for subsequent calls within the same request.
	 *
	 * @since  1.0.0
	 * @return Schema Configured schema instance describing this table's columns.
	 */
	protected function getSchema(): Schema {
		if ( $this->schema_instance === null ) {
			$schemaClass           = $this->schema;
			$this->schema_instance = new $schemaClass();
		}

		return $this->schema_instance;
	}

	// -------------------------------------------------------------------------
	// Install / upgrade
	// -------------------------------------------------------------------------

	/**
	 * Run upgrade() only when the installed schema version is behind $version.
	 *
	 * Reads the stored version from the WordPress options table and compares
	 * it to $version using version_compare(). Called automatically from
	 * __construct().
	 *
	 * @since  1.0.0
	 * @return void
	 */
	protected function maybeUpgrade(): void {
		$installed = (string) get_option( $this->db_version_key, '0.0.0' );

		if ( version_compare( $installed, $this->version, '<' ) ) {
			$this->upgrade();
		}
	}

	/**
	 * Build and execute the CREATE TABLE statement via dbDelta.
	 *
	 * Subclasses may override this method to add ALTER TABLE statements for
	 * column or index migrations. The override must call parent::upgrade() at
	 * the end to run dbDelta and persist the updated version number.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function upgrade(): void {
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$sql = $this->buildCreateSql();

		$this->upgrade_verified = false;
		if ( '' !== $sql ) {
			$this->upgrade_verified = true === \Intercessor\Database\Advisory_Lock::run(
				'schema:' . $this->name,
				5,
				function () use ( $sql ): bool {
					dbDelta( $sql );
					if ( ! $this->matches_schema() || ! $this->complete_upgrade() ) {
						return false;
					}
					update_option( $this->db_version_key, $this->version );
					return $this->is_current_version();
				}
			);
		}
	}

	public function is_current(): bool {
		return false !== $this->upgrade_verified && $this->is_current_version();
	}

	private ?bool $upgrade_verified = null;

	private function is_current_version(): bool {
		return version_compare( $this->getVersion(), $this->version, '>=' );
	}

	/** Run table-specific migrations after dbDelta, while holding the schema lock. */
	protected function complete_upgrade(): bool {
		return true;
	}

	/** Keep literal column definitions in each table and verify the resulting column. */
	protected function ensure_generated_column( string $name, callable $create ): bool {
		global $wpdb;

		$column = $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i WHERE Field = %s', $this->table_name, $name ) );
		if ( $wpdb->last_error ) {
			return false;
		}
		if ( ! $column ) {
			if ( false === $create() ) {
				return false;
			}
			$column = $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i WHERE Field = %s', $this->table_name, $name ) );
		}
		return $column && str_contains( strtoupper( $column->Extra ), 'GENERATED' );
	}

	/** Return null for an absent index and false for a mismatch or SQL error. */
	protected function has_unique_index( string $name, array $columns ): ?bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema management must inspect and change the live table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $this->table_name, $name ) );
		if ( $wpdb->last_error ) {
			return false;
		}
		if ( ! $rows ) {
			return null;
		}
		$found = array();
		foreach ( $rows as $row ) {
			if ( 0 !== (int) $row->Non_unique || null !== $row->Sub_part ) {
				return false;
			}
			$found[ (int) $row->Seq_in_index ] = $row->Column_name;
		}
		ksort( $found );
		return $columns === array_values( $found );
	}

	private function matches_schema(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema management must inspect and change the live table.
		$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $this->table_name ) );
		if ( array_diff( array_map( static fn( Column $column ): string => $column->name, $this->getSchema()->getColumns() ), $columns ) ) {
			return false;
		}

		$found = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema management must inspect and change the live table.
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $this->table_name ) ) as $index ) {
			$found[ $index->Key_name ][ (int) $index->Seq_in_index ] = $index->Column_name;
		}
		foreach ( $this->get_indexes() as $key => $expected ) {
			$parts = $found[ $key ] ?? array();
			ksort( $parts );
			if ( $expected !== array_values( $parts ) ) {
				return false;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema management must inspect and change the live table.
		$engine = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
				$this->table_name
			)
		);
		return 'InnoDB' === $engine;
	}

	/**
	 * Override to add indexes whose column order is significant.
	 *
	 * @return array<string, list<string>>
	 */
	protected function additional_indexes(): array {
		return array();
	}

	private function get_indexes(): array {
		$indexes = $this->additional_indexes();
		foreach ( $this->getSchema()->getColumns() as $column ) {
			if ( $column->primary ) {
				$indexes['PRIMARY'] = array( $column->name );
			} elseif ( $column->isIndexed() ) {
				$indexes[ $column->name ] = array( $column->name );
			}
		}

		return $indexes;
	}

	/**
	 * Build the CREATE TABLE SQL string consumed by dbDelta.
	 *
	 * dbDelta has strict formatting requirements: two spaces before PRIMARY KEY,
	 * each column and key definition on its own line, and the charset collate
	 * appended after the closing parenthesis.
	 *
	 * @since  1.0.0
	 * @return string Complete CREATE TABLE SQL, or an empty string when no columns are defined.
	 */
	protected function buildCreateSql(): string {
		global $wpdb;

		$schema  = $this->getSchema();
		$columns = $schema->getColumns();

		if ( empty( $columns ) ) {
			return '';
		}

		$columnDefs = [];
		foreach ( $columns as $column ) {
			$columnDefs[] = $column->getDefinition();
		}

		$keys = array();
		foreach ( $this->get_indexes() as $key => $parts ) {
			$fields = implode( ',', $parts );
			$keys[] = 'PRIMARY' === $key ? "PRIMARY KEY  ({$fields})" : "KEY {$key} ({$fields})";
		}

		$allDefs = array_merge( $columnDefs, $keys );
		$charset = $wpdb->get_charset_collate();

		return "CREATE TABLE {$this->table_name} (\n"
			. implode( ",\n", $allDefs ) . "\n"
			. ") ENGINE=InnoDB {$charset};\n";
	}

	// -------------------------------------------------------------------------
	// Accessors
	// -------------------------------------------------------------------------

	/**
	 * Return the schema version currently stored in the WordPress options table.
	 *
	 * Falls back to '0.0.0' when no version has been stored, which triggers an
	 * upgrade on the next request.
	 *
	 * @since  1.0.0
	 * @return string Installed schema version string (semver format).
	 */
	public function getVersion(): string {
		return (string) get_option( $this->db_version_key, '0.0.0' );
	}

	/**
	 * Return the fully-qualified table name including the global $wpdb->prefix.
	 *
	 * @since  1.0.0
	 * @return string Fully-qualified table name, e.g. 'wp_intercessor_prayer_requests'.
	 */
	public function getTableName(): string {
		return $this->table_name;
	}
}
