<?php
/**
 * WordPress test configuration for the integration suite.
 *
 * Read by the WordPress test library (WP_TESTS_CONFIG_FILE_PATH, set in
 * tests/bootstrap-integration.php). Values come from the environment so the
 * same file serves CI and a local run. The test database is emptied on every
 * run: never point it at a real site's database.
 *
 * @package Intercessor\Tests
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- the test library reads $table_prefix.

$intercessor_core_dir = getenv( 'WP_CORE_DIR' ) ?: dirname( __DIR__ ) . '/vendor/roots/wordpress-no-content';

define( 'ABSPATH', rtrim( $intercessor_core_dir, '/\\' ) . '/' );

define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );

define( 'DB_NAME', getenv( 'WP_TESTS_DB_NAME' ) ?: 'wordpress_tests' );
define( 'DB_USER', getenv( 'WP_TESTS_DB_USER' ) ?: 'root' );
define( 'DB_PASSWORD', getenv( 'WP_TESTS_DB_PASSWORD' ) ?: '' );
define( 'DB_HOST', getenv( 'WP_TESTS_DB_HOST' ) ?: '127.0.0.1' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wptests_';

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
