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
 * @package Translation_Lookup
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-translation-lookup-db.php';

/**
 * Cleans the current site. A closure, not a function, so the file can be
 * loaded again (the tests do).
 */
$translation_lookup_uninstall = function () {
	$wpdb = Translation_Lookup_DB::wpdb();

	wp_clear_scheduled_hook( 'translation_lookup_sync' );
	wp_clear_scheduled_hook( 'translation_lookup_sync', array( false ) ); // The sync soon after projects change.
	delete_transient( 'translation_lookup_sync_lock' ); // Also from a persistent object cache.

	// The downloaded translations: a cache, always removed. Also drops translation_lookup_db_version.
	Translation_Lookup_DB::uninstall();
	delete_option( 'translation_lookup_sync_log' );

	// Cached answers of the translation platforms and WordPress.org, and the sync lock (translation_lookup_*).
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_translation\\_lookup\\_%' OR option_name LIKE '\\_transient\\_timeout\\_translation\\_lookup\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( get_option( 'translation_lookup_keep_settings' ) ) {
		return;
	}

	foreach ( array( 'translation_lookup_projects', 'translation_lookup_block_projects', 'translation_lookup_allowed_hosts', 'translation_lookup_sync_frequency', 'translation_lookup_keep_settings' ) as $option ) {
		delete_option( $option );
	}
};

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $translation_lookup_site_id ) {
		switch_to_blog( $translation_lookup_site_id );
		$translation_lookup_uninstall();
		restore_current_blog();
	}
} else {
	$translation_lookup_uninstall();
}
