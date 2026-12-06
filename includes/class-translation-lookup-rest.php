<?php
/**
 * Public REST endpoint for searching strings.
 *
 * @package Translation_Lookup
 */

defined( 'ABSPATH' ) || exit;

/**
 * GET /wp-json/translation-lookup/v1/strings
 *
 * @phpstan-import-type String_Row from Translation_Lookup_DB
 * @phpstan-import-type Search_Args from Translation_Lookup_DB
 * @phpstan-import-type Project from Translation_Lookup_Projects
 */
class Translation_Lookup_REST {

	const NAMESPACE_V1 = 'translation-lookup/v1';
	const MAX_PER_PAGE = 100;

	/**
	 * Where a search looks.
	 */
	const SCOPES = array( 'any', 'both', 'original', 'translation', 'context', 'references', 'comments' );

	/**
	 * Options that narrow the strings, as in GlotPress: with a comment, a
	 * context, plural forms. ("With warnings" needs data exports lack.)
	 */
	const WITH = array( 'comment', 'context', 'plural' );

	/**
	 * Columns a table can be sorted by ('' is the default order).
	 */
	const SORTS = array( '', 'original', 'translation', 'project' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/strings',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_strings' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					's'        => array(
						'type'              => 'string',
						'default'           => '',
						'maxLength'         => 200,
						'sanitize_callback' => array( __CLASS__, 'sanitize_search' ),
					),
					'scope'    => array(
						'description'       => 'any, both (originals and translations), original, translation, context, references or comments.',
						'type'              => 'string',
						'default'           => 'any',
						'sanitize_callback' => array( __CLASS__, 'sanitize_scope' ),
					),
					'with'     => array(
						'description'       => 'Comma-separated: comment, context, plural.',
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( __CLASS__, 'sanitize_with' ),
					),
					'case'     => array(
						'description' => 'Case-sensitive search.',
						'type'        => 'boolean',
						'default'     => false,
					),
					'orderby'  => array(
						'description' => 'Column to sort by; empty for relevance (or GlotPress order without a search).',
						'type'        => 'string',
						'enum'        => self::SORTS,
						'default'     => '',
					),
					'order'    => array(
						'type'    => 'string',
						'enum'    => array( 'asc', 'desc' ),
						'default' => 'asc',
					),
					'catalog'  => array(
						'description' => 'Catalog id: only its strings.',
						'type'        => 'integer',
						'minimum'     => 0,
						'default'     => 0,
					),
					'projects' => array(
						'description' => 'Comma-separated project ids.',
						'type'        => 'string',
						'default'     => '',
					),
					'include'  => array(
						'description' => 'Comma-separated "project id|catalog path" pairs: only these catalogs.',
						'type'        => 'string',
						'default'     => '',
						'maxLength'   => 8000,
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_PER_PAGE,
						'default' => 50,
					),
				),
			)
		);
	}

	/**
	 * Keeps leading and trailing spaces out of the search but nothing else.
	 *
	 * @param mixed $value Raw search.
	 * @return string
	 */
	public static function sanitize_search( $value ) {
		return trim( wp_check_invalid_utf8( Translation_Lookup_Input::to_string( $value ) ) );
	}

	/**
	 * A known scope.
	 *
	 * @param mixed $value Scope.
	 * @return string
	 */
	public static function sanitize_scope( $value ) {
		$value = sanitize_key( Translation_Lookup_Input::to_string( $value ) );
		return in_array( $value, self::SCOPES, true ) ? $value : 'any';
	}

	/**
	 * Known "with" options from a comma-separated list or an array.
	 *
	 * @param mixed $value Options: a comma-separated string or a list.
	 * @return string[]
	 * @phpstan-return list<string>
	 */
	public static function sanitize_with( $value ) {
		$list = array_map( 'sanitize_key', Translation_Lookup_Input::to_list( $value ) );
		return array_values( array_intersect( self::WITH, $list ) );
	}

	/**
	 * Numbers each plural form is used for, as GlotPress shows them:
	 * Russian gives [ "1, 21, 31…", "2, 3, 4…", "0, 5, 6…" ].
	 *
	 * @param string $header Plural-Forms header, such as "nplurals=2; plural=n != 1;".
	 * @return string[]|null Null when the rule is missing or cannot be read.
	 */
	public static function plural_examples( $header ) {
		/**
		 * Examples already worked out in this request, by header.
		 *
		 * @var array<string, list<string>|null> $cache
		 */
		static $cache = array();
		if ( isset( $cache[ $header ] ) || array_key_exists( $header, $cache ) ) {
			return $cache[ $header ];
		}
		$cache[ $header ] = null;
		if ( ! preg_match( '/nplurals\s*=\s*(\d+)\s*;\s*plural\s*=\s*(.+?)\s*;?\s*$/', $header, $match ) ) {
			return null;
		}
		require_once ABSPATH . WPINC . '/pomo/plural-forms.php';
		try {
			$rule = new Plural_Forms( $match[2] );
		} catch ( Exception $e ) {
			return null;
		}

		$count   = min( 10, max( 1, (int) $match[1] ) );
		$numbers = array_fill( 0, $count, array() );
		$more    = array_fill( 0, $count, false );
		for ( $n = 0; $n <= 1000; $n++ ) {
			$form = $rule->get( $n );
			if ( ! isset( $numbers[ $form ] ) ) {
				continue;
			}
			if ( count( $numbers[ $form ] ) < 3 ) {
				$numbers[ $form ][] = number_format_i18n( $n );
			} else {
				$more[ $form ] = true;
			}
		}
		$cache[ $header ] = array_map(
			function ( $numbers, $has_more ) {
				return implode( ', ', $numbers ) . ( $has_more ? '…' : '' );
			},
			$numbers,
			$more
		);
		return $cache[ $header ];
	}

	/**
	 * Search callback.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_strings( WP_REST_Request $request ) {
		$projects = self::parse_projects( $request['projects'] );
		$allowed  = self::parse_include( $request['include'], $projects );
		if ( ( '' !== trim( implode( ',', Translation_Lookup_Input::to_list( $request['projects'] ) ) ) && ! $projects ) || array() === $allowed ) {
			// Asked for projects that no longer exist: nothing, rather than everything.
			$result = array(
				'total' => 0,
				'page'  => 1,
				'pages' => 0,
				'items' => array(),
			);
		} else {
			$result = self::query(
				array(
					'search'   => $request['s'],
					'scope'    => $request['scope'],
					'with'     => $request['with'],
					'case'     => $request['case'],
					'orderby'  => $request['orderby'],
					'order'    => $request['order'],
					'catalog'  => $request['catalog'],
					'projects' => $projects,
					'allowed'  => $allowed,
					'page'     => $request['page'],
					'per_page' => $request['per_page'],
				)
			);
		}
		$response = rest_ensure_response( $result );

		// The data changes at most once a day: let browsers and proxies reuse it.
		$response->header( 'Cache-Control', 'public, max-age=300' );
		return $response;
	}

	/**
	 * Keeps only the ids of projects on the site.
	 *
	 * @param mixed $value Comma-separated ids or a list.
	 * @return string[]
	 */
	public static function parse_projects( $value ) {
		$ids = array_filter( array_map( 'sanitize_key', Translation_Lookup_Input::to_list( $value ) ) );
		return array_values( array_intersect( $ids, array_keys( Translation_Lookup_Projects::get_all() ) ) );
	}

	/**
	 * Turns "project id|catalog path" pairs into catalog ids.
	 *
	 * @param mixed    $value    Comma-separated pairs.
	 * @param string[] $projects Projects the request is limited to.
	 * @return int[]|null Catalog ids, or null when no pairs were given.
	 */
	public static function parse_include( $value, array $projects ) {
		$pairs = array_filter( array_map( 'trim', explode( ',', Translation_Lookup_Input::to_string( $value ) ) ) );
		if ( ! $pairs ) {
			return null;
		}
		$ids = array();
		foreach ( Translation_Lookup_DB::get_catalogs( $projects ) as $catalog ) {
			if ( in_array( $catalog->project_id . '|' . $catalog->path, $pairs, true ) ) {
				$ids[] = (int) $catalog->id;
			}
		}
		return $ids;
	}

	/**
	 * Runs a search and formats the result. Also used for the block's first page.
	 *
	 * @param array $args search, scope, with, case, orderby, order, catalog,
	 *                    projects, allowed, page, per_page.
	 * @return array { total, page, pages, items }
	 * @phpstan-param array<string, mixed> $args
	 */
	public static function query( array $args ) {
		$search   = self::search_args( $args );
		$per_page = $search['per_page'];
		$page     = $search['page'];
		$result   = Translation_Lookup_DB::search( $search );

		$providers = array();
		foreach ( Translation_Lookup_Projects::get_all() as $id => $project ) {
			$providers[ $id ] = Translation_Lookup_Projects::provider( $project );
		}
		$items = array();
		foreach ( $result['items'] as $row ) {
			$items[] = self::format_row( $row, $providers[ $row->project_id ] ?? null );
		}

		return array(
			'total' => $result['total'],
			'page'  => $page,
			'pages' => (int) ceil( $result['total'] / $per_page ),
			'items' => $items,
		);
	}

	/**
	 * Arguments for Translation_Lookup_DB::search(), with defaults and limits.
	 *
	 * @param array $args search, scope, with, case, orderby, order, catalog,
	 *                    allowed, projects, page, per_page.
	 * @return array
	 * @phpstan-param array<string, mixed> $args
	 * @phpstan-return Search_Args
	 */
	public static function search_args( array $args ) {
		$args += array(
			'search'   => '',
			'scope'    => 'any',
			'with'     => array(),
			'orderby'  => '',
			'order'    => 'asc',
			'catalog'  => 0,
			'projects' => array(),
			'page'     => 1,
			'per_page' => 50,
		);
		return array(
			'search'   => Translation_Lookup_Input::to_string( $args['search'] ),
			'scope'    => Translation_Lookup_Input::to_string( $args['scope'] ),
			'with'     => self::sanitize_with( $args['with'] ),
			'case'     => ! empty( $args['case'] ),
			'orderby'  => Translation_Lookup_Input::to_string( $args['orderby'] ),
			'order'    => Translation_Lookup_Input::to_string( $args['order'] ),
			'catalogs' => self::catalog_filter( $args ),
			'projects' => array_values( array_filter( Translation_Lookup_Input::to_list( $args['projects'] ) ) ),
			'page'     => max( 1, (int) Translation_Lookup_Input::to_string( $args['page'] ) ),
			'per_page' => min( self::MAX_PER_PAGE, max( 1, (int) Translation_Lookup_Input::to_string( $args['per_page'] ) ) ),
		);
	}

	/**
	 * A string row as the REST API and the block give it.
	 *
	 * @param object                               $row      String row, joined with its catalog.
	 * @param Translation_Lookup_Provider|WP_Error $provider Provider of its project; null or an error for no link.
	 * @return array
	 * @phpstan-param String_Row $row
	 */
	public static function format_row( $row, $provider = null ) {
		$has_link = $provider instanceof Translation_Lookup_Provider;
		// $wpdb->prepare() stores NULL as '', so empty means none.
		$or_null      = function ( ?string $value ) {
			return '' !== (string) $value ? $value : null;
		};
		$translations = json_decode( $row->translations, true );
		return array(
			'id'           => (int) $row->id,
			'context'      => $or_null( $row->context ),
			'singular'     => $row->singular,
			'plural'       => $or_null( $row->plural ),
			'translations' => is_array( $translations ) ? $translations : array(),
			'comments'     => $or_null( $row->comments ),
			'references'   => '' !== (string) $row->refs ? explode( "\n", (string) $row->refs ) : array(),
			'catalog'      => array(
				'id'      => (int) $row->catalog_id,
				'name'    => $row->catalog_name,
				'plurals' => self::plural_examples( (string) $row->plural_forms ),
			),
			'link'         => $has_link ? $provider->string_url( $row->path, $row->singular ) : '',
			'platform'     => $has_link ? $provider::name() : '',
		);
	}

	/**
	 * Catalog ids to search: the one picked in the filter, within those the
	 * block allows.
	 *
	 * @param array $args Query arguments.
	 * @return int[] Empty for all.
	 * @phpstan-param array<string, mixed> $args
	 * @phpstan-return list<int>
	 */
	public static function catalog_filter( array $args ) {
		$allowed = isset( $args['allowed'] ) && is_array( $args['allowed'] ) ? $args['allowed'] : null;
		$catalog = (int) Translation_Lookup_Input::to_string( $args['catalog'] ?? 0 );
		if ( $catalog ) {
			// A catalog outside the allowed ones matches nothing (id 0).
			return null === $allowed || in_array( $catalog, $allowed, true ) ? array( $catalog ) : array( 0 );
		}
		return null === $allowed ? array() : array_values( array_filter( $allowed, 'is_int' ) );
	}
}
