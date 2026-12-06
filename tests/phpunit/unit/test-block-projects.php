<?php
/**
 * Tests for Translation_Lookup_Block_Projects: which posts use which project.
 *
 * @package Translation_Lookup
 */

/**
 * Translation_Lookup_Block_Projects tests.
 */
class Test_Translation_Lookup_Block_Projects extends Translation_Lookup_Unit_Test_Case {

	/**
	 * Test adopt() adds a block project only for definitions no project has.
	 */
	public function test_adopt() {
		$manual  = array( 'core' => self::project() );
		$theme   = self::project( array( 'path' => 'wp-themes/twentytwentyfive' ) );
		$changed = false;
		$block   = Translation_Lookup_Block_Projects::adopt(
			array(),
			array(
				Translation_Lookup_Projects::key( self::project() ) => self::project() + array( 'include' => array() ),
				Translation_Lookup_Projects::key( $theme ) => $theme + array( 'include' => array( 'x' ) ),
			),
			$manual,
			$changed
		);
		$this->assertTrue( $changed );
		$this->assertSame( array( Translation_Lookup_Block_Projects::block_id( Translation_Lookup_Projects::key( $theme ) ) ), array_keys( $block ) );
		$added = reset( $block );
		$this->assertArrayNotHasKey( 'include', $added );
		$this->assertSame( array(), $added['used_in'] );

		$changed = false;
		Translation_Lookup_Block_Projects::adopt( $block, array( Translation_Lookup_Projects::key( $theme ) => $theme ), $manual, $changed );
		$this->assertFalse( $changed );
	}

	/**
	 * Test apply_usage() sets the posts and says when they changed.
	 */
	public function test_apply_usage() {
		$project = self::project( array( 'used_in' => array( 3, 1 ) ) );
		$key     = Translation_Lookup_Projects::key( $project );
		$changed = false;
		$block   = Translation_Lookup_Block_Projects::apply_usage( array( 'b' => $project ), array( $key => array( 1, 3, 3 ) ), $changed );
		$this->assertFalse( $changed );

		$block = Translation_Lookup_Block_Projects::apply_usage( $block, array( $key => array( 5 ) ), $changed );
		$this->assertTrue( $changed );
		$this->assertSame( array( 5 ), $block['b']['used_in'] );

		$changed = false;
		$block   = Translation_Lookup_Block_Projects::apply_usage( $block, array(), $changed );
		$this->assertTrue( $changed );
		$this->assertSame( array(), $block['b']['used_in'] );
	}

	/**
	 * Test forget_post() and used_in().
	 */
	public function test_forget_post() {
		$changed = false;
		$block   = Translation_Lookup_Block_Projects::forget_post(
			array(
				'a' => array( 'used_in' => array( '2', 3 ) ),
				'b' => array( 'used_in' => array( 4 ) ),
			),
			2,
			$changed
		);
		$this->assertTrue( $changed );
		$this->assertSame( array( 3 ), $block['a']['used_in'] );
		$this->assertSame( array( 4 ), Translation_Lookup_Block_Projects::used_in( $block['b'] ) );
		$this->assertSame( array(), Translation_Lookup_Block_Projects::used_in( array() ) );
	}

	/**
	 * Test block_id() and new_project().
	 */
	public function test_ids_and_new_project() {
		$this->assertSame( 'blk_0123456789ab', Translation_Lookup_Block_Projects::block_id( '0123456789abcdef' ) );
		$project = Translation_Lookup_Block_Projects::new_project( self::project( array( 'include' => array( 'wp/dev' ) ) ) );
		$this->assertArrayNotHasKey( 'include', $project );
		$this->assertSame( array(), $project['used_in'] );
		$this->assertIsInt( $project['added'] );
	}

	/**
	 * Test definitions_in() finds the blocks' projects, nested ones too.
	 */
	public function test_definitions_in() {
		$this->allow_hosts( null );
		$this->assertSame( array(), Translation_Lookup_Block_Projects::definitions_in( '<p>No block</p>' ) );

		$definition = array(
			'path'   => 'wp/dev',
			'locale' => 'pt',
		);
		WP_Mock::userFunction( 'parse_blocks' )->andReturn(
			array(
				array(
					'blockName'   => 'core/group',
					'attrs'       => array(),
					'innerBlocks' => array(
						array(
							'blockName'   => Translation_Lookup_Block::NAME,
							'attrs'       => array( 'projects' => array( $definition, array( 'path' => '' ) ) ),
							'innerBlocks' => array(),
						),
					),
				),
			)
		);
		$found = Translation_Lookup_Block_Projects::definitions_in( '<!-- wp:' . Translation_Lookup_Block::NAME . ' /-->' );
		$this->assertCount( 1, $found );
		$this->assertSame( 'wp/dev', reset( $found )['path'] );
		$this->assertSame( Translation_Lookup_Projects::key( reset( $found ) ), key( $found ) );
	}
}
