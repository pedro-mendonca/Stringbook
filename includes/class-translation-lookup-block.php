<?php
/**
 * The Translation Lookup block.
 *
 * @package Translation_Lookup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dynamic block: the server writes the form and the first page of results as
 * JSON, and view.js handles searching and paging through the REST endpoint.
 *
 * @phpstan-import-type Catalog_Row from Translation_Lookup_DB
 * @phpstan-import-type Project from Translation_Lookup_Projects
 * @phpstan-type Resolved array{id: string|null, include: list<string>|null, requested: bool}
 * @phpstan-type Heading array{title: string, link: string}
 * @phpstan-type Details array{language: string, percent: int|null, updated: int}
 * @phpstan-type Scope_State array{scope: string, default_scope: string, enabled_scopes: list<string>}
 * @phpstan-type Sort_State array{sortable: bool, orderby: string, order: string}
 * @phpstan-type Page_Size array{default_size: int, per_page: int, page_sizes: list<int>, show_per_page: bool}
 * @phpstan-type State array{param: string, search: string, enabled_withs: list<string>, with: list<string>, allow_case: bool, case: bool, project: int, page: int, scope: string, default_scope: string, enabled_scopes: list<string>, sortable: bool, orderby: string, order: string, default_size: int, per_page: int, page_sizes: list<int>, show_per_page: bool}
 */
class Translation_Lookup_Block {

	/**
	 * URL parameter prefixes already given to tables in the content being rendered.
	 *
	 * @var string[]
	 */
	protected static $prefixes = array();

	const NAME = 'translation-lookup/translation-lookup';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
		// Each pass over a post's content (the page, an excerpt...) numbers its tables afresh.
		add_filter( 'the_content', array( __CLASS__, 'reset_prefixes' ), 1 );
	}

	/**
	 * Starts numbering the tables of a content again.
	 *
	 * @param string $content Post content.
	 * @return string Unchanged content.
	 */
	public static function reset_prefixes( $content ) {
		self::$prefixes = array();
		return $content;
	}

	/**
	 * Registers the block from its metadata.
	 *
	 * @return void
	 */
	public static function register() {
		register_block_type(
			TRANSLATION_LOOKUP_DIR . 'blocks/translation-lookup',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
		wp_set_script_translations( generate_block_asset_handle( self::NAME, 'editorScript' ), 'translation-lookup' );
	}

	/**
	 * Gives the editor what it cannot get from the REST API.
	 *
	 * @return void
	 */
	public static function editor_data() {
		$data = array(
			'settingsUrl' => current_user_can( 'manage_options' ) ? admin_url( 'options-general.php?page=translation-lookup&tab=sync' ) : '',
		);
		wp_add_inline_script(
			generate_block_asset_handle( self::NAME, 'editorScript' ),
			'window.translationLookupEditor = ' . wp_json_encode( $data ) . ';',
			'before'
		);
	}

	/**
	 * The project a block shows: the one on the site matching its definition.
	 *
	 * @param array $attributes Block attributes.
	 * @return array { id: string|null, include: string[]|null, requested: bool },
	 *               where id is null when the project is not on the site yet,
	 *               include holds the catalog paths to show (null for all)
	 *               and requested says whether the block names a project.
	 * @phpstan-param array<mixed> $attributes
	 * @phpstan-return Resolved
	 */
	public static function resolve_project( array $attributes ) {
		$resolved   = array(
			'id'        => null,
			'include'   => null,
			'requested' => false,
		);
		$projects   = $attributes['projects'] ?? null;
		$definition = is_array( $projects ) && isset( $projects[0] ) && is_array( $projects[0] ) ? $projects[0] : null;
		if ( null === $definition ) {
			return $resolved;
		}
		$resolved['requested'] = true;
		$project               = Translation_Lookup_Projects::normalize( $definition );
		if ( is_wp_error( $project ) ) {
			return $resolved;
		}
		$resolved['id']      = Translation_Lookup_Projects::find_id( $project );
		$resolved['include'] = ! empty( $project['include'] ) ? $project['include'] : null;
		return $resolved;
	}

	/**
	 * Prefix of the block's URL parameters: "lookup" for the first table on a
	 * page, "lookup2", "lookup3"... for the others. The editor assigns the key;
	 * a key already used on the page is replaced with the next free one.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function param_prefix( $attributes ) {
		$key    = (string) preg_replace( '/[^0-9]/', '', Translation_Lookup_Input::to_string( $attributes['key'] ?? '' ) );
		$prefix = 'lookup' . substr( $key, 0, 4 );
		// Tables without their own key (made outside the editor), or with a
		// key already used, get the next free number, in the order they appear.
		$n = 2;
		while ( in_array( $prefix, self::$prefixes, true ) ) {
			$prefix = 'lookup' . $n;
			++$n;
		}
		self::$prefixes[] = $prefix;
		return $prefix;
	}

	/**
	 * Short labels for the catalogs of the block's project.
	 *
	 * GlotPress names a sub-project after its parents, as in
	 * "WordPress - 7.2.x - Development - Administration". Every catalog of a
	 * block shares that start, so the label keeps only what differs, with
	 * "›" between levels; the top one keeps its own last segment.
	 *
	 * @param object[] $catalogs Catalogs, with id and name.
	 * @return string[] Labels keyed by catalog id.
	 * @phpstan-param Catalog_Row[] $catalogs
	 */
	public static function catalog_labels( $catalogs ) {
		$labels = array();
		if ( count( $catalogs ) < 2 ) {
			return $labels;
		}
		$split = array();
		foreach ( $catalogs as $catalog ) {
			$split[ $catalog->id ] = explode( ' - ', $catalog->name );
		}
		$common = null;
		foreach ( $split as $parts ) {
			if ( null === $common ) {
				$common = $parts;
				continue;
			}
			$i   = 0;
			$max = min( count( $common ), count( $parts ) );
			while ( $i < $max && $common[ $i ] === $parts[ $i ] ) {
				++$i;
			}
			$common = array_slice( $common, 0, $i );
		}
		foreach ( $split as $id => $parts ) {
			$rest = array_slice( $parts, count( $common ) );
			if ( ! $rest ) {
				$rest = array_slice( $parts, -1 );
			}
			$labels[ $id ] = implode( ' › ', $rest );
		}
		return $labels;
	}

	/**
	 * The optional heading: the project's name and when its translations last
	 * changed.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $project    Project id of the block.
	 * @param object[] $catalogs   Catalogs the block shows.
	 * @return void
	 * @phpstan-param Catalog_Row[] $catalogs
	 */
	protected static function render_header( array $attributes, $project, array $catalogs ) {
		$heading     = self::heading( $attributes, $project );
		$updated     = ! empty( $attributes['showUpdated'] ) ? self::last_updated( $catalogs ) : 0;
		$details     = array(
			'language' => self::flag( $attributes, 'showLanguage' ) ? self::language( $catalogs ) : '',
			'percent'  => self::flag( $attributes, 'showProgress' ) ? self::percent_translated( $catalogs ) : null,
			'updated'  => $updated,
		);
		$has_details = '' !== $details['language'] || null !== $details['percent'] || $updated;
		if ( '' === $heading['title'] && ! $has_details ) {
			return;
		}
		?>
		<div class="translation-lookup-header">
			<?php
			if ( '' !== $heading['title'] ) {
				self::render_title( $heading, min( 6, max( 2, (int) Translation_Lookup_Input::to_string( $attributes['titleLevel'] ?? 2 ) ) ) );
			}
			if ( $has_details ) {
				self::render_details( $details );
			}
			?>
		</div>
		<?php
	}

	/**
	 * The heading's text and link: the name of the project's own catalog, or
	 * the project's label before the first download.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $project_id Project id of the block.
	 * @return array { title, link }, empty strings when there is none.
	 * @phpstan-return Heading
	 */
	protected static function heading( array $attributes, $project_id ) {
		$heading = array(
			'title' => '',
			'link'  => '',
		);
		$project = ! empty( $attributes['showTitle'] ) ? Translation_Lookup_Projects::get( $project_id ) : null;
		if ( ! $project ) {
			return $heading;
		}
		$root             = Translation_Lookup_DB::get_catalog( $project_id, $project['path'] );
		$heading['title'] = $root && '' !== $root->name ? $root->name : $project['label'];
		if ( self::flag( $attributes, 'linkTitle' ) ) {
			$heading['link'] = self::title_url( $project, (bool) $root );
		}
		return $heading;
	}

	/**
	 * The heading, linked to the translation platform when it has a link.
	 *
	 * @param array $heading See heading().
	 * @param int   $level   Heading level, 2 to 6.
	 * @return void
	 * @phpstan-param Heading $heading
	 */
	protected static function render_title( array $heading, $level ) {
		?>
		<h<?php echo (int) $level; ?> class="translation-lookup-title">
			<?php if ( $heading['link'] ) : ?>
				<a href="<?php echo esc_url( $heading['link'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $heading['title'] ); ?><span class="translation-lookup-external-icon" aria-hidden="true">↗</span><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'translation-lookup' ); ?></span></a>
			<?php else : ?>
				<?php echo esc_html( $heading['title'] ); ?>
			<?php endif; ?>
		</h<?php echo (int) $level; ?>>
		<?php
	}

	/**
	 * The line under the heading: language, progress and last update, each
	 * optional.
	 *
	 * @param array $details Language ('' for none), percent (null for none)
	 *                       and the update timestamp (0 for none).
	 * @return void
	 * @phpstan-param Details $details
	 */
	protected static function render_details( array $details ) {
		?>
		<p class="translation-lookup-details">
			<?php if ( '' !== $details['language'] ) : ?>
				<span class="translation-lookup-language"><?php echo esc_html( $details['language'] ); ?></span>
			<?php endif; ?>
			<?php if ( null !== $details['percent'] ) : ?>
				<span class="translation-lookup-progress">
					<span class="translation-lookup-progress-bar" aria-hidden="true"><span style="width:<?php echo (int) $details['percent']; ?>%"></span></span>
					<?php
					/* translators: %s: percentage of strings translated, such as 87%. */
					echo esc_html( sprintf( __( '%s translated', 'translation-lookup' ), number_format_i18n( $details['percent'] ) . '%' ) );
					?>
				</span>
			<?php endif; ?>
			<?php if ( $details['updated'] ) : ?>
				<span class="translation-lookup-updated">
					<?php
					printf(
						/* translators: %s: date. */
						esc_html__( 'Last updated on %s', 'translation-lookup' ),
						'<time datetime="' . esc_attr( gmdate( 'c', $details['updated'] ) ) . '">' . esc_html( (string) wp_date( Translation_Lookup_Input::to_string( get_option( 'date_format' ) ), $details['updated'] ) ) . '</time>'
					);
					?>
				</span>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Where the title links to: the provider says, see
	 * Translation_Lookup_Provider::title_url().
	 *
	 * @param array $project  Project.
	 * @param bool  $has_root Whether the project's own path is a catalog.
	 * @return string Empty when the project's provider is unknown.
	 * @phpstan-param Project $project
	 */
	public static function title_url( array $project, $has_root ) {
		$provider = Translation_Lookup_Projects::provider( $project );
		$url      = is_wp_error( $provider ) ? '' : $provider->title_url( (bool) $has_root );
		/**
		 * Filters the URL the block title links to.
		 *
		 * @param string $url     URL on the translation platform.
		 * @param array  $project Project.
		 */
		return Translation_Lookup_Input::to_string( apply_filters( 'translation_lookup_title_url', $url, $project ) );
	}

	/**
	 * A catalog filter option: the name and, when known, how much of it is
	 * translated, such as "Administration · 98%".
	 *
	 * @param string   $label    Name.
	 * @param object[] $catalogs Catalogs the option covers.
	 * @return string
	 * @phpstan-param Catalog_Row[] $catalogs
	 */
	public static function with_percent( $label, array $catalogs ) {
		$percent = self::percent_translated( $catalogs );
		if ( null === $percent ) {
			return $label;
		}
		/* translators: 1: project name, 2: percentage translated, such as 98%. */
		return sprintf( __( '%1$s · %2$s', 'translation-lookup' ), $label, number_format_i18n( $percent ) . '%' );
	}

	/**
	 * The language of the catalogs, as saved by the last sync.
	 *
	 * @param object[] $catalogs Catalogs.
	 * @return string Empty when unknown.
	 * @phpstan-param Catalog_Row[] $catalogs
	 */
	public static function language( array $catalogs ) {
		foreach ( $catalogs as $catalog ) {
			if ( isset( $catalog->language ) && '' !== $catalog->language ) {
				return (string) $catalog->language;
			}
		}
		return '';
	}

	/**
	 * Share of the catalogs' strings translated on the platform, rounded down
	 * like GlotPress, so 100% means every string.
	 *
	 * @param object[] $catalogs Catalogs.
	 * @return int|null Null when the platform gave no counts.
	 * @phpstan-param array<object{translated_count: int|string, total_count: int|string}> $catalogs
	 */
	public static function percent_translated( array $catalogs ) {
		$translated = 0;
		$total      = 0;
		foreach ( $catalogs as $catalog ) {
			$translated += isset( $catalog->translated_count ) ? (int) $catalog->translated_count : 0;
			$total      += isset( $catalog->total_count ) ? (int) $catalog->total_count : 0;
		}
		if ( $total < 1 ) {
			return null;
		}
		return (int) floor( min( $translated, $total ) * 100 / $total );
	}

	/**
	 * When the translations of the catalogs last changed on the platform, or,
	 * when it does not say, when they were last downloaded.
	 *
	 * @param object[] $catalogs Catalogs.
	 * @return int Unix time; 0 when never synced.
	 * @phpstan-param Catalog_Row[] $catalogs
	 */
	public static function last_updated( array $catalogs ) {
		$latest = 0;
		foreach ( $catalogs as $catalog ) {
			$date   = '' !== $catalog->last_modified && 0 !== strpos( $catalog->last_modified, 'md5:' )
				? $catalog->last_modified
				: (string) $catalog->synced_at;
			$time   = '' !== $date ? strtotime( $date . ' UTC' ) : 0;
			$latest = max( $latest, (int) $time );
		}
		return $latest;
	}

	/**
	 * The block's maximum width as inline CSS, when it has a valid one.
	 *
	 * @param array $attributes Block attributes.
	 * @return array Extra wrapper attributes.
	 * @phpstan-param array<mixed> $attributes
	 * @phpstan-return array<string, string>
	 */
	public static function width_style( $attributes ) {
		$width = Translation_Lookup_Input::to_string( $attributes['width'] ?? '' );
		if ( ! preg_match( '/^\d+(\.\d+)?(px|%|em|rem|vw|ch)$/', $width ) ) {
			return array();
		}
		return array( 'style' => 'max-width:' . $width . ';' );
	}

	/**
	 * Renders the block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 * @phpstan-param array<mixed> $attributes
	 */
	public static function render( $attributes ) {
		$resolved = self::resolve_project( $attributes );
		$project  = $resolved['id'];
		$catalogs = null === $project ? array() : Translation_Lookup_DB::get_catalogs( array( $project ) );

		list( $catalogs, $filtered ) = self::filter_catalogs( $catalogs, $resolved['include'] );
		if ( ! $catalogs ) {
			return '<div ' . get_block_wrapper_attributes( array_merge( array( 'class' => 'translation-lookup translation-lookup-empty' ), self::width_style( $attributes ) ) ) . '><p>' . esc_html( self::empty_message( $resolved ) ) . '</p></div>';
		}

		$state       = self::state( $attributes, $catalogs );
		$catalog_ids = self::catalog_ids( $catalogs );
		$initial     = Translation_Lookup_REST::query(
			array(
				'search'   => $state['search'],
				'scope'    => $state['scope'],
				'with'     => $state['with'],
				'case'     => $state['case'],
				'orderby'  => $state['orderby'],
				'order'    => $state['order'],
				'catalog'  => $state['project'],
				'projects' => array( $project ),
				'allowed'  => $filtered ? $catalog_ids : null,
				'page'     => $state['page'],
				'per_page' => $state['per_page'],
			)
		);

		$labels = self::catalog_labels( $catalogs );
		$config = array(
			'restUrl'       => rest_url( Translation_Lookup_REST::NAMESPACE_V1 . '/strings' ),
			'param'         => $state['param'],
			'projects'      => $project,
			'include'       => $filtered ? implode(
				',',
				array_map(
					function ( $catalog ) {
						return $catalog->project_id . '|' . $catalog->path;
					},
					$catalogs
				)
			) : '',
			'perPage'       => $state['per_page'],
			'defaultSize'   => $state['default_size'],
			'sortable'      => $state['sortable'],
			'defaultScope'  => $state['default_scope'],
			'showProjects'  => count( $catalogs ) > 1,
			'catalogLabels' => $labels,
			'showComments'  => ! empty( $attributes['showComments'] ),
			'showRefs'      => ! empty( $attributes['showReferences'] ),
			'showLinks'     => ! empty( $attributes['showLinks'] ),
			'minChars'      => 2,
			'i18n'          => self::i18n(),
		);

		$uid = wp_unique_id( 'translation-lookup-' );
		ob_start();
		?>
		<div <?php echo get_block_wrapper_attributes( array_merge( array( 'class' => 'translation-lookup' ), self::width_style( $attributes ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<?php self::render_header( $attributes, (string) $project, $catalogs ); ?>
			<form class="translation-lookup-form" role="search" method="get">
				<p class="translation-lookup-field translation-lookup-field-search">
					<label for="<?php echo esc_attr( $uid ); ?>-s"><?php esc_html_e( 'Search', 'translation-lookup' ); ?></label>
					<input type="search" class="translation-lookup-input-search" id="<?php echo esc_attr( $uid ); ?>-s" name="<?php echo esc_attr( $state['param'] ); ?>_s" value="<?php echo esc_attr( $state['search'] ); ?>" maxlength="200" autocomplete="off" />
				</p>
				<?php
				self::render_search_options( $state );
				if ( ! empty( $attributes['showProjectFilter'] ) && count( $catalogs ) > 1 ) {
					self::render_project_filter( $catalogs, $labels, $state, $uid, self::flag( $attributes, 'showProgress' ) );
				}
				if ( $state['sortable'] ) {
					self::render_sort_field( $catalogs, $state, $uid );
				}
				if ( $state['show_per_page'] ) {
					self::render_per_page_field( $state, $uid );
				}
				?>
				<p class="translation-lookup-field translation-lookup-field-submit">
					<button type="submit" class="wp-element-button"><?php esc_html_e( 'Search', 'translation-lookup' ); ?></button>
				</p>
			</form>
			<p class="translation-lookup-status" role="status" aria-live="polite"></p>
			<div class="translation-lookup-results"></div>
			<nav class="translation-lookup-pagination" aria-label="<?php esc_attr_e( 'Results pages', 'translation-lookup' ); ?>"></nav>
			<noscript><p><?php esc_html_e( 'This table needs JavaScript to show results.', 'translation-lookup' ); ?></p></noscript>
			<script type="application/json" class="translation-lookup-config"><?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); ?></script>
			<script type="application/json" class="translation-lookup-initial"><?php echo wp_json_encode( $initial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); ?></script>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Keeps only the catalogs the block picked, when it picked some.
	 *
	 * @param object[]      $catalogs Catalogs of the block's project.
	 * @param string[]|null $paths    Catalog paths to show; null for all.
	 * @return array The catalogs kept, and whether any was left out.
	 * @phpstan-param Catalog_Row[] $catalogs
	 * @phpstan-param list<string>|null $paths
	 * @phpstan-return array{0: list<Catalog_Row>, 1: bool}
	 */
	public static function filter_catalogs( $catalogs, $paths ) {
		if ( null === $paths ) {
			return array( array_values( $catalogs ), false );
		}
		$kept = array_values(
			array_filter(
				$catalogs,
				function ( $catalog ) use ( $paths ) {
					return in_array( $catalog->path, $paths, true );
				}
			)
		);
		return array( $kept, count( $kept ) !== count( $catalogs ) );
	}

	/**
	 * The ids of catalogs.
	 *
	 * @param object[] $catalogs Catalogs.
	 * @return int[]
	 * @phpstan-param Catalog_Row[] $catalogs
	 * @phpstan-return list<int>
	 */
	public static function catalog_ids( array $catalogs ) {
		$ids = array();
		foreach ( $catalogs as $catalog ) {
			$ids[] = (int) $catalog->id;
		}
		return $ids;
	}

	/**
	 * What an empty block says: why there are no strings yet.
	 *
	 * @param array $resolved Result of resolve_project().
	 * @return string
	 * @phpstan-param Resolved $resolved
	 */
	protected static function empty_message( $resolved ) {
		if ( ! $resolved['requested'] ) {
			return __( 'Choose a project in the block settings.', 'translation-lookup' );
		}
		if ( null !== $resolved['id'] ) {
			return __( 'The translations for this table are being downloaded. Reload the page in a moment.', 'translation-lookup' );
		}
		return Translation_Lookup_Block_Projects::current_user_can_add()
			? __( 'The translations for this table are not available yet. Save the page to download them.', 'translation-lookup' )
			: __( 'The translations for this table are not available yet. An administrator needs to save this page to add its project.', 'translation-lookup' );
	}

	/**
	 * A block option that is on unless the block turned it off.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $name       Attribute name.
	 * @return bool
	 * @phpstan-param array<mixed> $attributes
	 */
	public static function flag( $attributes, $name ) {
		return ! isset( $attributes[ $name ] ) || (bool) $attributes[ $name ];
	}

	/**
	 * A parameter of the page URL, unslashed. Callers sanitize it.
	 *
	 * @param string $name     Parameter name.
	 * @param string $fallback Value when it is missing.
	 * @return string Unsanitized; '' when it is a list.
	 */
	protected static function query_arg( $name, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only, sanitized by the callers.
		return isset( $_GET[ $name ] ) ? Translation_Lookup_Input::to_string( wp_unslash( $_GET[ $name ] ) ) : $fallback;
	}

	/**
	 * A list parameter of the page's URL, such as lookup_with[]=comment, or
	 * a comma-separated one.
	 *
	 * @param string $name Parameter.
	 * @return string[] Unsanitized; empty when it is missing.
	 */
	protected static function query_list( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only, sanitized by the callers.
		return isset( $_GET[ $name ] ) ? Translation_Lookup_Input::to_list( wp_unslash( $_GET[ $name ] ) ) : array();
	}

	/**
	 * The table's state from the URL, so a search can be shared as a link,
	 * limited to the options the block offers. Each table on the page has its
	 * own parameters: lookup_s, lookup2_s, ...
	 *
	 * @param array    $attributes Block attributes.
	 * @param object[] $catalogs   Catalogs the block shows.
	 * @return array
	 * @phpstan-param array<mixed> $attributes
	 * @phpstan-param Catalog_Row[] $catalogs
	 * @phpstan-return State
	 */
	public static function state( $attributes, $catalogs ) {
		$param         = self::param_prefix( $attributes );
		$enabled_withs = array_values( array_intersect( Translation_Lookup_REST::WITH, isset( $attributes['withOptions'] ) ? Translation_Lookup_Input::to_list( $attributes['withOptions'] ) : Translation_Lookup_REST::WITH ) );
		$allow_case    = self::flag( $attributes, 'allowCase' );
		$with          = Translation_Lookup_REST::sanitize_with( self::query_list( $param . '_with' ) );
		$catalog       = absint( self::query_arg( $param . '_project', '0' ) );
		if ( ! in_array( $catalog, self::catalog_ids( $catalogs ), true ) ) {
			$catalog = 0;
		}
		return array(
			'param'         => $param,
			'search'        => mb_substr( Translation_Lookup_REST::sanitize_search( self::query_arg( $param . '_s' ) ), 0, 200 ),
			'enabled_withs' => $enabled_withs,
			'with'          => array_values( array_intersect( $with, $enabled_withs ) ),
			'allow_case'    => $allow_case,
			'case'          => $allow_case && ! empty( self::query_arg( $param . '_case' ) ),
			'project'       => $catalog,
			'page'          => max( 1, absint( self::query_arg( $param . '_page', '1' ) ) ),
		) + self::scope_state( $attributes, $param ) + self::sort_state( $attributes, $param, $catalogs ) + self::page_size( $attributes, absint( self::query_arg( $param . '_per_page', '0' ) ) );
	}

	/**
	 * Term scope: the one in the URL when the block offers it.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $param      URL parameter prefix.
	 * @return array scope, default_scope, enabled_scopes.
	 * @phpstan-param array<mixed> $attributes
	 * @phpstan-return Scope_State
	 */
	protected static function scope_state( $attributes, $param ) {
		$enabled = array_values( array_intersect( Translation_Lookup_REST::SCOPES, isset( $attributes['scopes'] ) ? Translation_Lookup_Input::to_list( $attributes['scopes'] ) : Translation_Lookup_REST::SCOPES ) );
		$enabled = $enabled ? $enabled : array( 'any' );
		$default = in_array( 'any', $enabled, true ) ? 'any' : $enabled[0];
		$asked   = self::query_arg( $param . '_scope' );
		$scope   = '' !== $asked ? Translation_Lookup_REST::sanitize_scope( $asked ) : $default;
		return array(
			'scope'          => in_array( $scope, $enabled, true ) ? $scope : $default,
			'default_scope'  => $default,
			'enabled_scopes' => $enabled,
		);
	}

	/**
	 * Column sort: the one in the URL when sorting is on and the column exists.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $param      URL parameter prefix.
	 * @param object[] $catalogs   Catalogs the block shows.
	 * @return array sortable, orderby, order.
	 * @phpstan-param array<mixed> $attributes
	 * @phpstan-param Catalog_Row[] $catalogs
	 * @phpstan-return Sort_State
	 */
	protected static function sort_state( $attributes, $param, $catalogs ) {
		$sortable = self::flag( $attributes, 'allowSorting' );
		$orderby  = sanitize_key( self::query_arg( $param . '_sort' ) );
		$columns  = count( $catalogs ) > 1 ? Translation_Lookup_REST::SORTS : array_diff( Translation_Lookup_REST::SORTS, array( 'project' ) );
		return array(
			'sortable' => $sortable,
			'orderby'  => $sortable && in_array( $orderby, $columns, true ) ? $orderby : '',
			'order'    => 'desc' === self::query_arg( $param . '_order' ) ? 'desc' : 'asc',
		);
	}

	/**
	 * Page sizes: visitors pick from a few, including the block's own.
	 *
	 * @param array $attributes Block attributes.
	 * @param int   $chosen     Size asked in the URL, or 0.
	 * @return array
	 * @phpstan-param array<mixed> $attributes
	 * @phpstan-return Page_Size
	 */
	public static function page_size( $attributes, $chosen ) {
		$size  = min( Translation_Lookup_REST::MAX_PER_PAGE, max( 5, (int) Translation_Lookup_Input::to_string( $attributes['perPage'] ?? 50 ) ) );
		$show  = self::flag( $attributes, 'showPerPage' );
		$sizes = array_values( array_unique( array( 10, 25, 50, 100, $size ) ) );
		sort( $sizes );
		return array(
			'default_size'  => $size,
			'per_page'      => $show && in_array( $chosen, $sizes, true ) ? $chosen : $size,
			'page_sizes'    => $sizes,
			'show_per_page' => $show,
		);
	}

	/**
	 * Texts for view.js.
	 *
	 * @return string[]
	 */
	protected static function i18n() {
		return array(
			'original'    => __( 'Original', 'translation-lookup' ),
			'translation' => __( 'Translation', 'translation-lookup' ),
			'project'     => __( 'Project', 'translation-lookup' ),
			'context'     => __( 'Context', 'translation-lookup' ),
			'singular'    => __( 'Singular', 'translation-lookup' ),
			'plural'      => __( 'Plural', 'translation-lookup' ),
			/* translators: %d: plural form number. */
			'form'        => __( 'Form %d', 'translation-lookup' ),
			'examples'    => __( 'Used for numbers like these', 'translation-lookup' ),
			'comment'     => __( 'Comment', 'translation-lookup' ),
			'references'  => __( 'References', 'translation-lookup' ),
			/* translators: %s: column name. */
			'sortAsc'     => __( 'Sort by %s, A to Z', 'translation-lookup' ),
			/* translators: %s: column name. */
			'sortDesc'    => __( 'Sort by %s, Z to A', 'translation-lookup' ),
			'sortOff'     => __( 'Back to the default order', 'translation-lookup' ),
			/* translators: %s: translation platform, such as GlotPress. */
			'openIn'      => __( 'Open in %s', 'translation-lookup' ),
			'newTab'      => __( '(opens in a new tab)', 'translation-lookup' ),
			'space'       => __( 'space', 'translation-lookup' ),
			'tab'         => __( 'tab', 'translation-lookup' ),
			'newline'     => __( 'line break', 'translation-lookup' ),
			'loading'     => __( 'Searching…', 'translation-lookup' ),
			'error'       => __( 'The search failed. Please try again.', 'translation-lookup' ),
			'none'        => __( 'No strings found.', 'translation-lookup' ),
			'tooShort'    => __( 'Type at least 2 characters.', 'translation-lookup' ),
			/* translators: %s: number of strings. */
			'one'         => __( '%s string', 'translation-lookup' ),
			/* translators: %s: number of strings. */
			'many'        => __( '%s strings', 'translation-lookup' ),
			'previous'    => __( 'Previous', 'translation-lookup' ),
			'next'        => __( 'Next', 'translation-lookup' ),
			'first'       => __( 'First page', 'translation-lookup' ),
			'last'        => __( 'Last page', 'translation-lookup' ),
			'pageNumber'  => __( 'Page number', 'translation-lookup' ),
			/* translators: 1: current page, 2: number of pages. */
			'pageOf'      => __( 'Page %1$s of %2$s', 'translation-lookup' ),
		);
	}

	/**
	 * Search options, as in GlotPress's filter: case, term scope and "with".
	 *
	 * @param array $state Table state, see state().
	 * @return void
	 * @phpstan-param State $state
	 */
	protected static function render_search_options( $state ) {
		$scopes = array_intersect_key(
			array(
				'original'    => __( 'Originals only', 'translation-lookup' ),
				'translation' => __( 'Translations only', 'translation-lookup' ),
				'context'     => __( 'Context only', 'translation-lookup' ),
				'references'  => __( 'References only', 'translation-lookup' ),
				'comments'    => __( 'Comments only', 'translation-lookup' ),
				'both'        => __( 'Both originals and translations', 'translation-lookup' ),
				'any'         => __( 'Any', 'translation-lookup' ),
			),
			array_flip( $state['enabled_scopes'] )
		);
		$withs  = array_intersect_key(
			array(
				'comment' => __( 'With comment', 'translation-lookup' ),
				'context' => __( 'With context', 'translation-lookup' ),
				'plural'  => __( 'With plural', 'translation-lookup' ),
			),
			array_flip( $state['enabled_withs'] )
		);
		if ( ! $state['allow_case'] && count( $scopes ) < 2 && ! $withs ) {
			return;
		}
		$param = $state['param'];
		// Open when an option is set, so it is clear why results are narrowed.
		$open = $state['case'] || $state['default_scope'] !== $state['scope'] || $state['with'];
		?>
		<details class="translation-lookup-options"<?php echo $open ? ' open' : ''; ?>>
			<summary><?php esc_html_e( 'Search options', 'translation-lookup' ); ?></summary>
			<div class="translation-lookup-options-body">
				<?php if ( $state['allow_case'] ) : ?>
				<p class="translation-lookup-check">
					<label><input type="checkbox" class="translation-lookup-input-case" name="<?php echo esc_attr( $param ); ?>_case" value="1" <?php checked( $state['case'] ); ?> /> <?php esc_html_e( 'Case-sensitive search', 'translation-lookup' ); ?></label>
				</p>
				<?php endif; ?>
				<?php if ( count( $scopes ) > 1 ) : ?>
				<fieldset class="translation-lookup-choices">
					<legend><?php esc_html_e( 'Term scope', 'translation-lookup' ); ?></legend>
					<?php foreach ( $scopes as $value => $label ) : ?>
						<label><input type="radio" class="translation-lookup-input-scope" name="<?php echo esc_attr( $param ); ?>_scope" value="<?php echo esc_attr( $value ); ?>" <?php checked( $state['scope'], $value ); ?> /> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<?php endif; ?>
				<?php if ( $withs ) : ?>
				<fieldset class="translation-lookup-choices">
					<legend><?php esc_html_e( 'Options', 'translation-lookup' ); ?></legend>
					<?php foreach ( $withs as $value => $label ) : ?>
						<label><input type="checkbox" class="translation-lookup-input-with" name="<?php echo esc_attr( $param ); ?>_with[]" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( $value, $state['with'], true ) ); ?> /> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<?php endif; ?>
			</div>
		</details>
		<?php
	}

	/**
	 * Project filter, for blocks with sub-projects.
	 *
	 * @param object[] $catalogs      Catalogs the block shows.
	 * @param string[] $labels        Short names, by project id.
	 * @param array    $state         Table state, see state().
	 * @param string   $uid           Prefix of the field ids.
	 * @param bool     $show_progress Whether to add the percentages.
	 * @return void
	 * @phpstan-param Catalog_Row[] $catalogs
	 * @phpstan-param State $state
	 */
	protected static function render_project_filter( $catalogs, $labels, $state, $uid, $show_progress ) {
		$all = _x( 'All', 'every project', 'translation-lookup' );
		?>
		<p class="translation-lookup-field translation-lookup-field-project">
			<label for="<?php echo esc_attr( $uid ); ?>-project"><?php esc_html_e( 'Project', 'translation-lookup' ); ?></label>
			<select class="translation-lookup-input-project" id="<?php echo esc_attr( $uid ); ?>-project" name="<?php echo esc_attr( $state['param'] ); ?>_project">
				<option value="0"><?php echo esc_html( $show_progress ? self::with_percent( $all, $catalogs ) : $all ); ?></option>
				<?php foreach ( $catalogs as $item ) : ?>
					<?php $name = isset( $labels[ $item->id ] ) ? $labels[ $item->id ] : $item->name; ?>
					<option value="<?php echo esc_attr( $item->id ); ?>" <?php selected( $state['project'], (int) $item->id ); ?>><?php echo esc_html( $show_progress ? self::with_percent( $name, array( $item ) ) : $name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	/**
	 * Sort field: the column headers sort too, but this one also works on
	 * narrow screens, where the table becomes cards.
	 *
	 * @param object[] $catalogs Catalogs the block shows.
	 * @param array    $state    Table state, see state().
	 * @param string   $uid      Prefix of the field ids.
	 * @return void
	 * @phpstan-param Catalog_Row[] $catalogs
	 * @phpstan-param State $state
	 */
	protected static function render_sort_field( $catalogs, $state, $uid ) {
		$sorts = array(
			''                 => __( 'Default order', 'translation-lookup' ),
			'original|asc'     => __( 'Original, A to Z', 'translation-lookup' ),
			'original|desc'    => __( 'Original, Z to A', 'translation-lookup' ),
			'translation|asc'  => __( 'Translation, A to Z', 'translation-lookup' ),
			'translation|desc' => __( 'Translation, Z to A', 'translation-lookup' ),
		);
		if ( count( $catalogs ) > 1 ) {
			$sorts['project|asc']  = __( 'Project, A to Z', 'translation-lookup' );
			$sorts['project|desc'] = __( 'Project, Z to A', 'translation-lookup' );
		}
		$current = $state['orderby'] ? $state['orderby'] . '|' . $state['order'] : '';
		?>
		<p class="translation-lookup-field translation-lookup-field-sort">
			<label for="<?php echo esc_attr( $uid ); ?>-sort"><?php esc_html_e( 'Sort by', 'translation-lookup' ); ?></label>
			<select class="translation-lookup-input-sort" id="<?php echo esc_attr( $uid ); ?>-sort">
				<?php foreach ( $sorts as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	/**
	 * Strings per page.
	 *
	 * @param array  $state Table state, see state().
	 * @param string $uid   Prefix of the field ids.
	 * @return void
	 * @phpstan-param State $state
	 */
	protected static function render_per_page_field( $state, $uid ) {
		?>
		<p class="translation-lookup-field">
			<label for="<?php echo esc_attr( $uid ); ?>-per-page"><?php esc_html_e( 'Per page', 'translation-lookup' ); ?></label>
			<select class="translation-lookup-input-per-page" id="<?php echo esc_attr( $uid ); ?>-per-page" name="<?php echo esc_attr( $state['param'] ); ?>_per_page">
				<?php foreach ( $state['page_sizes'] as $size ) : ?>
					<option value="<?php echo (int) $size; ?>" <?php selected( $state['per_page'], $size ); ?>><?php echo esc_html( number_format_i18n( $size ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}
}
