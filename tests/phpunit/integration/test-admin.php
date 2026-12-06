<?php
/**
 * Tests of the settings page's REST routes.
 *
 * @package Translation_Lookup
 */

/**
 * Settings page tests.
 */
class Test_Translation_Lookup_Admin_Integration extends Translation_Lookup_TestCase {

	/**
	 * Test the routes need manage_options.
	 */
	public function test_permissions() {
		$this->add_projects( array( 'core' => self::definition() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( 403, rest_get_server()->dispatch( new WP_REST_Request( 'POST', '/translation-lookup/v1/admin/projects/core/sync' ) )->get_status() );
		$this->assertSame( 403, rest_get_server()->dispatch( new WP_REST_Request( 'DELETE', '/translation-lookup/v1/admin/projects/core' ) )->get_status() );
		$this->assertNotNull( Translation_Lookup_Projects::get( 'core' ) );
	}

	/**
	 * Test syncing and removing a project.
	 */
	public function test_sync_and_remove() {
		$this->add_projects( array( 'core' => self::definition() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'POST', '/translation-lookup/v1/admin/projects/core/sync' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['completed'] );
		$this->assertCount( 2, Translation_Lookup_DB::get_catalogs( array( 'core' ) ) );

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'DELETE', '/translation-lookup/v1/admin/projects/core' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( Translation_Lookup_Projects::get( 'core' ) );
		$this->assertSame( array(), Translation_Lookup_DB::get_catalogs( array( 'core' ) ) );

		$this->assertSame( 404, rest_get_server()->dispatch( new WP_REST_Request( 'POST', '/translation-lookup/v1/admin/projects/core/sync' ) )->get_status() );
	}

	/**
	 * Test the settings sanitizer refuses addresses that are not allowed.
	 */
	public function test_sanitize() {
		$saved = Translation_Lookup_Projects::sanitize(
			array(
				array(
					'base_url' => self::BASE_URL,
					'path'     => 'wp/dev',
					'locale'   => 'pt',
					'provider' => 'glotpress',
					'options'  => array( 'set' => 'default' ),
				),
				array(
					'base_url' => 'https://evil.example',
					'path'     => 'wp/dev',
					'locale'   => 'pt',
					'provider' => 'glotpress',
				),
			)
		);
		$this->assertCount( 1, $saved );
		$this->assertSame( 'https://translate.wordpress.org', array_values( $saved )[0]['base_url'] );
	}

	/**
	 * Test each tab of the settings page renders.
	 */
	public function test_page_renders() {
		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$this->add_and_sync();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertStringContainsString( 'translation-lookup-projects', $this->render_tab( 'projects' ) );
		$sync = $this->render_tab( 'sync' );
		$this->assertStringContainsString( 'translation-lookup-sync-status', $sync );
		$this->assertStringContainsString( 'Administration', $sync );
		$this->assertStringContainsString( 'translate.wordpress.org', $this->render_tab( 'advanced' ) );
	}

	/**
	 * Renders one tab of the settings page.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	protected function render_tab( $tab ) {
		$_GET['tab'] = $tab;
		ob_start();
		Translation_Lookup_Admin::render();
		unset( $_GET['tab'] );
		return ob_get_clean();
	}
}
