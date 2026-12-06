<?php
/**
 * Base unit test case.
 *
 * @package Translation_Lookup
 */

use WP_Mock\Tools\TestCase;

/**
 * Mocks the WordPress helpers most classes call, with their real behaviour
 * reduced to what the plugin relies on.
 */
abstract class Translation_Lookup_Unit_Test_Case extends TestCase {

	/**
	 * Sets up the common mocks.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			function ( $url, $component = -1 ) {
				return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			}
		);
		WP_Mock::userFunction( 'sanitize_key' )->andReturnUsing(
			function ( $key ) {
				return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
			}
		);
		WP_Mock::userFunction( 'sanitize_text_field' )->andReturnUsing(
			function ( $text ) {
				return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
			}
		);
		WP_Mock::userFunction( 'wp_strip_all_tags' )->andReturnUsing(
			function ( $text ) {
				return trim( strip_tags( (string) $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
			}
		);
		WP_Mock::userFunction( 'number_format_i18n' )->andReturnUsing(
			function ( $number, $decimals = 0 ) {
				return number_format( (float) $number, $decimals );
			}
		);
		WP_Mock::userFunction( 'wp_is_numeric_array' )->andReturnUsing(
			function ( $data ) {
				return is_array( $data ) && ( ! $data || array_keys( $data ) === array_filter( array_keys( $data ), 'is_int' ) );
			}
		);
		WP_Mock::userFunction( 'is_wp_error' )->andReturnUsing(
			function ( $thing ) {
				return $thing instanceof WP_Error;
			}
		);
		WP_Mock::userFunction( 'wp_check_invalid_utf8' )->andReturnUsing(
			function ( $text ) {
				return mb_check_encoding( (string) $text, 'UTF-8' ) ? (string) $text : '';
			}
		);
		WP_Mock::userFunction( 'remove_accents' )->andReturnUsing(
			function ( $text ) {
				return strtr(
					(string) $text,
					array(
						'á' => 'a',
						'à' => 'a',
						'ã' => 'a',
						'â' => 'a',
						'é' => 'e',
						'ê' => 'e',
						'í' => 'i',
						'ó' => 'o',
						'õ' => 'o',
						'ô' => 'o',
						'ú' => 'u',
						'ç' => 'c',
					)
				);
			}
		);
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing(
			function ( $data, $flags = 0 ) {
				return json_encode( $data, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			}
		);
		WP_Mock::userFunction( '_n' )->andReturnUsing(
			function ( $single, $plural, $number ) {
				return 1 === (int) $number ? $single : $plural;
			}
		);
	}

	/**
	 * A catalog row as Translation_Lookup_DB::get_catalogs() gives it.
	 *
	 * @param array $fields Fields to set.
	 * @return object
	 */
	protected static function catalog( array $fields = array() ) {
		return (object) array_merge(
			array(
				'id'               => 1,
				'project_id'       => 'wp-dev-pt-default',
				'path'             => 'wp/dev',
				'name'             => 'WordPress',
				'fingerprint'      => '',
				'last_modified'    => '',
				'string_count'     => 0,
				'plural_forms'     => '',
				'language'         => '',
				'wp_locale'        => '',
				'translated_count' => 0,
				'total_count'      => 0,
				'synced_at'        => '',
			),
			$fields
		);
	}

	/**
	 * A project as Translation_Lookup_Projects stores it.
	 *
	 * @param array $fields Fields to set.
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
				'subprojects' => false,
			),
			$fields
		);
	}

	/**
	 * Allows these addresses for the test.
	 *
	 * @param string[]|null $hosts Saved addresses; null when never saved.
	 */
	protected function allow_hosts( $hosts ) {
		WP_Mock::userFunction( 'get_option' )
			->with( Translation_Lookup_Projects::HOSTS_OPTION, null )
			->andReturn( $hosts );
	}
}
