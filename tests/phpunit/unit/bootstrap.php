<?php
/**
 * Unit tests bootstrap: WP_Mock, a few WordPress classes and the plugin classes.
 *
 * The unit tests run without WordPress. WordPress functions the code calls are
 * mocked per test with WP_Mock; see Translation_Lookup_Unit_Test_Case. The
 * integration tests, with WordPress, are in ../integration.
 *
 * @package Translation_Lookup
 */

// WP_Mock and PHPUnit, from Composer.
require_once dirname( __DIR__, 3 ) . '/vendor/autoload.php';

define( 'ABSPATH', '/tmp/wordpress/' );
define( 'WPINC', 'wp-includes' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'TRANSLATION_LOOKUP_VERSION', '0.0.0-test' );
define( 'TRANSLATION_LOOKUP_DB_VERSION', '0' );
define( 'TRANSLATION_LOOKUP_FILE', dirname( __DIR__, 3 ) . '/translation-lookup.php' );
define( 'TRANSLATION_LOOKUP_DIR', dirname( __DIR__, 3 ) . '/' );
define( 'TRANSLATION_LOOKUP_URL', 'https://example.org/wp-content/plugins/translation-lookup/' );

WP_Mock::bootstrap();

require_once __DIR__ . '/stubs.php';
require_once __DIR__ . '/class-translation-lookup-unit-test-case.php';

require_once dirname( __DIR__, 3 ) . '/includes/class-translation-lookup-provider.php';
foreach ( glob( dirname( __DIR__, 3 ) . '/includes/class-translation-lookup-*.php' ) as $translation_lookup_file ) {
	require_once $translation_lookup_file;
}

require_once __DIR__ . '/class-translation-lookup-test-glotpress.php';
