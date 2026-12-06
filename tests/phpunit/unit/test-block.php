<?php
/**
 * Tests for Translation_Lookup_Block helpers.
 *
 * @package Translation_Lookup
 */

/**
 * Translation_Lookup_Block tests.
 */
class Test_Translation_Lookup_Block extends Translation_Lookup_Unit_Test_Case {

	/**
	 * Test catalog_labels() drops the start every catalog name shares.
	 */
	public function test_catalog_labels() {
		$catalogs = array(
			self::catalog(
				array(
					'id'   => 1,
					'name' => 'WordPress - 7.2.x - Development',
				)
			),
			self::catalog(
				array(
					'id'   => 2,
					'name' => 'WordPress - 7.2.x - Development - Administration',
				)
			),
			self::catalog(
				array(
					'id'   => 3,
					'name' => 'WordPress - 7.2.x - Development - Administration - Network Admin',
				)
			),
		);
		$this->assertSame(
			array(
				1 => 'Development',
				2 => 'Administration',
				3 => 'Administration › Network Admin',
			),
			Translation_Lookup_Block::catalog_labels( $catalogs )
		);
		$this->assertSame( array(), Translation_Lookup_Block::catalog_labels( array( $catalogs[0] ) ) );
	}

	/**
	 * Test filter_catalogs() keeps the picked paths.
	 */
	public function test_filter_catalogs() {
		$catalogs                = array(
			self::catalog( array( 'path' => 'wp/dev' ) ),
			self::catalog( array( 'path' => 'wp/dev/admin' ) ),
			self::catalog( array( 'path' => 'wp/dev/cc' ) ),
		);
		list( $kept, $filtered ) = Translation_Lookup_Block::filter_catalogs( $catalogs, array( 'wp/dev/admin', 'wp/dev/cc' ) );
		$this->assertSame( array( 'wp/dev/admin', 'wp/dev/cc' ), array_column( $kept, 'path' ) );
		$this->assertTrue( $filtered );

		list( $kept, $filtered ) = Translation_Lookup_Block::filter_catalogs( $catalogs, null );
		$this->assertCount( 3, $kept );
		$this->assertFalse( $filtered );
	}

	/**
	 * Test percent_translated() adds up and rounds down, like GlotPress.
	 */
	public function test_percent_translated() {
		$this->assertSame(
			99,
			Translation_Lookup_Block::percent_translated(
				array(
					self::catalog(
						array(
							'translated_count' => 999,
							'total_count'      => 1000,
						)
					),
					self::catalog(
						array(
							'translated_count' => 1000,
							'total_count'      => 1000,
						)
					),
				)
			)
		);
		$this->assertSame(
			100,
			Translation_Lookup_Block::percent_translated(
				array(
					self::catalog(
						array(
							'translated_count' => 12,
							'total_count'      => 10,
						)
					),
				)
			)
		);
		$this->assertNull( Translation_Lookup_Block::percent_translated( array( self::catalog() ) ) );
		$this->assertNull( Translation_Lookup_Block::percent_translated( array() ) );
	}

	/**
	 * Test last_updated(): the platform's date, or the download's.
	 */
	public function test_last_updated() {
		$this->assertSame(
			strtotime( '2026-11-28 10:00:00 UTC' ),
			Translation_Lookup_Block::last_updated(
				array(
					self::catalog(
						array(
							'last_modified' => '2026-11-28 10:00:00',
							'synced_at'     => '2026-12-01 00:00:00',
						)
					),
					self::catalog(
						array(
							'last_modified' => '2026-10-01 10:00:00',
						)
					),
				)
			)
		);
		$this->assertSame(
			strtotime( '2026-12-01 00:00:00 UTC' ),
			Translation_Lookup_Block::last_updated(
				array(
					self::catalog(
						array(
							'last_modified' => 'md5:abc',
							'synced_at'     => '2026-12-01 00:00:00',
						)
					),
				)
			)
		);
		$this->assertSame( 0, Translation_Lookup_Block::last_updated( array( self::catalog() ) ) );
	}

	/**
	 * Test language() and with_percent().
	 */
	public function test_language_and_with_percent() {
		$this->assertSame( 'Português', Translation_Lookup_Block::language( array( self::catalog(), self::catalog( array( 'language' => 'Português' ) ) ) ) );
		$this->assertSame( '', Translation_Lookup_Block::language( array( self::catalog() ) ) );

		$catalog = self::catalog(
			array(
				'translated_count' => 98,
				'total_count'      => 100,
			)
		);
		$this->assertSame( 'Admin · 98%', Translation_Lookup_Block::with_percent( 'Admin', array( $catalog ) ) );
		$this->assertSame( 'Admin', Translation_Lookup_Block::with_percent( 'Admin', array( self::catalog() ) ) );
	}

	/**
	 * Test width_style() accepts CSS lengths only.
	 */
	public function test_width_style() {
		$this->assertSame( array( 'style' => 'max-width:800px;' ), Translation_Lookup_Block::width_style( array( 'width' => '800px' ) ) );
		$this->assertSame( array( 'style' => 'max-width:60.5rem;' ), Translation_Lookup_Block::width_style( array( 'width' => '60.5rem' ) ) );
		$this->assertSame( array(), Translation_Lookup_Block::width_style( array( 'width' => '100px;color:red' ) ) );
		$this->assertSame( array(), Translation_Lookup_Block::width_style( array() ) );
	}

	/**
	 * Test page_size(): the block's size, among the visitor's choices.
	 */
	public function test_page_size() {
		$size = Translation_Lookup_Block::page_size( array( 'perPage' => 30 ), 25 );
		$this->assertSame( 30, $size['default_size'] );
		$this->assertSame( 25, $size['per_page'] );
		$this->assertSame( array( 10, 25, 30, 50, 100 ), $size['page_sizes'] );

		$this->assertSame( 30, Translation_Lookup_Block::page_size( array( 'perPage' => 30 ), 7 )['per_page'] );
		$this->assertSame(
			30,
			Translation_Lookup_Block::page_size(
				array(
					'perPage'     => 30,
					'showPerPage' => false,
				),
				25
			)['per_page']
		);
		$this->assertSame( 5, Translation_Lookup_Block::page_size( array( 'perPage' => 1 ), 0 )['default_size'] );
		$this->assertSame( Translation_Lookup_REST::MAX_PER_PAGE, Translation_Lookup_Block::page_size( array( 'perPage' => 900 ), 0 )['default_size'] );
	}

	/**
	 * Test flag(): on unless turned off.
	 */
	public function test_flag() {
		$this->assertTrue( Translation_Lookup_Block::flag( array(), 'showLanguage' ) );
		$this->assertFalse( Translation_Lookup_Block::flag( array( 'showLanguage' => false ), 'showLanguage' ) );
		$this->assertTrue( Translation_Lookup_Block::flag( array( 'showLanguage' => 1 ), 'showLanguage' ) );
	}

	/**
	 * Test resolve_project() finds the block's project and its sub-project
	 * choice, from the first definition only.
	 */
	public function test_resolve_project() {
		$this->allow_hosts( null );
		WP_Mock::userFunction( 'get_option' )->with( Translation_Lookup_Projects::OPTION, array() )->andReturn( array( 'core' => self::project( array( 'subprojects' => true ) ) ) );
		WP_Mock::userFunction( 'get_option' )->with( Translation_Lookup_Projects::BLOCK_OPTION, array() )->andReturn( array() );

		$definition = array(
			'path'        => 'wp/dev',
			'locale'      => 'pt',
			'options'     => array( 'set' => 'default' ),
			'subprojects' => true,
			'include'     => array( 'wp/dev/admin' ),
		);
		$other      = array( 'locale' => 'fr' ) + $definition;
		$this->assertSame(
			array(
				'id'        => 'core',
				'include'   => array( 'wp/dev/admin' ),
				'requested' => true,
			),
			Translation_Lookup_Block::resolve_project( array( 'projects' => array( $definition, $other ) ) )
		);

		// All sub-projects.
		$all = Translation_Lookup_Block::resolve_project( array( 'projects' => array( array( 'include' => array() ) + $definition ) ) );
		$this->assertNull( $all['include'] );

		// Not on the site yet: requested, but no id.
		$missing = Translation_Lookup_Block::resolve_project( array( 'projects' => array( $other ) ) );
		$this->assertNull( $missing['id'] );
		$this->assertTrue( $missing['requested'] );

		$this->assertFalse( Translation_Lookup_Block::resolve_project( array() )['requested'] );
	}
}
