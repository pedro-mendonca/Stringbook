<?php
/**
 * A GlotPress provider for the unit tests.
 *
 * @package Stringbook
 */

/**
 * A GlotPress provider that answers its API calls from an array, not HTTP.
 */
class Stringbook_Test_GlotPress extends Stringbook_Provider_GlotPress {

	/**
	 * API answers keyed by endpoint; a missing one is an HTTP error.
	 *
	 * @var array
	 */
	public $answers = array();

	/**
	 * Endpoints requested, in order.
	 *
	 * @var string[]
	 */
	public $requested = array();

	/**
	 * Answers from $answers.
	 *
	 * @param string $endpoint Path after the base URL.
	 * @return array|WP_Error
	 */
	protected function get_json( $endpoint ) {
		$this->requested[] = $endpoint;
		return isset( $this->answers[ $endpoint ] ) ? $this->answers[ $endpoint ] : new WP_Error( 'stringbook_http', 'HTTP 404' );
	}
}
