<?php
/**
 * Tests for Translation_Lookup_Sync helpers.
 *
 * @package Translation_Lookup
 */

/**
 * Translation_Lookup_Sync tests.
 */
class Test_Translation_Lookup_Sync extends Translation_Lookup_Unit_Test_Case {

	/**
	 * Test sanitize_frequency() keeps known schedules only.
	 */
	public function test_sanitize_frequency() {
		$this->assertSame( 'weekly', Translation_Lookup_Sync::sanitize_frequency( 'weekly' ) );
		$this->assertSame( 'manual', Translation_Lookup_Sync::sanitize_frequency( 'manual' ) );
		$this->assertSame( 'daily', Translation_Lookup_Sync::sanitize_frequency( 'every-minute' ) );
		$this->assertSame( 'daily', Translation_Lookup_Sync::sanitize_frequency( array( 'weekly' ) ) );
	}

	/**
	 * Test frequency() falls back to daily.
	 */
	public function test_frequency() {
		WP_Mock::userFunction( 'get_option' )->with( Translation_Lookup_Sync::FREQUENCY_OPTION, 'daily' )->andReturn( 'bogus' );
		$this->assertSame( 'daily', Translation_Lookup_Sync::frequency() );
	}

	/**
	 * Test changed(): a project is changed when added, removed or downloading
	 * something else, not when only its label changes.
	 */
	public function test_changed() {
		$old = array( 'a' => self::project() );
		$this->assertFalse( Translation_Lookup_Sync::changed( 'a', $old, array( 'a' => self::project( array( 'label' => 'Other' ) ) ) ) );
		$this->assertTrue( Translation_Lookup_Sync::changed( 'a', $old, array( 'a' => self::project( array( 'locale' => 'fr' ) ) ) ) );
		$this->assertTrue( Translation_Lookup_Sync::changed( 'a', $old, array() ) );
		$this->assertTrue( Translation_Lookup_Sync::changed( 'a', array(), $old ) );
	}

	/**
	 * Test is_current() and stored_id().
	 */
	public function test_is_current() {
		$stored = self::catalog(
			array(
				'id'            => '4',
				'fingerprint'   => 'f',
				'last_modified' => 'v1',
			)
		);
		$this->assertTrue( Translation_Lookup_Sync::is_current( $stored, 'f', 'v1' ) );
		$this->assertFalse( Translation_Lookup_Sync::is_current( $stored, 'f', 'v2' ) );
		$this->assertFalse( Translation_Lookup_Sync::is_current( $stored, 'g', 'v1' ) );
		$this->assertFalse( Translation_Lookup_Sync::is_current( null, 'f', 'v1' ) );
		$this->assertSame( 4, Translation_Lookup_Sync::stored_id( $stored ) );
		$this->assertSame( 0, Translation_Lookup_Sync::stored_id( null ) );
	}

	/**
	 * Test catalog_name(): PO header, then the platform's name, then the path.
	 */
	public function test_catalog_name() {
		$catalog = array(
			'path' => 'wp/dev/admin',
			'name' => 'Administration',
		);
		$this->assertSame( 'WordPress - Admin', Translation_Lookup_Sync::catalog_name( array( 'Project-Id-Version' => ' WordPress - Admin ' ), $catalog ) );
		$this->assertSame( 'Administration', Translation_Lookup_Sync::catalog_name( array(), $catalog ) );
		$this->assertSame( 'wp/dev/admin', Translation_Lookup_Sync::catalog_name( array( 'Project-Id-Version' => '' ), array( 'name' => '' ) + $catalog ) );
	}

	/**
	 * Test progress(): the platform's counts, or the file's when it has none.
	 */
	public function test_progress() {
		$catalog = array(
			'language'         => 'Portuguese (Portugal)',
			'wp_locale'        => '',
			'translated_count' => 9,
			'total_count'      => 10,
		);
		$this->assertSame(
			array(
				'language'         => 'Portuguese (Portugal)',
				'wp_locale'        => '',
				'translated_count' => 9,
				'total_count'      => 10,
			),
			Translation_Lookup_Sync::progress( $catalog, 3 )
		);
		$no_counts = Translation_Lookup_Sync::progress( array( 'total_count' => 0 ) + $catalog, 3 );
		$this->assertSame( 3, $no_counts['translated_count'] );
		$this->assertArrayNotHasKey( 'total_count', $no_counts );
		$this->assertArrayNotHasKey( 'translated_count', Translation_Lookup_Sync::progress( array( 'total_count' => 0 ) + $catalog ) );
	}

	/**
	 * Test rows_from_po() skips untranslated strings and keeps every field.
	 */
	public function test_rows_from_po() {
		$po = new PO();
		$po->add_entry(
			new Translation_Entry(
				array(
					'singular'           => '%s item',
					'plural'             => '%s items',
					'is_plural'          => true,
					'context'            => 'list',
					'translations'       => array( '%s item', '%s itens' ),
					'extracted_comments' => " translators: count \n",
					'references'         => array( 'a.php:1', 'b.php:2' ),
				)
			)
		);
		$po->add_entry(
			new Translation_Entry(
				array(
					'singular'     => 'Untranslated',
					'translations' => array( '' ),
				)
			)
		);
		$po->add_entry(
			new Translation_Entry(
				array(
					'singular'     => 'Hello',
					'translations' => array( 'Olá' ),
				)
			)
		);
		$rows = Translation_Lookup_Sync::rows_from_po( $po );
		$this->assertCount( 2, $rows );
		$this->assertSame(
			array(
				'context'      => 'list',
				'singular'     => '%s item',
				'plural'       => '%s items',
				'translations' => array( '%s item', '%s itens' ),
				'comments'     => 'translators: count',
				'refs'         => "a.php:1\nb.php:2",
			),
			$rows[0]
		);
		$this->assertNull( $rows[1]['context'] );
		$this->assertNull( $rows[1]['plural'] );
		$this->assertNull( $rows[1]['comments'] );
		$this->assertNull( $rows[1]['refs'] );
	}
}
