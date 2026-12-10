<?php
/**
 * Tests of the editor's REST endpoints: project search, languages and the
 * sub-project tree, on a fake translate.wordpress.org and WordPress.org
 * directory.
 *
 * @package Stringbook
 */

/**
 * Editor REST tests.
 */
class Test_Stringbook_REST_Editor_Integration extends Stringbook_TestCase {

	/**
	 * Set up: an editor, and the root of the install and the directory.
	 */
	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->answers += array(
			'/api/projects/'                               => 'root.json',
			'/api/projects/wp/'                            => 'wp.json',
			'/api/projects/wp-plugins/hello-dolly/'        => 'plugin-root.json',
			'/api/projects/wp-plugins/hello-dolly/stable/' => 'wp-dev.json',
			'/plugins/info/1.2/?action=plugin_information' => 'directory-plugin-dev.json',
			'/plugins/info/1.2/?action=query_plugins'      => 'directory-plugins.json',
			'/themes/info/1.2/?action=query_themes'        => 'directory-themes.json',
		);
	}

	/**
	 * Calls an editor endpoint.
	 *
	 * @param string $route  Route after /editor/.
	 * @param array  $params Query parameters.
	 * @return WP_REST_Response
	 */
	protected function editor( $route, array $params ) {
		$request = new WP_REST_Request( 'GET', '/stringbook/v1/editor/' . $route );
		$request->set_query_params(
			$params + array(
				'provider' => 'glotpress',
				'base'     => self::BASE_URL,
			)
		);
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Requests made to a host.
	 *
	 * @param string $host Host.
	 * @return string[]
	 */
	protected function requests_to( $host ) {
		return array_values(
			array_filter(
				$this->requests,
				function ( $url ) use ( $host ) {
					return wp_parse_url( $url, PHP_URL_HOST ) === $host;
				}
			)
		);
	}

	/**
	 * Test a search on translate.wordpress.org: the project on the site
	 * first, then the plugins of the directory, once each, then the same
	 * search from the cache.
	 */
	public function test_search_wporg() {
		$this->add_projects( array( 'core' => self::definition() ) );

		$response = $this->editor( 'search', array( 'q' => 'dev' ) );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( array(), $data['errors'] );
		$this->assertSame(
			array( 'wp/dev', 'wp-plugins/dev', 'wp-plugins/translation-stats', 'wp-plugins/dev-tools' ),
			array_column( $data['results'], 'path' )
		);
		$this->assertSame( 'core', $data['results'][0]['local'] );
		$this->assertSame( 'pt', $data['results'][0]['locale'] );
		$this->assertSame( 'plugin', $data['results'][1]['type'] );
		$this->assertSame( 'Dev & Tools', $data['results'][3]['name'] );

		// The plugins and themes of translate.wordpress.org come from the directory.
		$this->assertNotContains( self::BASE_URL . '/api/projects/wp-plugins/', $this->requests );

		// The second search comes from the cache, except the level that failed, which is asked again.
		$count = count( $this->requests );
		$this->assertEquals( $data, $this->editor( 'search', array( 'q' => 'dev' ) )->get_data() );
		$this->assertSame( array( self::BASE_URL . '/api/projects/meta/' ), array_slice( $this->requests, $count ) );
	}

	/**
	 * Test a search on another install looks only at its tree.
	 */
	public function test_search_other_install() {
		update_option( Stringbook\Projects::HOSTS_OPTION, array( 'translate.wordpress.org', 'glotpress.example.com' ) );

		$data = $this->editor(
			'search',
			array(
				'q'    => 'develop',
				'base' => 'https://glotpress.example.com',
			)
		)->get_data();
		$this->assertSame(
			array(
				array(
					'path'  => 'wp/dev',
					'name'  => 'WordPress › Development',
					'type'  => 'core',
					'local' => '',
				),
			),
			$data['results']
		);
		$this->assertSame( array(), $this->requests_to( 'api.wordpress.org' ) );
	}

	/**
	 * Test a directory that does not answer is reported once, and the rest
	 * of the results still come.
	 */
	public function test_search_directory_error() {
		$this->answers['/themes/info/1.2/?action=query_themes'] = 500;

		$data = $this->editor( 'search', array( 'q' => 'dev' ) )->get_data();
		$this->assertSame( array( 'The WordPress.org plugin and theme directory did not answer.' ), $data['errors'] );
		$this->assertContains( 'wp-plugins/translation-stats', array_column( $data['results'], 'path' ) );
	}

	/**
	 * Test the languages of a project, and of a plugin's root, which has
	 * them on its first sub-project.
	 */
	public function test_languages() {
		$languages = $this->editor( 'languages', array( 'path' => 'wp/dev' ) )->get_data();
		$this->assertSame( array( 'fr', 'pt' ), array_column( $languages, 'locale' ) );
		$this->assertSame( array( 'set' => 'default' ), $languages[1]['options'] );

		// Again, from the cache: the same languages, without a request.
		$count = count( $this->requests );
		$this->assertSame( $languages, $this->editor( 'languages', array( 'path' => 'wp/dev' ) )->get_data() );
		$this->assertCount( $count, $this->requests );

		$languages = $this->editor( 'languages', array( 'path' => 'wp-plugins/hello-dolly' ) )->get_data();
		$this->assertSame( array( 'fr', 'pt' ), array_column( $languages, 'locale' ) );

		$response = $this->editor( 'languages', array( 'path' => 'wp/missing' ) );
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'stringbook_not_found', $response->get_data()['code'] );
	}

	/**
	 * Test the tree of a project in a language, then from the cache.
	 */
	public function test_tree() {
		$params = array(
			'path'    => 'wp/dev',
			'locale'  => 'pt',
			'options' => array( 'set' => 'default' ),
		);
		$tree   = $this->editor( 'tree', $params )->get_data();
		$this->assertSame( array( 'wp/dev', 'wp/dev/admin' ), array_column( $tree, 'path' ) );

		$count = count( $this->requests );
		$this->assertSame( $tree, $this->editor( 'tree', $params )->get_data() );
		$this->assertCount( $count, $this->requests, 'The second tree is cached.' );

		// A language the project does not have.
		$params['locale'] = 'de';
		$response         = $this->editor( 'tree', $params );
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'stringbook_no_catalogs', $response->get_data()['code'] );
	}

	/**
	 * Test the requests the endpoints refuse.
	 */
	public function test_refused() {
		$response = $this->editor( 'languages', array( 'path' => '../etc' ) );
		$this->assertSame( 'stringbook_path', $response->get_data()['code'] );

		$response = $this->editor(
			'search',
			array(
				'q'    => 'dev',
				'base' => 'https://evil.example.com',
			)
		);
		$this->assertSame( 'stringbook_host', $response->get_data()['code'] );

		$response = $this->editor(
			'search',
			array(
				'q'        => 'dev',
				'provider' => 'unknown',
			)
		);
		$this->assertSame( 'stringbook_provider', $response->get_data()['code'] );
		$this->assertSame( array(), $this->requests );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->editor( 'search', array( 'q' => 'dev' ) )->get_status() );
	}
}
