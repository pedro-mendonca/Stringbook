<?php
/**
 * PHPUnit bootstrap file of the integration tests, with WordPress.
 *
 * Install the WordPress test library first:
 * bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]
 *
 * @package Stringbook
 */

$stringbook_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $stringbook_tests_dir ) {
	$stringbook_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

// Forward custom PHPUnit Polyfills configuration to PHPUnit bootstrap file.
$stringbook_phpunit_polyfills_path = getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' );
if ( false !== $stringbook_phpunit_polyfills_path ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $stringbook_phpunit_polyfills_path ); // phpcs:ignore
} elseif ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 3 ) . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore
}

if ( ! file_exists( "{$stringbook_tests_dir}/includes/functions.php" ) ) {
	echo "Could not find {$stringbook_tests_dir}/includes/functions.php, have you run bin/install-wp-tests.sh ?" . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// Give access to tests_add_filter() function.
require_once "{$stringbook_tests_dir}/includes/functions.php";

/**
 * Manually load the plugin being tested.
 */
function stringbook_manually_load_plugin() {
	require dirname( __DIR__, 3 ) . '/stringbook.php';
}

tests_add_filter( 'muplugins_loaded', 'stringbook_manually_load_plugin' );

// Start up the WP testing environment.
require "{$stringbook_tests_dir}/includes/bootstrap.php";

// The plugin's tables, created once and emptied: the tests run in transactions.
global $wpdb;
Stringbook\Plugin::activate();
$wpdb->query( 'DELETE FROM ' . Stringbook\Database::strings_table() ); // phpcs:ignore WordPress.DB
$wpdb->query( 'DELETE FROM ' . Stringbook\Database::catalogs_table() ); // phpcs:ignore WordPress.DB

// Load the base test case.
require __DIR__ . '/class-stringbook-testcase.php';
require __DIR__ . '/class-stringbook-redirect-exception.php';
