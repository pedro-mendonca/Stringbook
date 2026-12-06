<?php
/**
 * Settings page: projects, allowed addresses and sync status.
 *
 * @package Translation_Lookup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings › Translation Lookup.
 *
 * @phpstan-import-type Catalog_Row from Translation_Lookup_DB
 * @phpstan-import-type Project from Translation_Lookup_Projects
 * @phpstan-import-type Sync_Log from Translation_Lookup_Sync
 * @phpstan-import-type Option_Field from Translation_Lookup_Provider
 * @phpstan-type Project_Row array{id: string, label: string, provider: string, base_url: string, path: string, locale: string, options: array<string>, subprojects: bool}
 */
class Translation_Lookup_Admin {

	const PAGE = 'translation-lookup';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_translation_lookup_sync', array( __CLASS__, 'handle_sync' ) );
		add_action( 'admin_post_translation_lookup_sync_project', array( __CLASS__, 'handle_sync_project' ) );
		add_action( 'admin_post_translation_lookup_remove_project', array( __CLASS__, 'handle_remove_project' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TRANSLATION_LOOKUP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Adds the page under Settings.
	 *
	 * @return void
	 */
	public static function menu() {
		add_options_page(
			__( 'Translation Lookup', 'translation-lookup' ),
			__( 'Translation Lookup', 'translation-lookup' ),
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
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'translation-lookup' ) . '</a>' );
		return $links;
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
			'translation_lookup_advanced',
			Translation_Lookup_Projects::HOSTS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Translation_Lookup_Projects', 'sanitize_hosts' ),
				'default'           => Translation_Lookup_Projects::default_hosts(),
			)
		);
		register_setting(
			'translation_lookup_advanced',
			'translation_lookup_keep_settings',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => false,
			)
		);
		register_setting(
			'translation_lookup_sync',
			Translation_Lookup_Sync::FREQUENCY_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Translation_Lookup_Sync', 'sanitize_frequency' ),
				'default'           => 'daily',
			)
		);
		register_setting(
			'translation_lookup_projects',
			Translation_Lookup_Projects::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Translation_Lookup_Projects', 'sanitize' ),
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
			wp_die( esc_html__( 'You are not allowed to do this.', 'translation-lookup' ), 403 );
		}
		check_admin_referer( 'translation_lookup_sync' );
		Translation_Lookup_Sync::run( ! empty( $_POST['force'] ) );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE . '&tab=sync&translation_lookup_synced=1' ) );
		exit;
	}

	/**
	 * Downloads one project again, from the "Update" action of its row.
	 *
	 * @return void
	 */
	public static function handle_sync_project() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'translation-lookup' ), 403 );
		}
		$id = isset( $_GET['project'] ) && is_string( $_GET['project'] ) ? sanitize_key( wp_unslash( $_GET['project'] ) ) : '';
		check_admin_referer( 'translation_lookup_sync_project_' . $id );
		Translation_Lookup_Sync::run( true, $id );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE . '&translation_lookup_synced=1' ) );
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
			Translation_Lookup_REST::NAMESPACE_V1,
			'/admin/projects/(?P<id>[a-z0-9_-]+)/sync',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_sync_project' ),
				'permission_callback' => $permission,
				'args'                => array( 'id' => $id ),
			)
		);
		register_rest_route(
			Translation_Lookup_REST::NAMESPACE_V1,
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
		$id = Translation_Lookup_Input::to_string( $request['id'] );
		if ( ! Translation_Lookup_Projects::get( $id ) ) {
			return new WP_Error( 'translation_lookup_not_found', __( 'This project no longer exists.', 'translation-lookup' ), array( 'status' => 404 ) );
		}
		$log = Translation_Lookup_Sync::run( true, $id );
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
		$id      = Translation_Lookup_Input::to_string( $request['id'] );
		$project = Translation_Lookup_Projects::get( $id );
		if ( ! $project || ! Translation_Lookup_Projects::remove_manual( $id ) ) {
			return new WP_Error( 'translation_lookup_not_found', __( 'This project no longer exists.', 'translation-lookup' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response(
			array(
				'removed' => $id,
				/* translators: %s: project name. */
				'message' => sprintf( __( '"%s" was removed, with its translations.', 'translation-lookup' ), $project['label'] ),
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
			wp_die( esc_html__( 'You are not allowed to do this.', 'translation-lookup' ), 403 );
		}
		$id = isset( $_GET['project'] ) && is_string( $_GET['project'] ) ? sanitize_key( wp_unslash( $_GET['project'] ) ) : '';
		check_admin_referer( 'translation_lookup_remove_project_' . $id );
		$removed = Translation_Lookup_Projects::remove_manual( $id );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE . '&translation_lookup_removed=' . ( $removed ? '1' : '0' ) ) );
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
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=translation_lookup_sync_project&project=' . rawurlencode( $id ) ), 'translation_lookup_sync_project_' . $id );
		?>
		<?php /* translators: %s: project name. */ ?>
		<a class="translation-lookup-update" href="<?php echo esc_url( $url ); ?>" data-project="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Update %s now', 'translation-lookup' ), $label ) ); ?>" title="<?php esc_attr_e( 'Update now', 'translation-lookup' ); ?>"><span class="dashicons dashicons-update" aria-hidden="true"></span></a>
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
		wp_enqueue_style( 'translation-lookup-admin', plugins_url( 'assets/admin.css', TRANSLATION_LOOKUP_FILE ), array(), TRANSLATION_LOOKUP_VERSION );
		wp_enqueue_script( 'translation-lookup-admin', plugins_url( 'assets/admin.js', TRANSLATION_LOOKUP_FILE ), array( 'jquery', 'jquery-ui-autocomplete', 'wp-api-fetch', 'wp-a11y' ), TRANSLATION_LOOKUP_VERSION, true );
		wp_localize_script(
			'translation-lookup-admin',
			'translationLookupAdmin',
			array(
				'api'      => '/' . Translation_Lookup_REST::NAMESPACE_V1 . '/editor/',
				'adminApi' => '/' . Translation_Lookup_REST::NAMESPACE_V1 . '/admin/',
				'provider' => Translation_Lookup_Provider::default_id(),
				'i18n'     => array(
					'searching' => __( 'Searching…', 'translation-lookup' ),
					'noResults' => __( 'Nothing found.', 'translation-lookup' ),
					/* translators: %d: number of results. */
					'results'   => __( '%d results.', 'translation-lookup' ),
					'error'     => __( 'Could not reach the translation platform.', 'translation-lookup' ),
					'pathFirst' => __( 'Choose the project first.', 'translation-lookup' ),
					'onSite'    => __( 'on this site', 'translation-lookup' ),
					'unchanged' => __( 'Updated: no changes since the last download.', 'translation-lookup' ),
					'failed'    => __( 'The action failed. Please try again.', 'translation-lookup' ),
					'dismiss'   => __( 'Dismiss this notice.', 'translation-lookup' ),
					/* translators: %s: project name. */
					'confirm'   => __( "Remove \"%s\" and its downloaded translations now?\n\nBlocks that show it will be empty until it is added again.", 'translation-lookup' ),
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
		$name  = Translation_Lookup_Projects::OPTION . '[' . $i . ']';
		$saved = '' !== $row['id'];
		$label = $saved ? $row['label'] : __( 'New project', 'translation-lookup' );
		?>
		<tr>
			<td>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $row['id'] ); ?>" />
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[provider]" value="<?php echo esc_attr( $row['provider'] ); ?>" />
				<input type="text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $row['label'] ); ?>" placeholder="<?php echo $saved ? '' : esc_attr__( 'New project', 'translation-lookup' ); ?>" aria-label="<?php esc_attr_e( 'Name', 'translation-lookup' ); ?>" />
			</td>
			<td>
				<select name="<?php echo esc_attr( $name ); ?>[base_url]" aria-label="<?php esc_attr_e( 'Address', 'translation-lookup' ); ?>">
					<?php foreach ( self::address_choices( $row['base_url'] ) as $url ) : ?>
						<option value="<?php echo esc_attr( $url ); ?>" <?php selected( $row['base_url'], $url ); ?>><?php echo esc_html( $url ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[path]" value="<?php echo esc_attr( $row['path'] ); ?>" placeholder="<?php esc_attr_e( 'Search or type: wp/dev', 'translation-lookup' ); ?>" aria-label="<?php esc_attr_e( 'Project path', 'translation-lookup' ); ?>" /></td>
			<td class="translation-lookup-code"><input type="text" size="8" name="<?php echo esc_attr( $name ); ?>[locale]" value="<?php echo esc_attr( $row['locale'] ); ?>" placeholder="pt" aria-label="<?php esc_attr_e( 'Locale', 'translation-lookup' ); ?>" /></td>
			<?php foreach ( self::option_fields( $row['provider'] ) as $option => $field ) : ?>
				<td class="translation-lookup-code translation-lookup-option"><input type="text" size="8" name="<?php echo esc_attr( $name ); ?>[options][<?php echo esc_attr( $option ); ?>]" value="<?php echo esc_attr( $row['options'][ $option ] ?? $field['default'] ); ?>" data-option="<?php echo esc_attr( $option ); ?>" data-default="<?php echo esc_attr( $field['default'] ); ?>" aria-label="<?php echo esc_attr( $field['label'] ); ?>" /></td>
			<?php endforeach; ?>
			<td class="translation-lookup-language-cell" hidden><input type="text" class="translation-lookup-language" placeholder="<?php esc_attr_e( 'Search: Portuguese, pt/default', 'translation-lookup' ); ?>" aria-label="<?php esc_attr_e( 'Language', 'translation-lookup' ); ?>" /></td>
			<td class="column-subprojects"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[subprojects]" value="1" <?php checked( ! empty( $row['subprojects'] ) ); ?> aria-label="<?php esc_attr_e( 'Sub-projects', 'translation-lookup' ); ?>" /></td>
			<td class="column-actions">
				<?php
				$remove_url = '';
				if ( $saved ) {
					self::update_link( $row['id'], $label );
					$remove_url = wp_nonce_url( admin_url( 'admin-post.php?action=translation_lookup_remove_project&project=' . rawurlencode( $row['id'] ) ), 'translation_lookup_remove_project_' . $row['id'] );
					?>
					<noscript><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[delete]" value="1" /> <?php esc_html_e( 'Remove', 'translation-lookup' ); ?></label></noscript>
					<?php
				}
				?>
				<?php /* translators: %s: project name. */ ?>
				<button type="button" class="button-link translation-lookup-remove" hidden data-remove-url="<?php echo esc_url( $remove_url ); ?>" data-project="<?php echo esc_attr( $saved ? $row['id'] : '' ); ?>" data-label="<?php echo esc_attr( $label ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Remove %s', 'translation-lookup' ), $label ) ); ?>" title="<?php esc_attr_e( 'Remove project', 'translation-lookup' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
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
			Translation_Lookup_Projects::allowed_hosts()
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
	 * @return array[] See Translation_Lookup_Provider::option_fields().
	 * @phpstan-return array<string, Option_Field>
	 */
	protected static function option_fields( $provider ) {
		$class_name = Translation_Lookup_Provider::class_of( $provider );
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
			'projects' => __( 'Projects', 'translation-lookup' ),
			'sync'     => __( 'Synchronisation', 'translation-lookup' ),
			'advanced' => __( 'Advanced', 'translation-lookup' ),
		);
		$tab  = self::current_tab( $tabs );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Translation Lookup', 'translation-lookup' ); ?></h1>
			<hr class="wp-header-end" />
			<nav class="nav-tab-wrapper translation-lookup-tabs" aria-label="<?php esc_attr_e( 'Secondary menu', 'translation-lookup' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::PAGE . ( 'projects' === $slug ? '' : '&tab=' . $slug ) ) ); ?>" class="nav-tab<?php echo $tab === $slug ? ' nav-tab-active' : ''; ?>"<?php echo $tab === $slug ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php settings_errors( Translation_Lookup_Projects::OPTION ); ?>
			<?php self::render_removed_notice(); ?>

			<?php
			if ( 'sync' === $tab ) {
				self::render_sync_tab();
			} elseif ( 'advanced' === $tab ) {
				self::render_advanced_tab();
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
		$projects = Translation_Lookup_Projects::get_manual();
		// GlotPress when a filter removed the default provider.
		$provider = Translation_Lookup_Provider::class_of( '' ) ?? Translation_Lookup_Provider_GlotPress::class;
		$blank    = array(
			'id'          => '',
			'label'       => '',
			'provider'    => Translation_Lookup_Provider::default_id(),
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
			<form method="post" action="options.php" class="translation-lookup-section">
				<?php settings_fields( 'translation_lookup_projects' ); ?>

				<h2 class="screen-reader-text"><?php esc_html_e( 'Projects', 'translation-lookup' ); ?></h2>
				<p>
					<?php esc_html_e( 'Each project is a project on a translation platform, in one language, optionally with its sub-projects. Examples on translate.wordpress.org, a GlotPress install:', 'translation-lookup' ); ?>
				</p>
				<ul class="ul-disc">
					<li><?php echo wp_kses( __( 'WordPress core: <code>wp/dev</code> with sub-projects (Administration, Network Admin, Continents &amp; Cities).', 'translation-lookup' ), array( 'code' => array() ) ); ?></li>
					<li><?php echo wp_kses( __( 'A plugin: <code>wp-plugins/akismet/stable</code>, or <code>wp-plugins/akismet</code> with sub-projects for every version and readme.', 'translation-lookup' ), array( 'code' => array() ) ); ?></li>
					<li><?php echo wp_kses( __( 'A theme: <code>wp-themes/twentytwentyfive</code>.', 'translation-lookup' ), array( 'code' => array() ) ); ?></li>
					<li><?php echo wp_kses( __( 'Locale and set: <code>pt</code> + <code>default</code> for Portuguese (Portugal), <code>pt</code> + <code>ao90</code> for AO90. They are the last two parts of the translation set URL.', 'translation-lookup' ), array( 'code' => array() ) ); ?></li>
				</ul>

				<table class="widefat striped translation-lookup-projects">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Name', 'translation-lookup' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Address', 'translation-lookup' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Project path', 'translation-lookup' ); ?></th>
							<th scope="col" class="translation-lookup-code-head"><?php esc_html_e( 'Locale', 'translation-lookup' ); ?></th>
							<?php foreach ( $provider::option_fields() as $field ) : ?>
								<th scope="col" class="translation-lookup-code-head translation-lookup-option-head"><?php echo esc_html( $field['label'] ); ?></th>
							<?php endforeach; ?>
							<th scope="col" class="translation-lookup-language-head" hidden><?php esc_html_e( 'Language', 'translation-lookup' ); ?></th>
							<th scope="col" class="column-subprojects"><?php esc_html_e( 'Sub-projects', 'translation-lookup' ); ?></th>
							<th scope="col" class="column-actions"><?php esc_html_e( 'Actions', 'translation-lookup' ); ?></th>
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
				<template id="translation-lookup-project-template">
					<?php self::render_project_row( '__i__', $blank ); ?>
				</template>
				<p class="translation-lookup-projects-actions">
					<button type="button" class="button translation-lookup-add-project" hidden><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add project', 'translation-lookup' ); ?></button>
				</p>
				<p class="description"><?php esc_html_e( 'Project path: on translate.wordpress.org, search by the name, slug or author (WordPress.org username) of a plugin or theme, or by the name of a core project; on other GlotPress installs, by project name or path. You can also type a path, such as wp/dev.', 'translation-lookup' ); ?></p>
				<p class="description"><?php esc_html_e( 'Strings are downloaded in the background shortly after saving, then as often as set in the Synchronisation tab. You can also add projects from the block itself.', 'translation-lookup' ); ?></p>

				<?php submit_button( __( 'Save projects', 'translation-lookup' ) ); ?>
			</form>

				<?php self::render_block_projects(); ?>
		<?php
	}

	/**
	 * Advanced tab: allowed addresses and the uninstall option.
	 *
	 * @return void
	 */
	protected static function render_advanced_tab() {
		$hosts = Translation_Lookup_Projects::allowed_hosts();
		?>
			<form method="post" action="options.php" class="translation-lookup-section">
				<?php settings_fields( 'translation_lookup_advanced' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="translation-lookup-hosts"><?php esc_html_e( 'Allowed addresses', 'translation-lookup' ); ?></label></th>
						<td>
							<textarea id="translation-lookup-hosts" aria-describedby="translation-lookup-hosts-description" name="<?php echo esc_attr( Translation_Lookup_Projects::HOSTS_OPTION ); ?>" rows="3" cols="50" class="code"><?php echo esc_textarea( implode( "\n", $hosts ) ); ?></textarea>
							<p class="description" id="translation-lookup-hosts-description"><?php esc_html_e( 'One per line: a host, such as translate.wordpress.org, or the address of a translation platform in a folder, such as translate.example.com/glotpress. You can paste any page of the platform. Projects can only be downloaded from these addresses.', 'translation-lookup' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'translation-lookup' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="translation_lookup_keep_settings" value="1" aria-describedby="translation-lookup-keep-settings-description" <?php checked( (bool) get_option( 'translation_lookup_keep_settings', false ) ); ?> />
								<?php esc_html_e( 'Keep the settings when the plugin is deleted', 'translation-lookup' ); ?>
							</label>
							<p class="description" id="translation-lookup-keep-settings-description"><?php esc_html_e( 'Deleting the plugin always removes the downloaded translations; they are downloaded again if it is installed again. On: the projects, the allowed addresses and the sync frequency are kept. Deactivating the plugin never deletes anything.', 'translation-lookup' ); ?></p>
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
			<form method="post" action="options.php" class="translation-lookup-section">
				<?php settings_fields( 'translation_lookup_sync' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="translation-lookup-sync-frequency"><?php esc_html_e( 'Automatic updates', 'translation-lookup' ); ?></label></th>
						<td>
							<select id="translation-lookup-sync-frequency" aria-describedby="translation-lookup-sync-frequency-description" name="<?php echo esc_attr( Translation_Lookup_Sync::FREQUENCY_OPTION ); ?>">
								<?php foreach ( Translation_Lookup_Sync::frequencies() as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( Translation_Lookup_Sync::frequency(), $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description" id="translation-lookup-sync-frequency-description"><?php esc_html_e( 'How often to check for new translations. Only translations that changed since the last download are downloaded again. WordPress runs scheduled tasks when the site has visits, so times are approximate.', 'translation-lookup' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="translation-lookup-section translation-lookup-sync-now">
				<h2><?php esc_html_e( 'Sync now', 'translation-lookup' ); ?></h2>
				<input type="hidden" name="action" value="translation_lookup_sync" />
				<?php wp_nonce_field( 'translation_lookup_sync' ); ?>
				<p>
					<label><input type="checkbox" name="force" value="1" aria-describedby="translation-lookup-force-description" /> <?php esc_html_e( 'Download everything again, even unchanged projects', 'translation-lookup' ); ?></label>
				</p>
				<p class="description" id="translation-lookup-force-description"><?php esc_html_e( 'Use it if the translations look wrong or out of date. The current translations stay visible until each one is replaced.', 'translation-lookup' ); ?></p>
				<?php submit_button( __( 'Sync now', 'translation-lookup' ), 'secondary', 'sync' ); ?>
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
			<?php if ( isset( $_GET['translation_lookup_removed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<?php if ( '1' === $_GET['translation_lookup_removed'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Project removed, with its translations.', 'translation-lookup' ); ?></p></div>
				<?php else : ?>
					<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'This project no longer exists.', 'translation-lookup' ); ?></p></div>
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
				<?php $block_projects = Translation_Lookup_Projects::get_block(); ?>
				<?php if ( $block_projects ) : ?>
				<div class="translation-lookup-section">
					<h2><?php esc_html_e( 'Projects added from blocks', 'translation-lookup' ); ?></h2>
					<p class="description"><?php esc_html_e( 'These are kept while a page (published, draft or private) has a Translation Lookup block that uses them, and removed with their strings when none does.', 'translation-lookup' ); ?></p>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Name', 'translation-lookup' ); ?></th>
								<th><?php esc_html_e( 'Project', 'translation-lookup' ); ?></th>
								<th><?php esc_html_e( 'Language', 'translation-lookup' ); ?></th>
								<th><?php esc_html_e( 'Used in', 'translation-lookup' ); ?></th>
								<th class="column-actions"><?php esc_html_e( 'Actions', 'translation-lookup' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $block_projects as $block_id => $block_project ) : ?>
								<?php $provider = Translation_Lookup_Projects::provider( $block_project ); ?>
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
		$catalogs  = Translation_Lookup_DB::get_catalogs();
		$projects  = Translation_Lookup_Projects::get_all();
		$date_time = Translation_Lookup_Input::to_string( get_option( 'date_format' ) ) . ' ' . Translation_Lookup_Input::to_string( get_option( 'time_format' ) );
		?>
		<div id="translation-lookup-sync-status" class="translation-lookup-section">
			<h2><?php esc_html_e( 'Status', 'translation-lookup' ); ?></h2>
			<p><?php echo esc_html( self::next_sync_text( Translation_Lookup_Sync::frequency(), wp_next_scheduled( Translation_Lookup_Sync::HOOK ), $date_time ) ); ?></p>
			<?php if ( $catalogs ) : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Project', 'translation-lookup' ); ?></th>
							<th><?php echo esc_html( self::catalog_heading( $projects ) ); ?></th>
							<th><?php esc_html_e( 'Strings', 'translation-lookup' ); ?></th>
							<th><?php esc_html_e( 'Last changed', 'translation-lookup' ); ?></th>
							<th><?php esc_html_e( 'Last download', 'translation-lookup' ); ?></th>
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
			<?php self::render_last_run( Translation_Lookup_Sync::get_log(), $date_time ); ?>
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
			$class_name = Translation_Lookup_Provider::class_of( $project['provider'] );
			if ( null !== $class_name ) {
				$labels[ $class_name::catalog_label() ] = true;
			}
		}
		return 1 === count( $labels ) ? (string) key( $labels ) : __( 'Translations', 'translation-lookup' );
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
			return __( 'Automatic updates are off: use "Sync now".', 'translation-lookup' );
		}
		if ( ! $next ) {
			return '';
		}
		/* translators: %s: date and time. */
		return sprintf( __( 'Next automatic sync: %s.', 'translation-lookup' ), wp_date( $date_time, $next ) );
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
		$provider = $project ? Translation_Lookup_Projects::provider( $project ) : null;
		$url      = $provider && ! is_wp_error( $provider ) ? $provider->catalog_url( $catalog->path ) : '';
		?>
		<tr>
			<td><?php echo esc_html( $project ? $project['label'] : $catalog->project_id ); ?></td>
			<td>
				<?php if ( '' !== $url ) : ?>
					<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $catalog->name ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'translation-lookup' ); ?></span><span class="dashicons dashicons-external translation-lookup-external-icon" aria-hidden="true"></span></a>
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
			printf( esc_html__( 'Last run: %s', 'translation-lookup' ), esc_html( (string) wp_date( $date_time, $log['time'] ) ) );
			?>
		</h3>
		<?php if ( ! $log['messages'] ) : ?>
			<p><?php esc_html_e( 'No changes since the last download.', 'translation-lookup' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $log['messages'] as $message ) : ?>
			<div class="notice notice-<?php echo esc_attr( $message['level'] ); ?> inline"><p><?php echo esc_html( $message['message'] ); ?></p></div>
		<?php endforeach; ?>
		<?php
	}
}
