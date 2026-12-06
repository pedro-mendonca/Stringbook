<?php
/**
 * REST endpoints used by the block editor and the settings page to find and
 * pick projects.
 *
 * @package Translation_Lookup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Editor-only endpoints (users who can edit posts):
 *
 * - GET editor/projects   Projects already on the site, with their catalogs.
 * - GET editor/search     Projects on an install matching a search, those
 *                         already on the site first.
 * - GET editor/languages  Languages of a project.
 * - GET editor/tree       A project's sub-projects that have a language.
 *
 * Each takes the provider (default: GlotPress) and the install's address
 * (default: the provider's best-known one); the provider does the work.
 *
 * @phpstan-import-type Project from Translation_Lookup_Projects
 * @phpstan-import-type Catalog_Info from Translation_Lookup_Provider
 */
class Translation_Lookup_REST_Editor {

	/**
	 * How long the sub-project trees are cached.
	 */
	const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Most search results returned.
	 */
	const MAX_RESULTS = 25;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		$permission = function () {
			return current_user_can( 'edit_posts' );
		};
		$install    = array(
			'provider' => array(
				'type'    => 'string',
				'default' => '',
			),
			'base'     => array(
				'type'    => 'string',
				'default' => '',
			),
		);
		$path       = array(
			'type'     => 'string',
			'required' => true,
		);

		register_rest_route(
			Translation_Lookup_REST::NAMESPACE_V1,
			'/editor/projects',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_projects' ),
				'permission_callback' => $permission,
			)
		);
		register_rest_route(
			Translation_Lookup_REST::NAMESPACE_V1,
			'/editor/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'search' ),
				'permission_callback' => $permission,
				'args'                => $install + array(
					'q' => array(
						'type'      => 'string',
						'required'  => true,
						'minLength' => 2,
						'maxLength' => 100,
					),
				),
			)
		);
		register_rest_route(
			Translation_Lookup_REST::NAMESPACE_V1,
			'/editor/languages',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'languages' ),
				'permission_callback' => $permission,
				'args'                => $install + array( 'path' => $path ),
			)
		);
		register_rest_route(
			Translation_Lookup_REST::NAMESPACE_V1,
			'/editor/tree',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'tree' ),
				'permission_callback' => $permission,
				'args'                => $install + array(
					'path'    => $path,
					'locale'  => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[a-z0-9_-]+$',
					),
					'options' => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);
	}

	// Endpoints.

	/**
	 * Projects on the site with their catalogs, whether the user may add new
	 * projects, the addresses allowed and the providers.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_projects() {
		$catalogs = array();
		foreach ( Translation_Lookup_DB::get_catalogs() as $catalog ) {
			$catalogs[ $catalog->project_id ][] = array(
				'path'    => $catalog->path,
				'name'    => $catalog->name,
				'strings' => (int) $catalog->string_count,
				'percent' => Translation_Lookup_Block::percent_translated( array( $catalog ) ),
			);
		}

		$projects = array();
		foreach ( Translation_Lookup_Projects::get_all() as $id => $project ) {
			$list       = isset( $catalogs[ $id ] ) ? $catalogs[ $id ] : array();
			$projects[] = array(
				'id'          => $id,
				'origin'      => $project['origin'] ?? 'manual',
				'label'       => $project['label'],
				'provider'    => $project['provider'],
				'base_url'    => $project['base_url'],
				'path'        => $project['path'],
				'locale'      => $project['locale'],
				'options'     => (object) $project['options'],
				'subprojects' => (bool) $project['subprojects'],
				'strings'     => array_sum( wp_list_pluck( $list, 'strings' ) ),
				'catalogs'    => $list,
			);
		}

		return rest_ensure_response(
			array(
				'canAdd'     => Translation_Lookup_Block_Projects::current_user_can_add(),
				'hosts'      => Translation_Lookup_Projects::allowed_hosts(),
				'providers'  => self::providers(),
				'siteLocale' => get_locale(),
				'projects'   => $projects,
			)
		);
	}

	/**
	 * The providers, for the editor and the settings page.
	 *
	 * @return array[] { id, name, baseUrl, options: { name: { label, default, pattern } } }
	 */
	public static function providers() {
		$list = array();
		foreach ( Translation_Lookup_Provider::providers() as $id => $class_name ) {
			$list[] = array(
				'id'      => $id,
				'name'    => $class_name::name(),
				'baseUrl' => $class_name::default_base_url(),
				'options' => (object) $class_name::option_fields(),
			);
		}
		return $list;
	}

	/**
	 * Projects matching a search on one install: those already on the site
	 * first, then what the provider finds.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function search( WP_REST_Request $request ) {
		$provider = self::provider( $request );
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		$query = trim( sanitize_text_field( Translation_Lookup_Input::to_string( $request['q'] ) ) );
		$local = self::search_local( $provider, $query );
		$found = $provider->search( $query );

		// A project already on the site with its sub-projects is offered once, as local.
		$results = $found['results'];
		foreach ( $local as $item ) {
			if ( $item['subprojects'] ) {
				unset( $results[ $item['path'] ] );
			}
		}

		return rest_ensure_response(
			array(
				'results' => array_slice( array_merge( $local, array_values( $results ) ), 0, self::MAX_RESULTS ),
				'errors'  => array_values( array_unique( $found['errors'] ) ),
			)
		);
	}

	/**
	 * Projects on the site already that match: one result per project, with
	 * its language.
	 *
	 * @param Translation_Lookup_Provider $provider Provider and install searched.
	 * @param string                      $query    Search.
	 * @return array[]
	 * @phpstan-return list<array{path: string, name: string, type: string, local: string, locale: string, options: object, subprojects: bool}>
	 */
	protected static function search_local( Translation_Lookup_Provider $provider, $query ) {
		$local = array();
		foreach ( Translation_Lookup_Projects::get_all() as $id => $project ) {
			if ( ! $provider->is_install_of( $project ) || ! ( Translation_Lookup_Provider::matches( $project['label'], $query ) || Translation_Lookup_Provider::matches( $project['path'], $query ) ) ) {
				continue;
			}
			$local[] = array(
				'path'        => $project['path'],
				'name'        => $project['label'],
				'type'        => $provider->type_of( $project['path'] ),
				'local'       => (string) $id,
				'locale'      => $project['locale'],
				'options'     => (object) $project['options'],
				'subprojects' => (bool) $project['subprojects'],
			);
		}
		return $local;
	}

	/**
	 * Languages of a project.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function languages( WP_REST_Request $request ) {
		$provider = self::provider( $request );
		$path     = self::check_path( $request['path'] );
		if ( is_wp_error( $provider ) || is_wp_error( $path ) ) {
			return is_wp_error( $provider ) ? $provider : $path;
		}
		$languages = $provider->languages( $path );
		return is_wp_error( $languages ) ? $languages : rest_ensure_response( $languages );
	}

	/**
	 * A project and its sub-projects, at any depth, that have the language.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function tree( WP_REST_Request $request ) {
		$path    = self::check_path( $request['path'] );
		$project = is_wp_error( $path ) ? $path : self::request_project( $request, $path );
		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$cache_key = 'translation_lookup_tree_' . md5( (string) wp_json_encode( $project ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return rest_ensure_response( $cached );
		}

		$provider = Translation_Lookup_Projects::provider( $project );
		$catalogs = is_wp_error( $provider ) ? $provider : $provider->resolve_catalogs();
		if ( is_wp_error( $catalogs ) ) {
			return new WP_Error( $catalogs->get_error_code(), $catalogs->get_error_message(), array( 'status' => 404 ) );
		}
		$result = array_map( array( __CLASS__, 'tree_item' ), $catalogs );

		set_transient( $cache_key, $result, self::CACHE_TTL );
		return rest_ensure_response( $result );
	}

	/**
	 * One sub-project of the tree.
	 *
	 * @param array $catalog Catalog from resolve_catalogs().
	 * @return array { path, name, percent }
	 * @phpstan-param Catalog_Info $catalog
	 */
	public static function tree_item( array $catalog ) {
		return array(
			'path'    => $catalog['path'],
			'name'    => '' !== $catalog['name'] ? html_entity_decode( $catalog['name'], ENT_QUOTES, 'UTF-8' ) : $catalog['path'],
			'percent' => Translation_Lookup_Block::percent_translated(
				array(
					(object) array(
						'translated_count' => $catalog['translated_count'],
						'total_count'      => $catalog['total_count'],
					),
				)
			),
		);
	}

	// Helpers.

	/**
	 * The provider a request names, on an allowed install.
	 *
	 * @param WP_REST_Request $request Request with provider and base.
	 * @return Translation_Lookup_Provider|WP_Error
	 */
	protected static function provider( WP_REST_Request $request ) {
		$project = self::request_project( $request, '' );
		return is_wp_error( $project ) ? $project : Translation_Lookup_Projects::provider( $project );
	}

	/**
	 * The project a request describes, cleaned and on an allowed install.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $path    Project path, '' for the searches.
	 * @return array|WP_Error
	 * @phpstan-return Project|WP_Error
	 */
	protected static function request_project( WP_REST_Request $request, $path ) {
		$project = Translation_Lookup_Projects::clean(
			array(
				'provider'    => Translation_Lookup_Input::to_string( $request['provider'] ),
				'base_url'    => Translation_Lookup_Input::to_string( $request['base'] ),
				// clean() needs a path; the searches have none.
				'path'        => '' !== $path ? $path : '-',
				'locale'      => Translation_Lookup_Input::to_string( $request['locale'] ),
				'options'     => is_array( $request['options'] ) ? $request['options'] : array(),
				'subprojects' => true,
			)
		);
		if ( null === $project ) {
			return new WP_Error( 'translation_lookup_provider', __( 'Unknown translation platform.', 'translation-lookup' ), array( 'status' => 400 ) );
		}
		if ( ! Translation_Lookup_Projects::is_allowed_url( $project['base_url'] ) ) {
			return new WP_Error( 'translation_lookup_host', __( 'This address is not allowed. An administrator can add it in Settings › Translation Lookup › Advanced.', 'translation-lookup' ), array( 'status' => 400 ) );
		}
		$project['path'] = $path;
		return $project;
	}

	/**
	 * Validates a project path.
	 *
	 * @param mixed $path Path.
	 * @return string|WP_Error
	 */
	protected static function check_path( $path ) {
		$path = strtolower( trim( Translation_Lookup_Input::to_string( $path ), '/ ' ) );
		if ( ! Translation_Lookup_Projects::is_valid_path( $path ) ) {
			return new WP_Error( 'translation_lookup_path', __( 'Invalid project path.', 'translation-lookup' ), array( 'status' => 400 ) );
		}
		return $path;
	}
}
