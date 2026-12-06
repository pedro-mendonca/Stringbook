<?php
/**
 * Tests for Translation_Lookup_REST: sanitizers, filters and the row format.
 *
 * @package Translation_Lookup
 */

/**
 * Translation_Lookup_REST tests.
 */
class Test_Translation_Lookup_REST extends Translation_Lookup_Unit_Test_Case {

	/**
	 * Test sanitize_search() trims and drops invalid UTF-8.
	 */
	public function test_sanitize_search() {
		$this->assertSame( 'add  new', Translation_Lookup_REST::sanitize_search( "  add  new\t" ) );
		$this->assertSame( '', Translation_Lookup_REST::sanitize_search( "\xff\xfe" ) );
	}

	/**
	 * Test sanitize_scope(): known scopes, else any.
	 */
	public function test_sanitize_scope() {
		$this->assertSame( 'translation', Translation_Lookup_REST::sanitize_scope( 'Translation' ) );
		$this->assertSame( 'both', Translation_Lookup_REST::sanitize_scope( 'both' ) );
		$this->assertSame( 'any', Translation_Lookup_REST::sanitize_scope( 'nope' ) );
	}

	/**
	 * Test sanitize_with() takes a list or CSV of known options.
	 */
	public function test_sanitize_with() {
		$this->assertSame( array( 'comment', 'plural' ), Translation_Lookup_REST::sanitize_with( 'plural,comment,bad' ) );
		$this->assertSame( array( 'context' ), Translation_Lookup_REST::sanitize_with( array( 'context' ) ) );
		$this->assertSame( array(), Translation_Lookup_REST::sanitize_with( '' ) );
	}

	/**
	 * Test catalog_filter() limits the picked catalog to the allowed ones.
	 */
	public function test_catalog_filter() {
		$this->assertSame( array(), Translation_Lookup_REST::catalog_filter( array( 'catalog' => 0 ) ) );
		$this->assertSame( array( 3 ), Translation_Lookup_REST::catalog_filter( array( 'catalog' => '3' ) ) );
		$this->assertSame(
			array( 1, 2 ),
			Translation_Lookup_REST::catalog_filter(
				array(
					'catalog' => 0,
					'allowed' => array( 1, 2 ),
				)
			)
		);
		$this->assertSame(
			array( 2 ),
			Translation_Lookup_REST::catalog_filter(
				array(
					'catalog' => 2,
					'allowed' => array( 1, 2 ),
				)
			)
		);
		$this->assertSame(
			array( 0 ),
			Translation_Lookup_REST::catalog_filter(
				array(
					'catalog' => 9,
					'allowed' => array( 1, 2 ),
				)
			)
		);
	}

	/**
	 * Test search_args() fills defaults and keeps per_page and page in range.
	 */
	public function test_search_args() {
		$args = Translation_Lookup_REST::search_args(
			array(
				'search'   => 'x',
				'scope'    => 'any',
				'page'     => -2,
				'per_page' => 5000,
				'projects' => array( 'a' ),
			)
		);
		$this->assertSame( 1, $args['page'] );
		$this->assertSame( Translation_Lookup_REST::MAX_PER_PAGE, $args['per_page'] );
		$this->assertSame( array(), $args['catalogs'] );
		$this->assertSame( array( 'a' ), $args['projects'] );
		$this->assertFalse( $args['case'] );
		$this->assertSame( '', $args['orderby'] );
	}

	/**
	 * A string row joined with its catalog, as the search returns it.
	 *
	 * @param array $fields Fields to set.
	 * @return object
	 */
	protected static function row( array $fields = array() ) {
		return (object) array_merge(
			array(
				'id'           => '7',
				'catalog_id'   => '2',
				'project_id'   => 'wp-dev-pt-default',
				'path'         => 'wp/dev/admin',
				'catalog_name' => 'Administration',
				'plural_forms' => '',
				'context'      => '',
				'singular'     => 'Add New',
				'plural'       => '',
				'translations' => '["Adicionar"]',
				'comments'     => '',
				'refs'         => "a.php:1\nb.php:2",
			),
			$fields
		);
	}

	/**
	 * Test format_row(): empty fields are null, references a list, and the
	 * link and platform come from the provider.
	 */
	public function test_format_row() {
		WP_Mock::userFunction( 'add_query_arg' )->andReturnUsing(
			function ( $args, $url ) {
				return $url . '?' . http_build_query( $args );
			}
		);
		$item = Translation_Lookup_REST::format_row( self::row(), new Translation_Lookup_Provider_GlotPress( self::project() ) );
		$this->assertSame( 7, $item['id'] );
		$this->assertNull( $item['context'] );
		$this->assertNull( $item['plural'] );
		$this->assertNull( $item['comments'] );
		$this->assertSame( array( 'Adicionar' ), $item['translations'] );
		$this->assertSame( array( 'a.php:1', 'b.php:2' ), $item['references'] );
		$this->assertSame(
			array(
				'id'      => 2,
				'name'    => 'Administration',
				'plurals' => null,
			),
			$item['catalog']
		);
		$this->assertStringStartsWith( 'https://translate.wordpress.org/projects/wp/dev/admin/pt/default/?', $item['link'] );
		$this->assertSame( 'GlotPress', $item['platform'] );
	}

	/**
	 * Test format_row() without a provider has no link.
	 */
	public function test_format_row_without_provider() {
		$item = Translation_Lookup_REST::format_row(
			self::row(
				array(
					'translations' => 'bad',
					'refs'         => '',
				)
			),
			new WP_Error( 'x' )
		);
		$this->assertSame( '', $item['link'] );
		$this->assertSame( '', $item['platform'] );
		$this->assertSame( array(), $item['translations'] );
		$this->assertSame( array(), $item['references'] );
	}
}
