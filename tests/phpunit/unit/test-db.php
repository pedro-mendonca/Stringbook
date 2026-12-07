<?php
/**
 * Tests for Translation_Lookup_DB: search terms and the SQL they build.
 *
 * @package Translation_Lookup
 */

/**
 * Translation_Lookup_DB tests.
 */
class Test_Translation_Lookup_DB extends Translation_Lookup_Unit_Test_Case {

	/**
	 * Search text and the terms it gives.
	 *
	 * @return array[]
	 */
	public function data_parse_terms() {
		return array(
			'empty'                => array( '', array() ),
			'spaces only'          => array( "  \t ", array() ),
			'words'                => array( 'add new plugin', array( 'add', 'new', 'plugin' ) ),
			'phrase'               => array( '"add new" plugin', array( 'add new', 'plugin' ) ),
			'phrase spaces folded' => array( '"add    new"', array( 'add new' ) ),
			'unclosed quote'       => array( 'plugin "add new', array( 'plugin', 'add new' ) ),
			'quote inside a word'  => array( 'it"s', array( 'it"s' ) ),
			'duplicates removed'   => array( 'post post Post', array( 'post', 'Post' ) ),
			'empty phrase ignored' => array( '"" post', array( 'post' ) ),
			'unicode'              => array( 'tradução "está bem"', array( 'tradução', 'está bem' ) ),
			'at most ten terms'    => array( 'a b c d e f g h i j k l', array( 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j' ) ),
		);
	}

	/**
	 * Test parse_terms().
	 *
	 * @dataProvider data_parse_terms
	 *
	 * @param string   $search   Search text.
	 * @param string[] $expected Terms.
	 */
	public function test_parse_terms( $search, $expected ) {
		$this->assertSame( $expected, Translation_Lookup_DB::parse_terms( $search ) );
	}

	/**
	 * Test single_letters() finds the words of one character outside quotes.
	 */
	public function test_single_letters() {
		$this->assertSame( array( 'o' ), Translation_Lookup_DB::single_letters( 'mover para o lixo' ) );
		$this->assertSame( array( 'à', 'é' ), Translation_Lookup_DB::single_letters( 'à é ao' ) );
		$this->assertSame( array(), Translation_Lookup_DB::single_letters( '"o" "para o lixo' ) );
	}

	/**
	 * Test esc_like().
	 */
	public function test_esc_like_escapes_wildcards_and_backslash() {
		$this->assertSame( '100\\%\\_off\\\\', Translation_Lookup_DB::esc_like( '100%_off\\' ) );
		$this->assertSame( 'plain', Translation_Lookup_DB::esc_like( 'plain' ) );
	}

	/**
	 * Test filter_conditions() with no filter.
	 */
	public function test_filter_conditions_without_filters() {
		$this->assertSame( array( array( '1=1' ), array() ), Translation_Lookup_DB::filter_conditions( array() ) );
	}

	/**
	 * Test filter_conditions() with projects, catalogs and "with" filters.
	 */
	public function test_filter_conditions_with_filters() {
		list( $where, $params ) = Translation_Lookup_DB::filter_conditions(
			array(
				'projects' => array(
					'a' => 'one',
					'b' => 'two',
				),
				'catalogs' => array( '3', 4 ),
				'with'     => array( 'plural', 'unknown', 'comment' ),
			)
		);
		$this->assertSame(
			array( '1=1', 'c.project_id IN (%s,%s)', 's.catalog_id IN (3,4)', "s.plural <> ''", "s.comments <> ''" ),
			$where
		);
		$this->assertSame( array( 'one', 'two' ), $params );
	}

	/**
	 * Test filter_conditions() casts catalog ids, so they cannot inject SQL.
	 */
	public function test_filter_conditions_casts_catalog_ids() {
		list( $where ) = Translation_Lookup_DB::filter_conditions( array( 'catalogs' => array( '1) OR (1=1' ) ) );
		$this->assertSame( 's.catalog_id IN (1)', $where[1] );
	}

	/**
	 * Test terms_condition(): every term, in any of the fields.
	 */
	public function test_terms_condition() {
		list( $sql, $values ) = Translation_Lookup_DB::terms_condition( array( 'a', '5%' ), array( 's.singular', 's.plural' ), false );
		$this->assertSame( '((s.singular LIKE %s OR s.plural LIKE %s) AND (s.singular LIKE %s OR s.plural LIKE %s))', $sql );
		$this->assertSame( array( '%a%', '%a%', '%5\\%%', '%5\\%%' ), $values );
	}

	/**
	 * Test terms_condition() when the case matters.
	 */
	public function test_terms_condition_case_sensitive() {
		list( $sql ) = Translation_Lookup_DB::terms_condition( array( 'A' ), array( 's.translation' ), true );
		$this->assertSame( '((s.translation LIKE BINARY %s))', $sql );
	}

	/**
	 * Scopes, the fields they search and the fields relevance is ranked on.
	 *
	 * @return array[]
	 */
	public function data_scope_condition() {
		return array(
			'original'    => array( 'original', '((s.singular LIKE %s OR s.plural LIKE %s))', array( 's.singular' ) ),
			'translation' => array( 'translation', '((s.translation LIKE %s))', array( 's.translation' ) ),
			'context'     => array( 'context', '((s.context LIKE %s))', array( 's.context' ) ),
			'comments'    => array( 'comments', '((s.comments LIKE %s))', array( 's.comments' ) ),
			'references'  => array( 'references', '((s.refs LIKE %s))', array( 's.refs' ) ),
			'both'        => array( 'both', '(((s.singular LIKE %s OR s.plural LIKE %s)) OR ((s.translation LIKE %s)))', array( 's.singular', 's.translation' ) ),
			'any'         => array( 'any', '((s.singular LIKE %s OR s.plural LIKE %s OR s.translation LIKE %s OR s.context LIKE %s OR s.comments LIKE %s OR s.refs LIKE %s))', array( 's.singular', 's.translation' ) ),
		);
	}

	/**
	 * Test scope_condition().
	 *
	 * @dataProvider data_scope_condition
	 *
	 * @param string   $scope  Scope.
	 * @param string   $sql    Expected SQL.
	 * @param string[] $fields Expected relevance fields.
	 */
	public function test_scope_condition( $scope, $sql, $fields ) {
		list( $got_sql, $values, $got_fields ) = Translation_Lookup_DB::scope_condition( array( 'post' ), $scope, false );
		$this->assertSame( $sql, $got_sql );
		$this->assertSame( substr_count( $sql, '%s' ), count( $values ) );
		$this->assertSame( $fields, $got_fields );
	}

	/**
	 * Test relevance_order(): exact, then starts with, then contains.
	 */
	public function test_relevance_order() {
		list( $sql, $values ) = Translation_Lookup_DB::relevance_order( array( 'add', 'new' ), array( 's.singular', 's.translation' ) );
		$this->assertSame(
			'CASE WHEN s.singular = %s OR s.translation = %s THEN 0 WHEN s.singular LIKE %s OR s.translation LIKE %s THEN 1 WHEN s.singular LIKE %s OR s.translation LIKE %s THEN 2 ELSE 3 END',
			$sql
		);
		$this->assertSame( array( 'add new', 'add new', 'add new%', 'add new%', '%add new%', '%add new%' ), $values );
	}

	/**
	 * Sort columns and directions.
	 *
	 * @return array[]
	 */
	public function data_column_order() {
		return array(
			'original asc'     => array( 'original', 'asc', 's.singular ASC, s.catalog_id, s.position' ),
			'translation desc' => array( 'translation', 'desc', 's.translation DESC, s.catalog_id, s.position' ),
			'project'          => array( 'project', 'asc', 'c.name ASC, c.path, s.catalog_id, s.position' ),
			'odd order is asc' => array( 'original', 'DROP', 's.singular ASC, s.catalog_id, s.position' ),
			'relevance'        => array( '', 'asc', '' ),
			'unknown column'   => array( 's.id; --', 'asc', '' ),
		);
	}

	/**
	 * Test column_order().
	 *
	 * @dataProvider data_column_order
	 *
	 * @param string $orderby  Column.
	 * @param string $order    Direction.
	 * @param string $expected SQL.
	 */
	public function test_column_order( $orderby, $order, $expected ) {
		$this->assertSame( $expected, Translation_Lookup_DB::column_order( $orderby, $order ) );
	}

	/**
	 * Test column_order() sorts the project column by the given catalog order.
	 */
	public function test_column_order_labels() {
		$this->assertSame(
			'FIELD(s.catalog_id, 2,1,3) DESC, s.catalog_id, s.position',
			Translation_Lookup_DB::column_order( 'project', 'desc', array( 2, 1, 3 ) )
		);
	}

	/**
	 * Test label_order() sorts by the labels, case and accent insensitively,
	 * the root among the sub-projects.
	 */
	public function test_label_order() {
		WP_Mock::passthruFunction( 'remove_accents' );
		$catalog  = function ( $id, $name ) {
			return (object) array(
				'id'   => (string) $id,
				'path' => 'wp/' . $id,
				'name' => 'WordPress - Development' . $name,
			);
		};
		$catalogs = array(
			$catalog( 1, '' ),
			$catalog( 2, ' - network' ),
			$catalog( 3, ' - Administration' ),
		);
		$this->assertSame( array( 3, 1, 2 ), Translation_Lookup_DB::label_order( $catalogs ) );
		$this->assertSame( array(), Translation_Lookup_DB::label_order( array( $catalogs[0] ) ) );
	}
}
