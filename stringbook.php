<?php
/**
 * Plugin Name:       Stringbook – Translation Catalog
 * Plugin URI:        https://wordpress.org/plugins/stringbook/
 * Description:       Search translations from translate.wordpress.org, or any GlotPress install, on your site: a local copy, kept in sync, shown in a block with search.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Pedro Mendonça
 * Author URI:        https://profiles.wordpress.org/pedromendonca/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stringbook
 *
 * @package Stringbook
 */

defined( 'ABSPATH' ) || exit;

define( 'STRINGBOOK_VERSION', '1.0.0' );
define( 'STRINGBOOK_DB_VERSION', '1' );
define( 'STRINGBOOK_FILE', __FILE__ );
define( 'STRINGBOOK_DIR', plugin_dir_path( __FILE__ ) );
define( 'STRINGBOOK_URL', plugin_dir_url( __FILE__ ) );

require_once STRINGBOOK_DIR . 'includes/class-stringbook-input.php';
require_once STRINGBOOK_DIR . 'includes/class-stringbook-db.php';
require_once STRINGBOOK_DIR . 'includes/class-stringbook-provider.php';
require_once STRINGBOOK_DIR . 'includes/class-stringbook-provider-glotpress.php';
require_once STRINGBOOK_DIR . 'includes/class-stringbook-projects.php';
require_once STRINGBOOK_DIR . 'includes/class-stringbook-block-projects.php';
require_once STRINGBOOK_DIR . 'includes/class-stringbook-sync.php';
require_once STRINGBOOK_DIR . 'includes/class-stringbook-rest.php';
require_once STRINGBOOK_DIR . 'includes/class-stringbook-rest-editor.php';
require_once STRINGBOOK_DIR . 'includes/class-stringbook-block.php';
require_once STRINGBOOK_DIR . 'includes/class-stringbook-abilities.php';
require_once STRINGBOOK_DIR . 'includes/class-stringbook-admin.php';

if ( is_admin() ) {
	Stringbook_Admin::init();
}
// The settings page's actions run through the REST API, which is not is_admin().
add_action( 'rest_api_init', array( 'Stringbook_Admin', 'register_routes' ) );

Stringbook_DB::init();
Stringbook_Sync::init();
Stringbook_Block_Projects::init();
Stringbook_REST::init();
Stringbook_REST_Editor::init();
Stringbook_Block::init();
Stringbook_Abilities::init();

register_activation_hook( __FILE__, array( 'Stringbook_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Stringbook_Plugin', 'deactivate' ) );

/**
 * Activation and deactivation.
 */
class Stringbook_Plugin {

	/**
	 * Creates the tables and schedules the daily sync.
	 *
	 * @return void
	 */
	public static function activate() {
		Stringbook_DB::install();
		Stringbook_Sync::schedule();
	}

	/**
	 * Removes the scheduled sync. Data is kept until uninstall.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Stringbook_Sync::unschedule();
	}
}
