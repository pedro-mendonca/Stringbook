<?php
/**
 * Abilities API: the plugin's operations for AI agents and MCP clients.
 *
 * Registered only when the Abilities API exists (WordPress 6.9+). Each
 * ability is public, so the REST API and the MCP Adapter expose it; the
 * permission callbacks decide who may run it.
 *
 * @package Translation_Lookup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the abilities.
 *
 * @phpstan-import-type Project from Translation_Lookup_Projects
 * @phpstan-import-type Sync_Log from Translation_Lookup_Sync
 */
class Translation_Lookup_Abilities {

	const CATEGORY = 'translation-lookup';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * The category all the abilities belong to.
	 *
	 * @return void
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Translation Lookup', 'translation-lookup' ),
				'description' => __( 'Search translations copied from translation platforms such as GlotPress, and manage the projects that are kept in sync.', 'translation-lookup' ),
			)
		);
	}

	/**
	 * Common meta: public for REST and MCP, with behaviour hints.
	 *
	 * @param bool $read_only   Changes nothing.
	 * @param bool $destructive May remove data.
	 * @param bool $idempotent  Repeating it changes nothing more.
	 * @return array
	 */
	protected static function meta( $read_only, $destructive = false, $idempotent = true ) {
		return array(
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true ),
			'annotations'  => array(
				'readonly'    => $read_only,
				'destructive' => $destructive,
				'idempotent'  => $idempotent,
			),
		);
	}

	/**
	 * Permission: may edit posts (block editors).
	 *
	 * @return bool
	 */
	public static function can_edit() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Permission: may manage options (administrators).
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Schema of a project.
	 *
	 * @return array
	 */
	protected static function project_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'          => array( 'type' => 'string' ),
				'origin'      => array(
					'type' => 'string',
					'enum' => array( 'manual', 'block' ),
				),
				'label'       => array( 'type' => 'string' ),
				'provider'    => array( 'type' => 'string' ),
				'base_url'    => array( 'type' => 'string' ),
				'path'        => array( 'type' => 'string' ),
				'locale'      => array( 'type' => 'string' ),
				'options'     => array( 'type' => 'object' ),
				'subprojects' => array( 'type' => 'boolean' ),
				'used_in'     => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
			),
		);
	}

	/**
	 * Input fields that name a provider and one of its installs.
	 *
	 * @return array
	 */
	protected static function install_properties() {
		return array(
			'provider' => array(
				'type'        => 'string',
				'enum'        => array_keys( Translation_Lookup_Provider::providers() ),
				'default'     => Translation_Lookup_Provider::default_id(),
				'description' => __( 'Translation platform.', 'translation-lookup' ),
			),
			'base_url' => array(
				'type'        => 'string',
				'description' => __( 'Address of the install; it must be allowed. Default: the platform\'s best-known one, such as https://translate.wordpress.org.', 'translation-lookup' ),
			),
		);
	}

	/**
	 * Registers every ability.
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		foreach ( self::abilities() as $name => $args ) {
			wp_register_ability( 'translation-lookup/' . $name, $args );
		}
	}

	/**
	 * Every ability, by name without the namespace.
	 *
	 * @return array[]
	 * @phpstan-return array<lowercase-string&non-empty-string, array<string, mixed>>
	 */
	public static function abilities() {
		return array(
			'search-strings'  => self::ability_search_strings(),
			'list-projects'   => self::ability_list_projects(),
			'find-projects'   => self::ability_find_projects(),
			'list-languages'  => self::ability_list_languages(),
			'add-project'     => self::ability_add_project(),
			'remove-project'  => self::ability_remove_project(),
			'sync'            => self::ability_sync(),
			'get-sync-status' => self::ability_get_sync_status(),
		);
	}

	/**
	 * Ability: Search translations.
	 *
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	protected static function ability_search_strings() {
		return array(
			'label'               => __( 'Search translations', 'translation-lookup' ),
			'description'         => __( 'Searches the translations copied to this site, as the public table does. Words match in any order; text in double quotes matches as a phrase. Returns the originals, their translations (one per plural form), context, comments, references, catalog (the project or sub-project) and a link to the string on its translation platform.', 'translation-lookup' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'search'         => array(
						'type'        => 'string',
						'description' => __( 'Words or a "quoted phrase". Empty lists everything.', 'translation-lookup' ),
						'default'     => '',
						'maxLength'   => 200,
					),
					'scope'          => array(
						'type'        => 'string',
						'enum'        => Translation_Lookup_REST::SCOPES,
						'default'     => 'any',
						'description' => __( 'Where to search: any field, both (all words in the original or all in the translation), original, translation, context, references or comments.', 'translation-lookup' ),
					),
					'with'           => array(
						'type'        => 'array',
						'items'       => array(
							'type' => 'string',
							'enum' => Translation_Lookup_REST::WITH,
						),
						'default'     => array(),
						'description' => __( 'Only strings that have all of these: comment, context, plural.', 'translation-lookup' ),
					),
					'case_sensitive' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'project'        => array(
						'type'        => 'string',
						'description' => __( 'Limit to one project id (see list-projects).', 'translation-lookup' ),
					),
					'catalog_id'     => array(
						'type'        => 'integer',
						'description' => __( 'Limit to one catalog, a project or sub-project, by id (see list-projects).', 'translation-lookup' ),
					),
					'orderby'        => array(
						'type'        => 'string',
						'enum'        => Translation_Lookup_REST::SORTS,
						'default'     => '',
						'description' => __( 'Empty sorts by relevance.', 'translation-lookup' ),
					),
					'order'          => array(
						'type'    => 'string',
						'enum'    => array( 'asc', 'desc' ),
						'default' => 'asc',
					),
					'page'           => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page'       => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => Translation_Lookup_REST::MAX_PER_PAGE,
						'default' => 20,
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'total' => array( 'type' => 'integer' ),
					'page'  => array( 'type' => 'integer' ),
					'pages' => array( 'type' => 'integer' ),
					'items' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
				),
			),
			'execute_callback'    => array( __CLASS__, 'search_strings' ),
			// The same data the public table shows to everyone.
			'permission_callback' => '__return_true',
			'meta'                => self::meta( true ),
		);
	}

	/**
	 * Ability: List projects.
	 *
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	protected static function ability_list_projects() {
		return array(
			'label'               => __( 'List projects', 'translation-lookup' ),
			'description'         => __( 'Lists the projects kept in sync (from the settings page and from blocks), the catalogs downloaded for each (the project and its sub-projects) with their string counts and dates, and the addresses allowed.', 'translation-lookup' ),
			'category'            => self::CATEGORY,
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'projects'      => array(
						'type'  => 'array',
						'items' => self::project_schema(),
					),
					'catalogs'      => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
					'allowed_hosts' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
			),
			'execute_callback'    => array( __CLASS__, 'list_projects' ),
			'permission_callback' => array( __CLASS__, 'can_edit' ),
			'meta'                => self::meta( true ),
		);
	}

	/**
	 * Ability: Find projects.
	 *
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	protected static function ability_find_projects() {
		return array(
			'label'               => __( 'Find projects', 'translation-lookup' ),
			'description'         => __( 'Searches an install of a translation platform for projects by name or path. On translate.wordpress.org it also searches the plugin and theme directories by name, slug or author (WordPress.org username). Results already on this site say so, with their language.', 'translation-lookup' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'query' => array(
						'type'      => 'string',
						'minLength' => 2,
						'maxLength' => 100,
					),
				) + self::install_properties(),
				'required'             => array( 'query' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'results' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
					'errors'  => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
			),
			'execute_callback'    => array( __CLASS__, 'find_projects' ),
			'permission_callback' => array( __CLASS__, 'can_edit' ),
			'meta'                => self::meta( true ),
		);
	}

	/**
	 * Ability: List the languages of a project.
	 *
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	protected static function ability_list_languages() {
		return array(
			'label'               => __( 'List the languages of a project', 'translation-lookup' ),
			'description'         => __( 'Lists the languages of a project: name, locale, options (on GlotPress, the translation set) and percent translated. The locale and options are what add-project needs.', 'translation-lookup' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'path' => array(
						'type'        => 'string',
						'description' => __( 'Project path, such as wp/dev or wp-plugins/akismet.', 'translation-lookup' ),
					),
				) + self::install_properties(),
				'required'             => array( 'path' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'locale'    => array( 'type' => 'string' ),
						'options'   => array( 'type' => 'object' ),
						'name'      => array( 'type' => 'string' ),
						'wp_locale' => array( 'type' => 'string' ),
						'percent'   => array( 'type' => 'integer' ),
					),
				),
			),
			'execute_callback'    => array( __CLASS__, 'list_languages' ),
			'permission_callback' => array( __CLASS__, 'can_edit' ),
			'meta'                => self::meta( true ),
		);
	}

	/**
	 * Ability: Add a project.
	 *
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	protected static function ability_add_project() {
		return array(
			'label'               => __( 'Add a project', 'translation-lookup' ),
			'description'         => __( 'Adds a project in one language to the settings page. Its strings are downloaded in the background shortly after, or now with the sync ability. Fails if the same project, language and sub-project choice is already there.', 'translation-lookup' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'path'        => array(
						'type'        => 'string',
						'description' => __( 'Project path, such as wp/dev or wp-plugins/akismet/stable.', 'translation-lookup' ),
					),
					'locale'      => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9_-]+$',
						'description' => __( 'Locale on the platform, such as pt or pt-br.', 'translation-lookup' ),
					),
					'options'     => array(
						'type'        => 'object',
						'default'     => array(),
						'description' => __( 'The platform\'s other options, as list-languages gives them. On GlotPress: { "set": "default" }, or another translation set slug such as ao90.', 'translation-lookup' ),
					),
					'label'       => array(
						'type'        => 'string',
						'description' => __( 'Name in the settings page and the block editor. Visitors see the project name from the platform.', 'translation-lookup' ),
					),
					'subprojects' => array(
						'type'        => 'boolean',
						'default'     => true,
						'description' => __( 'Also download every sub-project.', 'translation-lookup' ),
					),
				) + self::install_properties(),
				'required'             => array( 'path', 'locale' ),
				'additionalProperties' => false,
			),
			'output_schema'       => self::project_schema(),
			'execute_callback'    => array( __CLASS__, 'add_project' ),
			'permission_callback' => array( __CLASS__, 'can_manage' ),
			'meta'                => self::meta( false, false, false ),
		);
	}

	/**
	 * Ability: Remove a project.
	 *
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	protected static function ability_remove_project() {
		return array(
			'label'               => __( 'Remove a project', 'translation-lookup' ),
			'description'         => __( 'Removes a settings page project and its downloaded strings. Blocks that still show it keep it as a block project. Projects added by blocks go away with the last block that uses them and cannot be removed here.', 'translation-lookup' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'id' => array(
						'type'        => 'string',
						'description' => __( 'Project id (see list-projects).', 'translation-lookup' ),
					),
				),
				'required'             => array( 'id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'removed' => array( 'type' => 'string' ),
				),
			),
			'execute_callback'    => array( __CLASS__, 'remove_project' ),
			'permission_callback' => array( __CLASS__, 'can_manage' ),
			'meta'                => self::meta( false, true, true ),
		);
	}

	/**
	 * Ability: Sync now.
	 *
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	protected static function ability_sync() {
		return array(
			'label'               => __( 'Sync now', 'translation-lookup' ),
			'description'         => __( 'Downloads, now, the strings of every project that changed on its platform since the last download (or of all with force). It can take a minute or more. Returns the log of the run.', 'translation-lookup' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'force' => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => __( 'Download every project again, even unchanged ones.', 'translation-lookup' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => self::log_schema(),
			'execute_callback'    => array( __CLASS__, 'sync' ),
			'permission_callback' => array( __CLASS__, 'can_manage' ),
			'meta'                => self::meta( false, false, true ),
		);
	}

	/**
	 * Ability: Get the sync status.
	 *
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	protected static function ability_get_sync_status() {
		return array(
			'label'               => __( 'Get the sync status', 'translation-lookup' ),
			'description'         => __( 'The log of the last sync, whether one is running and when the next automatic one is due.', 'translation-lookup' ),
			'category'            => self::CATEGORY,
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'running'   => array( 'type' => 'boolean' ),
					'next_run'  => array( 'type' => array( 'string', 'null' ) ),
					'frequency' => array(
						'type'        => 'string',
						'description' => 'hourly, twicedaily, daily, weekly or manual.',
					),
					'last_run'  => self::log_schema(),
				),
			),
			'execute_callback'    => array( __CLASS__, 'sync_status' ),
			'permission_callback' => array( __CLASS__, 'can_edit' ),
			'meta'                => self::meta( true ),
		);
	}

	/**
	 * Schema of a sync log.
	 *
	 * @return array
	 */
	protected static function log_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'time'      => array( 'type' => array( 'string', 'null' ) ),
				'completed' => array( 'type' => 'boolean' ),
				'messages'  => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'level'   => array( 'type' => 'string' ),
							'message' => array( 'type' => 'string' ),
						),
					),
				),
			),
		);
	}

	// Callbacks.

	/**
	 * Input as an array, with the schema's defaults.
	 *
	 * @param mixed $input    Input.
	 * @param array $defaults Defaults.
	 * @return array
	 */
	protected static function args( $input, array $defaults ) {
		return wp_parse_args( is_array( $input ) ? $input : array(), $defaults );
	}

	/**
	 * Searches the strings.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function search_strings( $input = array() ) {
		$args     = self::args(
			$input,
			array(
				'search'         => '',
				'scope'          => 'any',
				'with'           => array(),
				'case_sensitive' => false,
				'project'        => '',
				'catalog_id'     => 0,
				'orderby'        => '',
				'order'          => 'asc',
				'page'           => 1,
				'per_page'       => 20,
			)
		);
		$project  = sanitize_key( Translation_Lookup_Input::to_string( $args['project'] ) );
		$projects = '' !== $project ? array( $project ) : array();
		return Translation_Lookup_REST::query(
			array(
				'search'   => Translation_Lookup_REST::sanitize_search( $args['search'] ),
				'scope'    => Translation_Lookup_REST::sanitize_scope( $args['scope'] ),
				'with'     => Translation_Lookup_REST::sanitize_with( $args['with'] ),
				'case'     => (bool) $args['case_sensitive'],
				'orderby'  => in_array( $args['orderby'], Translation_Lookup_REST::SORTS, true ) ? $args['orderby'] : '',
				'order'    => 'desc' === $args['order'] ? 'desc' : 'asc',
				'catalog'  => (int) Translation_Lookup_Input::to_string( $args['catalog_id'] ),
				'projects' => $projects,
				'page'     => (int) Translation_Lookup_Input::to_string( $args['page'] ),
				'per_page' => (int) Translation_Lookup_Input::to_string( $args['per_page'] ),
			)
		);
	}

	/**
	 * Projects, catalogs and allowed addresses.
	 *
	 * @return array
	 */
	public static function list_projects() {
		$projects = array();
		foreach ( Translation_Lookup_Projects::get_all() as $id => $project ) {
			$projects[] = array(
				'id'          => (string) $id,
				'origin'      => isset( $project['origin'] ) ? $project['origin'] : 'manual',
				'label'       => $project['label'],
				'provider'    => $project['provider'],
				'base_url'    => $project['base_url'],
				'path'        => $project['path'],
				'locale'      => $project['locale'],
				'options'     => (object) $project['options'],
				'subprojects' => ! empty( $project['subprojects'] ),
				'used_in'     => array_map( 'intval', (array) ( $project['used_in'] ?? array() ) ),
			);
		}
		$catalogs = array();
		foreach ( Translation_Lookup_DB::get_catalogs() as $catalog ) {
			$catalogs[] = array(
				'id'            => (int) $catalog->id,
				'project_id'    => $catalog->project_id,
				'path'          => $catalog->path,
				'name'          => $catalog->name,
				'strings'       => (int) $catalog->string_count,
				'last_modified' => '' === (string) $catalog->last_modified || 0 === strpos( $catalog->last_modified, 'md5:' ) ? null : $catalog->last_modified,
				'synced_at'     => $catalog->synced_at ? mysql_to_rfc3339( $catalog->synced_at ) : null,
			);
		}
		return array(
			'projects'      => $projects,
			'catalogs'      => $catalogs,
			'allowed_hosts' => Translation_Lookup_Projects::allowed_hosts(),
		);
	}

	/**
	 * Calls one of the block editor's REST callbacks.
	 *
	 * @param callable $callback Callback.
	 * @param array    $params   Request parameters.
	 * @return array|WP_Error The response's data; an empty array when it is
	 *                        not an array.
	 */
	protected static function editor_request( $callback, array $params ) {
		$request = new WP_REST_Request( 'GET' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		$response = call_user_func( $callback, $request );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$data = $response instanceof WP_REST_Response ? $response->get_data() : $response;
		return is_array( $data ) ? $data : array();
	}

	/**
	 * The editor request parameters naming a provider and install.
	 *
	 * @param array $args Input.
	 * @return array { provider, base }
	 */
	protected static function install_params( array $args ) {
		return array(
			'provider' => Translation_Lookup_Input::to_string( $args['provider'] ?? '' ),
			'base'     => Translation_Lookup_Input::to_string( $args['base_url'] ?? '' ),
		);
	}

	/**
	 * Projects on a translation platform.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function find_projects( $input = array() ) {
		$args = self::args( $input, array( 'query' => '' ) );
		if ( mb_strlen( trim( Translation_Lookup_Input::to_string( $args['query'] ) ) ) < 2 ) {
			return new WP_Error( 'translation_lookup_query', __( 'Type at least two characters.', 'translation-lookup' ) );
		}
		return self::editor_request(
			array( 'Translation_Lookup_REST_Editor', 'search' ),
			self::install_params( $args ) + array( 'q' => $args['query'] )
		);
	}

	/**
	 * Languages of a project.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function list_languages( $input = array() ) {
		$args = self::args( $input, array( 'path' => '' ) );
		return self::editor_request(
			array( 'Translation_Lookup_REST_Editor', 'languages' ),
			self::install_params( $args ) + array( 'path' => $args['path'] )
		);
	}

	/**
	 * Adds a settings page project.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function add_project( $input = array() ) {
		$args    = self::args(
			$input,
			array(
				'label'       => '',
				'provider'    => '',
				'base_url'    => '',
				'path'        => '',
				'locale'      => '',
				'options'     => array(),
				'subprojects' => true,
			)
		);
		$project = Translation_Lookup_Projects::normalize( $args );
		if ( is_wp_error( $project ) ) {
			return $project;
		}
		unset( $project['include'] );

		$manual   = Translation_Lookup_Projects::get_manual();
		$existing = Translation_Lookup_Projects::find_id( $project );
		if ( null !== $existing && isset( $manual[ $existing ] ) ) {
			/* translators: %s: project id. */
			return new WP_Error( 'translation_lookup_exists', sprintf( __( 'This is already the project %s.', 'translation-lookup' ), $existing ) );
		}

		$before = array_keys( $manual );
		// The settings sanitizer gives the new row its id, as the settings page does.
		$clean = Translation_Lookup_Projects::sanitize( array_merge( $manual, array( $project ) ) );
		$new   = array_values( array_diff( array_keys( $clean ), $before ) );
		if ( ! $new ) {
			return new WP_Error( 'translation_lookup_invalid', __( 'The project could not be added.', 'translation-lookup' ) );
		}
		update_option( Translation_Lookup_Projects::OPTION, $clean );

		$id = $new[0];
		return array_merge(
			array(
				'id'      => $id,
				'origin'  => 'manual',
				'used_in' => array(),
			),
			$clean[ $id ],
			array( 'options' => (object) $clean[ $id ]['options'] )
		);
	}

	/**
	 * Removes a settings page project.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function remove_project( $input = array() ) {
		$args   = self::args( $input, array( 'id' => '' ) );
		$id     = sanitize_key( Translation_Lookup_Input::to_string( $args['id'] ) );
		$manual = Translation_Lookup_Projects::get_manual();
		if ( ! isset( $manual[ $id ] ) ) {
			$message = isset( Translation_Lookup_Projects::get_block()[ $id ] )
				? __( 'This project was added by a block: it goes away with the last block that uses it.', 'translation-lookup' )
				: __( 'There is no project with this id.', 'translation-lookup' );
			return new WP_Error( 'translation_lookup_project', $message );
		}
		unset( $manual[ $id ] );
		update_option( Translation_Lookup_Projects::OPTION, $manual );
		return array( 'removed' => $id );
	}

	/**
	 * A sync log, with an ISO date.
	 *
	 * @param array $log Log.
	 * @return array
	 * @phpstan-param Sync_Log $log
	 */
	protected static function format_log( array $log ) {
		return array(
			'time'      => $log['time'] ? gmdate( 'c', $log['time'] ) : null,
			'completed' => $log['completed'],
			'messages'  => $log['messages'],
		);
	}

	/**
	 * Runs a sync.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function sync( $input = array() ) {
		$args = self::args( $input, array( 'force' => false ) );
		return self::format_log( Translation_Lookup_Sync::run( (bool) $args['force'] ) );
	}

	/**
	 * The sync status.
	 *
	 * @return array
	 */
	public static function sync_status() {
		$next = wp_next_scheduled( Translation_Lookup_Sync::HOOK );
		return array(
			'running'   => (bool) get_transient( Translation_Lookup_Sync::LOCK ),
			'next_run'  => $next ? gmdate( 'c', $next ) : null,
			'frequency' => Translation_Lookup_Sync::frequency(),
			'last_run'  => self::format_log( Translation_Lookup_Sync::get_log() ),
		);
	}
}
