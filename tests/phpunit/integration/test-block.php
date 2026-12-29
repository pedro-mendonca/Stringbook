<?php
/**
 * Tests of the block's render and of the projects blocks add.
 *
 * @package Stringbook
 */

/**
 * Block tests.
 */
class Test_Stringbook_Block_Integration extends Stringbook_TestCase {

	/**
	 * Set up: the first table of a page again.
	 */
	public function set_up() {
		parent::set_up();
		Stringbook\Block::reset_prefixes( '' );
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
		return '<!-- wp:stringbook/stringbook ' . wp_json_encode( $attributes ) . ' /-->';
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
		$this->assertStringContainsString( 'class="stringbook wp-block-stringbook-stringbook', $html );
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
		$_GET['stringbook_s'] = 'painel';
		$html                 = do_blocks( self::markup() );
		unset( $_GET['stringbook_s'] );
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
		$this->assertStringContainsString( 'name="stringbook_s"', $html );
		$this->assertStringContainsString( 'name="stringbook2_s"', $html );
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
		$html = do_blocks( '<!-- wp:stringbook/stringbook /-->' );
		$this->assertStringContainsString( 'Choose a project in the block settings.', $html );
		$this->assertStringNotContainsString( 'stringbook-config', $html );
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
		Stringbook\Sync::run();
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
		$html   = do_blocks( '<!-- wp:stringbook/stringbook ' . wp_json_encode( array( 'projects' => array( $first, $second ) ) ) . ' /-->' );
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

		$block = Stringbook\Projects::get_block();
		$this->assertCount( 1, $block );
		$project = reset( $block );
		$this->assertSame( array( $post_id ), $project['used_in'] );
		$this->assertSame( 'wp/dev', $project['path'] );

		wp_trash_post( $post_id );
		$this->assertSame( array(), Stringbook\Projects::get_block() );
	}

	/**
	 * Test an editor's post adds nothing, unless the filter allows it.
	 */
	public function test_block_projects_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		self::factory()->post->create( array( 'post_content' => self::markup() ) );
		$this->assertSame( array(), Stringbook\Projects::get_block() );

		add_filter(
			'stringbook_add_project_capability',
			function () {
				return 'edit_posts';
			}
		);
		self::factory()->post->create( array( 'post_content' => self::markup() ) );
		$this->assertCount( 1, Stringbook\Projects::get_block() );
	}

	/**
	 * Test a block of a settings project uses it and adds nothing.
	 */
	public function test_block_uses_settings_project() {
		$this->add_projects( array( 'core' => self::definition() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::factory()->post->create( array( 'post_content' => self::markup() ) );
		$this->assertSame( array(), Stringbook\Projects::get_block() );
	}

	/**
	 * Test a block keeps a project an administrator removes from the settings
	 * page: it becomes a block project.
	 */
	public function test_removed_settings_project_is_kept() {
		$this->add_projects( array( 'core' => self::definition() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post_id = self::factory()->post->create( array( 'post_content' => self::markup() ) );

		Stringbook\Projects::remove_manual( 'core' );
		$block = Stringbook\Projects::get_block();
		$this->assertCount( 1, $block );
		$project = reset( $block );
		$this->assertSame( array( $post_id ), $project['used_in'] );
	}

	/**
	 * Test a project only an editor's block uses is not added when an
	 * administrator later changes the settings page's projects.
	 */
	public function test_editor_project_not_adopted() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		self::factory()->post->create( array( 'post_content' => self::markup( array( 'projects' => array( self::definition( array( 'path' => 'wp/dev/admin' ) ) ) ) ) ) );
		$this->assertSame( array(), Stringbook\Projects::get_block() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->add_projects( array( 'core' => self::definition() ) );
		$this->add_projects( array( 'other' => self::definition( array( 'locale' => 'es' ) ) ) );
		$this->assertSame( array(), Stringbook\Projects::get_block() );
	}

	/**
	 * Test deleting a post at once, without the trash, removes the project
	 * only it used.
	 */
	public function test_deleted_post() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post_id = self::factory()->post->create( array( 'post_content' => self::markup() ) );
		$other   = self::factory()->post->create( array( 'post_content' => self::markup() ) );
		$this->assertCount( 1, Stringbook\Projects::get_block() );

		wp_delete_post( $post_id, true );
		$block = Stringbook\Projects::get_block();
		$this->assertCount( 1, $block );
		$this->assertSame( array( $other ), reset( $block )['used_in'] );

		wp_delete_post( $other, true );
		$this->assertSame( array(), Stringbook\Projects::get_block() );
	}

	/**
	 * Test who can add the project is told to save the page, and an invalid
	 * project shows a message, not an error.
	 */
	public function test_empty_messages() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( 'Save the page to download them.', do_blocks( self::markup() ) );

		wp_set_current_user( 0 );
		$html = do_blocks( self::markup( array( 'projects' => array( array( 'path' => '../wp' ) ) ) ) );
		$this->assertStringContainsString( 'An administrator needs to save this page', $html );
	}

	/**
	 * Test the heading without its link, and no heading or search options at
	 * all when every part is off.
	 */
	public function test_parts_turned_off() {
		$this->add_and_sync();
		$html = do_blocks(
			self::markup(
				array(
					'showTitle' => true,
					'linkTitle' => false,
				)
			)
		);
		$this->assertStringContainsString( 'WordPress - 7.2.x - Development', $html );
		$this->assertStringContainsString( 'stringbook-title', $html );
		$this->assertStringNotContainsString( '/locale/pt/default/wp/dev/"', $html );

		$html = do_blocks(
			self::markup(
				array(
					'showLanguage' => false,
					'showProgress' => false,
					'allowCase'    => false,
					'scopes'       => array( 'any' ),
					'withOptions'  => array(),
				)
			)
		);
		$this->assertStringContainsString( 'stringbook-form', $html );
		$this->assertStringNotContainsString( 'stringbook-header', $html );
		$this->assertStringNotContainsString( '_scope"', $html );
		$this->assertStringNotContainsString( '_with[]"', $html );
	}

	/**
	 * Test only administrators get the settings page's address in the editor.
	 */
	public function test_editor_data() {
		$handle = generate_block_asset_handle( Stringbook\Block::NAME, 'editorScript' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		Stringbook\Block::editor_data();
		$data = wp_scripts()->get_data( $handle, 'before' );
		$this->assertStringContainsString( '"settingsUrl":""', end( $data ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Stringbook\Block::editor_data();
		$data = wp_scripts()->get_data( $handle, 'before' );
		$this->assertStringContainsString( 'page=stringbook', end( $data ) );
	}
}
