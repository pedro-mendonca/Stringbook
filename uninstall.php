<?php
/**
 * Runs when the plugin is deleted. On each site (every site of a network),
 * removes the scheduled sync, the tables, the sync log and the cached answers
 * of the translation platforms: all of it can be downloaded again. The
 * settings (projects, allowed addresses, sync frequency) go too, unless the
 * site turned on "Keep the settings when the plugin is deleted".
 *
 * Plugins are deleted once for the whole network, so this walks every site:
 * each one has its own tables, options and setting.
 *
 * @package Stringbook
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-database.php';

/**
 * Cleans the current site. A closure, not a function, so the file can be
 * loaded again (the tests do).
 */
$stringbook_uninstall = function () {
	$wpdb = Stringbook\Database::wpdb();

	wp_clear_scheduled_hook( 'stringbook_sync' );
	wp_clear_scheduled_hook( 'stringbook_sync', array( false ) ); // The sync soon after projects change.
	delete_transient( 'stringbook_sync_lock' ); // Also from a persistent object cache.

	// The downloaded translations: a cache, always removed. Also drops stringbook_db_version and stringbook_install_error.
	Stringbook\Database::uninstall();
	delete_option( 'stringbook_sync_log' );

	// Cached answers of the translation platforms and WordPress.org, and the sync lock (stringbook_*).
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_stringbook\\_%' OR option_name LIKE '\\_transient\\_timeout\\_stringbook\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( get_option( 'stringbook_keep_settings' ) ) {
		return;
	}

	foreach ( array( 'stringbook_projects', 'stringbook_block_projects', 'stringbook_allowed_hosts', 'stringbook_sync_frequency', 'stringbook_keep_settings' ) as $option ) {
		delete_option( $option );
	}
};

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $stringbook_site_id ) {
		switch_to_blog( $stringbook_site_id );
		$stringbook_uninstall();
		restore_current_blog();
	}
} else {
	$stringbook_uninstall();
}
