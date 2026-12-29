<?php
/**
 * Tests for Stringbook\Shortcode helpers.
 *
 * @package Stringbook
 */

/**
 * Stringbook\Shortcode tests.
 */
class Test_Stringbook_Shortcode extends Stringbook_Unit_Test_Case {

	/**
	 * A project of the site.
	 *
	 * @param array $fields Fields to change.
	 * @return array
	 */
	protected static function project( array $fields = array() ) {
		return array_merge(
			array(
				'label'       => 'WordPress',
				'provider'    => 'glotpress',
				'base_url'    => 'https://translate.wordpress.org',
				'path'        => 'wp/dev',
				'locale'      => 'pt',
				'options'     => array( 'set' => 'default' ),
				'subprojects' => true,
			),
			$fields
		);
	}

	/**
	 * Test find_project() matches every attribute given.
	 */
	public function test_find_project() {
		$projects = array(
			'core' => self::project(),
			'root' => self::project( array( 'subprojects' => false ) ),
			'ao90' => self::project( array( 'options' => array( 'set' => 'ao90' ) ) ),
			'fr'   => self::project( array( 'locale' => 'fr' ) ),
		);
		$find     = function ( $atts ) use ( $projects ) {
			return array_search( Stringbook\Shortcode::find_project( $atts, $projects ), $projects, true );
		};
		$this->assertSame( 'core', $find( array( 'path' => '/WP/dev/' ) ) );
		$this->assertSame( 'fr', $find( array( 'project' => 'fr' ) ) );
		$this->assertSame( 'fr', $find( array( 'locale' => 'fr' ) ) );
		$this->assertSame( 'ao90', $find( array( 'set' => 'ao90' ) ) );
		$this->assertSame( 'root', $find( array( 'subprojects' => 'no' ) ) );
		$this->assertFalse( $find( array( 'project' => 'nope' ) ) );
		$this->assertFalse(
			$find(
				array(
					'locale' => 'fr',
					'set'    => 'ao90',
				)
			)
		);
	}

	/**
	 * Test find_project() without attributes: only a site's single project.
	 */
	public function test_find_project_without_attributes() {
		$one = array( 'core' => self::project() );
		$this->assertSame( $one['core'], Stringbook\Shortcode::find_project( array(), $one ) );
		$this->assertSame( $one['core'], Stringbook\Shortcode::find_project( array( 'per_page' => '10' ), $one ) );
		$this->assertNull( Stringbook\Shortcode::find_project( array(), $one + array( 'fr' => self::project( array( 'locale' => 'fr' ) ) ) ) );
		$this->assertNull( Stringbook\Shortcode::find_project( array(), array() ) );
	}

	/**
	 * Test for_project() gives the path and the locale, then only what tells
	 * similar projects apart, and that it finds the project again.
	 */
	public function test_for_project() {
		$projects = array(
			'core'   => self::project(),
			'plugin' => self::project( array( 'path' => 'wp-plugins/akismet' ) ),
			'root'   => self::project( array( 'subprojects' => false ) ),
			'ao90'   => self::project( array( 'options' => array( 'set' => 'ao90' ) ) ),
			'fr'     => self::project( array( 'locale' => 'fr' ) ),
			'fr2'    => self::project(
				array(
					'locale'   => 'fr',
					'base_url' => 'https://translate.example.com',
				)
			),
			'es'     => self::project( array( 'locale' => 'es' ) ),
			'es2'    => self::project( array( 'locale' => 'es' ) ),
		);
		$expected = array(
			'core'   => '[stringbook path="wp/dev" locale="pt" set="default" subprojects="true"]',
			'plugin' => '[stringbook path="wp-plugins/akismet" locale="pt"]',
			'root'   => '[stringbook path="wp/dev" locale="pt" set="default" subprojects="false"]',
			'ao90'   => '[stringbook path="wp/dev" locale="pt" set="ao90"]',
			'fr'     => '[stringbook path="wp/dev" locale="fr" address="https://translate.wordpress.org"]',
			'fr2'    => '[stringbook path="wp/dev" locale="fr" address="https://translate.example.com"]',
			'es2'    => '[stringbook project="es2"]',
		);
		foreach ( $expected as $id => $shortcode ) {
			$this->assertSame( $shortcode, Stringbook\Shortcode::for_project( $id, $projects ) );
			preg_match_all( '/(\w+)="([^"]*)"/', $shortcode, $atts );
			$this->assertSame( $projects[ $id ], Stringbook\Shortcode::find_project( array_combine( $atts[1], $atts[2] ), $projects ) );
		}
		$this->assertSame( '', Stringbook\Shortcode::for_project( 'nope', $projects ) );
	}

	/**
	 * Test block_attributes() converts names and types, and leaves out what a
	 * shortcode cannot set.
	 */
	public function test_block_attributes() {
		WP_Mock::userFunction( 'absint' )->andReturnUsing(
			function ( $value ) {
				return abs( (int) $value );
			}
		);
		$schema = json_decode( (string) file_get_contents( STRINGBOOK_DIR . 'blocks/stringbook/block.json' ), true )['attributes']; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame(
			array(
				'width'       => '800px',
				'perPage'     => 25,
				'allowCase'   => false,
				'withOptions' => array( 'comment', 'plural' ),
				'showTitle'   => true,
			),
			Stringbook\Shortcode::block_attributes(
				array(
					'width'        => '800px',
					'per_page'     => '25',
					'allow_case'   => 'false',
					'with_options' => 'comment, plural',
					'show_title'   => '1',
					'key'          => '7',
					'projects'     => 'x',
					'unknown'      => 'x',
				),
				$schema
			)
		);
	}

	/**
	 * Test find_project() by address, typed as any page of the install.
	 */
	public function test_find_project_by_address() {
		$projects = array(
			'core'  => self::project(),
			'other' => self::project( array( 'base_url' => 'https://translate.example.com/glotpress' ) ),
		);
		$this->assertSame( $projects['other'], Stringbook\Shortcode::find_project( array( 'address' => 'https://translate.example.com/glotpress/' ), $projects ) );
		$this->assertSame( $projects['core'], Stringbook\Shortcode::find_project( array( 'address' => 'https://translate.wordpress.org' ), $projects ) );
		$this->assertNull( Stringbook\Shortcode::find_project( array( 'address' => 'https://example.org' ), $projects ) );
	}

	/**
	 * Test the shortcode is registered on init.
	 */
	public function test_init_and_register() {
		WP_Mock::expectActionAdded( 'init', array( Stringbook\Shortcode::class, 'register' ) );
		Stringbook\Shortcode::init();

		WP_Mock::userFunction( 'add_shortcode' )->once()->with( 'stringbook', array( Stringbook\Shortcode::class, 'render' ) );
		Stringbook\Shortcode::register();
		$this->assertConditionsMet();
	}
}
