<?php
/**
 * Tests of the REST API, with synced strings.
 *
 * @package Stringbook
 */

/**
 * REST API tests.
 */
class Test_Stringbook_REST_Integration extends Stringbook_TestCase {

	/**
	 * Set up: the core project, synced.
	 */
	public function set_up() {
		parent::set_up();
		$this->add_and_sync();
	}

	/**
	 * Searches the public endpoint.
	 *
	 * @param array $params Query parameters.
	 * @return WP_REST_Response
	 */
	protected function strings( array $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/stringbook/v1/strings' );
		$request->set_query_params( $params );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Test the endpoint is public and lists every string.
	 */
	public function test_all_strings() {
		wp_set_current_user( 0 );
		$response = $this->strings();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 5, $response->get_data()['total'] );
		$this->assertStringContainsString( 'max-age', $response->get_headers()['Cache-Control'] );
	}

	/**
	 * Test an item's fields.
	 */
	public function test_item() {
		$items = $this->strings( array( 's' => '%s post' ) )->get_data()['items'];
		$this->assertCount( 1, $items );
		$item = $items[0];
		$this->assertSame( '%s posts', $item['plural'] );
		$this->assertSame( array( '%s artigo', '%s artigos' ), $item['translations'] );
		$this->assertSame( 'translators: %s: Number of posts.', $item['comments'] );
		$this->assertSame( array( 'wp-admin/edit.php:20' ), $item['references'] );
		$this->assertSame( 'WordPress - 7.2.x - Development', $item['catalog']['name'] );
		$this->assertSame( 'GlotPress', $item['platform'] );
		$this->assertStringStartsWith( self::BASE_URL . '/projects/wp/dev/pt/default/', $item['link'] );
	}

	/**
	 * Test the exact match comes first, then the others.
	 */
	public function test_relevance() {
		$items = $this->strings( array( 's' => 'post' ) )->get_data()['items'];
		$this->assertSame( array( 'Post', 'Post', '%s post' ), array_column( $items, 'singular' ) );
	}

	/**
	 * Test a word of one letter is no condition beside other words, and is
	 * one when the search has nothing else.
	 */
	public function test_single_letters() {
		$this->assertSame( 3, $this->strings( array( 's' => 'post z' ) )->get_data()['total'] );
		$this->assertSame( 0, $this->strings( array( 's' => '"z" post' ) )->get_data()['total'] );
		$this->assertSame( 0, $this->strings( array( 's' => 'z' ) )->get_data()['total'] );
	}

	/**
	 * Test the scopes, the filters and accents.
	 */
	public function test_scopes_and_filters() {
		$this->assertSame( 1, $this->strings( array( 's' => 'definicoes' ) )->get_data()['total'] );
		$this->assertSame(
			0,
			$this->strings(
				array(
					's'    => 'definicoes',
					'case' => 1,
				)
			)->get_data()['total']
		);
		$this->assertSame(
			0,
			$this->strings(
				array(
					's'     => 'Artigo',
					'scope' => 'original',
				)
			)->get_data()['total']
		);
		$this->assertSame(
			2,
			$this->strings(
				array(
					's'     => 'Artigo',
					'scope' => 'translation',
				)
			)->get_data()['total']
		);
		$this->assertSame( 1, $this->strings( array( 'with' => 'context' ) )->get_data()['total'] );
		$this->assertSame( 1, $this->strings( array( 'with' => 'plural' ) )->get_data()['total'] );
		$this->assertSame(
			1,
			$this->strings(
				array(
					's'     => 'verb',
					'scope' => 'context',
				)
			)->get_data()['total']
		);
		$this->assertSame(
			1,
			$this->strings(
				array(
					's'     => 'menu.php',
					'scope' => 'references',
				)
			)->get_data()['total']
		);
	}

	/**
	 * Test the catalog and projects filters.
	 */
	public function test_catalog_and_projects() {
		$admin = Stringbook\Database::get_catalog( 'core', 'wp/dev/admin' );
		$this->assertSame( 2, $this->strings( array( 'catalog' => $admin->id ) )->get_data()['total'] );
		$this->assertSame( 5, $this->strings( array( 'projects' => 'core' ) )->get_data()['total'] );
		$this->assertSame( 0, $this->strings( array( 'projects' => 'gone' ) )->get_data()['total'] );
	}

	/**
	 * Test sorting and paging.
	 */
	public function test_sort_and_pages() {
		$data = $this->strings(
			array(
				'orderby'  => 'original',
				'order'    => 'desc',
				'per_page' => 2,
				'page'     => 2,
			)
		)->get_data();
		$this->assertSame( 3, $data['pages'] );
		$this->assertSame( 2, $data['page'] );
		$this->assertSame( array( 'Post', 'Dashboard' ), array_column( $data['items'], 'singular' ) );

		$this->assertSame( 400, $this->strings( array( 'per_page' => 500 ) )->get_status() );
	}

	/**
	 * Test the project column sorts by the labels the table shows: the root
	 * (Development) after Administration, though its name starts the other.
	 */
	public function test_sort_by_project() {
		$names = function ( $order ) {
			$items = $this->strings(
				array(
					'orderby' => 'project',
					'order'   => $order,
				)
			)->get_data()['items'];
			return array_values( array_unique( array_column( array_column( $items, 'catalog' ), 'name' ) ) );
		};
		$this->assertSame( array( 'WordPress - 7.2.x - Development - Administration', 'WordPress - 7.2.x - Development' ), $names( 'asc' ) );
		$this->assertSame( array( 'WordPress - 7.2.x - Development', 'WordPress - 7.2.x - Development - Administration' ), $names( 'desc' ) );
	}

	/**
	 * Test the editor endpoints need edit_posts.
	 */
	public function test_editor_permissions() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/stringbook/v1/editor/projects' ) );
		$this->assertSame( 403, $response->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/stringbook/v1/editor/projects' ) );
		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Test the editor's languages and tree, from the fake install.
	 */
	public function test_editor_languages_and_tree() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$request = new WP_REST_Request( 'GET', '/stringbook/v1/editor/languages' );
		$request->set_query_params( array( 'path' => 'wp/dev' ) );
		$data = rest_get_server()->dispatch( $request )->get_data();
		$this->assertSame( array( 'fr', 'pt' ), array_column( $data, 'locale' ) );

		$request = new WP_REST_Request( 'GET', '/stringbook/v1/editor/tree' );
		$request->set_query_params(
			array(
				'path'    => 'wp/dev',
				'locale'  => 'pt',
				'options' => array( 'set' => 'default' ),
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'wp/dev', 'wp/dev/admin' ), array_column( $response->get_data(), 'path' ) );
	}

	/**
	 * Test the editor refuses addresses that are not allowed.
	 */
	public function test_editor_host_not_allowed() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->requests = array();
		$request        = new WP_REST_Request( 'GET', '/stringbook/v1/editor/languages' );
		$request->set_query_params(
			array(
				'path' => 'wp/dev',
				'base' => 'https://evil.example',
			)
		);
		$this->assertGreaterThanOrEqual( 400, rest_get_server()->dispatch( $request )->get_status() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Test a block's sub-project choice: "project id|catalog path" pairs.
	 * Pairs that match no catalog give nothing, rather than everything.
	 */
	public function test_include() {
		$this->assertSame( 2, $this->strings( array( 'include' => 'core|wp/dev/admin' ) )->get_data()['total'] );
		$this->assertSame( 5, $this->strings( array( 'include' => 'core|wp/dev, core|wp/dev/admin' ) )->get_data()['total'] );
		$this->assertSame( 0, $this->strings( array( 'include' => 'core|wp/missing' ) )->get_data()['total'] );
	}

	/**
	 * Test the project sort within one catalog of the block's choice.
	 */
	public function test_sort_by_project_in_catalogs() {
		$items = $this->strings(
			array(
				'orderby' => 'project',
				'include' => 'core|wp/dev/admin',
			)
		)->get_data()['items'];
		$this->assertCount( 2, $items );
		$this->assertSame( array( 'WordPress - 7.2.x - Development - Administration' ), array_values( array_unique( array_column( array_column( $items, 'catalog' ), 'name' ) ) ) );
	}

	/**
	 * Test plural_examples() of a language with three forms, and of headers
	 * that are missing or cannot be read.
	 */
	public function test_plural_examples() {
		$this->assertSame(
			array( '1, 21, 31…', '2, 3, 4…', '0, 5, 6…' ),
			Stringbook\REST::plural_examples( 'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);' )
		);
		$this->assertNull( Stringbook\REST::plural_examples( 'no rule' ) );
		$this->assertNull( Stringbook\REST::plural_examples( 'nplurals=2; plural=n $ 1;' ) );
	}
}
