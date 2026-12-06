<?php
/**
 * Values from requests, options and filters.
 *
 * @package Translation_Lookup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turns values of unknown type, such as $_GET, REST parameters, options and
 * filter results, into the strings and lists the plugin works with, before
 * they are sanitized.
 */
class Translation_Lookup_Input {

	/**
	 * A value as a string.
	 *
	 * @param mixed $value Value.
	 * @return string The scalar as a string; '' for arrays, objects and null.
	 */
	public static function to_string( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * A list or a comma-separated string as a list of strings.
	 *
	 * @param mixed $value Value.
	 * @return string[] The list's values as strings (an array in it gives
	 *                  ''), or the string split at the commas.
	 * @phpstan-return list<string>
	 */
	public static function to_list( $value ) {
		if ( is_array( $value ) ) {
			return array_values( array_map( array( __CLASS__, 'to_string' ), $value ) );
		}
		return explode( ',', self::to_string( $value ) );
	}
}
