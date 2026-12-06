<?php
/**
 * Tests for Translation_Lookup_Input.
 *
 * @package Translation_Lookup
 */

/**
 * Translation_Lookup_Input tests.
 */
class Test_Translation_Lookup_Input extends Translation_Lookup_Unit_Test_Case {

	/**
	 * Values and the strings made from them.
	 *
	 * @return array[]
	 */
	public function data_to_string() {
		return array(
			'string' => array( 'pt', 'pt' ),
			'int'    => array( 42, '42' ),
			'float'  => array( 1.5, '1.5' ),
			'true'   => array( true, '1' ),
			'false'  => array( false, '' ),
			'null'   => array( null, '' ),
			'array'  => array( array( 'pt' ), '' ),
			'object' => array( new stdClass(), '' ),
		);
	}

	/**
	 * Test to_string().
	 *
	 * @dataProvider data_to_string
	 *
	 * @param mixed  $value    Value.
	 * @param string $expected String.
	 */
	public function test_to_string( $value, $expected ) {
		$this->assertSame( $expected, Translation_Lookup_Input::to_string( $value ) );
	}

	/**
	 * Values and the lists made from them.
	 *
	 * @return array[]
	 */
	public function data_to_list() {
		return array(
			'comma-separated' => array( 'comment,context', array( 'comment', 'context' ) ),
			'one'             => array( 'comment', array( 'comment' ) ),
			'empty string'    => array( '', array( '' ) ),
			'null'            => array( null, array( '' ) ),
			'list'            => array( array( 'comment', 'context' ), array( 'comment', 'context' ) ),
			'keys dropped'    => array( array( 'a' => 'comment' ), array( 'comment' ) ),
			'nested array'    => array( array( 'comment', array( 'context' ) ), array( 'comment', '' ) ),
			'numbers'         => array( array( 1, 2 ), array( '1', '2' ) ),
		);
	}

	/**
	 * Test to_list().
	 *
	 * @dataProvider data_to_list
	 *
	 * @param mixed    $value    Value.
	 * @param string[] $expected List.
	 */
	public function test_to_list( $value, $expected ) {
		$this->assertSame( $expected, Translation_Lookup_Input::to_list( $value ) );
	}
}
