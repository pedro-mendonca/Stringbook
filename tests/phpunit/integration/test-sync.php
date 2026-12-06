<?php
/**
 * Tests of the sync, against the fake translate.wordpress.org.
 *
 * @package Translation_Lookup
 */

/**
 * Sync tests.
 */
class Test_Translation_Lookup_Sync_Integration extends Translation_Lookup_TestCase {

	/**
	 * Test a first sync stores the project and its active sub-project.
	 */
	public function test_first_sync() {
		$log = $this->add_and_sync();

		$this->assertTrue( $log['completed'] );
		$this->assertSame( array( 'success', 'success' ), array_column( $log['messages'], 'level' ) );

		$catalogs = Translation_Lookup_DB::get_catalogs( array( 'core' ) );
		$this->assertSame( array( 'wp/dev', 'wp/dev/admin' ), array_column( $catalogs, 'path' ) );

		$root = $catalogs[0];
		$this->assertSame( 'WordPress - 7.2.x - Development', $root->name );
		$this->assertSame( '2026-11-28 10:00:00', $root->last_modified );
		$this->assertSame( 'pt_PT', $root->wp_locale );
		$this->assertSame( 3, (int) $root->string_count );
		$this->assertSame( 3, (int) $root->translated_count );
		$this->assertSame( 4, (int) $root->total_count );
		$this->assertSame( 2, (int) $catalogs[1]->string_count );

		// Never the inactive sub-project.
		$this->assertNotContains( self::BASE_URL . '/api/projects/wp/dev/old/', $this->requests );
	}

	/**
	 * Test a second sync downloads nothing when nothing changed.
	 */
	public function test_unchanged() {
		$this->add_and_sync();
		$this->requests = array();

		$log = Translation_Lookup_Sync::run();
		$this->assertSame( array(), $log['messages'] );
		foreach ( $this->requests as $url ) {
			$this->assertStringNotContainsString( 'export-translations', $url );
		}

		// Forced: downloads again.
		$this->requests = array();
		Translation_Lookup_Sync::run( true );
		$this->assertCount( 2, preg_grep( '/export-translations/', $this->requests ) );
	}

	/**
	 * Test a sync of one project only.
	 */
	public function test_only_one_project() {
		$this->add_projects(
			array(
				'core'  => self::definition( array( 'subprojects' => false ) ),
				'admin' => self::definition( array( 'path' => 'wp/dev/admin' ) ),
			)
		);
		Translation_Lookup_Sync::run( false, 'admin' );
		$this->assertSame( array(), Translation_Lookup_DB::get_catalogs( array( 'core' ) ) );
		$this->assertCount( 1, Translation_Lookup_DB::get_catalogs( array( 'admin' ) ) );

		$log = Translation_Lookup_Sync::run( false, 'nope' );
		$this->assertSame( 'error', $log['messages'][0]['level'] );
	}

	/**
	 * Test a removed project's catalogs and strings go away.
	 */
	public function test_removed_project() {
		global $wpdb;
		$this->add_and_sync();
		Translation_Lookup_Projects::remove_manual( 'core' );
		Translation_Lookup_Sync::run();

		$this->assertSame( array(), Translation_Lookup_DB::get_catalogs() );
		$this->assertSame( '0', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Translation_Lookup_DB::strings_table() ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Test a sub-project the platform no longer lists is dropped.
	 */
	public function test_dropped_sub_project() {
		$this->add_and_sync();
		$this->answers['/api/projects/wp/dev/'] = 'wp-dev-alone.json';
		Translation_Lookup_Sync::run();
		$this->assertSame( array( 'wp/dev' ), array_column( Translation_Lookup_DB::get_catalogs( array( 'core' ) ), 'path' ) );
	}

	/**
	 * Test errors are logged and keep what was stored.
	 */
	public function test_errors() {
		$this->add_and_sync();
		$this->answers['/projects/wp/dev/admin/pt/default/export-translations/'] = 500;
		$this->answers['/api/projects/wp/dev/admin/']                            = 'wp-dev-admin-changed.json';

		$log = Translation_Lookup_Sync::run();
		$this->assertSame( 'error', $log['messages'][0]['level'] );
		$this->assertStringContainsString( 'HTTP 500', $log['messages'][0]['message'] );
		$this->assertCount( 2, Translation_Lookup_DB::get_catalogs( array( 'core' ) ) );
	}

	/**
	 * Test a missing language is an error.
	 */
	public function test_missing_language() {
		$this->add_projects( array( 'core' => self::definition( array( 'locale' => 'de' ) ) ) );
		$log = Translation_Lookup_Sync::run();
		$this->assertSame( 'error', $log['messages'][0]['level'] );
		$this->assertStringContainsString( 'de/default', $log['messages'][0]['message'] );
	}

	/**
	 * Test the lock stops a second sync.
	 */
	public function test_lock() {
		set_transient( Translation_Lookup_Sync::LOCK, time() );
		$log = Translation_Lookup_Sync::run();
		$this->assertFalse( $log['completed'] );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Test the sync never requests hosts that are not allowed.
	 */
	public function test_host_not_allowed() {
		$this->add_projects( array( 'core' => self::definition( array( 'base_url' => 'https://evil.example' ) ) ) );
		$log = Translation_Lookup_Sync::run();
		$this->assertSame( array(), $this->requests );
		$this->assertSame( 'error', $log['messages'][0]['level'] );
	}

	/**
	 * Test changing the projects schedules a sync soon.
	 */
	public function test_schedule_soon() {
		wp_clear_scheduled_hook( Translation_Lookup_Sync::HOOK, array( false ) );
		$this->add_projects( array( 'core' => self::definition() ) );
		$this->assertNotFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK, array( false ) ) );
	}

	/**
	 * Test the cron hook runs the sync and saves its log.
	 */
	public function test_scheduled_run() {
		set_transient( Translation_Lookup_Sync::LOCK, time() );
		do_action( Translation_Lookup_Sync::HOOK, false );
		$log = Translation_Lookup_Sync::get_log();
		$this->assertFalse( $log['completed'] );
		$this->assertSame( 'warning', $log['messages'][0]['level'] );
	}

	/**
	 * Test unschedule() removes the automatic sync and the sync soon.
	 */
	public function test_unschedule() {
		Translation_Lookup_Sync::schedule();
		Translation_Lookup_Sync::schedule_soon();
		$this->assertNotFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK ) );
		$this->assertNotFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK, array( false ) ) );

		Translation_Lookup_Sync::unschedule();
		$this->assertFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK ) );
		$this->assertFalse( wp_next_scheduled( Translation_Lookup_Sync::HOOK, array( false ) ) );
	}
}
