<?php
/**
 * A minimal provider for the unit tests.
 *
 * @package Stringbook
 */

/**
 * A platform that implements only the abstract methods.
 */
class Stringbook_Test_Provider extends Stringbook\Provider {

	const ID = 'test';

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function name() {
		return 'Test platform';
	}

	/**
	 * Best-known install.
	 *
	 * @return string
	 */
	public static function default_base_url() {
		return 'https://translate.example.com';
	}

	/**
	 * What it calls a catalog.
	 *
	 * @return string
	 */
	public static function catalog_label() {
		return 'File';
	}

	/**
	 * No catalogs.
	 *
	 * @return array
	 */
	public function resolve_catalogs() {
		return array();
	}

	/**
	 * No downloads.
	 *
	 * @param string $path Catalog path.
	 * @return WP_Error
	 */
	public function download_po( $path ) {
		return new WP_Error( 'stringbook_test', $path );
	}

	/**
	 * A catalog's page.
	 *
	 * @param string $path Catalog path.
	 * @return string
	 */
	public function catalog_url( $path ) {
		return $this->project['base_url'] . '/' . $path;
	}

	/**
	 * A string's page.
	 *
	 * @param string $path     Catalog path.
	 * @param string $singular Original text.
	 * @return string
	 */
	public function string_url( $path, $singular ) {
		return $this->catalog_url( $path ) . '?s=' . rawurlencode( $singular );
	}

	/**
	 * No results.
	 *
	 * @param string $query Search.
	 * @return array
	 */
	public function search( $query ) {
		unset( $query );
		return array(
			'results' => array(),
			'errors'  => array(),
		);
	}

	/**
	 * No languages.
	 *
	 * @param string $path Project path.
	 * @return array
	 */
	public function languages( $path ) {
		unset( $path );
		return array();
	}
}
