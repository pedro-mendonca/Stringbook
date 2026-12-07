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
		foreach ( array( Stringbook_DB::catalogs_table(), Stringbook_DB::strings_table() ) as $table ) {
			$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Test the activation schedules the sync and the deactivation removes it.
	 */
	public function test_schedule() {
		Stringbook_Plugin::deactivate();
		$this->assertFalse( wp_next_scheduled( Stringbook_Sync::HOOK ) );

		Stringbook_Plugin::activate();
		$this->assertNotFalse( wp_next_scheduled( Stringbook_Sync::HOOK ) );
	}

	/**
	 * Test the "manual" frequency removes the scheduled sync.
	 */
	public function test_manual_frequency() {
		update_option( Stringbook_Sync::FREQUENCY_OPTION, 'manual' );
		Stringbook_Sync::reschedule();
		$this->assertFalse( wp_next_scheduled( Stringbook_Sync::HOOK ) );

		update_option( Stringbook_Sync::FREQUENCY_OPTION, 'weekly' );
		Stringbook_Sync::reschedule();
		$this->assertSame( 'weekly', wp_get_schedule( Stringbook_Sync::HOOK ) );
	}

	/**
	 * Test the hooks are registered.
	 */
	public function test_hooks() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'stringbook/stringbook' ) );
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/stringbook/v1/strings', $routes );
		$this->assertArrayHasKey( '/stringbook/v1/editor/tree', $routes );
		$this->assertArrayHasKey( '/stringbook/v1/admin/projects/(?P<id>[a-z0-9_-]+)', $routes );
	}
}
