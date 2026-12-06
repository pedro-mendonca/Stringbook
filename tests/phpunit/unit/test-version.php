<?php
/**
 * Tests that every copy of the plugin version is the same.
 *
 * The version is written in several files (see "Version bumps" in AGENTS.md).
 * These tests fail when a version bump forgets one of them.
 *
 * @package Translation_Lookup
 */

/**
 * Version tests.
 */
class Test_Translation_Lookup_Version extends Translation_Lookup_Unit_Test_Case {

	/**
	 * The contents of a file of the plugin.
	 *
	 * @param string $path Path from the plugin folder.
	 * @return string
	 */
	protected static function read( $path ) {
		return (string) file_get_contents( TRANSLATION_LOOKUP_DIR . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file, without WordPress.
	}

	/**
	 * The first match of a pattern in a file of the plugin.
	 *
	 * @param string $path    Path from the plugin folder.
	 * @param string $pattern Regular expression with one group.
	 * @return string The group, or '' when nothing matches.
	 */
	protected static function find( $path, $pattern ) {
		return preg_match( $pattern, self::read( $path ), $match ) ? trim( $match[1] ) : '';
	}

	/**
	 * The version in the main file's header, as WordPress reads it.
	 *
	 * @return string
	 */
	protected static function header_version() {
		return self::find( 'translation-lookup.php', '/^[ \t\/*#@]*Version:(.*)$/mi' );
	}

	/**
	 * Test the header has a version like 1.2.3.
	 */
	public function test_header_version() {
		$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', self::header_version() );
	}

	/**
	 * Every other copy of the version.
	 *
	 * @return array[] Label => [ version ].
	 */
	public function copies() {
		$package = json_decode( self::read( 'package.json' ), true );
		$lock    = json_decode( self::read( 'package-lock.json' ), true );
		$block   = json_decode( self::read( 'blocks/translation-lookup/block.json' ), true );
		$editor  = include TRANSLATION_LOOKUP_DIR . 'blocks/translation-lookup/editor.asset.php';
		$view    = include TRANSLATION_LOOKUP_DIR . 'blocks/translation-lookup/view.asset.php';

		return array(
			'TRANSLATION_LOOKUP_VERSION'                 => array( self::find( 'translation-lookup.php', "/define\(\s*'TRANSLATION_LOOKUP_VERSION',\s*'([^']*)'\s*\)/" ) ),
			'readme.txt Stable tag'                      => array( self::find( 'readme.txt', '/^Stable tag:(.*)$/mi' ) ),
			'readme.txt changelog'                       => array( self::find( 'readme.txt', '/== Changelog ==\s*= ([^=]+?) =/' ) ),
			'package.json'                               => array( $package['version'] ?? '' ),
			'package-lock.json'                          => array( $lock['version'] ?? '' ),
			'package-lock.json packages[""]'             => array( $lock['packages']['']['version'] ?? '' ),
			'blocks/translation-lookup/block.json'       => array( $block['version'] ?? '' ),
			'blocks/translation-lookup/editor.asset.php' => array( $editor['version'] ?? '' ),
			'blocks/translation-lookup/view.asset.php'   => array( $view['version'] ?? '' ),
		);
	}

	/**
	 * Test each copy is the header's version. The changelog's first entry
	 * must be the current version too.
	 *
	 * @dataProvider copies
	 *
	 * @param string $version The copy's version.
	 */
	public function test_same_version( $version ) {
		$this->assertSame( self::header_version(), $version );
	}
}
