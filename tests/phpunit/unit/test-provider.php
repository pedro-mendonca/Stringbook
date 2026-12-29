<?php
/**
 * Tests for what Stringbook\Provider gives every platform.
 *
 * @package Stringbook
 */

/**
 * Stringbook\Provider tests.
 */
class Test_Stringbook_Provider extends Stringbook_Unit_Test_Case {

	/**
	 * Test the defaults of a platform that only implements what it must.
	 */
	public function test_defaults() {
		$provider = new Stringbook_Test_Provider( array( 'path' => 'app' ) );
		$this->assertSame( array(), Stringbook_Test_Provider::option_fields() );
		$this->assertSame( 'https://translate.example.com/app', $provider->title_url( true ) );
		$this->assertSame( 'https://translate.example.com/app', $provider->title_url( false ) );
		$this->assertSame( 'other', $provider->type_of( 'app' ) );
	}
}
