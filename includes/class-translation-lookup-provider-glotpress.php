<?php
/**
 * GlotPress, the platform of translate.wordpress.org.
 *
 * @package Translation_Lookup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads any GlotPress install through two things every GlotPress has: the
 * JSON API under /api/projects/ and the export-translations endpoint of a
 * translation set. On translate.wordpress.org, the editor's searches also
 * use the WordPress.org plugin and theme directories.
 *
 * A project is a GlotPress project, optionally with its sub-projects, in one
 * locale and translation set (the "set" option). Each project or sub-project
 * that has that translation set is a catalog.
 *
 * The Api_* types below document the fields read from the answers, and only
 * those: GlotPress sends more. They are not checked: another install or
 * version may answer differently, so the code checks every field it reads
 * (parse_level(), catalog_row(), directory_items()...). The fixtures in
 * tests/phpunit/integration/data are real examples.
 *
 * @phpstan-import-type Project from Translation_Lookup_Projects
 * @phpstan-import-type Catalog_Info from Translation_Lookup_Provider
 * @phpstan-import-type Language from Translation_Lookup_Provider
 * @phpstan-import-type Search_Result from Translation_Lookup_Provider
 * @phpstan-type Api_Project array{name?: string, path?: string, active?: bool|int, sub_projects?: list<Api_Sub_Project>, translation_sets?: list<Api_Set>}
 * @phpstan-type Api_Sub_Project array{name?: string, path?: string, active?: bool|int}
 * @phpstan-type Api_Set array{name?: string, slug?: string, locale?: string, wp_locale?: string, last_modified?: string, current_count?: int, all_count?: int, percent_translated?: int}
 * @phpstan-type Api_Directory array{plugins?: list<Api_Directory_Item>, themes?: list<Api_Directory_Item>}
 * @phpstan-type Api_Directory_Item array{slug?: string, name?: string}
 * @phpstan-type GP_Sub array{path: string, name: string}
 * @phpstan-type GP_Set array{locale: string, slug: string, name: string, wp_locale: string, percent: int}
 * @phpstan-type GP_Level array{sub_projects: list<GP_Sub>, sets: list<GP_Set>}
 * @phpstan-type Dir_Item array{slug: string, name: string}
 */
class Translation_Lookup_Provider_GlotPress extends Translation_Lookup_Provider {

	const ID = 'glotpress';

	/**
	 * Most catalogs one project may expand to, so a wrong path (such as
	 * "wp-plugins" with sub-projects) cannot walk the whole directory.
	 */
	const MAX_PROJECTS = 50;

	/**
	 * Largest GlotPress API response read when browsing. The list of every
	 * plugin on translate.wordpress.org is about 40 MB.
	 */
	const MAX_RESPONSE = 2097152;

	/**
	 * How long GlotPress and directory answers are cached.
	 */
	const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Name of the platform.
	 *
	 * @return string
	 */
	public static function name() {
		return 'GlotPress';
	}

	/**
	 * Base URL of a new project.
	 *
	 * @return string
	 */
	public static function default_base_url() {
		return 'https://translate.wordpress.org';
	}

	/**
	 * What GlotPress calls a catalog.
	 *
	 * @return string
	 */
	public static function catalog_label() {
		return __( 'GlotPress project', 'translation-lookup' );
	}

	/**
	 * The translation set: default, formal, ao90...
	 *
	 * @return array[]
	 */
	public static function option_fields() {
		return array(
			'set' => array(
				'label'   => __( 'Set', 'translation-lookup' ),
				'default' => 'default',
				'pattern' => '^[a-z0-9_-]+$',
			),
		);
	}

	/**
	 * Why the options are not valid.
	 *
	 * @param array $options Options.
	 * @return string
	 * @phpstan-param array<string> $options
	 */
	public static function validate_options( array $options ) {
		return '' !== parent::validate_options( $options ) ? __( 'invalid translation set slug.', 'translation-lookup' ) : '';
	}

	/**
	 * Whether a base URL is translate.wordpress.org.
	 *
	 * @param string $base Base URL.
	 * @return bool
	 */
	public static function is_wporg( $base ) {
		return 'translate.wordpress.org' === wp_parse_url( $base, PHP_URL_HOST );
	}

	/**
	 * Kind of project, from translate.wordpress.org's conventions.
	 *
	 * @param string $path Path.
	 * @return string plugin, theme, core or other.
	 */
	public static function path_type( $path ) {
		if ( 0 === strpos( $path, 'wp-plugins/' ) ) {
			return 'plugin';
		}
		if ( 0 === strpos( $path, 'wp-themes/' ) ) {
			return 'theme';
		}
		return 'wp' === $path || 0 === strpos( $path, 'wp/' ) ? 'core' : 'other';
	}

	/**
	 * Kind of project.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public function type_of( $path ) {
		return self::is_wporg( $this->project['base_url'] ) ? self::path_type( $path ) : 'other';
	}

	/**
	 * The project's translation set.
	 *
	 * @return string
	 */
	protected function set() {
		return $this->project['options']['set'] ?? 'default';
	}

	// Links.

	/**
	 * A catalog's translations: the translation set page of the project.
	 *
	 * @param string $path Project path.
	 * @return string
	 */
	public function catalog_url( $path ) {
		return $this->project['base_url'] . '/projects/' . $path . '/' . $this->project['locale'] . '/' . $this->set() . '/';
	}

	/**
	 * Where the block's title links to.
	 *
	 * On translate.wordpress.org, the project in the locale's own section
	 * (/locale/pt/default/wp/dev/), which lists the sub-projects with their
	 * progress. Elsewhere, the translations in the block's language when the
	 * project has its own (a catalog), or else the project page, which lists
	 * its sub-projects (a plugin's root, for instance).
	 *
	 * @param bool $has_root Whether the project's own path is a catalog.
	 * @return string
	 */
	public function title_url( $has_root ) {
		$project = $this->project;
		if ( self::is_wporg( $project['base_url'] ) ) {
			return $project['base_url'] . '/locale/' . $project['locale'] . '/' . $this->set() . '/' . $project['path'] . '/';
		}
		return $has_root ? $this->catalog_url( $project['path'] ) : $project['base_url'] . '/projects/' . $project['path'] . '/';
	}

	/**
	 * A string on GlotPress: a search for its exact text among the originals
	 * of the catalog's translation set.
	 *
	 * @param string $path     Catalog path.
	 * @param string $singular Original text.
	 * @return string
	 */
	public function string_url( $path, $singular ) {
		return add_query_arg(
			array(
				'filters[term]'       => rawurlencode( $singular ),
				'filters[term_scope]' => 'scope_originals',
			),
			$this->catalog_url( $path )
		);
	}

	// The block editor's searches.

	/**
	 * Projects matching a search. GlotPress has no search, so on
	 * translate.wordpress.org plugins and themes are found through the
	 * WordPress.org directory, and core and the other top-level projects by
	 * name; on any other install, the first two levels of the tree are
	 * searched by name.
	 *
	 * @param string $query Search.
	 * @return array { results, errors }
	 * @phpstan-return array{results: array<string, Search_Result>, errors: list<string>}
	 */
	public function search( $query ) {
		$base    = $this->project['base_url'];
		$results = self::search_tree( $base, $query );
		$errors  = array();
		if ( self::is_wporg( $base ) ) {
			$directory = self::search_wporg( $query );
			$results  += $directory['results'];
			$errors    = $directory['errors'];
		}
		return array(
			'results' => $results,
			'errors'  => $errors,
		);
	}

	/**
	 * Languages of a project: its own translation sets, or those of its first
	 * sub-project when it has none (a plugin's root, whose versions are
	 * sub-projects).
	 *
	 * @param string $path Project path.
	 * @return array[]|WP_Error
	 * @phpstan-return list<Language>|WP_Error
	 */
	public function languages( $path ) {
		$base  = $this->project['base_url'];
		$level = self::fetch_level( $base, $path );
		if ( is_wp_error( $level ) ) {
			return $level;
		}
		$sets = $level['sets'];
		if ( ! $sets && $level['sub_projects'] ) {
			$first = self::fetch_level( $base, $level['sub_projects'][0]['path'] );
			$sets  = is_wp_error( $first ) ? array() : $first['sets'];
		}
		return array_map(
			/**
			 * One language from a translation set.
			 *
			 * @param array $set Translation set.
			 * @return array
			 * @phpstan-param GP_Set $set
			 * @phpstan-return Language
			 */
			function ( $set ) {
				return array(
					'locale'    => $set['locale'],
					'options'   => array( 'set' => $set['slug'] ),
					'name'      => $set['name'],
					'wp_locale' => $set['wp_locale'],
					'percent'   => $set['percent'],
				);
			},
			$sets
		);
	}

	// Downloading.

	/**
	 * Lists the catalogs of the project: its own path and, with sub-projects,
	 * every active sub-project, each with its state in the translation set.
	 *
	 * @return array[]|WP_Error List of { path, name, last_modified, language,
	 *                          wp_locale, translated_count, total_count }
	 *                          where last_modified is '' when the API did not
	 *                          say, and the counts are 0.
	 * @phpstan-return list<Catalog_Info>|WP_Error
	 */
	public function resolve_catalogs() {
		$queue    = array( $this->project['path'] );
		$names    = array();
		$catalogs = array();
		$seen     = array();

		$visited = 0;
		while ( $queue && $visited < self::MAX_PROJECTS ) {
			$path          = array_shift( $queue );
			$seen[ $path ] = true;
			++$visited;
			$data = $this->get_json( '/api/projects/' . $path . '/' );

			if ( is_wp_error( $data ) ) {
				if ( $path === $this->project['path'] ) {
					// No usable API: still try the export of the path itself.
					return array( self::catalog_row( $path, '', array() ) );
				}
				continue;
			}

			$set = $this->find_set( $data['translation_sets'] ?? array() );
			if ( $set ) {
				$catalogs[] = self::catalog_row( $path, $names[ $path ] ?? '', $set );
			}

			if ( $this->project['subprojects'] && ! empty( $data['sub_projects'] ) ) {
				$subs  = self::sub_project_names( $data['sub_projects'], $seen );
				$names = $subs + $names;
				$queue = array_merge( $queue, array_map( 'strval', array_keys( $subs ) ) );
			}
		}

		if ( ! $catalogs ) {
			return new WP_Error(
				'translation_lookup_no_catalogs',
				sprintf(
					/* translators: 1: locale, 2: translation set slug, 3: project path. */
					__( 'No translation set %1$s/%2$s found in %3$s.', 'translation-lookup' ),
					$this->project['locale'],
					$this->set(),
					$this->project['path']
				)
			);
		}
		return $catalogs;
	}

	/**
	 * Downloads a catalog's current translations as a PO file.
	 *
	 * @param string $path Project path.
	 * @return string|WP_Error Path of a temporary file the caller must delete.
	 */
	public function download_po( $path ) {
		$url = $this->catalog_url( $path ) . 'export-translations/?format=po';
		require_once ABSPATH . 'wp-admin/includes/file.php'; // wp_tempnam() outside wp-admin, as in cron.
		$file = wp_tempnam( 'translation-lookup' );

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'    => 120,
				'stream'     => true,
				'filename'   => $file,
				'user-agent' => self::user_agent(),
			)
		);
		if ( is_wp_error( $response ) ) {
			wp_delete_file( $file );
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			wp_delete_file( $file );
			/* translators: 1: HTTP status code, 2: URL. */
			return new WP_Error( 'translation_lookup_http', sprintf( __( 'HTTP %1$d for %2$s', 'translation-lookup' ), $code, $url ) );
		}
		return $file;
	}

	/**
	 * A catalog: a GlotPress project with its state in the translation set.
	 *
	 * @param string $path Project path.
	 * @param string $name Project name, '' when unknown.
	 * @param array  $set  Translation set from the API (Api_Set), empty when unknown.
	 * @return array { path, name, last_modified, language, wp_locale,
	 *               translated_count, total_count }
	 * @phpstan-param array<mixed> $set
	 * @phpstan-return Catalog_Info
	 */
	public static function catalog_row( $path, $name, array $set ) {
		$text  = function ( string $key, int $length ) use ( $set ) {
			return isset( $set[ $key ] ) && is_string( $set[ $key ] ) ? (string) substr( $set[ $key ], 0, $length ) : '';
		};
		$count = function ( string $key ) use ( $set ) {
			return max( 0, (int) Translation_Lookup_Input::to_string( $set[ $key ] ?? 0 ) );
		};
		return array(
			'path'             => $path,
			'name'             => $name,
			'last_modified'    => $text( 'last_modified', 64 ),
			'language'         => $text( 'name', 255 ),
			'wp_locale'        => $text( 'wp_locale', 32 ),
			'translated_count' => $count( 'current_count' ),
			'total_count'      => $count( 'all_count' ),
		);
	}

	/**
	 * Active sub-projects not seen yet, with their names.
	 *
	 * @param mixed $subs Sub-projects from the API (Api_Sub_Project list).
	 * @param array $seen Paths already visited, as keys.
	 * @return array Names keyed by path.
	 * @phpstan-param array<string, true> $seen
	 * @phpstan-return array<string, string>
	 */
	public static function sub_project_names( $subs, array $seen ) {
		$names = array();
		foreach ( is_array( $subs ) ? $subs : array() as $sub ) {
			$path = is_array( $sub ) ? Translation_Lookup_Input::to_string( $sub['path'] ?? '' ) : '';
			if ( '' === $path || ( isset( $sub['active'] ) && ! $sub['active'] ) || isset( $seen[ $path ] ) ) {
				continue;
			}
			$names[ $path ] = Translation_Lookup_Input::to_string( $sub['name'] ?? '' );
		}
		return $names;
	}

	/**
	 * Picks the project's locale and set from a GlotPress project's translation sets.
	 *
	 * @param mixed $sets Translation sets from the API (Api_Set list).
	 * @return array|null
	 * @phpstan-return array<mixed>|null
	 */
	protected function find_set( $sets ) {
		foreach ( is_array( $sets ) ? $sets : array() as $set ) {
			if ( is_array( $set ) && isset( $set['locale'], $set['slug'] ) && $set['locale'] === $this->project['locale'] && $set['slug'] === $this->set() ) {
				return $set;
			}
		}
		return null;
	}

	/**
	 * Fetches and decodes a JSON API URL.
	 *
	 * @param string $endpoint Path after the base URL.
	 * @return array|WP_Error
	 * @phpstan-return array<mixed>|WP_Error
	 */
	protected function get_json( $endpoint ) {
		$url      = $this->project['base_url'] . $endpoint;
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 30,
				'headers'             => array( 'Accept' => 'application/json' ),
				'user-agent'          => self::user_agent(),
				// Project lists such as every plugin on translate.wordpress.org
				// (about 40 MB) are cut off here and then fail to decode.
				'limit_response_size' => 4194304,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			/* translators: 1: HTTP status code, 2: URL. */
			return new WP_Error( 'translation_lookup_http', sprintf( __( 'HTTP %1$d for %2$s', 'translation-lookup' ), $code, $url ) );
		}
		return $data;
	}

	/**
	 * Projects of the first two levels of the GlotPress tree, matched by name
	 * or path. On translate.wordpress.org plugins and themes are left to
	 * search_wporg().
	 *
	 * @param string $base  GlotPress URL.
	 * @param string $query Search.
	 * @return array[] Results keyed by path.
	 * @phpstan-return array<string, Search_Result>
	 */
	protected static function search_tree( $base, $query ) {
		$results = array();
		foreach ( self::tree_candidates( $base ) as $candidate ) {
			if ( ! isset( $results[ $candidate['path'] ] ) && ( self::matches( $candidate['name'], $query ) || self::matches( $candidate['path'], $query ) ) ) {
				$results[ $candidate['path'] ] = array(
					'path'  => $candidate['path'],
					'name'  => $candidate['name'],
					'type'  => self::path_type( $candidate['path'] ),
					'local' => '',
				);
			}
		}
		return $results;
	}

	/**
	 * The top-level projects of a GlotPress install and their children.
	 *
	 * @param string $base GlotPress URL.
	 * @return array[] { path, name }.
	 * @phpstan-return list<GP_Sub>
	 */
	protected static function tree_candidates( $base ) {
		$roots = self::fetch_level( $base, '' );
		if ( is_wp_error( $roots ) ) {
			return array();
		}
		$skip       = self::is_wporg( $base ) ? array( 'wp-plugins', 'wp-themes', 'disabled', 'waiting' ) : array();
		$candidates = array();
		foreach ( array_slice( $roots['sub_projects'], 0, 30 ) as $root ) {
			if ( in_array( $root['path'], $skip, true ) ) {
				continue;
			}
			$candidates[] = $root;
			$level        = self::fetch_level( $base, $root['path'] );
			foreach ( is_wp_error( $level ) ? array() : $level['sub_projects'] as $sub ) {
				$candidates[] = array(
					'path' => $sub['path'],
					'name' => $root['name'] . ' › ' . $sub['name'],
				);
			}
		}
		return $candidates;
	}

	/**
	 * Plugins and themes on translate.wordpress.org, from the WordPress.org
	 * directory: an exact slug first, then the directory search (name, tags,
	 * and for plugins the author), then the author's own list.
	 *
	 * @param string $query Search.
	 * @return array results (keyed by path) and errors (messages).
	 * @phpstan-return array{results: array<string, Search_Result>, errors: list<string>}
	 */
	protected static function search_wporg( $query ) {
		$searches = array( array( 'search', $query ) );
		$slug     = sanitize_title( $query );
		if ( '' !== $slug ) {
			array_unshift( $searches, array( 'slug', $slug ) );
		}
		if ( preg_match( '/^[A-Za-z0-9._@-]+$/', $query ) ) {
			$searches[] = array( 'author', strtolower( $query ) );
		}
		$results = array();
		$errors  = array();
		foreach ( $searches as $search ) {
			foreach ( array( 'plugin', 'theme' ) as $type ) {
				$found = self::search_directory( $type, $search[1], $search[0] );
				if ( is_wp_error( $found ) ) {
					$errors[] = $found->get_error_message();
					continue;
				}
				foreach ( $found as $item ) {
					$path             = ( 'plugin' === $type ? 'wp-plugins/' : 'wp-themes/' ) . $item['slug'];
					$results[ $path ] = isset( $results[ $path ] ) ? $results[ $path ] : array(
						'path'  => $path,
						'name'  => $item['name'],
						'type'  => $type,
						'local' => '',
					);
				}
			}
		}
		return array(
			'results' => $results,
			'errors'  => $errors,
		);
	}

	/**
	 * One level of a GlotPress project tree, cached.
	 *
	 * @param string $base Base URL.
	 * @param string $path Path, '' for the root.
	 * @return array|WP_Error { sub_projects: [{path,name}], sets: [{locale,slug,name,wp_locale,percent}] }
	 * @phpstan-return GP_Level|WP_Error
	 */
	protected static function fetch_level( $base, $path ) {
		$cache_key = 'translation_lookup_gp_' . md5( $base . '|' . $path );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return self::cached_level( $cached );
		}

		$data = self::fetch_json( $base . '/api/projects/' . ( '' === $path ? '' : $path . '/' ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$result = self::parse_level( $data );

		set_transient( $cache_key, $result, self::CACHE_TTL );
		return $result;
	}

	/**
	 * A level read back from the cache, with the type of each field.
	 *
	 * @param array $cached Result of parse_level(), as stored.
	 * @return array
	 * @phpstan-param array<mixed> $cached
	 * @phpstan-return GP_Level
	 */
	public static function cached_level( array $cached ) {
		$level = array(
			'sub_projects' => array(),
			'sets'         => array(),
		);
		foreach ( is_array( $cached['sub_projects'] ?? null ) ? $cached['sub_projects'] : array() as $sub ) {
			if ( is_array( $sub ) ) {
				$level['sub_projects'][] = array(
					'path' => Translation_Lookup_Input::to_string( $sub['path'] ?? '' ),
					'name' => Translation_Lookup_Input::to_string( $sub['name'] ?? '' ),
				);
			}
		}
		foreach ( is_array( $cached['sets'] ?? null ) ? $cached['sets'] : array() as $set ) {
			if ( is_array( $set ) ) {
				$level['sets'][] = array(
					'locale'    => Translation_Lookup_Input::to_string( $set['locale'] ?? '' ),
					'slug'      => Translation_Lookup_Input::to_string( $set['slug'] ?? '' ),
					'name'      => Translation_Lookup_Input::to_string( $set['name'] ?? '' ),
					'wp_locale' => Translation_Lookup_Input::to_string( $set['wp_locale'] ?? '' ),
					'percent'   => (int) Translation_Lookup_Input::to_string( $set['percent'] ?? 0 ),
				);
			}
		}
		return $level;
	}

	/**
	 * Fetches a GlotPress API URL and decodes its JSON.
	 *
	 * @param string $url URL.
	 * @return array|WP_Error Decoded data.
	 * @phpstan-return array<mixed>|WP_Error
	 */
	protected static function fetch_json( $url ) {
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'headers'             => array( 'Accept' => 'application/json' ),
				'user-agent'          => self::user_agent(),
				'limit_response_size' => self::MAX_RESPONSE,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'translation_lookup_http', $response->get_error_message(), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			return new WP_Error( 'translation_lookup_not_found', __( 'Project not found.', 'translation-lookup' ), array( 'status' => 404 ) );
		}
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			return new WP_Error( 'translation_lookup_http', self::http_error_message( $code, strlen( $body ) ), array( 'status' => 502 ) );
		}
		return $data;
	}

	/**
	 * Message for a GlotPress answer that could not be used.
	 *
	 * @param int $code   HTTP status code.
	 * @param int $length Body length, in bytes.
	 * @return string
	 */
	public static function http_error_message( $code, $length ) {
		if ( $length >= self::MAX_RESPONSE ) {
			return __( 'This project has too many sub-projects to list.', 'translation-lookup' );
		}
		/* translators: %d: HTTP status code. */
		return sprintf( __( 'GlotPress answered with HTTP %d.', 'translation-lookup' ), $code );
	}

	/**
	 * Normalises one level of the GlotPress projects API.
	 *
	 * @param mixed $data Decoded API answer (Api_Project). The root answers
	 *                    with a plain list of projects (Api_Sub_Project).
	 * @return array { sub_projects: [{path,name}], sets: [{locale,slug,name,wp_locale,percent}] }
	 * @phpstan-return GP_Level
	 */
	public static function parse_level( $data ) {
		$data = is_array( $data ) ? $data : array();
		$subs = wp_is_numeric_array( $data ) ? $data : array();
		if ( isset( $data['sub_projects'] ) ) {
			$subs = $data['sub_projects'];
		}
		return array(
			'sub_projects' => self::parse_sub_projects( $subs ),
			'sets'         => self::parse_sets( $data['translation_sets'] ?? array() ),
		);
	}

	/**
	 * Active sub-projects with a path.
	 *
	 * @param mixed $subs Sub-projects, as the API gives them (Api_Sub_Project list).
	 * @return array[] List of { path, name }.
	 * @phpstan-return list<GP_Sub>
	 */
	public static function parse_sub_projects( $subs ) {
		$result = array();
		foreach ( is_array( $subs ) ? $subs : array() as $sub ) {
			$path = is_array( $sub ) ? Translation_Lookup_Input::to_string( $sub['path'] ?? '' ) : '';
			if ( '' === $path || ( isset( $sub['active'] ) && ! $sub['active'] ) ) {
				continue;
			}
			$name     = Translation_Lookup_Input::to_string( $sub['name'] ?? '' );
			$result[] = array(
				'path' => $path,
				'name' => html_entity_decode( '' !== $name ? $name : $path, ENT_QUOTES, 'UTF-8' ),
			);
		}
		return $result;
	}

	/**
	 * Translation sets with a locale and a slug, sorted by name.
	 *
	 * @param mixed $sets Translation sets, as the API gives them (Api_Set list).
	 * @return array[] List of { locale, slug, name, wp_locale, percent }.
	 * @phpstan-return list<GP_Set>
	 */
	public static function parse_sets( $sets ) {
		$result = array();
		foreach ( is_array( $sets ) ? $sets : array() as $set ) {
			if ( ! is_array( $set ) || empty( $set['locale'] ) || empty( $set['slug'] ) ) {
				continue;
			}
			$locale   = Translation_Lookup_Input::to_string( $set['locale'] );
			$result[] = array(
				'locale'    => $locale,
				'slug'      => Translation_Lookup_Input::to_string( $set['slug'] ),
				'name'      => Translation_Lookup_Input::to_string( $set['name'] ?? $locale ),
				'wp_locale' => Translation_Lookup_Input::to_string( $set['wp_locale'] ?? '' ),
				'percent'   => (int) Translation_Lookup_Input::to_string( $set['percent_translated'] ?? 0 ),
			);
		}
		usort(
			$result,
			function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);
		return $result;
	}

	/**
	 * Searches plugins or themes on WordPress.org, cached.
	 *
	 * @param string $type  plugin or theme.
	 * @param string $query Search.
	 * @param string $mode  search (name, description, tags; for plugins
	 *                      also the author), slug (exact) or author
	 *                      (WordPress.org username).
	 * @return array[]|WP_Error List of { slug, name }.
	 * @phpstan-return list<Dir_Item>|WP_Error
	 */
	protected static function search_directory( $type, $query, $mode = 'search' ) {
		$cache_key = 'translation_lookup_dir_' . md5( $type . '|' . $mode . '|' . strtolower( $query ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return self::directory_items( $cached );
		}

		$response = wp_safe_remote_get( self::directory_url( $type, $query, $mode ), array( 'timeout' => 15 ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$list = self::directory_list(
			$type,
			$mode,
			(int) wp_remote_retrieve_response_code( $response ),
			json_decode( wp_remote_retrieve_body( $response ), true )
		);
		if ( null === $list ) {
			return new WP_Error( 'translation_lookup_http', __( 'The WordPress.org plugin and theme directory did not answer.', 'translation-lookup' ) );
		}
		$result = self::directory_items( $list );

		set_transient( $cache_key, $result, self::CACHE_TTL );
		return $result;
	}

	/**
	 * URL of the WordPress.org plugins or themes API for a search.
	 *
	 * Encoded as WordPress core does (plugins_api()): request%5Bslug%5D=….
	 *
	 * @param string $type  plugin or theme.
	 * @param string $query Search.
	 * @param string $mode  search, slug or author.
	 * @return string
	 */
	public static function directory_url( $type, $query, $mode ) {
		$request = array(
			'fields' => array(
				'description' => 0,
				'sections'    => 0,
				'ratings'     => 0,
				'tags'        => 0,
			),
		);
		$action  = 'query_' . $type . 's';
		if ( 'slug' === $mode ) {
			$action          = $type . '_information';
			$request['slug'] = $query;
		} else {
			$request[ 'author' === $mode ? 'author' : 'search' ] = $query;
			$request['per_page']                                 = 8;
		}
		return 'https://api.wordpress.org/' . $type . 's/info/1.2/?' . http_build_query(
			array(
				'action'  => $action,
				'request' => $request,
			),
			'',
			'&'
		);
	}

	/**
	 * The plugins or themes in a directory API answer.
	 *
	 * @param string $type plugin or theme.
	 * @param string $mode search, slug or author.
	 * @param int    $code HTTP status code.
	 * @param mixed  $data Decoded body: Api_Directory for a search, one
	 *                     Api_Directory_Item for a slug.
	 * @return array|null List, empty when no plugin or theme has the slug;
	 *                    null when the answer is not usable.
	 * @phpstan-return array<mixed>|null
	 */
	public static function directory_list( $type, $mode, $code, $data ) {
		if ( 'slug' === $mode && 404 === $code ) {
			return array();
		}
		if ( 200 !== $code || ! is_array( $data ) ) {
			return null;
		}
		if ( 'slug' === $mode ) {
			return ! empty( $data['slug'] ) ? array( $data ) : null;
		}
		$key = $type . 's';
		return isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : null;
	}

	/**
	 * Slug and plain-text name of each plugin or theme.
	 *
	 * @param array $items Plugins or themes, as the API gives them (Api_Directory_Item list).
	 * @return array[] List of { slug, name }.
	 * @phpstan-param array<mixed> $items
	 * @phpstan-return list<Dir_Item>
	 */
	public static function directory_items( $items ) {
		$result = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['slug'] ) ) {
				continue;
			}
			$slug     = Translation_Lookup_Input::to_string( $item['slug'] );
			$name     = Translation_Lookup_Input::to_string( $item['name'] ?? $slug );
			$result[] = array(
				'slug' => sanitize_key( $slug ),
				'name' => wp_strip_all_tags( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ),
			);
		}
		return $result;
	}
}
