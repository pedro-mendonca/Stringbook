<?php
/**
 * Tests of the sync, against the fake translate.wordpress.org.
 *
 * @package Stringbook
 */

/**
 * Sync tests.
 */
class Test_Stringbook_Sync_Integration extends Stringbook_TestCase {

	/**
	 * Test a first sync stores the project and its active sub-project.
	 */
	public function test_first_sync() {
		$log = $this->add_and_sync();

		$this->assertTrue( $log['completed'] );
		$this->assertSame( array( 'success', 'success' ), array_column( $log['messages'], 'level' ) );

		$catalogs = Stringbook\Database::get_catalogs( array( 'core' ) );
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

		$log = Stringbook\Sync::run();
		$this->assertSame( array(), $log['messages'] );
		foreach ( $this->requests as $url ) {
			$this->assertStringNotContainsString( 'export-translations', $url );
		}

		// Forced: downloads again.
		$this->requests = array();
		Stringbook\Sync::run( true );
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
		Stringbook\Sync::run( false, 'admin' );
		$this->assertSame( array(), Stringbook\Database::get_catalogs( array( 'core' ) ) );
		$this->assertCount( 1, Stringbook\Database::get_catalogs( array( 'admin' ) ) );

		$log = Stringbook\Sync::run( false, 'nope' );
		$this->assertSame( 'error', $log['messages'][0]['level'] );
	}

	/**
	 * Test a removed project's catalogs and strings go away.
	 */
	public function test_removed_project() {
		global $wpdb;
		$this->add_and_sync();
		Stringbook\Projects::remove_manual( 'core' );
		Stringbook\Sync::run();

		$this->assertSame( array(), Stringbook\Database::get_catalogs() );
		$this->assertSame( '0', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Stringbook\Database::strings_table() ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Test a sub-project the platform no longer lists is dropped.
	 */
	public function test_dropped_sub_project() {
		$this->add_and_sync();
		$this->answers['/api/projects/wp/dev/'] = 'wp-dev-alone.json';
		Stringbook\Sync::run();
		$this->assertSame( array( 'wp/dev' ), array_column( Stringbook\Database::get_catalogs( array( 'core' ) ), 'path' ) );
	}

	/**
	 * Test errors are logged and keep what was stored.
	 */
	public function test_errors() {
		$this->add_and_sync();
		$this->answers['/projects/wp/dev/admin/pt/default/export-translations/'] = 500;
		$this->answers['/api/projects/wp/dev/admin/']                            = 'wp-dev-admin-changed.json';

		$log = Stringbook\Sync::run();
		$this->assertSame( 'error', $log['messages'][0]['level'] );
		$this->assertStringContainsString( 'HTTP 500', $log['messages'][0]['message'] );
		$this->assertCount( 2, Stringbook\Database::get_catalogs( array( 'core' ) ) );
	}

	/**
	 * Test a missing language is an error.
	 */
	public function test_missing_language() {
		$this->add_projects( array( 'core' => self::definition( array( 'locale' => 'de' ) ) ) );
		$log = Stringbook\Sync::run();
		$this->assertSame( 'error', $log['messages'][0]['level'] );
		$this->assertStringContainsString( 'de/default', $log['messages'][0]['message'] );
	}

	/**
	 * Test the lock stops a second sync.
	 */
	public function test_lock() {
		set_transient( Stringbook\Sync::LOCK, time() );
		$log = Stringbook\Sync::run();
		$this->assertFalse( $log['completed'] );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Test the sync never requests hosts that are not allowed.
	 */
	public function test_host_not_allowed() {
		$this->add_projects( array( 'core' => self::definition( array( 'base_url' => 'https://evil.example' ) ) ) );
		$log = Stringbook\Sync::run();
		$this->assertSame( array(), $this->requests );
		$this->assertSame( 'error', $log['messages'][0]['level'] );
	}

	/**
	 * Test changing the projects schedules a sync soon.
	 */
	public function test_schedule_soon() {
		wp_clear_scheduled_hook( Stringbook\Sync::HOOK, array( false ) );
		$this->add_projects( array( 'core' => self::definition() ) );
		$this->assertNotFalse( wp_next_scheduled( Stringbook\Sync::HOOK, array( false ) ) );
	}

	/**
	 * Test the cron hook runs the sync and saves its log.
	 */
	public function test_scheduled_run() {
		set_transient( Stringbook\Sync::LOCK, time() );
		do_action( Stringbook\Sync::HOOK, false );
		$log = Stringbook\Sync::get_log();
		$this->assertFalse( $log['completed'] );
		$this->assertSame( 'warning', $log['messages'][0]['level'] );
	}

	/**
	 * Test unschedule() removes the automatic sync and the sync soon.
	 */
	public function test_unschedule() {
		Stringbook\Sync::schedule();
		Stringbook\Sync::schedule_soon();
		$this->assertNotFalse( wp_next_scheduled( Stringbook\Sync::HOOK ) );
		$this->assertNotFalse( wp_next_scheduled( Stringbook\Sync::HOOK, array( false ) ) );

		Stringbook\Sync::unschedule();
		$this->assertFalse( wp_next_scheduled( Stringbook\Sync::HOOK ) );
		$this->assertFalse( wp_next_scheduled( Stringbook\Sync::HOOK, array( false ) ) );
	}

	/**
	 * Test a platform that gives no dates: the file's hash tells whether the
	 * catalog changed.
	 */
	public function test_unchanged_without_dates() {
		add_filter(
			'pre_http_request',
			function ( $response ) {
				if ( is_array( $response ) ) {
					$response['body'] = preg_replace( '/"last_modified": "[^"]*"/', '"last_modified": ""', $response['body'] );
				}
				return $response;
			},
			20
		);
		$this->add_and_sync();
		$catalogs = Stringbook\Database::get_catalogs( array( 'core' ) );
		$this->assertStringStartsWith( 'md5:', $catalogs[0]->last_modified );

		$this->requests = array();
		$log            = Stringbook\Sync::run();
		$this->assertCount( 2, preg_grep( '/export-translations/', $this->requests ) );
		$this->assertSame( array(), $log['messages'] );
		$this->assertEquals( $catalogs, Stringbook\Database::get_catalogs( array( 'core' ) ) );
	}

	/**
	 * Test a file that is not a PO file is an error, and keeps the strings.
	 */
	public function test_unreadable_file() {
		$this->add_and_sync();
		$this->answers['/projects/wp/dev/pt/default/export-translations/'] = 'wp-dev.json';

		$log = Stringbook\Sync::run( true );
		$this->assertSame( array( 'error', 'success' ), array_column( $log['messages'], 'level' ) );
		$this->assertStringContainsString( 'could not read the PO file.', $log['messages'][0]['message'] );
		$this->assertSame( 3, (int) Stringbook\Database::get_catalogs( array( 'core' ) )[0]->string_count );
	}

	/**
	 * Test strings the database refuses are an error, and are tried again by
	 * the next sync.
	 */
	public function test_database_error() {
		global $wpdb;
		$fail = function ( $query ) {
			return 0 === strpos( $query, 'INSERT INTO ' . Stringbook\Database::strings_table() ) ? 'INVALID' : $query;
		};
		add_filter( 'query', $fail, 20 );
		$suppress = $wpdb->suppress_errors();
		$log      = $this->add_and_sync();
		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $fail, 20 );

		$this->assertSame( array( 'error', 'error' ), array_column( $log['messages'], 'level' ) );
		$this->assertSame( '', Stringbook\Database::get_catalogs( array( 'core' ) )[0]->last_modified );

		$log = Stringbook\Sync::run();
		$this->assertSame( array( 'success', 'success' ), array_column( $log['messages'], 'level' ) );
	}
}
