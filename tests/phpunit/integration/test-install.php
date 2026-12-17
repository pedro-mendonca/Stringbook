<?php
/**
 * Tests of the tables' installation.
 *
 * @package Stringbook
 */

/**
 * Installation tests: the database version is saved only when both tables
 * exist, and an administrator is told when they could not be created.
 */
class Test_Stringbook_Install extends Stringbook_TestCase {

	/**
	 * Tear down: the real tables back, for the other tests. DROP TABLE commits
	 * the test's transaction, so what the test wrote is removed here. A
	 * temporary catalogs table made during the test would hide the missing
	 * real one from install(), so it goes first.
	 */
	public function tear_down() {
		global $wpdb;
		remove_filter( 'query', array( $this, 'break_catalogs_table' ) );
		parent::tear_down();
		$wpdb->query( 'DROP TEMPORARY TABLE IF EXISTS ' . Stringbook\Database::catalogs_table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		delete_option( Stringbook\Database::ERROR_OPTION );
		Stringbook\Database::install();
	}

	/**
	 * Makes the database refuse the catalogs table: an index on a prefix of
	 * an integer column is an error on MySQL and MariaDB.
	 *
	 * @param string $query Query.
	 * @return string
	 */
	public function break_catalogs_table( $query ) {
		$table = Stringbook\Database::catalogs_table();
		if ( preg_match( '/^\s*CREATE\s+(TEMPORARY\s+)?TABLE\s+`?' . preg_quote( $table, '/' ) . '\b/i', $query ) ) {
			return "CREATE TABLE {$table} (id int, KEY broken (id(5)))";
		}
		return $query;
	}

	/**
	 * Drops the real catalogs table and makes its creation fail.
	 */
	protected function lose_catalogs_table() {
		global $wpdb;
		// Real DROP TABLE, not the test suite's DROP TEMPORARY TABLE.
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Stringbook\Database::catalogs_table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		add_filter( 'query', array( $this, 'break_catalogs_table' ) );
	}

	/**
	 * Test a successful install saves the version and clears an old error.
	 */
	public function test_success() {
		update_option( Stringbook\Database::ERROR_OPTION, 'Old error' );
		delete_option( 'stringbook_db_version' );

		$this->assertTrue( Stringbook\Database::install() );
		$this->assertSame( STRINGBOOK_DB_VERSION, get_option( 'stringbook_db_version' ) );
		$this->assertFalse( get_option( Stringbook\Database::ERROR_OPTION ) );
	}

	/**
	 * Test a table that cannot be created: no version, the database's error
	 * kept, nothing printed, and a new attempt on the next admin page.
	 */
	public function test_failure() {
		delete_option( 'stringbook_db_version' );
		$this->lose_catalogs_table();

		ob_start();
		$installed = Stringbook\Database::install();
		$output    = ob_get_clean();

		$this->assertFalse( $installed );
		$this->assertSame( '', $output );
		$this->assertFalse( get_option( 'stringbook_db_version' ) );
		$this->assertNotEmpty( get_option( Stringbook\Database::ERROR_OPTION ) );

		// The next admin page tries again, and fails while the database refuses the table.
		Stringbook\Database::maybe_upgrade();
		$this->assertFalse( get_option( 'stringbook_db_version' ) );

		// Once the database accepts the table, the next attempt works.
		remove_filter( 'query', array( $this, 'break_catalogs_table' ) );
		Stringbook\Database::maybe_upgrade();
		$this->assertSame( STRINGBOOK_DB_VERSION, get_option( 'stringbook_db_version' ) );
		$this->assertFalse( get_option( Stringbook\Database::ERROR_OPTION ) );
	}

	/**
	 * Test the notice: for administrators, on the plugins screen and the
	 * settings page only.
	 */
	public function test_notice() {
		update_option( Stringbook\Database::ERROR_OPTION, 'Specified key was too long' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'plugins' );
		$this->assertStringContainsString( '<code>Specified key was too long</code>', get_echo( array( Stringbook\Admin::class, 'install_notice' ) ) );

		set_current_screen( 'settings_page_' . Stringbook\Admin::PAGE );
		$this->assertStringContainsString( 'notice-error', get_echo( array( Stringbook\Admin::class, 'install_notice' ) ) );

		set_current_screen( 'dashboard' );
		$this->assertSame( '', get_echo( array( Stringbook\Admin::class, 'install_notice' ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		set_current_screen( 'plugins' );
		$this->assertSame( '', get_echo( array( Stringbook\Admin::class, 'install_notice' ) ) );

		delete_option( Stringbook\Database::ERROR_OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '', get_echo( array( Stringbook\Admin::class, 'install_notice' ) ) );
	}
}
