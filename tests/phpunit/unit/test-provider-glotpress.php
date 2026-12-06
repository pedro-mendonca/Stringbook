<?php
/**
 * Tests for Translation_Lookup_Provider and Translation_Lookup_Provider_GlotPress.
 *
 * @package Translation_Lookup
 */

/**
 * Provider tests.
 */
class Test_Translation_Lookup_Provider_GlotPress extends Translation_Lookup_Unit_Test_Case {

	/**
	 * A provider for a project.
	 *
	 * @param array $fields Project fields to set.
	 * @return Translation_Lookup_Test_GlotPress
	 */
	protected static function provider( array $fields = array() ) {
		return new Translation_Lookup_Test_GlotPress( self::project( $fields ) );
	}

	/**
	 * A translation set as the API gives it.
	 *
	 * @param array $fields Fields to set.
	 * @return array
	 */
	protected static function set( array $fields = array() ) {
		return array_merge(
			array(
				'locale'             => 'pt',
				'slug'               => 'default',
				'name'               => 'Portuguese (Portugal)',
				'wp_locale'          => 'pt_PT',
				'current_count'      => 90,
				'all_count'          => 100,
				'percent_translated' => 90,
				'last_modified'      => '2026-11-28 10:00:00',
			),
			$fields
		);
	}

	// The base class.

	/**
	 * Test the registry: the default provider, its class and unknown ids.
	 */
	public function test_registry() {
		$this->assertSame( 'glotpress', Translation_Lookup_Provider::default_id() );
		$this->assertSame( 'Translation_Lookup_Provider_GlotPress', Translation_Lookup_Provider::class_of( '' ) );
		$this->assertSame( 'Translation_Lookup_Provider_GlotPress', Translation_Lookup_Provider::class_of( 'glotpress' ) );
		$this->assertNull( Translation_Lookup_Provider::class_of( 'crowdin' ) );
		$this->assertInstanceOf( 'Translation_Lookup_Provider_GlotPress', Translation_Lookup_Provider::for_project( self::project() ) );
		$this->assertInstanceOf( WP_Error::class, Translation_Lookup_Provider::for_project( self::project( array( 'provider' => 'crowdin' ) ) ) );
	}

	/**
	 * Test matches(): case and accent insensitive.
	 */
	public function test_matches() {
		$this->assertTrue( Translation_Lookup_Provider::matches( 'Português', 'portugues' ) );
		$this->assertTrue( Translation_Lookup_Provider::matches( 'wp-plugins/akismet', 'AKIS' ) );
		$this->assertFalse( Translation_Lookup_Provider::matches( 'Akismet', 'jetpack' ) );
	}

	/**
	 * Test sanitize_options() and validate_options() follow option_fields().
	 */
	public function test_options() {
		$this->assertSame( array( 'set' => 'default' ), Translation_Lookup_Provider_GlotPress::sanitize_options( array() ) );
		$this->assertSame( array( 'set' => 'default' ), Translation_Lookup_Provider_GlotPress::sanitize_options( array( 'options' => 'x' ) ) );
		$this->assertSame(
			array( 'set' => 'ao90' ),
			Translation_Lookup_Provider_GlotPress::sanitize_options(
				array(
					'options' => array(
						'set'   => ' AO90 ',
						'other' => 'x',
					),
				)
			)
		);
		$this->assertSame( '', Translation_Lookup_Provider_GlotPress::validate_options( array( 'set' => 'formal' ) ) );
		$this->assertNotSame( '', Translation_Lookup_Provider_GlotPress::validate_options( array( 'set' => 'a/b' ) ) );
		$this->assertNotSame( '', Translation_Lookup_Provider_GlotPress::validate_options( array() ) );
	}

	/**
	 * Test language_code() and is_install_of().
	 */
	public function test_language_code_and_install() {
		$provider = self::provider( array( 'options' => array( 'set' => 'ao90' ) ) );
		$this->assertSame( 'pt/ao90', $provider->language_code() );
		$this->assertTrue( $provider->is_install_of( self::project( array( 'path' => 'wp-themes/x' ) ) ) );
		$this->assertFalse( $provider->is_install_of( self::project( array( 'base_url' => 'https://example.com' ) ) ) );
		$this->assertFalse( $provider->is_install_of( self::project( array( 'provider' => 'other' ) ) ) );
	}

	/**
	 * Test a provider built for a search only gets the defaults.
	 */
	public function test_defaults() {
		$provider = new Translation_Lookup_Test_GlotPress( array() );
		$this->assertTrue( $provider->is_install_of( self::project() ) );
		$this->assertSame( 'GlotPress', Translation_Lookup_Provider_GlotPress::name() );
		$this->assertSame( array( 'set' ), array_keys( Translation_Lookup_Provider_GlotPress::option_fields() ) );
	}

	// GlotPress: links and kinds.

	/**
	 * Test path_type() and type_of(), which only applies on translate.wordpress.org.
	 */
	public function test_types() {
		$this->assertSame( 'plugin', Translation_Lookup_Provider_GlotPress::path_type( 'wp-plugins/akismet' ) );
		$this->assertSame( 'theme', Translation_Lookup_Provider_GlotPress::path_type( 'wp-themes/twentytwentyfive' ) );
		$this->assertSame( 'core', Translation_Lookup_Provider_GlotPress::path_type( 'wp/dev' ) );
		$this->assertSame( 'core', Translation_Lookup_Provider_GlotPress::path_type( 'wp' ) );
		$this->assertSame( 'other', Translation_Lookup_Provider_GlotPress::path_type( 'wpx' ) );
		$this->assertSame( 'plugin', self::provider()->type_of( 'wp-plugins/akismet' ) );
		$this->assertSame( 'other', self::provider( array( 'base_url' => 'https://example.com' ) )->type_of( 'wp-plugins/akismet' ) );
	}

	/**
	 * Test catalog_url() and title_url().
	 */
	public function test_urls() {
		$wporg = self::provider();
		$this->assertSame( 'https://translate.wordpress.org/projects/wp/dev/admin/pt/default/', $wporg->catalog_url( 'wp/dev/admin' ) );
		$this->assertSame( 'https://translate.wordpress.org/locale/pt/default/wp/dev/', $wporg->title_url( true ) );

		$other = self::provider( array( 'base_url' => 'https://example.com/gp' ) );
		$this->assertSame( 'https://example.com/gp/projects/wp/dev/pt/default/', $other->title_url( true ) );
		$this->assertSame( 'https://example.com/gp/projects/wp/dev/', $other->title_url( false ) );
	}

	/**
	 * Test string_url() searches the exact original.
	 */
	public function test_string_url() {
		WP_Mock::userFunction( 'add_query_arg' )->andReturnUsing(
			function ( $args, $url ) {
				return $url . '?' . http_build_query( $args );
			}
		);
		$url = self::provider()->string_url( 'wp/dev', 'Add New' );
		$this->assertStringStartsWith( 'https://translate.wordpress.org/projects/wp/dev/pt/default/?', $url );
		$this->assertStringContainsString( 'scope_originals', $url );
		$this->assertStringContainsString( 'Add%2520New', $url );
	}

	// GlotPress: the API.

	/**
	 * Test resolve_catalogs() walks the sub-projects that have the set.
	 */
	public function test_resolve_catalogs_with_subprojects() {
		$provider          = self::provider( array( 'subprojects' => true ) );
		$provider->answers = array(
			'/api/projects/wp/dev/'               => array(
				'translation_sets' => array( self::set( array( 'slug' => 'formal' ) ), self::set() ),
				'sub_projects'     => array(
					array(
						'path' => 'wp/dev/admin',
						'name' => 'Administration',
					),
					array(
						'path'   => 'wp/dev/old',
						'name'   => 'Old',
						'active' => 0,
					),
					array(
						'path' => 'wp/dev/cc',
						'name' => 'Continents & Cities',
					),
				),
			),
			'/api/projects/wp/dev/admin/'         => array(
				'translation_sets' => array( self::set( array( 'current_count' => 5 ) ) ),
				'sub_projects'     => array(
					array(
						'path' => 'wp/dev/admin/network',
						'name' => 'Network Admin',
					),
				),
			),
			'/api/projects/wp/dev/admin/network/' => array( 'translation_sets' => array( self::set() ) ),
			// wp/dev/cc has no API answer: skipped.
		);
		$catalogs = $provider->resolve_catalogs();

		$this->assertSame( array( 'wp/dev', 'wp/dev/admin', 'wp/dev/admin/network' ), array_column( $catalogs, 'path' ) );
		$this->assertSame( array( '', 'Administration', 'Network Admin' ), array_column( $catalogs, 'name' ) );
		$this->assertSame( 5, $catalogs[1]['translated_count'] );
		$this->assertSame( 'Portuguese (Portugal)', $catalogs[0]['language'] );
		$this->assertNotContains( '/api/projects/wp/dev/old/', $provider->requested );
	}

	/**
	 * Test resolve_catalogs() without sub-projects reads one level only.
	 */
	public function test_resolve_catalogs_without_subprojects() {
		$provider          = self::provider();
		$provider->answers = array(
			'/api/projects/wp/dev/' => array(
				'translation_sets' => array( self::set() ),
				'sub_projects'     => array( array( 'path' => 'wp/dev/admin' ) ),
			),
		);
		$this->assertCount( 1, $provider->resolve_catalogs() );
		$this->assertSame( array( '/api/projects/wp/dev/' ), $provider->requested );
	}

	/**
	 * Test resolve_catalogs() still tries the export when the API fails, and
	 * fails when no project has the set.
	 */
	public function test_resolve_catalogs_fallbacks() {
		$provider = self::provider();
		$this->assertSame( array( 'wp/dev' ), array_column( $provider->resolve_catalogs(), 'path' ) );

		$provider->answers = array( '/api/projects/wp/dev/' => array( 'translation_sets' => array( self::set( array( 'locale' => 'fr' ) ) ) ) );
		$error             = $provider->resolve_catalogs();
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'translation_lookup_no_catalogs', $error->get_error_code() );
	}

	/**
	 * Test catalog_row() keeps known fields, with limits and defaults.
	 */
	public function test_catalog_row() {
		$this->assertSame(
			array(
				'path'             => 'wp/dev',
				'name'             => 'Development',
				'last_modified'    => '2026-11-28 10:00:00',
				'language'         => 'Portuguese (Portugal)',
				'wp_locale'        => 'pt_PT',
				'translated_count' => 90,
				'total_count'      => 100,
			),
			Translation_Lookup_Provider_GlotPress::catalog_row( 'wp/dev', 'Development', self::set() )
		);
		$row = Translation_Lookup_Provider_GlotPress::catalog_row(
			'x',
			'',
			array(
				'current_count' => -3,
				'name'          => array( 'bad' ),
			)
		);
		$this->assertSame( 0, $row['translated_count'] );
		$this->assertSame( '', $row['language'] );
		$this->assertSame( '', $row['last_modified'] );
	}

	/**
	 * Test sub_project_names() skips inactive, seen and path-less ones.
	 */
	public function test_sub_project_names() {
		$this->assertSame(
			array(
				'a/b' => 'B',
				'a/d' => '',
			),
			Translation_Lookup_Provider_GlotPress::sub_project_names(
				array(
					array(
						'path' => 'a/b',
						'name' => 'B',
					),
					array(
						'path'   => 'a/c',
						'active' => false,
					),
					array( 'name' => 'no path' ),
					array( 'path' => 'a/d' ),
					array( 'path' => 'a/seen' ),
				),
				array( 'a/seen' => true )
			)
		);
	}

	/**
	 * Test parse_level(), parse_sub_projects() and parse_sets().
	 */
	public function test_parse_level() {
		$level = Translation_Lookup_Provider_GlotPress::parse_level(
			array(
				'sub_projects'     => array(
					array(
						'path' => 'wp/dev/cc',
						'name' => 'Continents &amp; Cities',
					),
					array( 'path' => 'wp/dev/admin' ),
					array(
						'path'   => 'wp/dev/old',
						'active' => 0,
					),
				),
				'translation_sets' => array(
					self::set( array( 'name' => 'Portuguese' ) ),
					self::set(
						array(
							'locale' => 'af',
							'name'   => 'Afrikaans',
						)
					),
					array( 'locale' => 'xx' ),
				),
			)
		);
		$this->assertSame(
			array(
				array(
					'path' => 'wp/dev/cc',
					'name' => 'Continents & Cities',
				),
				array(
					'path' => 'wp/dev/admin',
					'name' => 'wp/dev/admin',
				),
			),
			$level['sub_projects']
		);
		$this->assertSame( array( 'Afrikaans', 'Portuguese' ), array_column( $level['sets'], 'name' ) );
		$this->assertSame( 90, $level['sets'][1]['percent'] );

		// The root of the API is a plain list of projects.
		$root = Translation_Lookup_Provider_GlotPress::parse_level( array( array( 'path' => 'wp' ) ) );
		$this->assertSame( 'wp', $root['sub_projects'][0]['path'] );
	}

	/**
	 * Test http_error_message().
	 */
	public function test_http_error_message() {
		$this->assertStringContainsString( '500', Translation_Lookup_Provider_GlotPress::http_error_message( 500, 10 ) );
		$this->assertStringContainsString( 'too many', Translation_Lookup_Provider_GlotPress::http_error_message( 200, Translation_Lookup_Provider_GlotPress::MAX_RESPONSE ) );
	}

	// The WordPress.org directory.

	/**
	 * Test directory_url() builds the API request as core does.
	 */
	public function test_directory_url() {
		$slug = Translation_Lookup_Provider_GlotPress::directory_url( 'plugin', 'akismet', 'slug' );
		$this->assertStringStartsWith( 'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&', $slug );
		$this->assertStringContainsString( 'request%5Bslug%5D=akismet', $slug );

		$author = Translation_Lookup_Provider_GlotPress::directory_url( 'theme', 'wordpressdotorg', 'author' );
		$this->assertStringContainsString( 'action=query_themes', $author );
		$this->assertStringContainsString( 'request%5Bauthor%5D=wordpressdotorg', $author );
		$this->assertStringContainsString( 'request%5Bper_page%5D=8', $author );

		$this->assertStringContainsString( 'request%5Bsearch%5D=spam+filter', Translation_Lookup_Provider_GlotPress::directory_url( 'plugin', 'spam filter', 'search' ) );
	}

	/**
	 * Test directory_list() for each kind of answer.
	 */
	public function test_directory_list() {
		$this->assertSame( array(), Translation_Lookup_Provider_GlotPress::directory_list( 'plugin', 'slug', 404, null ) );
		$this->assertNull( Translation_Lookup_Provider_GlotPress::directory_list( 'plugin', 'search', 500, array() ) );
		$this->assertNull( Translation_Lookup_Provider_GlotPress::directory_list( 'plugin', 'search', 200, 'x' ) );
		$this->assertSame( array( array( 'slug' => 'a' ) ), Translation_Lookup_Provider_GlotPress::directory_list( 'plugin', 'slug', 200, array( 'slug' => 'a' ) ) );
		$this->assertNull( Translation_Lookup_Provider_GlotPress::directory_list( 'plugin', 'slug', 200, array( 'error' => 'x' ) ) );
		$this->assertSame( array( 1 ), Translation_Lookup_Provider_GlotPress::directory_list( 'theme', 'author', 200, array( 'themes' => array( 1 ) ) ) );
		$this->assertNull( Translation_Lookup_Provider_GlotPress::directory_list( 'theme', 'author', 200, array( 'plugins' => array() ) ) );
	}

	/**
	 * Test directory_items() keeps slug and a plain-text name.
	 */
	public function test_directory_items() {
		$this->assertSame(
			array(
				array(
					'slug' => 'akismet',
					'name' => 'Akismet & Co',
				),
				array(
					'slug' => 'bare',
					'name' => 'bare',
				),
			),
			Translation_Lookup_Provider_GlotPress::directory_items(
				array(
					array(
						'slug' => 'Akismet',
						'name' => '<b>Akismet</b> &amp; Co',
					),
					array( 'name' => 'No slug' ),
					array( 'slug' => 'bare' ),
				)
			)
		);
	}
}
