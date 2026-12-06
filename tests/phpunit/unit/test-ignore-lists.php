<?php
/**
 * Tests that the lists of files left out of the plugin agree.
 *
 * .distignore (the zip), .pcpignore (a local Plugin Check run) and the
 * export-ignore lines of .gitattributes (git archive) say the same thing in
 * three formats. These tests fail when one of them forgets a file.
 *
 * @package Translation_Lookup
 */

/**
 * Ignore list tests.
 */
class Test_Translation_Lookup_Ignore_Lists extends Translation_Lookup_Unit_Test_Case {

	/**
	 * The lines of a file of the plugin, without comments and blank lines.
	 *
	 * @param string $path Path from the plugin folder.
	 * @return string[]
	 */
	protected static function lines( $path ) {
		$text  = (string) file_get_contents( TRANSLATION_LOOKUP_DIR . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file, without WordPress.
		$lines = array();
		foreach ( explode( "\n", $text ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && '#' !== $line[0] ) {
				$lines[] = $line;
			}
		}
		return $lines;
	}

	/**
	 * A list sorted in byte order, as LC_ALL=C sort does.
	 *
	 * @param string[] $items Items.
	 * @return string[]
	 */
	protected static function sorted( array $items ) {
		usort( $items, 'strcmp' );
		return $items;
	}

	/**
	 * Test .pcpignore lists exactly what .distignore lists, in the same order.
	 */
	public function test_pcpignore_matches_distignore() {
		$this->assertSame( self::lines( '.distignore' ), self::lines( '.pcpignore' ) );
	}

	/**
	 * Test .distignore has paths from the plugin root, directories first and
	 * then files, each in byte order.
	 */
	public function test_distignore_is_sorted() {
		$entries     = self::lines( '.distignore' );
		$directories = array_values(
			array_filter(
				$entries,
				function ( $entry ) {
					return '/' === substr( $entry, -1 );
				}
			)
		);
		$files       = array_values( array_diff( $entries, $directories ) );

		foreach ( $entries as $entry ) {
			$this->assertSame( '/', $entry[0], "$entry does not start at the plugin root." );
		}
		$this->assertSame( array_merge( $directories, $files ), $entries, 'Directories come before files.' );
		$this->assertSame( self::sorted( $directories ), $directories, 'Directories are in byte order.' );
		$this->assertSame( self::sorted( $files ), $files, 'Files are in byte order.' );
	}

	/**
	 * Test .gitattributes leaves out of git archive every file of .distignore
	 * that Git tracks, in the same order.
	 */
	public function test_gitattributes_matches_distignore() {
		$untracked = array( '/.git' );
		foreach ( self::lines( '.gitignore' ) as $line ) {
			if ( '/' === $line[0] ) {
				$untracked[] = rtrim( $line, '/' );
			}
		}
		$expected = array();
		foreach ( self::lines( '.distignore' ) as $entry ) {
			$path = rtrim( $entry, '/' );
			if ( ! in_array( $path, $untracked, true ) ) {
				$expected[] = $path;
			}
		}

		$export_ignore = array();
		foreach ( self::lines( '.gitattributes' ) as $line ) {
			if ( preg_match( '/^(\S+)\s+export-ignore$/', $line, $match ) ) {
				$export_ignore[] = $match[1];
			}
		}
		$this->assertSame( $expected, $export_ignore );
	}
}
