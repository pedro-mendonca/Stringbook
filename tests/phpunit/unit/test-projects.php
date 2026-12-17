<?php
/**
 * Tests for Stringbook\Projects: addresses, allowed addresses,
 * cleaning, validation and ids.
 *
 * @package Stringbook
 */

/**
 * Stringbook\Projects tests.
 */
class Test_Stringbook_Projects extends Stringbook_Unit_Test_Case {

	/**
	 * URLs and the address kept from them.
	 *
	 * @return array[]
	 */
	public function data_address() {
		return array(
			'empty'                  => array( '', '' ),
			'host'                   => array( 'translate.wordpress.org', 'translate.wordpress.org' ),
			'scheme and slash'       => array( 'https://translate.wordpress.org/', 'translate.wordpress.org' ),
			'upper case'             => array( 'HTTPS://Translate.WordPress.org', 'translate.wordpress.org' ),
			'glotpress page dropped' => array( 'https://translate.wordpress.org/projects/wp/dev/', 'translate.wordpress.org' ),
			'api dropped'            => array( 'https://example.com/glotpress/api/projects/', 'example.com/glotpress' ),
			'folder kept'            => array( 'example.com/glotpress/', 'example.com/glotpress' ),
			'spaces trimmed'         => array( '  example.com  ', 'example.com' ),
			'bad host'               => array( 'https://exa_mple.com', '' ),
			'bad folder'             => array( 'https://example.com/a b', '' ),
		);
	}

	/**
	 * Test address().
	 *
	 * @dataProvider data_address
	 *
	 * @param string $url      URL.
	 * @param string $expected Address.
	 */
	public function test_address( $url, $expected ) {
		$this->assertSame( $expected, Stringbook\Projects::address( $url ) );
	}

	/**
	 * Test base_url() keeps http only when asked, and is https otherwise.
	 */
	public function test_base_url() {
		$this->assertSame( 'https://example.com/gp', Stringbook\Projects::base_url( 'example.com/gp/projects/' ) );
		$this->assertSame( 'http://example.com', Stringbook\Projects::base_url( 'HTTP://example.com' ) );
		$this->assertSame( '', Stringbook\Projects::base_url( 'not a url' ) );
	}

	/**
	 * Test sanitize_hosts() splits, cleans and removes duplicates.
	 */
	public function test_sanitize_hosts() {
		$this->assertSame(
			array( 'translate.wordpress.org', 'example.com/gp' ),
			Stringbook\Projects::sanitize_hosts( "https://translate.wordpress.org/\nexample.com/gp, translate.wordpress.org bad_host" )
		);
		$this->assertSame( array( 'example.com' ), Stringbook\Projects::sanitize_hosts( array( 'example.com', '' ) ) );
	}

	/**
	 * Test allowed_hosts() defaults to translate.wordpress.org.
	 */
	public function test_allowed_hosts_default() {
		$this->allow_hosts( null );
		$this->assertSame( array( 'translate.wordpress.org' ), Stringbook\Projects::allowed_hosts() );
	}

	/**
	 * Test allowed_hosts() can be filtered.
	 */
	public function test_allowed_hosts_filter() {
		$this->allow_hosts( array() );
		WP_Mock::onFilter( 'stringbook_allowed_hosts' )->with( array() )->reply( array( 'https://example.com/gp/', 'bad host' ) );
		$this->assertSame( array( 'example.com/gp' ), Stringbook\Projects::allowed_hosts() );
	}

	/**
	 * URLs and whether they are allowed with example.com/gp and
	 * translate.wordpress.org.
	 *
	 * @return array[]
	 */
	public function data_is_allowed_url() {
		return array(
			'allowed host'     => array( 'https://translate.wordpress.org', true ),
			'http too'         => array( 'http://translate.wordpress.org', true ),
			'allowed folder'   => array( 'https://example.com/gp', true ),
			'sub-folder'       => array( 'https://example.com/gp/sub', true ),
			'other folder'     => array( 'https://example.com/gpx', false ),
			'host of a folder' => array( 'https://example.com', false ),
			'other host'       => array( 'https://evil.example', false ),
			'look-alike host'  => array( 'https://translate.wordpress.org.evil.example', false ),
			'no scheme'        => array( 'translate.wordpress.org', false ),
			'ftp'              => array( 'ftp://translate.wordpress.org', false ),
		);
	}

	/**
	 * Test is_allowed_url().
	 *
	 * @dataProvider data_is_allowed_url
	 *
	 * @param string $url      URL.
	 * @param bool   $expected Allowed.
	 */
	public function test_is_allowed_url( $url, $expected ) {
		$this->allow_hosts( array( 'translate.wordpress.org', 'example.com/gp' ) );
		$this->assertSame( $expected, Stringbook\Projects::is_allowed_url( $url ) );
	}

	/**
	 * Test is_valid_path().
	 */
	public function test_is_valid_path() {
		$this->assertTrue( Stringbook\Projects::is_valid_path( 'wp-plugins/akismet/stable' ) );
		$this->assertTrue( Stringbook\Projects::is_valid_path( 'wp/dev' ) );
		$this->assertTrue( Stringbook\Projects::is_valid_path( 'v1.2' ) );
		$this->assertFalse( Stringbook\Projects::is_valid_path( '' ) );
		$this->assertFalse( Stringbook\Projects::is_valid_path( 'wp/../admin' ) );
		$this->assertFalse( Stringbook\Projects::is_valid_path( './wp' ) );
		$this->assertFalse( Stringbook\Projects::is_valid_path( '/wp' ) );
		$this->assertFalse( Stringbook\Projects::is_valid_path( 'WP/Dev' ) );
		$this->assertFalse( Stringbook\Projects::is_valid_path( 'wp//dev' ) );
	}

	/**
	 * Test validate().
	 */
	public function test_validate() {
		$this->allow_hosts( null );
		$this->assertSame( '', Stringbook\Projects::validate( self::project() ) );
		$this->assertStringContainsString( 'allowed addresses', Stringbook\Projects::validate( self::project( array( 'base_url' => 'https://example.com' ) ) ) );
		$this->assertStringContainsString( 'path', Stringbook\Projects::validate( self::project( array( 'path' => '../x' ) ) ) );
		$this->assertStringContainsString( 'locale', Stringbook\Projects::validate( self::project( array( 'locale' => 'pt BR' ) ) ) );
		$this->assertStringContainsString( 'translation set', Stringbook\Projects::validate( self::project( array( 'options' => array( 'set' => 'a b' ) ) ) ) );
		$this->assertStringContainsString( 'platform', Stringbook\Projects::validate( self::project( array( 'provider' => 'nope' ) ) ) );
	}

	/**
	 * Test clean() fills the provider's defaults and cleans every field.
	 */
	public function test_clean() {
		$this->assertSame(
			array(
				'label'       => 'Core',
				'provider'    => 'glotpress',
				'base_url'    => 'https://translate.wordpress.org',
				'path'        => 'wp/dev',
				'locale'      => 'pt',
				'options'     => array( 'set' => 'ao90' ),
				'subprojects' => true,
			),
			Stringbook\Projects::clean(
				array(
					'label'       => ' <b>Core</b> ',
					'path'        => '/WP/dev/',
					'locale'      => ' PT ',
					'options'     => array( 'set' => ' AO90 ' ),
					'subprojects' => 'on',
				)
			)
		);
		$this->assertSame( array( 'set' => 'default' ), Stringbook\Projects::clean( array( 'path' => 'wp/dev' ) )['options'] );
		$this->assertNull( Stringbook\Projects::clean( array( 'path' => ' / ' ) ) );
		$this->assertNull(
			Stringbook\Projects::clean(
				array(
					'path'     => 'wp/dev',
					'provider' => 'nope',
				)
			)
		);
	}

	/**
	 * Test the providers can be filtered, keeping only real providers.
	 */
	public function test_providers_filter() {
		WP_Mock::onFilter( 'stringbook_providers' )
			->with( array( 'glotpress' => Stringbook\Provider_GlotPress::class ) )
			->reply(
				array(
					'glotpress' => Stringbook\Provider_GlotPress::class,
					'fake'      => 'stdClass',
					'other'     => 42,
				)
			);
		$this->assertSame( array( 'glotpress' => Stringbook\Provider_GlotPress::class ), Stringbook\Provider::providers() );
	}

	/**
	 * Test sanitize_row() drops removed or empty rows.
	 */
	public function test_sanitize_row() {
		$this->assertNull( Stringbook\Projects::sanitize_row( 'x' ) );
		$this->assertNull(
			Stringbook\Projects::sanitize_row(
				array(
					'path'   => 'wp/dev',
					'delete' => '1',
				)
			)
		);
		$this->assertNull( Stringbook\Projects::sanitize_row( array( 'path' => ' / ' ) ) );
		$this->assertSame( 'wp/dev', Stringbook\Projects::sanitize_row( array( 'path' => 'wp/dev' ) )['path'] );
	}

	/**
	 * Test row_id() and unique_id().
	 */
	public function test_ids() {
		$project = self::project( array( 'path' => 'wp-plugins/akismet' ) );
		$this->assertSame( 'kept', Stringbook\Projects::row_id( array( 'id' => 'Kept' ), 0, $project ) );
		$this->assertSame( 'key', Stringbook\Projects::row_id( array(), 'key', $project ) );
		$this->assertSame( 'wp-plugins-akismet-pt-default', Stringbook\Projects::row_id( array(), 3, $project ) );
		$this->assertSame( 56, strlen( Stringbook\Projects::row_id( array(), 3, self::project( array( 'path' => str_repeat( 'a', 80 ) ) ) ) ) );
		$this->assertSame( str_repeat( 'b', 56 ), Stringbook\Projects::row_id( array( 'id' => str_repeat( 'b', 80 ) ), 0, $project ) );

		$this->assertSame( 'a', Stringbook\Projects::unique_id( 'a', array() ) );

		// Within the id length, with the suffix too.
		$long = str_repeat( 'c', 56 );
		$this->assertSame( $long, Stringbook\Projects::unique_id( $long . 'cc', array() ) );
		$this->assertSame( str_repeat( 'c', 54 ) . '-2', Stringbook\Projects::unique_id( $long, array( $long => 1 ) ) );
		$this->assertSame(
			'a-3',
			Stringbook\Projects::unique_id(
				'a',
				array(
					'a'   => 1,
					'a-2' => 1,
				)
			)
		);
	}

	/**
	 * Test sanitize() keeps valid rows by id and skips invalid ones.
	 */
	public function test_sanitize() {
		$this->allow_hosts( null );
		WP_Mock::userFunction( 'add_settings_error' );
		$clean = Stringbook\Projects::sanitize(
			array(
				array(
					'path'   => 'wp/dev',
					'locale' => 'pt',
				),
				array(
					'path'   => 'wp/dev',
					'locale' => 'pt',
				),
				array(
					'path'   => 'wp/dev',
					'locale' => 'p t',
				),
				array( 'path' => '' ),
				'core' => array(
					'path'   => 'wp/dev',
					'locale' => 'fr',
					'label'  => 'Core',
				),
			)
		);
		$this->assertSame( array( 'wp-dev-pt-default', 'wp-dev-pt-default-2', 'core' ), array_keys( $clean ) );
		$this->assertSame( 'wp/dev', $clean['wp-dev-pt-default']['label'] );
		$this->assertSame( 'Core', $clean['core']['label'] );
		$this->assertSame( array(), Stringbook\Projects::sanitize( 'nope' ) );
	}

	/**
	 * Test normalize() keeps only included paths within the project.
	 */
	public function test_normalize() {
		$this->allow_hosts( null );
		$project = Stringbook\Projects::normalize(
			array(
				'path'    => 'wp-plugins/akismet',
				'locale'  => 'pt',
				'include' => array( 'wp-plugins/akismet/stable', '/wp-plugins/akismet/stable/', 'wp-plugins/other', 'wp-plugins/akismet' ),
			)
		);
		$this->assertSame( array( 'wp-plugins/akismet/stable', 'wp-plugins/akismet' ), $project['include'] );
		$this->assertSame( 'https://translate.wordpress.org', $project['base_url'] );
		$this->assertSame( array( 'set' => 'default' ), $project['options'] );
		$this->assertSame( 'wp-plugins/akismet', $project['label'] );

		$this->assertInstanceOf( WP_Error::class, Stringbook\Projects::normalize( 'x' ) );
		$this->assertInstanceOf(
			WP_Error::class,
			Stringbook\Projects::normalize(
				array(
					'path'   => 'wp/dev',
					'locale' => '',
				)
			)
		);
	}

	/**
	 * Test merge(): settings page projects win over block projects with the
	 * same id.
	 */
	public function test_merge() {
		$all = Stringbook\Projects::merge(
			array( 'a' => array( 'label' => 'manual' ) ),
			array(
				'a' => array( 'label' => 'block' ),
				'b' => array( 'label' => 'block' ),
			)
		);
		$this->assertSame(
			array(
				'a' => array(
					'label'  => 'manual',
					'origin' => 'manual',
				),
				'b' => array(
					'label'  => 'block',
					'origin' => 'block',
				),
			),
			$all
		);
	}

	/**
	 * Test key() and fingerprint().
	 */
	public function test_key_and_fingerprint() {
		$project = self::project();
		$this->assertSame( Stringbook\Projects::key( $project ), Stringbook\Projects::key( array( 'label' => 'other' ) + $project ) );
		$this->assertNotSame( Stringbook\Projects::key( $project ), Stringbook\Projects::key( array( 'subprojects' => true ) + $project ) );
		$this->assertNotSame( Stringbook\Projects::key( $project ), Stringbook\Projects::key( array( 'options' => array( 'set' => 'ao90' ) ) + $project ) );
		$this->assertSame( Stringbook\Projects::fingerprint( $project ), Stringbook\Projects::fingerprint( array( 'path' => 'wp/6.9' ) + $project ) );
		$this->assertNotSame( Stringbook\Projects::fingerprint( $project ), Stringbook\Projects::fingerprint( array( 'locale' => 'fr' ) + $project ) );
	}

	/**
	 * Test included_paths() keeps the project and its sub-projects only.
	 */
	public function test_included_paths() {
		$this->assertSame(
			array( 'wp/dev', 'wp/dev/admin' ),
			Stringbook\Projects::included_paths( 'wp/dev', array( 'wp/dev', 'WP/dev/admin/', 'wp/devx', 'wp/6.9', '../wp/dev' ) )
		);
	}

	/**
	 * Test typed() gives each stored field its type, and keeps the optional
	 * fields only when they are there.
	 */
	public function test_typed() {
		WP_Mock::userFunction( 'absint' )->andReturnUsing(
			function ( $value ) {
				return abs( (int) $value );
			}
		);
		$project = Stringbook\Projects::typed(
			array(
				'path'        => 'wp/dev',
				'locale'      => 'pt',
				'options'     => array( 'set' => 7 ),
				'subprojects' => 1,
				'origin'      => 'block',
				'include'     => array( 'wp/dev', '', 'wp/dev/admin' ),
				'used_in'     => array( '12', 0, 'x' ),
				'added'       => '1700000000',
			)
		);
		$this->assertSame( array( 'set' => '7' ), $project['options'] );
		$this->assertTrue( $project['subprojects'] );
		$this->assertSame( '', $project['label'] );
		$this->assertSame( 'block', $project['origin'] );
		$this->assertSame( array( 'wp/dev', 'wp/dev/admin' ), $project['include'] );
		$this->assertSame( array( 12 ), $project['used_in'] );
		$this->assertSame( 1700000000, $project['added'] );

		$project = Stringbook\Projects::typed( array( 'options' => 'set' ) );
		$this->assertSame( array(), $project['options'] );
		$this->assertFalse( $project['subprojects'] );
		$this->assertArrayNotHasKey( 'origin', $project );
		$this->assertArrayNotHasKey( 'include', $project );
		$this->assertArrayNotHasKey( 'used_in', $project );
		$this->assertArrayNotHasKey( 'added', $project );
	}
}
