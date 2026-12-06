<?php
/**
 * Tests of uninstall.php.
 *
 * @package Translation_Lookup
 */

/**
 * Uninstall tests. uninstall.php has no functions, so it can be loaded
 * more than once.
 */
class Test_Translation_Lookup_Uninstall extends Translation_Lookup_TestCase {

	/**
	 * Tear down: the tables back, for the other tests. DROP TABLE commits the
	 * test's transaction, so the options it had written are deleted here,
	 * after the rollback.
	 */
	public function tear_down() {
		parent::tear_down();
		foreach ( array( Translation_Lookup_Projects::OPTION, 'translation_lookup_keep_settings', 'translation_lookup_sync_log' ) as $option ) {
			delete_option( $option );
		}
		Translation_Lookup_DB::install();
	}

	/**
	 * Runs uninstall.php.
	 */
	protected function uninstall() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'translation-lookup/translation-lookup.php' );
		}
		// Real DROP TABLE, not the test suite's DROP TEMPORARY TABLE.
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		require dirname( __DIR__, 3 ) . '/uninstall.php';
	}

	/**
	 * Whether a plugin table exists.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	protected static function table_exists( $table ) {
		global $wpdb;
		// A query, not SHOW TABLES: tables made during a test are temporary.
		$suppress = $wpdb->suppress_errors();
		$exists   = false !== $wpdb->query( "SELECT 1 FROM {$table} LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->suppress_errors( $suppress );
		return $exists;
	}

	/**
	 * Test everything goes by default: the cron, the tables, the settings and
	 * the plugin's transients, not those of other plugins.
	 */
	public function test_deletes_everything() {
		$this->add_projects( array( 'core' => self::definition() ) );
		Translation_Lookup_Sync::schedule();
		Translation_Lookup_Sync::schedule_soon();
		update_option( 'translation_lookup_sync_log', array( 'x' ) );
		set_transient( 'translation_lookup_test', 'x', HOUR_IN_SECONDS );
		set_transient( 'other_plugin', 'x', HOUR_IN_SECONDS );
		$this->uninstall();

		$this->assertFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK ) );
		$this->assertFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK, array( false ) ) );
		$this->assertFalse( get_option( Translation_Lookup_Projects::OPTION ) );
		$this->assertFalse( get_option( 'translation_lookup_sync_log' ) );
		$this->assertFalse( get_option( 'translation_lookup_db_version' ) );
		$this->assertFalse( self::table_exists( Translation_Lookup_DB::catalogs_table() ) );
		$this->assertFalse( self::table_exists( Translation_Lookup_DB::strings_table() ) );

		wp_cache_flush();
		$this->assertFalse( get_transient( 'translation_lookup_test' ) );
		$this->assertSame( 'x', get_transient( 'other_plugin' ) );
	}

	/**
	 * Test the settings stay with the option on; the translations and the
	 * cron still go.
	 */
	public function test_keeps_settings() {
		$this->add_projects( array( 'core' => self::definition() ) );
		Translation_Lookup_Sync::schedule();
		Translation_Lookup_Sync::schedule_soon();
		update_option( 'translation_lookup_keep_settings', '1' );
		update_option( 'translation_lookup_sync_log', array( 'x' ) );
		$this->uninstall();

		$this->assertFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK ) );
		$this->assertFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK, array( false ) ) );

		$this->assertNotFalse( get_option( Translation_Lookup_Projects::OPTION ) );
		$this->assertSame( '1', get_option( 'translation_lookup_keep_settings' ) );
		$this->assertFalse( get_option( 'translation_lookup_sync_log' ) );
		$this->assertFalse( get_option( 'translation_lookup_db_version' ) );
		$this->assertFalse( self::table_exists( Translation_Lookup_DB::catalogs_table() ) );
	}

	/**
	 * Test every site of a network is cleaned, each by its own setting.
	 */
	public function test_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$keep   = self::factory()->blog->create();
		$delete = self::factory()->blog->create();

		foreach ( array( $keep, $delete ) as $site ) {
			switch_to_blog( $site );
			Translation_Lookup_DB::install();
			$this->add_projects( array( 'core' => self::definition() ) );
			Translation_Lookup_Sync::schedule();
			Translation_Lookup_Sync::schedule_soon();
			restore_current_blog();
		}
		update_blog_option( $keep, 'translation_lookup_keep_settings', '1' );
		$this->add_projects( array( 'core' => self::definition() ) );

		$this->uninstall();

		foreach ( array( get_current_blog_id(), $keep, $delete ) as $site ) {
			switch_to_blog( $site );
			$this->assertFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK ), 'cron of site ' . $site );
			$this->assertFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK, array( false ) ), 'sync soon of site ' . $site );
			$this->assertFalse( self::table_exists( Translation_Lookup_DB::catalogs_table() ), 'table of site ' . $site );
				$this->assertSame( $keep === $site, (bool) get_option( Translation_Lookup_Projects::OPTION ), 'settings of site ' . $site );
			restore_current_blog();
		}
	}
}
