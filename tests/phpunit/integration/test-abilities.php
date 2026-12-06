<?php
/**
 * Tests of the abilities (Abilities API, WordPress 6.9+).
 *
 * @package Translation_Lookup
 */

/**
 * Abilities tests.
 */
class Test_Translation_Lookup_Abilities_Integration extends Translation_Lookup_TestCase {

	/**
	 * Set up: skipped before WordPress 6.9.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9 or later.' );
		}
	}

	/**
	 * Runs an ability.
	 *
	 * @param string     $name  Name, without the namespace.
	 * @param array|null $input Input.
	 * @return mixed
	 */
	protected function execute( $name, $input = null ) {
		$ability = wp_get_ability( 'translation-lookup/' . $name );
		$this->assertNotNull( $ability, $name );
		return null === $input ? $ability->execute() : $ability->execute( $input );
	}

	/**
	 * Test every ability is registered.
	 */
	public function test_registered() {
		foreach ( array_keys( Translation_Lookup_Abilities::abilities() ) as $name ) {
			$this->assertInstanceOf( 'WP_Ability', wp_get_ability( 'translation-lookup/' . $name ) );
		}
	}

	/**
	 * Test anyone can search, but only editors list projects.
	 */
	public function test_permissions() {
		$this->add_and_sync();
		wp_set_current_user( 0 );
		$result = $this->execute( 'search-strings', array( 'search' => 'Painel' ) );
		$this->assertNotWPError( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 1, $result['total'] );
		$this->assertWPError( $this->execute( 'list-projects' ) );
		$this->assertWPError( $this->execute( 'sync' ) );
	}

	/**
	 * Test the agent flow: add a project, sync, search, remove it.
	 */
	public function test_flow() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$languages = $this->execute( 'list-languages', array( 'path' => 'wp/dev' ) );
		$this->assertNotWPError( $languages );

		$project = $this->execute(
			'add-project',
			array(
				'path'    => 'wp/dev',
				'locale'  => 'pt',
				'options' => array( 'set' => 'default' ),
			)
		);
		$this->assertNotWPError( $project );
		$this->assertSame( 'manual', $project['origin'] );

		// The same project again.
		$this->assertWPError(
			$this->execute(
				'add-project',
				array(
					'path'   => 'wp/dev',
					'locale' => 'pt',
				)
			)
		);

		$log = $this->execute( 'sync' );
		$this->assertTrue( $log['completed'] );

		$list = $this->execute( 'list-projects' );
		$this->assertCount( 1, $list['projects'] );
		$this->assertCount( 2, $list['catalogs'] );

		$this->assertSame( 2, $this->execute( 'search-strings', array( 'search' => 'artigo' ) )['total'] );

		$status = $this->execute( 'get-sync-status' );
		$this->assertTrue( $status['last_run']['completed'] );
		$this->assertFalse( $status['running'] );

		$this->assertSame( array( 'removed' => $project['id'] ), $this->execute( 'remove-project', array( 'id' => $project['id'] ) ) );
		$this->assertWPError( $this->execute( 'remove-project', array( 'id' => $project['id'] ) ) );
	}

	/**
	 * Test adding a project on an address that is not allowed fails.
	 */
	public function test_add_not_allowed() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertWPError(
			$this->execute(
				'add-project',
				array(
					'base_url' => 'https://evil.example',
					'path'     => 'wp/dev',
					'locale'   => 'pt',
				)
			)
		);
		$this->assertSame( array(), Translation_Lookup_Projects::get_manual() );
	}
}
