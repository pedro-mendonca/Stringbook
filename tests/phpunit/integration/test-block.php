<?php
/**
 * Tests of the block's render and of the projects blocks add.
 *
 * @package Translation_Lookup
 */

/**
 * Block tests.
 */
class Test_Translation_Lookup_Block_Integration extends Translation_Lookup_TestCase {

	/**
	 * Set up: the first table of a page again.
	 */
	public function set_up() {
		parent::set_up();
		Translation_Lookup_Block::reset_prefixes( '' );
	}

	/**
	 * Block markup.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	protected static function markup( array $attributes = array() ) {
		$attributes += array(
			'projects' => array(
				array(
					'provider'    => 'glotpress',
					'base_url'    => self::BASE_URL,
					'path'        => 'wp/dev',
					'locale'      => 'pt',
					'options'     => array( 'set' => 'default' ),
					'subprojects' => true,
				),
			),
		);
		return '<!-- wp:translation-lookup/translation-lookup ' . wp_json_encode( $attributes ) . ' /-->';
	}

	/**
	 * Test the block renders the first page and its heading.
	 */
	public function test_render() {
		$this->add_and_sync();
		$html = do_blocks(
			self::markup(
				array(
					'showTitle'   => true,
					'showUpdated' => true,
				)
			)
		);
		$this->assertStringContainsString( 'class="translation-lookup wp-block-translation-lookup-translation-lookup', $html );
		$this->assertStringContainsString( 'Artigo', $html );
		$this->assertStringContainsString( 'Painel', $html );
		$this->assertStringContainsString( '/locale/pt/default/wp/dev/', $html );
		$this->assertStringContainsString( '83%', $html ); // 5 of 6 strings.
		// The set's name: the fake api.wordpress.org has no language names.
		$this->assertStringContainsString( 'Portuguese (Portugal)', $html );
		$this->assertStringContainsString( 'datetime="2026-11-28T10:00:00+00:00"', $html );
	}

	/**
	 * Test the search in the URL is rendered on the server.
	 */
	public function test_render_search() {
		$this->add_and_sync();
		$_GET['lookup_s'] = 'painel';
		$html             = do_blocks( self::markup() );
		unset( $_GET['lookup_s'] );
		$this->assertStringContainsString( 'value="painel"', $html );
		$this->assertStringContainsString( 'Painel', $html );
		$this->assertStringNotContainsString( 'Artigo', $html );
	}

	/**
	 * Test a second table on the page has its own parameters.
	 */
	public function test_second_table() {
		$this->add_and_sync();
		$html = do_blocks( self::markup() . self::markup() );
		$this->assertStringContainsString( 'name="lookup_s"', $html );
		$this->assertStringContainsString( 'name="lookup2_s"', $html );
	}

	/**
	 * Test a block of a project not on the site says so.
	 */
	public function test_render_missing_project() {
		$html = do_blocks( self::markup() );
		$this->assertStringNotContainsString( '<table', $html );
		$this->assertNotSame( '', trim( wp_strip_all_tags( $html ) ) );
	}

	/**
	 * Test a block without a project asks for one, and never shows every
	 * catalog on the site.
	 */
	public function test_render_without_project() {
		$this->add_and_sync();
		$html = do_blocks( '<!-- wp:translation-lookup/translation-lookup /-->' );
		$this->assertStringContainsString( 'Choose a project in the block settings.', $html );
		$this->assertStringNotContainsString( 'translation-lookup-config', $html );
	}

	/**
	 * Test a block keeps only its first project, as a block shows one.
	 */
	public function test_render_first_project_only() {
		$this->add_projects(
			array(
				'core'  => self::definition( array( 'subprojects' => false ) ),
				'admin' => self::definition( array( 'path' => 'wp/dev/admin' ) ),
			)
		);
		Translation_Lookup_Sync::run();
		$first  = array(
			'provider'    => 'glotpress',
			'base_url'    => self::BASE_URL,
			'path'        => 'wp/dev/admin',
			'locale'      => 'pt',
			'options'     => array( 'set' => 'default' ),
			'subprojects' => true,
		);
		$second = array_merge(
			$first,
			array(
				'path'        => 'wp/dev',
				'subprojects' => false,
			)
		);
		$html   = do_blocks( '<!-- wp:translation-lookup/translation-lookup ' . wp_json_encode( array( 'projects' => array( $first, $second ) ) ) . ' /-->' );
		$this->assertStringContainsString( '"projects":"admin"', $html );
		$this->assertStringContainsString( 'Painel', $html );
		$this->assertStringNotContainsString( 'Artigo', $html );
	}

	/**
	 * Test an administrator's post adds its block's project, and trashing it
	 * removes the project.
	 */
	public function test_block_projects() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post_id = self::factory()->post->create( array( 'post_content' => self::markup() ) );

		$block = Translation_Lookup_Projects::get_block();
		$this->assertCount( 1, $block );
		$project = reset( $block );
		$this->assertSame( array( $post_id ), $project['used_in'] );
		$this->assertSame( 'wp/dev', $project['path'] );

		wp_trash_post( $post_id );
		$this->assertSame( array(), Translation_Lookup_Projects::get_block() );
	}

	/**
	 * Test an editor's post adds nothing, unless the filter allows it.
	 */
	public function test_block_projects_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		self::factory()->post->create( array( 'post_content' => self::markup() ) );
		$this->assertSame( array(), Translation_Lookup_Projects::get_block() );

		add_filter(
			'translation_lookup_add_project_capability',
			function () {
				return 'edit_posts';
			}
		);
		self::factory()->post->create( array( 'post_content' => self::markup() ) );
		$this->assertCount( 1, Translation_Lookup_Projects::get_block() );
	}

	/**
	 * Test a block of a settings project uses it and adds nothing.
	 */
	public function test_block_uses_settings_project() {
		$this->add_projects( array( 'core' => self::definition() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::factory()->post->create( array( 'post_content' => self::markup() ) );
		$this->assertSame( array(), Translation_Lookup_Projects::get_block() );
	}
}
