<?php
/**
 * Plugin Name:       Translation Lookup
 * Plugin URI:        https://wordpress.org/plugins/translation-lookup/
 * Description:       Search translations from translate.wordpress.org, or any GlotPress install, on your site: a local copy, kept in sync, shown in a block with search.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Pedro Mendonça
 * Author URI:        https://profiles.wordpress.org/pedromendonca/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       translation-lookup
 *
 * @package Translation_Lookup
 */

defined( 'ABSPATH' ) || exit;

define( 'TRANSLATION_LOOKUP_VERSION', '1.0.0' );
define( 'TRANSLATION_LOOKUP_DB_VERSION', '1' );
define( 'TRANSLATION_LOOKUP_FILE', __FILE__ );
define( 'TRANSLATION_LOOKUP_DIR', plugin_dir_path( __FILE__ ) );
define( 'TRANSLATION_LOOKUP_URL', plugin_dir_url( __FILE__ ) );

require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-input.php';
require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-db.php';
require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-provider.php';
require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-provider-glotpress.php';
require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-projects.php';
require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-block-projects.php';
require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-sync.php';
require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-rest.php';
require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-rest-editor.php';
require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-block.php';
require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-abilities.php';
require_once TRANSLATION_LOOKUP_DIR . 'includes/class-translation-lookup-admin.php';

if ( is_admin() ) {
	Translation_Lookup_Admin::init();
}
// The settings page's actions run through the REST API, which is not is_admin().
add_action( 'rest_api_init', array( 'Translation_Lookup_Admin', 'register_routes' ) );

Translation_Lookup_DB::init();
Translation_Lookup_Sync::init();
Translation_Lookup_Block_Projects::init();
Translation_Lookup_REST::init();
Translation_Lookup_REST_Editor::init();
Translation_Lookup_Block::init();
Translation_Lookup_Abilities::init();

register_activation_hook( __FILE__, array( 'Translation_Lookup_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Translation_Lookup_Plugin', 'deactivate' ) );

/**
 * Activation and deactivation.
 */
class Translation_Lookup_Plugin {

	/**
	 * Creates the tables and schedules the daily sync.
	 *
	 * @return void
	 */
	public static function activate() {
		Translation_Lookup_DB::install();
		Translation_Lookup_Sync::schedule();
	}

	/**
	 * Removes the scheduled sync. Data is kept until uninstall.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Translation_Lookup_Sync::unschedule();
	}
}
