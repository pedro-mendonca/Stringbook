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

namespace Stringbook;

defined( 'ABSPATH' ) || exit;

define( 'STRINGBOOK_VERSION', '1.0.0' );
define( 'STRINGBOOK_DB_VERSION', '1' );
define( 'STRINGBOOK_FILE', __FILE__ );
define( 'STRINGBOOK_DIR', plugin_dir_path( __FILE__ ) );
define( 'STRINGBOOK_URL', plugin_dir_url( __FILE__ ) );

require_once STRINGBOOK_DIR . 'includes/class-input.php';
require_once STRINGBOOK_DIR . 'includes/class-database.php';
require_once STRINGBOOK_DIR . 'includes/class-provider.php';
require_once STRINGBOOK_DIR . 'includes/class-provider-glotpress.php';
require_once STRINGBOOK_DIR . 'includes/class-projects.php';
require_once STRINGBOOK_DIR . 'includes/class-block-projects.php';
require_once STRINGBOOK_DIR . 'includes/class-sync.php';
require_once STRINGBOOK_DIR . 'includes/class-rest.php';
require_once STRINGBOOK_DIR . 'includes/class-rest-editor.php';
require_once STRINGBOOK_DIR . 'includes/class-block.php';
require_once STRINGBOOK_DIR . 'includes/class-shortcode.php';
require_once STRINGBOOK_DIR . 'includes/class-abilities.php';
require_once STRINGBOOK_DIR . 'includes/class-admin.php';

if ( is_admin() ) {
	Admin::init();
}
// The settings page's actions run through the REST API, which is not is_admin().
add_action( 'rest_api_init', array( Admin::class, 'register_routes' ) );

Database::init();
Sync::init();
Block_Projects::init();
REST::init();
REST_Editor::init();
Block::init();
Shortcode::init();
Abilities::init();

register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );

/**
 * Activation and deactivation.
 */
class Plugin {

	/**
	 * Creates the tables and schedules the daily sync.
	 *
	 * @return void
	 */
	public static function activate() {
		Database::install();
		Sync::schedule();
	}

	/**
	 * Removes the scheduled sync. Data is kept until uninstall.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Sync::unschedule();
	}
}
