<?php
/**
 * PHPUnit bootstrap file of the integration tests, with WordPress.
 *
 * Install the WordPress test library first:
 * bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]
 *
 * @package Translation_Lookup
 */

$translation_lookup_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $translation_lookup_tests_dir ) {
	$translation_lookup_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

// Forward custom PHPUnit Polyfills configuration to PHPUnit bootstrap file.
$translation_lookup_phpunit_polyfills_path = getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' );
if ( false !== $translation_lookup_phpunit_polyfills_path ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $translation_lookup_phpunit_polyfills_path ); // phpcs:ignore
} elseif ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 3 ) . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore
}

if ( ! file_exists( "{$translation_lookup_tests_dir}/includes/functions.php" ) ) {
	echo "Could not find {$translation_lookup_tests_dir}/includes/functions.php, have you run bin/install-wp-tests.sh ?" . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// Give access to tests_add_filter() function.
require_once "{$translation_lookup_tests_dir}/includes/functions.php";

/**
 * Manually load the plugin being tested.
 */
function translation_lookup_manually_load_plugin() {
	require dirname( __DIR__, 3 ) . '/translation-lookup.php';
}

tests_add_filter( 'muplugins_loaded', 'translation_lookup_manually_load_plugin' );

// Start up the WP testing environment.
require "{$translation_lookup_tests_dir}/includes/bootstrap.php";

// The plugin's tables, created once and emptied: the tests run in transactions.
global $wpdb;
Translation_Lookup_Plugin::activate();
$wpdb->query( 'DELETE FROM ' . Translation_Lookup_DB::strings_table() ); // phpcs:ignore WordPress.DB
$wpdb->query( 'DELETE FROM ' . Translation_Lookup_DB::catalogs_table() ); // phpcs:ignore WordPress.DB

// Load the base test case.
require __DIR__ . '/class-translation-lookup-testcase.php';
require __DIR__ . '/class-translation-lookup-redirect-exception.php';
