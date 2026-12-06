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

	/**
	 * Test the projects added from blocks are listed with the posts that use
	 * them, and the notice after a removal without JavaScript.
	 */
	public function test_page_lists_block_projects_and_notices() {
		require_once ABSPATH . 'wp-admin/includes/template.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post_id = self::factory()->post->create( array( 'post_title' => 'Glossary' ) );
		update_option(
			Translation_Lookup_Projects::BLOCK_OPTION,
			array(
				'blk_core' => self::definition(
					array(
						'label'   => 'Core from a block',
						'used_in' => array( $post_id ),
						'added'   => time(),
					)
				),
			)
		);

		$page = $this->render_tab( 'projects' );
		$this->assertStringContainsString( 'Projects added from blocks', $page );
		$this->assertStringContainsString( 'Core from a block', $page );
		$this->assertStringContainsString( '>Glossary</a>', $page );
		$this->assertStringContainsString( 'wp/dev/*', $page );

		$_GET['translation_lookup_removed'] = '1';
		$this->assertStringContainsString( 'Project removed, with its translations.', $this->render_tab( 'projects' ) );
		$_GET['translation_lookup_removed'] = '0';
		$this->assertStringContainsString( 'This project no longer exists.', $this->render_tab( 'projects' ) );
		unset( $_GET['translation_lookup_removed'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $this->render_tab( 'projects' ) );
	}

	/**
	 * Test the Synchronisation tab says when the last run changed nothing,
	 * and shows no run before the first.
	 */
	public function test_last_run() {
		require_once ABSPATH . 'wp-admin/includes/template.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertStringNotContainsString( 'Last run:', $this->render_tab( 'sync' ) );

		update_option(
			Translation_Lookup_Sync::LOG_OPTION,
			array(
				'time'      => time(),
				'completed' => true,
				'messages'  => array(),
			)
		);
		$sync = $this->render_tab( 'sync' );
		$this->assertStringContainsString( 'Last run:', $sync );
		$this->assertStringContainsString( 'No changes since the last download.', $sync );
	}

	/**
	 * Test the settings are registered with their sanitizers and defaults.
	 */
	public function test_register_settings() {
		Translation_Lookup_Admin::register_settings();
		$settings = get_registered_settings();
		foreach ( array( Translation_Lookup_Projects::OPTION, Translation_Lookup_Projects::HOSTS_OPTION, Translation_Lookup_Sync::FREQUENCY_OPTION, 'translation_lookup_keep_settings' ) as $option ) {
			$this->assertArrayHasKey( $option, $settings );
		}
		$this->assertSame( 'translation_lookup_sync', $settings[ Translation_Lookup_Sync::FREQUENCY_OPTION ]['group'] );
		$this->assertSame( 'daily', sanitize_option( Translation_Lookup_Sync::FREQUENCY_OPTION, 'every minute' ) );
		$this->assertTrue( sanitize_option( 'translation_lookup_keep_settings', '1' ) );
	}

	/**
	 * Test the script and styles load on the settings page only.
	 */
	public function test_enqueue() {
		Translation_Lookup_Admin::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'translation-lookup-admin' ) );

		Translation_Lookup_Admin::enqueue( 'settings_page_' . Translation_Lookup_Admin::PAGE );
		$this->assertTrue( wp_script_is( 'translation-lookup-admin' ) );
		$this->assertTrue( wp_style_is( 'translation-lookup-admin' ) );
		// WordPress before 6.9 escapes the slashes.
		$data = str_replace( '\\/', '/', (string) wp_scripts()->get_data( 'translation-lookup-admin', 'data' ) );
		$this->assertStringContainsString( '"adminApi":"/translation-lookup/v1/admin/"', $data );
	}

	/**
	 * Test the Settings link on the plugins screen comes first.
	 */
	public function test_action_links() {
		$links = Translation_Lookup_Admin::action_links( array( 'deactivate' => '<a>Deactivate</a>' ) );
		$this->assertStringContainsString( 'options-general.php?page=translation-lookup', $links[0] );
		$this->assertCount( 2, $links );
	}

	/**
	 * Test the actions that work without JavaScript (admin-post): Sync now,
	 * Update a project and Remove a project, each with its nonce.
	 */
	public function test_admin_post_actions() {
		$this->add_projects( array( 'core' => self::definition() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$_REQUEST['_wpnonce'] = wp_create_nonce( 'translation_lookup_sync' );
		$this->assertStringContainsString( 'tab=sync&translation_lookup_synced=1', $this->redirect_of( array( 'Translation_Lookup_Admin', 'handle_sync' ) ) );
		$this->assertCount( 2, Translation_Lookup_DB::get_catalogs( array( 'core' ) ) );

		$_GET['project']      = 'core';
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'translation_lookup_sync_project_core' );
		$this->assertStringContainsString( 'translation_lookup_synced=1', $this->redirect_of( array( 'Translation_Lookup_Admin', 'handle_sync_project' ) ) );

		$_REQUEST['_wpnonce'] = wp_create_nonce( 'translation_lookup_remove_project_core' );
		$this->assertStringContainsString( 'translation_lookup_removed=1', $this->redirect_of( array( 'Translation_Lookup_Admin', 'handle_remove_project' ) ) );
		$this->assertNull( Translation_Lookup_Projects::get( 'core' ) );
		$this->assertStringContainsString( 'translation_lookup_removed=0', $this->redirect_of( array( 'Translation_Lookup_Admin', 'handle_remove_project' ) ) );

		unset( $_GET['project'], $_REQUEST['_wpnonce'] );
	}

	/**
	 * Test the admin-post actions refuse users who cannot manage options.
	 */
	public function test_admin_post_permissions() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		foreach ( array( 'handle_sync', 'handle_sync_project', 'handle_remove_project' ) as $handler ) {
			try {
				call_user_func( array( 'Translation_Lookup_Admin', $handler ) );
				$this->fail( $handler . ' did not stop.' );
			} catch ( WPDieException $e ) {
				$this->assertSame( 'You are not allowed to do this.', $e->getMessage() );
			}
		}
	}

	/**
	 * Runs an admin-post handler and returns where it redirects, stopping it
	 * before its exit.
	 *
	 * @param callable $handler Handler.
	 * @return string URL.
	 */
	protected function redirect_of( $handler ) {
		$stop = function ( $location ) {
			throw new Translation_Lookup_Redirect_Exception( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A test.
		};
		add_filter( 'wp_redirect', $stop );
		try {
			call_user_func( $handler );
			$this->fail( 'No redirect.' );
		} catch ( Translation_Lookup_Redirect_Exception $e ) {
			return $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}
		return '';
	}
}
