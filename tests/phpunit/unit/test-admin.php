<?php
/**
 * Tests for Stringbook\Admin and Stringbook\REST_Editor helpers.
 *
 * @package Stringbook
 */

/**
 * Settings page and editor endpoint tests.
 */
class Test_Stringbook_Admin extends Stringbook_Unit_Test_Case {

	/**
	 * Test changed_text(): a dash when the platform gave no date.
	 */
	public function test_changed_text() {
		$this->assertSame( '2026-11-28 10:00:00', Stringbook\Admin::changed_text( '2026-11-28 10:00:00' ) );
		$this->assertSame( '—', Stringbook\Admin::changed_text( 'md5:abc' ) );
		$this->assertSame( '—', Stringbook\Admin::changed_text( '' ) );
	}

	/**
	 * Test next_sync_text() for manual, scheduled and unscheduled syncs.
	 */
	public function test_next_sync_text() {
		WP_Mock::userFunction( 'wp_date' )->andReturn( 'tomorrow' );
		$this->assertStringContainsString( 'Sync now', Stringbook\Admin::next_sync_text( 'manual', 123, 'Y' ) );
		$this->assertSame( 'Next automatic sync: tomorrow.', Stringbook\Admin::next_sync_text( 'daily', 123, 'Y' ) );
		$this->assertSame( '', Stringbook\Admin::next_sync_text( 'daily', false, 'Y' ) );
	}

	/**
	 * Test date_text().
	 */
	public function test_date_text() {
		WP_Mock::userFunction( 'wp_date' )->andReturnUsing(
			function ( $format, $time ) {
				return gmdate( $format, $time );
			}
		);
		$this->assertSame( '2026-12-01 10:00', Stringbook\Admin::date_text( '2026-12-01 10:00:00', 'Y-m-d H:i' ) );
		$this->assertSame( '—', Stringbook\Admin::date_text( '', 'Y' ) );
	}

	/**
	 * Test catalog_heading(): the platform's word when all projects share it.
	 */
	public function test_catalog_heading() {
		$this->assertSame( 'GlotPress project', Stringbook\Admin::catalog_heading( array( 'a' => self::project() ) ) );
		$this->assertSame( 'Translations', Stringbook\Admin::catalog_heading( array() ) );
	}

	/**
	 * Test address_choices() adds the saved address when it is not allowed.
	 */
	public function test_address_choices() {
		$this->allow_hosts( array( 'translate.wordpress.org' ) );
		$this->assertSame( array( 'https://translate.wordpress.org' ), Stringbook\Admin::address_choices( 'https://translate.wordpress.org' ) );
		$this->assertSame( array( 'https://translate.wordpress.org', 'https://old.example' ), Stringbook\Admin::address_choices( 'https://old.example' ) );
	}

	/**
	 * Test REST_Editor::tree_item() names a catalog and gives its progress.
	 */
	public function test_tree_item() {
		$catalog = array(
			'path'             => 'wp/dev/cc',
			'name'             => 'Continents &amp; Cities',
			'translated_count' => 1,
			'total_count'      => 2,
		);
		$this->assertSame(
			array(
				'path'    => 'wp/dev/cc',
				'name'    => 'Continents & Cities',
				'percent' => 50,
			),
			Stringbook\REST_Editor::tree_item( $catalog )
		);
		$this->assertSame(
			'wp/dev',
			Stringbook\REST_Editor::tree_item(
				array(
					'path' => 'wp/dev',
					'name' => '',
				) + $catalog
			)['name']
		);
	}

	/**
	 * Test REST_Editor::providers() describes each provider for the scripts.
	 */
	public function test_providers() {
		$providers = Stringbook\REST_Editor::providers();
		$this->assertSame( 'glotpress', $providers[0]['id'] );
		$this->assertSame( 'https://translate.wordpress.org', $providers[0]['baseUrl'] );
		$this->assertSame( 'default', $providers[0]['options']->set['default'] );
	}
}
