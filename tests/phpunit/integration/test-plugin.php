<?php
/**
 * Tests of the plugin's set-up.
 *
 * @package Stringbook
 */

/**
 * Plugin set-up tests.
 */
class Test_Stringbook_Plugin extends Stringbook_TestCase {

	/**
	 * Test the constants and the tables.
	 */
	public function test_tables_exist() {
		global $wpdb;
		$this->assertSame( STRINGBOOK_DB_VERSION, get_option( 'stringbook_db_version' ) );
		foreach ( array( Stringbook\Database::catalogs_table(), Stringbook\Database::strings_table() ) as $table ) {
			$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Test the activation schedules the sync and the deactivation removes it.
	 */
	public function test_schedule() {
		Stringbook\Plugin::deactivate();
		$this->assertFalse( wp_next_scheduled( Stringbook\Sync::HOOK ) );

		Stringbook\Plugin::activate();
		$this->assertNotFalse( wp_next_scheduled( Stringbook\Sync::HOOK ) );
	}

	/**
	 * Test the "manual" frequency removes the scheduled sync.
	 */
	public function test_manual_frequency() {
		update_option( Stringbook\Sync::FREQUENCY_OPTION, 'manual' );
		Stringbook\Sync::reschedule();
		$this->assertFalse( wp_next_scheduled( Stringbook\Sync::HOOK ) );

		update_option( Stringbook\Sync::FREQUENCY_OPTION, 'weekly' );
		Stringbook\Sync::reschedule();
		$this->assertSame( 'weekly', wp_get_schedule( Stringbook\Sync::HOOK ) );
	}

	/**
	 * Test the hooks are registered.
	 */
	public function test_hooks() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'stringbook/stringbook' ) );
		// Tables are upgraded in the admin, as core does, not on every request.
		$this->assertSame( 10, has_action( 'admin_init', array( Stringbook\Database::class, 'maybe_upgrade' ) ) );
		$this->assertFalse( has_action( 'plugins_loaded', array( Stringbook\Database::class, 'maybe_upgrade' ) ) );
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/stringbook/v1/strings', $routes );
		$this->assertArrayHasKey( '/stringbook/v1/editor/tree', $routes );
		$this->assertArrayHasKey( '/stringbook/v1/admin/projects/(?P<id>[a-z0-9_-]+)', $routes );
	}
}
