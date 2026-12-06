<?php
/**
 * Tests of the plugin's set-up.
 *
 * @package Translation_Lookup
 */

/**
 * Plugin set-up tests.
 */
class Test_Translation_Lookup_Plugin extends Translation_Lookup_TestCase {

	/**
	 * Test the constants and the tables.
	 */
	public function test_tables_exist() {
		global $wpdb;
		$this->assertSame( TRANSLATION_LOOKUP_DB_VERSION, get_option( 'translation_lookup_db_version' ) );
		foreach ( array( Translation_Lookup_DB::catalogs_table(), Translation_Lookup_DB::strings_table() ) as $table ) {
			$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Test the activation schedules the sync and the deactivation removes it.
	 */
	public function test_schedule() {
		Translation_Lookup_Plugin::deactivate();
		$this->assertFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK ) );

		Translation_Lookup_Plugin::activate();
		$this->assertNotFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK ) );
	}

	/**
	 * Test the "manual" frequency removes the scheduled sync.
	 */
	public function test_manual_frequency() {
		update_option( Translation_Lookup_Sync::FREQUENCY_OPTION, 'manual' );
		Translation_Lookup_Sync::reschedule();
		$this->assertFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK ) );

		update_option( Translation_Lookup_Sync::FREQUENCY_OPTION, 'weekly' );
		Translation_Lookup_Sync::reschedule();
		$this->assertSame( 'weekly', wp_get_schedule( Translation_Lookup_Sync::HOOK ) );
	}

	/**
	 * Test the hooks are registered.
	 */
	public function test_hooks() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'translation-lookup/translation-lookup' ) );
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/translation-lookup/v1/strings', $routes );
		$this->assertArrayHasKey( '/translation-lookup/v1/editor/tree', $routes );
		$this->assertArrayHasKey( '/translation-lookup/v1/admin/projects/(?P<id>[a-z0-9_-]+)', $routes );
	}
}
