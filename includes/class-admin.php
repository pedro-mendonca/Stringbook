<?php
/**
 * Settings page: projects, allowed addresses and sync status.
 *
 * @package Stringbook
 */

namespace Stringbook;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Settings › Stringbook.
 *
 * @phpstan-import-type Catalog_Row from Database
 * @phpstan-import-type Project from Projects
 * @phpstan-import-type Sync_Log from Sync
 * @phpstan-import-type Option_Field from Provider
 * @phpstan-type Project_Row array{id: string, label: string, provider: string, base_url: string, path: string, locale: string, options: array<string>, subprojects: bool}
 */
class Admin {

	const PAGE = 'stringbook';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_stringbook_sync', array( __CLASS__, 'handle_sync' ) );
		add_action( 'admin_post_stringbook_sync_project', array( __CLASS__, 'handle_sync_project' ) );
		add_action( 'admin_post_stringbook_remove_project', array( __CLASS__, 'handle_remove_project' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( STRINGBOOK_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'install_notice' ) );
	}

	/**
	 * Adds the page under Settings.
	 *
	 * @return void
	 */
	public static function menu() {
		add_options_page(
			__( 'Stringbook', 'stringbook' ),
			__( 'Stringbook', 'stringbook' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Settings link in the plugins list.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'stringbook' ) . '</a>' );
		return $links;
	}

	/**
	 * Explains, on the plugins screen and the settings page, that the tables
	 * could not be created, with the database's error.
	 *
	 * @return void
	 */
	public static function install_notice() {
		$error = get_option( Database::ERROR_OPTION );
		if ( ! is_string( $error ) || '' === $error || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'settings_page_' . self::PAGE ), true ) ) {
			return;
		}
		wp_admin_notice(
			sprintf(
				/* translators: %s: The database's error message. */
				esc_html__( 'Stringbook could not create its database tables, so it cannot store translations. The database said: %s', 'stringbook' ),
				'<code>' . esc_html( $error ) . '</code>'
			) . '<br>' . esc_html__( 'Once the database is fixed, deactivate and activate the plugin to try again.', 'stringbook' ),
			array( 'type' => 'error' )
		);
	}

	/**
	 * Registers the options. Each tab of the page saves its own group:
	 * options.php sets every option of the submitted group, so one group for
	 * all would clear the options of the other tabs.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'stringbook_advanced',
			Projects::HOSTS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Projects::class, 'sanitize_hosts' ),
				'default'           => Projects::default_hosts(),
			)
		);
		register_setting(
			'stringbook_advanced',
			'stringbook_keep_settings',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => false,
			)
		);
		register_setting(
			'stringbook_sync',
			Sync::FREQUENCY_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( Sync::class, 'sanitize_frequency' ),
				'default'           => 'daily',
			)
		);
		register_setting(
			'stringbook_projects',
			Projects::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Projects::class, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Runs a sync from the "Sync now" buttons.
	 *
	 * @return void
	 */
	public static function handle_sync() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stringbook' ), 403 );
		}
		check_admin_referer( 'stringbook_sync' );
		Sync::run( ! empty( $_POST['force'] ) );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE . '&tab=sync&stringbook_synced=1' ) );
		exit;
	}

	/**
	 * Downloads one project again, from the "Update" action of its row.
	 *
	 * @return void
	 */
	public static function handle_sync_project() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stringbook' ), 403 );
		}
		$id = isset( $_GET['project'] ) && is_string( $_GET['project'] ) ? sanitize_key( wp_unslash( $_GET['project'] ) ) : '';
		check_admin_referer( 'stringbook_sync_project_' . $id );
		Sync::run( true, $id );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE . '&stringbook_synced=1' ) );
		exit;
	}

	/**
	 * REST routes of the settings page's actions, used by assets/admin.js so
	 * they run without reloading the page:
	 * POST /admin/projects/{id}/sync and DELETE /admin/projects/{id}.
	 *
	 * @return void
	 */
	public static function register_routes() {
		$permission = function () {
			return current_user_can( 'manage_options' );
		};
		$id         = array(
			'type'     => 'string',
			'required' => true,
			'pattern'  => '^[a-z0-9_-]+$',
		);
		register_rest_route(
			REST::NAMESPACE_V1,
			'/admin/projects/(?P<id>[a-z0-9_-]+)/sync',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_sync_project' ),
				'permission_callback' => $permission,
				'args'                => array( 'id' => $id ),
			)
		);
		register_rest_route(
			REST::NAMESPACE_V1,
			'/admin/projects/(?P<id>[a-z0-9_-]+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'rest_remove_project' ),
				'permission_callback' => $permission,
				'args'                => array( 'id' => $id ),
			)
		);
	}

	/**
	 * Downloads one project again now.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error { completed, messages[{level, message}] }
	 */
	public static function rest_sync_project( WP_REST_Request $request ) {
		$id = Input::to_string( $request['id'] );
		if ( ! Projects::get( $id ) ) {
			return new WP_Error( 'stringbook_not_found', __( 'This project no longer exists.', 'stringbook' ), array( 'status' => 404 ) );
		}
		$log = Sync::run( true, $id );
		return rest_ensure_response(
			array(
				'completed' => (bool) $log['completed'],
				'messages'  => $log['messages'],
			)
		);
	}

	/**
	 * Removes a settings page project and its strings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_remove_project( WP_REST_Request $request ) {
		$id      = Input::to_string( $request['id'] );
		$project = Projects::get( $id );
		if ( ! $project || ! Projects::remove_manual( $id ) ) {
			return new WP_Error( 'stringbook_not_found', __( 'This project no longer exists.', 'stringbook' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response(
			array(
				'removed' => $id,
				/* translators: %s: project name. */
				'message' => sprintf( __( '"%s" was removed, with its translations.', 'stringbook' ), $project['label'] ),
			)
		);
	}

	/**
	 * Removes a settings page project and its strings at once, from the trash
	 * action of its row (after the browser's confirmation).
	 *
	 * @return void
	 */
	public static function handle_remove_project() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stringbook' ), 403 );
		}
		$id = isset( $_GET['project'] ) && is_string( $_GET['project'] ) ? sanitize_key( wp_unslash( $_GET['project'] ) ) : '';
		check_admin_referer( 'stringbook_remove_project_' . $id );
		$removed = Projects::remove_manual( $id );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE . '&stringbook_removed=' . ( $removed ? '1' : '0' ) ) );
		exit;
	}

	/**
	 * The "Update" action of a project: downloads its translations again now.
	 *
	 * @param string $id    Project id.
	 * @param string $label Project name.
	 * @return void
	 */
	protected static function update_link( $id, $label ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=stringbook_sync_project&project=' . rawurlencode( $id ) ), 'stringbook_sync_project_' . $id );
		?>
		<?php /* translators: %s: project name. */ ?>
		<a class="stringbook-update" href="<?php echo esc_url( $url ); ?>" data-project="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Update %s now', 'stringbook' ), $label ) ); ?>" title="<?php esc_attr_e( 'Update now', 'stringbook' ); ?>"><span class="dashicons dashicons-update" aria-hidden="true"></span></a>
		<?php
	}

	/**
	 * The info icon of a project, which opens its shortcode, ready to copy.
	 * It holds a button, so it opens on click, not on hover, and works with the
	 * keyboard, on touch screens and, but for the button, without JavaScript.
	 *
	 * @param string $id    Project id.
	 * @param string $label Project name.
	 * @return void
	 */
	protected static function shortcode_tip( $id, $label ) {
		$shortcode = Shortcode::for_project( $id, Projects::get_all() );
		if ( '' === $shortcode ) {
			return;
		}
		?>
		<details class="stringbook-tip">
			<?php /* translators: %s: project name. */ ?>
			<summary aria-label="<?php echo esc_attr( sprintf( __( 'Shortcode of %s', 'stringbook' ), $label ) ); ?>" title="<?php esc_attr_e( 'Shortcode', 'stringbook' ); ?>"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span></summary>
			<div class="stringbook-tip-content">
				<p><?php esc_html_e( 'To show this project where there are no blocks, such as the Classic Editor:', 'stringbook' ); ?></p>
				<code><?php echo esc_html( $shortcode ); ?></code>
				<button type="button" class="button button-small stringbook-copy" hidden data-clipboard-text="<?php echo esc_attr( $shortcode ); ?>"><?php esc_html_e( 'Copy', 'stringbook' ); ?></button>
				<a href="<?php echo esc_url( self::help_url( 'shortcode' ) ); ?>"><?php esc_html_e( 'All the attributes', 'stringbook' ); ?></a>
			</div>
		</details>
		<?php
	}

	/**
	 * Loads the script and styles of the settings page.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function enqueue( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'stringbook-admin', plugins_url( 'assets/admin.css', STRINGBOOK_FILE ), array(), STRINGBOOK_VERSION );
		wp_enqueue_script( 'stringbook-admin', plugins_url( 'assets/admin.js', STRINGBOOK_FILE ), array( 'jquery', 'jquery-ui-autocomplete', 'clipboard', 'wp-api-fetch', 'wp-a11y' ), STRINGBOOK_VERSION, true );
		wp_localize_script(
			'stringbook-admin',
			'stringbookAdmin',
			array(
				'api'      => '/' . REST::NAMESPACE_V1 . '/editor/',
				'adminApi' => '/' . REST::NAMESPACE_V1 . '/admin/',
				'provider' => Provider::default_id(),
				'i18n'     => array(
					'searching' => __( 'Searching…', 'stringbook' ),
					'noResults' => __( 'Nothing found.', 'stringbook' ),
					/* translators: %d: number of results. */
					'results'   => __( '%d results.', 'stringbook' ),
					'error'     => __( 'Could not reach the translation platform.', 'stringbook' ),
					'pathFirst' => __( 'Choose the project first.', 'stringbook' ),
					'onSite'    => __( 'on this site', 'stringbook' ),
					'unchanged' => __( 'Updated: no changes since the last download.', 'stringbook' ),
					'failed'    => __( 'The action failed. Please try again.', 'stringbook' ),
					'copied'    => __( 'Copied!', 'stringbook' ),
					'dismiss'   => __( 'Dismiss this notice.', 'stringbook' ),
					/* translators: %s: project name. */
					'confirm'   => __( "Remove \"%s\" and its downloaded translations now?\n\nBlocks that show it will be empty until it is added again.", 'stringbook' ),
				),
			)
		);
	}

	/**
	 * One row of the projects table. Works without JavaScript; the script
	 * adds the searches, the language field and the trash button.
	 *
	 * @param int|string $i   Row index, or "__i__" in the template.
	 * @param array      $row Project, with id ('' for a new one).
	 * @return void
	 * @phpstan-param Project_Row $row
	 */
	protected static function render_project_row( $i, $row ) {
		$name  = Projects::OPTION . '[' . $i . ']';
		$saved = '' !== $row['id'];
		$label = $saved ? $row['label'] : __( 'New project', 'stringbook' );
		?>
		<tr>
			<td class="column-name">
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $row['id'] ); ?>" />
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[provider]" value="<?php echo esc_attr( $row['provider'] ); ?>" />
				<input type="text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $row['label'] ); ?>" placeholder="<?php echo $saved ? '' : esc_attr__( 'New project', 'stringbook' ); ?>" aria-label="<?php esc_attr_e( 'Name', 'stringbook' ); ?>" />
				<?php
				if ( $saved ) {
					self::shortcode_tip( $row['id'], $label );
				}
				?>
			</td>
			<td>
				<select name="<?php echo esc_attr( $name ); ?>[base_url]" aria-label="<?php esc_attr_e( 'Address', 'stringbook' ); ?>">
					<?php foreach ( self::address_choices( $row['base_url'] ) as $url ) : ?>
						<option value="<?php echo esc_attr( $url ); ?>" <?php selected( $row['base_url'], $url ); ?>><?php echo esc_html( $url ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[path]" value="<?php echo esc_attr( $row['path'] ); ?>" placeholder="<?php esc_attr_e( 'Search or type: wp/dev', 'stringbook' ); ?>" aria-label="<?php esc_attr_e( 'Project path', 'stringbook' ); ?>" /></td>
			<td class="stringbook-code"><input type="text" size="8" name="<?php echo esc_attr( $name ); ?>[locale]" value="<?php echo esc_attr( $row['locale'] ); ?>" placeholder="pt" aria-label="<?php esc_attr_e( 'Locale', 'stringbook' ); ?>" /></td>
			<?php foreach ( self::option_fields( $row['provider'] ) as $option => $field ) : ?>
				<td class="stringbook-code stringbook-option"><input type="text" size="8" name="<?php echo esc_attr( $name ); ?>[options][<?php echo esc_attr( $option ); ?>]" value="<?php echo esc_attr( $row['options'][ $option ] ?? $field['default'] ); ?>" data-option="<?php echo esc_attr( $option ); ?>" data-default="<?php echo esc_attr( $field['default'] ); ?>" aria-label="<?php echo esc_attr( $field['label'] ); ?>" /></td>
			<?php endforeach; ?>
			<td class="stringbook-language-cell" hidden><input type="text" class="stringbook-language" placeholder="<?php esc_attr_e( 'Search: Portuguese, pt/default', 'stringbook' ); ?>" aria-label="<?php esc_attr_e( 'Language', 'stringbook' ); ?>" /></td>
			<td class="column-subprojects"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[subprojects]" value="1" <?php checked( ! empty( $row['subprojects'] ) ); ?> aria-label="<?php esc_attr_e( 'Sub-projects', 'stringbook' ); ?>" /></td>
			<td class="column-actions">
				<?php
				$remove_url = '';
				if ( $saved ) {
					self::update_link( $row['id'], $label );
					$remove_url = wp_nonce_url( admin_url( 'admin-post.php?action=stringbook_remove_project&project=' . rawurlencode( $row['id'] ) ), 'stringbook_remove_project_' . $row['id'] );
					?>
					<noscript><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[delete]" value="1" /> <?php esc_html_e( 'Remove', 'stringbook' ); ?></label></noscript>
					<?php
				}
				?>
				<?php /* translators: %s: project name. */ ?>
				<button type="button" class="button-link stringbook-remove" hidden data-remove-url="<?php echo esc_url( $remove_url ); ?>" data-project="<?php echo esc_attr( $saved ? $row['id'] : '' ); ?>" data-label="<?php echo esc_attr( $label ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Remove %s', 'stringbook' ), $label ) ); ?>" title="<?php esc_attr_e( 'Remove project', 'stringbook' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
			</td>
		</tr>
		<?php
	}

	/**
	 * The addresses a project row offers: the allowed ones, and the saved one
	 * if it is not among them (removed since, or a folder on an allowed host).
	 *
	 * @param string $current Saved address.
	 * @return string[]
	 */
	public static function address_choices( $current ) {
		$urls = array_map(
			function ( $host ) {
				return 'https://' . $host;
			},
			Projects::allowed_hosts()
		);
		if ( '' !== $current && ! in_array( $current, $urls, true ) ) {
			$urls[] = $current;
		}
		return $urls;
	}

	/**
	 * The options of a provider's projects, one column each.
	 *
	 * @param string $provider Provider id.
	 * @return array[] See Provider::option_fields().
	 * @phpstan-return array<string, Option_Field>
	 */
	protected static function option_fields( $provider ) {
		$class_name = Provider::class_of( $provider );
		return null === $class_name ? array() : $class_name::option_fields();
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array(
			'projects' => __( 'Projects', 'stringbook' ),
			'sync'     => __( 'Synchronisation', 'stringbook' ),
			'advanced' => __( 'Advanced', 'stringbook' ),
			'help'     => __( 'Help', 'stringbook' ),
		);
		$tab  = self::current_tab( $tabs );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Stringbook', 'stringbook' ); ?></h1>
			<hr class="wp-header-end" />
			<nav class="nav-tab-wrapper stringbook-tabs" aria-label="<?php esc_attr_e( 'Secondary menu', 'stringbook' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::PAGE . ( 'projects' === $slug ? '' : '&tab=' . $slug ) ) ); ?>" class="nav-tab<?php echo $tab === $slug ? ' nav-tab-active' : ''; ?>"<?php echo $tab === $slug ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php settings_errors( Projects::OPTION ); ?>
			<?php self::render_removed_notice(); ?>

			<?php
			if ( 'sync' === $tab ) {
				self::render_sync_tab();
			} elseif ( 'advanced' === $tab ) {
				self::render_advanced_tab();
			} elseif ( 'help' === $tab ) {
				self::render_help_tab();
			} else {
				self::render_projects_tab();
			}
			?>
		</div>
		<?php
	}

	/**
	 * The tab asked for in `?tab=`, or the first one when it is not a tab.
	 *
	 * @param array<string, string> $tabs Tabs, slug => label.
	 * @return string
	 */
	protected static function current_tab( array $tabs ) {
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $tabs[ $tab ] ) ? $tab : (string) array_key_first( $tabs );
	}

	/**
	 * Projects tab: the projects table and the projects added from blocks.
	 *
	 * @return void
	 */
	protected static function render_projects_tab() {
		$projects = Projects::get_manual();
		// GlotPress when a filter removed the default provider.
		$provider = Provider::class_of( '' ) ?? Provider_GlotPress::class;
		$blank    = array(
			'id'          => '',
			'label'       => '',
			'provider'    => Provider::default_id(),
			'base_url'    => $provider::default_base_url(),
			'path'        => '',
			'locale'      => '',
			'options'     => $provider::sanitize_options( array() ),
			'subprojects' => true,
		);
		$rows     = array_merge(
			array_map(
				/**
				 * A project as a row of the table.
				 *
				 * @param int|string $id      Project id.
				 * @param array      $project Project.
				 * @return array
				 * @phpstan-param Project $project
				 * @phpstan-return Project_Row
				 */
				function ( $id, $project ) {
					return array(
						'id'          => (string) $id,
						'label'       => $project['label'],
						'provider'    => $project['provider'],
						'base_url'    => $project['base_url'],
						'path'        => $project['path'],
						'locale'      => $project['locale'],
						'options'     => $project['options'],
						'subprojects' => $project['subprojects'],
					);
				},
				array_keys( $projects ),
				$projects
			),
			// An empty row to add a project; more come from "Add project".
			$projects ? array() : array( $blank )
		);
		?>
			<form method="post" action="options.php" class="stringbook-section">
				<?php settings_fields( 'stringbook_projects' ); ?>

				<h2 class="screen-reader-text"><?php esc_html_e( 'Projects', 'stringbook' ); ?></h2>
				<p>
					<?php esc_html_e( 'The projects whose translations are on this site.', 'stringbook' ); ?>
					<a href="<?php echo esc_url( self::help_url( 'projects' ) ); ?>"><?php esc_html_e( 'How to find and add projects', 'stringbook' ); ?></a>
				</p>

				<table class="widefat striped stringbook-projects">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Name', 'stringbook' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Address', 'stringbook' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Project path', 'stringbook' ); ?></th>
							<th scope="col" class="stringbook-code-head"><?php esc_html_e( 'Locale', 'stringbook' ); ?></th>
							<?php foreach ( $provider::option_fields() as $field ) : ?>
								<th scope="col" class="stringbook-code-head stringbook-option-head"><?php echo esc_html( $field['label'] ); ?></th>
							<?php endforeach; ?>
							<th scope="col" class="stringbook-language-head" hidden><?php esc_html_e( 'Language', 'stringbook' ); ?></th>
							<th scope="col" class="column-subprojects"><?php esc_html_e( 'Sub-projects', 'stringbook' ); ?></th>
							<th scope="col" class="column-actions"><?php esc_html_e( 'Actions', 'stringbook' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $rows as $i => $row ) {
							self::render_project_row( $i, $row );
						}
						?>
					</tbody>
				</table>
				<template id="stringbook-project-template">
					<?php self::render_project_row( '__i__', $blank ); ?>
				</template>
				<p class="stringbook-projects-actions">
					<button type="button" class="button stringbook-add-project" hidden><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add project', 'stringbook' ); ?></button>
				</p>
				<p class="description"><?php esc_html_e( 'Strings are downloaded in the background shortly after saving, then as often as set in the Synchronisation tab. You can also add projects from the block itself.', 'stringbook' ); ?></p>

				<?php submit_button( __( 'Save projects', 'stringbook' ) ); ?>
			</form>

				<?php self::render_block_projects(); ?>
		<?php
	}

	/**
	 * Address of a section of the Help tab.
	 *
	 * @param string $section projects or shortcode.
	 * @return string
	 */
	protected static function help_url( $section ) {
		return admin_url( 'options-general.php?page=' . self::PAGE . '&tab=help#stringbook-help-' . $section );
	}

	/**
	 * Help tab: how to find projects, and the shortcode.
	 *
	 * @return void
	 */
	protected static function render_help_tab() {
		?>
			<div class="stringbook-section stringbook-help" id="stringbook-help-projects">
				<h2><?php esc_html_e( 'Projects', 'stringbook' ); ?></h2>
				<p>
					<?php esc_html_e( 'Each project is a project on a translation platform, in one language, optionally with its sub-projects. Examples on translate.wordpress.org, a GlotPress install:', 'stringbook' ); ?>
				</p>
				<ul class="ul-disc">
					<li><?php echo wp_kses( __( 'WordPress core: <code>wp/dev</code> with sub-projects (Administration, Network Admin, Continents &amp; Cities).', 'stringbook' ), array( 'code' => array() ) ); ?></li>
					<li><?php echo wp_kses( __( 'A plugin: <code>wp-plugins/akismet/stable</code>, or <code>wp-plugins/akismet</code> with sub-projects for every version and readme.', 'stringbook' ), array( 'code' => array() ) ); ?></li>
					<li><?php echo wp_kses( __( 'A theme: <code>wp-themes/twentytwentyfive</code>.', 'stringbook' ), array( 'code' => array() ) ); ?></li>
					<li><?php echo wp_kses( __( 'Locale and set: <code>pt</code> + <code>default</code> for Portuguese (Portugal), <code>pt</code> + <code>ao90</code> for AO90. They are the last two parts of the translation set URL.', 'stringbook' ), array( 'code' => array() ) ); ?></li>
				</ul>
				<p><?php esc_html_e( 'Project path: on translate.wordpress.org, search by the name, slug or author (WordPress.org username) of a plugin or theme, or by the name of a core project; on other GlotPress installs, by project name or path. You can also type a path, such as wp/dev.', 'stringbook' ); ?></p>
			</div>
			<?php self::render_shortcode_help(); ?>
		<?php
	}

	/**
	 * How to use the shortcode, and its attributes.
	 *
	 * @return void
	 */
	protected static function render_shortcode_help() {
		$groups = array(
			__( 'Choose the project', 'stringbook' ) => array(
				'path, locale' => __( 'The project path, and the first part of its language: pt in pt/default.', 'stringbook' ),
				'set'          => __( 'The translation set, the second part of the language: default in pt/default. Only needed when the site has the project in more than one set.', 'stringbook' ),
				'subprojects'  => __( 'true or false: the project with, or without, its sub-projects.', 'stringbook' ),
				'address'      => __( 'The address of the translation platform.', 'stringbook' ),
				'project'      => __( 'The project id, instead of all the above.', 'stringbook' ),
			),
			__( 'Choose what the table shows', 'stringbook' ) => array(
				'include'                             => __( 'Only these sub-projects: their paths, comma separated.', 'stringbook' ),
				'show_title, link_title, title_level' => __( 'The project title, its link (true or false) and its heading level (a number).', 'stringbook' ),
				'show_language, show_progress, show_updated' => __( 'true or false: the language, the progress and the date of the last change.', 'stringbook' ),
				'show_comments, show_references, show_links' => __( 'true or false: the comments, the references and the links to each string.', 'stringbook' ),
				'per_page'                            => __( 'Strings per page. Default: 50.', 'stringbook' ),
				'width, align'                        => __( 'The maximum width, such as 800px, and the alignment: left, center, right, wide or full.', 'stringbook' ),
			),
			__( 'Choose the search options', 'stringbook' ) => array(
				'scopes'                             => __( 'Where visitors can search, comma separated: original, translation, context, references, comments, both, any.', 'stringbook' ),
				'with_options'                       => __( 'The filters offered, comma separated: comment, context, plural.', 'stringbook' ),
				'allow_case, allow_sorting'          => __( 'true or false: case-sensitive search and sorting by column.', 'stringbook' ),
				'show_project_filter, show_per_page' => __( 'true or false: the Project and the strings per page fields.', 'stringbook' ),
			),
		);
		?>
				<div class="stringbook-section stringbook-help" id="stringbook-help-shortcode">
					<h2><?php esc_html_e( 'Shortcode', 'stringbook' ); ?></h2>
					<p><?php esc_html_e( 'Where there are no blocks, such as the Classic Editor, a shortcode shows the same table. Copy it from the info icon next to the name of a saved project, in the Projects tab, and paste it in a post or page.', 'stringbook' ); ?></p>
					<p><?php esc_html_e( 'Add attributes to change what it shows. For example:', 'stringbook' ); ?></p>
					<p><code>[stringbook path="wp/dev" locale="pt" show_title=true per_page=25]</code></p>
					<p><?php esc_html_e( 'All the attributes are optional. Values with spaces need quotes.', 'stringbook' ); ?></p>
					<?php foreach ( $groups as $title => $attributes ) : ?>
						<h3><?php echo esc_html( $title ); ?></h3>
						<table class="widefat striped">
							<tbody>
								<?php foreach ( $attributes as $names => $description ) : ?>
									<tr>
										<th scope="row"><code><?php echo wp_kses( str_replace( ', ', '</code> <code>', $names ), array( 'code' => array() ) ); ?></code></th>
										<td><?php echo esc_html( $description ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endforeach; ?>
				</div>
		<?php
	}

	/**
	 * Advanced tab: allowed addresses and the uninstall option.
	 *
	 * @return void
	 */
	protected static function render_advanced_tab() {
		$hosts = Projects::allowed_hosts();
		?>
			<form method="post" action="options.php" class="stringbook-section">
				<?php settings_fields( 'stringbook_advanced' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="stringbook-hosts"><?php esc_html_e( 'Allowed addresses', 'stringbook' ); ?></label></th>
						<td>
							<textarea id="stringbook-hosts" aria-describedby="stringbook-hosts-description" name="<?php echo esc_attr( Projects::HOSTS_OPTION ); ?>" rows="3" cols="50" class="code"><?php echo esc_textarea( implode( "\n", $hosts ) ); ?></textarea>
							<p class="description" id="stringbook-hosts-description"><?php esc_html_e( 'One per line: a host, such as translate.wordpress.org, or the address of a translation platform in a folder, such as translate.example.com/glotpress. You can paste any page of the platform. Projects can only be downloaded from these addresses.', 'stringbook' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'stringbook' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="stringbook_keep_settings" value="1" aria-describedby="stringbook-keep-settings-description" <?php checked( (bool) get_option( 'stringbook_keep_settings', false ) ); ?> />
								<?php esc_html_e( 'Keep the settings when the plugin is deleted', 'stringbook' ); ?>
							</label>
							<p class="description" id="stringbook-keep-settings-description"><?php esc_html_e( 'Deleting the plugin always removes the downloaded translations; they are downloaded again if it is installed again. On: the projects, the allowed addresses and the sync frequency are kept. Deactivating the plugin never deletes anything.', 'stringbook' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		<?php
	}

	/**
	 * Synchronisation tab: frequency, Sync now and the status of each project.
	 *
	 * @return void
	 */
	protected static function render_sync_tab() {
		?>
			<form method="post" action="options.php" class="stringbook-section">
				<?php settings_fields( 'stringbook_sync' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="stringbook-sync-frequency"><?php esc_html_e( 'Automatic updates', 'stringbook' ); ?></label></th>
						<td>
							<select id="stringbook-sync-frequency" aria-describedby="stringbook-sync-frequency-description" name="<?php echo esc_attr( Sync::FREQUENCY_OPTION ); ?>">
								<?php foreach ( Sync::frequencies() as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( Sync::frequency(), $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description" id="stringbook-sync-frequency-description"><?php esc_html_e( 'How often to check for new translations. Only translations that changed since the last download are downloaded again. WordPress runs scheduled tasks when the site has visits, so times are approximate.', 'stringbook' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="stringbook-section stringbook-sync-now">
				<h2><?php esc_html_e( 'Sync now', 'stringbook' ); ?></h2>
				<input type="hidden" name="action" value="stringbook_sync" />
				<?php wp_nonce_field( 'stringbook_sync' ); ?>
				<p>
					<label><input type="checkbox" name="force" value="1" aria-describedby="stringbook-force-description" /> <?php esc_html_e( 'Download everything again, even unchanged projects', 'stringbook' ); ?></label>
				</p>
				<p class="description" id="stringbook-force-description"><?php esc_html_e( 'Use it if the translations look wrong or out of date. The current translations stay visible until each one is replaced.', 'stringbook' ); ?></p>
				<?php submit_button( __( 'Sync now', 'stringbook' ), 'secondary', 'sync' ); ?>
			</form>

			<?php self::render_sync_status(); ?>
		<?php
	}

	/**
	 * Notice after a project was removed without JavaScript (admin-post).
	 *
	 * @return void
	 */
	protected static function render_removed_notice() {
		?>
			<?php if ( isset( $_GET['stringbook_removed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<?php if ( '1' === $_GET['stringbook_removed'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Project removed, with its translations.', 'stringbook' ); ?></p></div>
				<?php else : ?>
					<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'This project no longer exists.', 'stringbook' ); ?></p></div>
				<?php endif; ?>
			<?php endif; ?>
		<?php
	}

	/**
	 * Projects added from blocks, with the posts that use them.
	 *
	 * @return void
	 */
	protected static function render_block_projects() {
		?>
				<?php $block_projects = Projects::get_block(); ?>
				<?php if ( $block_projects ) : ?>
				<div class="stringbook-section">
					<h2><?php esc_html_e( 'Projects added from blocks', 'stringbook' ); ?></h2>
					<p class="description"><?php esc_html_e( 'These are kept while a page (published, draft or private) has a Stringbook block that uses them, and removed with their strings when none does.', 'stringbook' ); ?></p>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Name', 'stringbook' ); ?></th>
								<th><?php esc_html_e( 'Project', 'stringbook' ); ?></th>
								<th><?php esc_html_e( 'Language', 'stringbook' ); ?></th>
								<th><?php esc_html_e( 'Used in', 'stringbook' ); ?></th>
								<th class="column-actions"><?php esc_html_e( 'Actions', 'stringbook' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $block_projects as $block_id => $block_project ) : ?>
								<?php $provider = Projects::provider( $block_project ); ?>
								<tr>
									<td><?php echo esc_html( $block_project['label'] ); ?></td>
									<td><code><?php echo esc_html( $block_project['path'] . ( $block_project['subprojects'] ? '/*' : '' ) ); ?></code><br /><?php echo esc_html( (string) wp_parse_url( $block_project['base_url'], PHP_URL_HOST ) ); ?></td>
									<td><?php echo esc_html( is_wp_error( $provider ) ? $block_project['locale'] : $provider->language_code() ); ?></td>
									<td>
										<?php
										$links = array();
										foreach ( $block_project['used_in'] ?? array() as $post_id ) {
											$title   = get_the_title( $post_id );
											$title   = '' !== $title ? $title : '#' . $post_id;
											$edit    = get_edit_post_link( $post_id );
											$links[] = $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
										}
										echo wp_kses_post( implode( ', ', $links ) );
										?>
									</td>
									<td class="column-actions"><?php self::update_link( $block_id, $block_project['label'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php endif; ?>
		<?php
	}

	/**
	 * Synchronisation status: next run, projects and the log of the last run.
	 * admin.js reloads it after an action.
	 *
	 * @return void
	 */
	protected static function render_sync_status() {
		$catalogs  = Database::get_catalogs();
		$projects  = Projects::get_all();
		$date_time = Input::to_string( get_option( 'date_format' ) ) . ' ' . Input::to_string( get_option( 'time_format' ) );
		?>
		<div id="stringbook-sync-status" class="stringbook-section">
			<h2><?php esc_html_e( 'Status', 'stringbook' ); ?></h2>
			<p><?php echo esc_html( self::next_sync_text( Sync::frequency(), wp_next_scheduled( Sync::HOOK ), $date_time ) ); ?></p>
			<?php if ( $catalogs ) : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Project', 'stringbook' ); ?></th>
							<th><?php echo esc_html( self::catalog_heading( $projects ) ); ?></th>
							<th><?php esc_html_e( 'Strings', 'stringbook' ); ?></th>
							<th><?php esc_html_e( 'Last changed', 'stringbook' ); ?></th>
							<th><?php esc_html_e( 'Last download', 'stringbook' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $catalogs as $catalog ) {
							self::render_status_row( $catalog, $projects[ $catalog->project_id ] ?? null, $date_time );
						}
						?>
					</tbody>
				</table>
			<?php endif; ?>
			<?php self::render_last_run( Sync::get_log(), $date_time ); ?>
		</div>
		<?php
	}

	/**
	 * Heading of the catalogs column: what the platform calls them, such as
	 * "GlotPress project", when every project is on the same platform.
	 *
	 * @param array[] $projects Projects, keyed by id.
	 * @return string
	 * @phpstan-param array<Project> $projects
	 */
	public static function catalog_heading( array $projects ) {
		$labels = array();
		foreach ( $projects as $project ) {
			$class_name = Provider::class_of( $project['provider'] );
			if ( null !== $class_name ) {
				$labels[ $class_name::catalog_label() ] = true;
			}
		}
		return 1 === count( $labels ) ? (string) key( $labels ) : __( 'Translations', 'stringbook' );
	}

	/**
	 * When the next automatic sync runs.
	 *
	 * @param string    $frequency Sync frequency.
	 * @param int|false $next      Timestamp of the next run, false for none.
	 * @param string    $date_time Date and time format.
	 * @return string
	 */
	public static function next_sync_text( $frequency, $next, $date_time ) {
		if ( 'manual' === $frequency ) {
			return __( 'Automatic updates are off: use "Sync now".', 'stringbook' );
		}
		if ( ! $next ) {
			return '';
		}
		/* translators: %s: date and time. */
		return sprintf( __( 'Next automatic sync: %s.', 'stringbook' ), wp_date( $date_time, $next ) );
	}

	/**
	 * One row of the status table.
	 *
	 * @param object     $catalog   Catalog row.
	 * @param array|null $project   Its project; null when it is gone.
	 * @param string     $date_time Date and time format.
	 * @return void
	 * @phpstan-param Catalog_Row $catalog
	 * @phpstan-param Project|null $project
	 */
	protected static function render_status_row( $catalog, $project, $date_time ) {
		$provider = $project ? Projects::provider( $project ) : null;
		$url      = $provider && ! is_wp_error( $provider ) ? $provider->catalog_url( $catalog->path ) : '';
		?>
		<tr>
			<td><?php echo esc_html( $project ? $project['label'] : $catalog->project_id ); ?></td>
			<td>
				<?php if ( '' !== $url ) : ?>
					<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $catalog->name ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'stringbook' ); ?></span><span class="dashicons dashicons-external stringbook-external-icon" aria-hidden="true"></span></a>
				<?php else : ?>
					<?php echo esc_html( $catalog->name ); ?>
				<?php endif; ?>
				<br /><code><?php echo esc_html( $catalog->path ); ?></code>
			</td>
			<td><?php echo esc_html( number_format_i18n( (int) $catalog->string_count ) ); ?></td>
			<td><?php echo esc_html( self::changed_text( $catalog->last_modified ) ); ?></td>
			<td><?php echo esc_html( self::date_text( $catalog->synced_at, $date_time ) ); ?></td>
		</tr>
		<?php
	}

	/**
	 * When a catalog last changed on the platform, as it said.
	 *
	 * @param string $last_modified Stored version: a date, or md5:… when the
	 *                              platform gave none.
	 * @return string A dash when unknown.
	 */
	public static function changed_text( $last_modified ) {
		return '' === (string) $last_modified || 0 === strpos( $last_modified, 'md5:' ) ? '—' : $last_modified;
	}

	/**
	 * A stored UTC date and time in the site's format.
	 *
	 * @param string|null $mysql_utc UTC date and time, as MySQL stores it.
	 * @param string      $date_time Date and time format.
	 * @return string A dash when empty.
	 */
	public static function date_text( $mysql_utc, $date_time ) {
		$time = $mysql_utc ? strtotime( $mysql_utc . ' UTC' ) : false;
		return false !== $time ? (string) wp_date( $date_time, $time ) : '—';
	}

	/**
	 * The log of the last sync.
	 *
	 * @param array  $log       Log: { time, messages: [{ level, message }] }.
	 * @param string $date_time Date and time format.
	 * @return void
	 * @phpstan-param Sync_Log $log
	 */
	protected static function render_last_run( $log, $date_time ) {
		if ( ! $log['messages'] && ! $log['time'] ) {
			return;
		}
		?>
		<h3>
			<?php
			/* translators: %s: date and time. */
			printf( esc_html__( 'Last run: %s', 'stringbook' ), esc_html( (string) wp_date( $date_time, $log['time'] ) ) );
			?>
		</h3>
		<?php if ( ! $log['messages'] ) : ?>
			<p><?php esc_html_e( 'No changes since the last download.', 'stringbook' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $log['messages'] as $message ) : ?>
			<div class="notice notice-<?php echo esc_attr( $message['level'] ); ?> inline"><p><?php echo esc_html( $message['message'] ); ?></p></div>
		<?php endforeach; ?>
		<?php
	}
}
