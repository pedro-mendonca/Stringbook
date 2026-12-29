<?php
/**
 * Tests of the [stringbook] shortcode.
 *
 * @package Stringbook
 */

/**
 * Shortcode tests.
 */
class Test_Stringbook_Shortcode_Integration extends Stringbook_TestCase {

	/**
	 * Set up: the first table of a page again.
	 */
	public function set_up() {
		parent::set_up();
		Stringbook\Block::reset_prefixes( '' );
	}

	/**
	 * Test the shortcode renders the block's table, with its script and style.
	 */
	public function test_render() {
		$this->add_and_sync();
		$html = do_shortcode( '[stringbook path="wp/dev" locale="pt"]' );
		$this->assertStringContainsString( 'class="stringbook wp-block-stringbook-stringbook', $html );
		$this->assertStringContainsString( 'Artigo', $html );
		$this->assertStringContainsString( 'Painel', $html );
		$this->assertStringContainsString( '"projects":"core"', $html );
		$this->assertTrue( wp_script_is( 'stringbook-stringbook-view-script', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'stringbook-stringbook-style', 'enqueued' ) );
	}

	/**
	 * Test the block's options and its choice of sub-projects.
	 */
	public function test_options() {
		$this->add_and_sync();
		$html = do_shortcode( '[stringbook project="core" include="wp/dev/admin" per_page=10 show_title=true title_level=3 allow_case=false show_language="0" show_progress=no scopes="original, translation"]' );
		$this->assertStringContainsString( 'Painel', $html );
		$this->assertStringNotContainsString( 'Artigo', $html );
		$this->assertStringContainsString( '"perPage":10', $html );
		$this->assertStringContainsString( '<h3', $html );
		$this->assertStringNotContainsString( 'name="stringbook_case"', $html );
		$this->assertStringContainsString( '"defaultScope":"original"', $html );
		$this->assertStringNotContainsString( 'stringbook-details', $html );
	}

	/**
	 * Test two tables on a page have their own parameters.
	 */
	public function test_second_table() {
		$this->add_and_sync();
		$html = do_shortcode( '[stringbook][stringbook]' );
		$this->assertStringContainsString( 'name="stringbook_s"', $html );
		$this->assertStringContainsString( 'name="stringbook2_s"', $html );
	}

	/**
	 * Test a table in one post leaves the paragraphs of the next one alone.
	 */
	public function test_keeps_paragraphs() {
		$this->add_and_sync();
		$html = apply_filters( 'the_content', "Before\n\n[stringbook]\n\nAfter" ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook.
		$this->assertStringContainsString( '<p>Before</p>', $html );
		$this->assertStringContainsString( '<p>After</p>', $html );
		$this->assertStringNotContainsString( '<p><div', $html );
		$this->assertStringContainsString( '<p>Next</p>', apply_filters( 'the_content', 'Next' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook.
	}

	/**
	 * Test an unknown project: editors get help, visitors a plain message.
	 */
	public function test_not_found() {
		$this->add_and_sync();
		$html = do_shortcode( '[stringbook path="wp/dev" locale="fr"]' );
		$this->assertStringContainsString( 'The translations for this table are not available yet.', $html );
		$this->assertStringNotContainsString( 'stringbook-config', $html );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertStringContainsString( 'No project matches this shortcode.', do_shortcode( '[stringbook path="wp/dev" locale="fr"]' ) );
	}

	/**
	 * Test a project not downloaded yet says so.
	 */
	public function test_not_downloaded() {
		$this->add_projects( array( 'core' => self::definition() ) );
		$html = do_shortcode( '[stringbook]' );
		$this->assertStringContainsString( 'The translations for this table are being downloaded.', $html );
		$this->assertStringNotContainsString( 'stringbook-config', $html );
	}
}
