<?php
/**
 * Tests of uninstall.php.
 *
 * @package Stringbook
 */

/**
 * Uninstall tests. uninstall.php has no functions, so it can be loaded
 * more than once.
 */
class Test_Stringbook_Uninstall extends Stringbook_TestCase {

	/**
	 * Tear down: the tables back, for the other tests. DROP TABLE commits the
	 * test's transaction, so the options it had written are deleted here,
	 * after the rollback.
	 */
	public function tear_down() {
		parent::tear_down();
		foreach ( array( Stringbook\Projects::OPTION, 'stringbook_keep_settings', 'stringbook_sync_log' ) as $option ) {
			delete_option( $option );
		}
		Stringbook\Database::install();
	}

	/**
	 * Runs uninstall.php.
	 */
	protected function uninstall() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'stringbook/stringbook.php' );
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
		Stringbook\Sync::schedule();
		Stringbook\Sync::schedule_soon();
		update_option( 'stringbook_sync_log', array( 'x' ) );
		set_transient( 'stringbook_test', 'x', HOUR_IN_SECONDS );
		set_transient( 'other_plugin', 'x', HOUR_IN_SECONDS );
		$this->uninstall();

		$this->assertFalse( wp_next_scheduled( Stringbook\Sync::HOOK ) );
		$this->assertFalse( wp_next_scheduled( Stringbook\Sync::HOOK, array( false ) ) );
		$this->assertFalse( get_option( Stringbook\Projects::OPTION ) );
		$this->assertFalse( get_option( 'stringbook_sync_log' ) );
		$this->assertFalse( get_option( 'stringbook_db_version' ) );
		$this->assertFalse( self::table_exists( Stringbook\Database::catalogs_table() ) );
		$this->assertFalse( self::table_exists( Stringbook\Database::strings_table() ) );

		wp_cache_flush();
		$this->assertFalse( get_transient( 'stringbook_test' ) );
		$this->assertSame( 'x', get_transient( 'other_plugin' ) );
	}

	/**
	 * Test the settings stay with the option on; the translations and the
	 * cron still go.
	 */
	public function test_keeps_settings() {
		$this->add_projects( array( 'core' => self::definition() ) );
		Stringbook\Sync::schedule();
		Stringbook\Sync::schedule_soon();
		update_option( 'stringbook_keep_settings', '1' );
		update_option( 'stringbook_sync_log', array( 'x' ) );
		$this->uninstall();

		$this->assertFalse( wp_next_scheduled( Stringbook\Sync::HOOK ) );
		$this->assertFalse( wp_next_scheduled( Stringbook\Sync::HOOK, array( false ) ) );

		$this->assertNotFalse( get_option( Stringbook\Projects::OPTION ) );
		$this->assertSame( '1', get_option( 'stringbook_keep_settings' ) );
		$this->assertFalse( get_option( 'stringbook_sync_log' ) );
		$this->assertFalse( get_option( 'stringbook_db_version' ) );
		$this->assertFalse( self::table_exists( Stringbook\Database::catalogs_table() ) );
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
			Stringbook\Database::install();
			$this->add_projects( array( 'core' => self::definition() ) );
			Stringbook\Sync::schedule();
			Stringbook\Sync::schedule_soon();
			restore_current_blog();
		}
		update_blog_option( $keep, 'stringbook_keep_settings', '1' );
		$this->add_projects( array( 'core' => self::definition() ) );

		$this->uninstall();

		foreach ( array( get_current_blog_id(), $keep, $delete ) as $site ) {
			switch_to_blog( $site );
			$this->assertFalse( wp_next_scheduled( Stringbook\Sync::HOOK ), 'cron of site ' . $site );
			$this->assertFalse( wp_next_scheduled( Stringbook\Sync::HOOK, array( false ) ), 'sync soon of site ' . $site );
			$this->assertFalse( self::table_exists( Stringbook\Database::catalogs_table() ), 'table of site ' . $site );
				$this->assertSame( $keep === $site, (bool) get_option( Stringbook\Projects::OPTION ), 'settings of site ' . $site );
			restore_current_blog();
		}
	}
}
