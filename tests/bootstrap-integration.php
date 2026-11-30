<?php
/**
 * Bootstrap for integration tests (real WordPress + test database).
 *
 * Runs before WordPress is loaded, so it has no ABSPATH guard: with one,
 * PHPUnit exited here silently and no integration test ever ran.
 *
 * Locations come from environment variables, with Composer's vendor/ as the
 * fallback (see composer.json and .github/workflows/tests.yml):
 *
 *   WP_TESTS_DIR                     WordPress PHPUnit test library
 *                                    (default vendor/wp-phpunit/wp-phpunit)
 *   WP_CORE_DIR                      WordPress core to test against
 *                                    (default vendor/roots/wordpress-no-content)
 *   WP_TESTS_PHPUNIT_POLYFILLS_PATH  Yoast PHPUnit Polyfills
 *                                    (default vendor/yoast/phpunit-polyfills)
 *   WP_TESTS_DB_NAME / _USER / _PASSWORD / _HOST
 *                                    Test database; it is emptied on every run.
 *
 *   vendor/bin/phpunit -c phpunit-integration.xml.dist
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);

$intercessor_root      = dirname( __DIR__ );
$intercessor_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: $intercessor_root . '/vendor/wp-phpunit/wp-phpunit';

if ( ! file_exists( $intercessor_tests_dir . '/includes/functions.php' ) ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output before WordPress loads.
	echo "\nERROR: WordPress test library not found at: {$intercessor_tests_dir}\n";
	echo "Run composer install, or set WP_TESTS_DIR to the test library path.\n\n";
	exit( 1 );
}

if ( ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
	define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );
}

if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define(
		'WP_TESTS_PHPUNIT_POLYFILLS_PATH',
		getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ?: $intercessor_root . '/vendor/yoast/phpunit-polyfills'
	);
}

// Give tests access to tests_add_filter() and friends.
require_once $intercessor_tests_dir . '/includes/functions.php';

// Load the plugin the way WordPress does, then create its tables (activation
// does that on a real site, and activation hooks do not run in tests).
tests_add_filter(
	'muplugins_loaded',
	static function () use ( $intercessor_root ): void {
		require $intercessor_root . '/intercessor.php';
		Intercessor\Database\Table_Registry::install();
		Intercessor\Roles::add_roles();
		Intercessor\Roles::add_caps();
	}
);

require $intercessor_tests_dir . '/includes/bootstrap.php';
