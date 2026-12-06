<?php
/**
 * Translation platforms.
 *
 * @package Translation_Lookup
 */

defined( 'ABSPATH' ) || exit;

/**
 * A translation platform the plugin downloads translations from.
 *
 * The plugin's own words, used in every provider:
 *
 * - project: what a user adds (in the settings page or a block). A project
 *   on one install of the platform, in one language, optionally with its
 *   sub-projects. See Translation_Lookup_Projects.
 * - catalog: one set of translations downloaded as a PO file. A project
 *   gives one catalog, or one per sub-project. Each string belongs to one
 *   catalog. See Translation_Lookup_DB.
 *
 * Each platform extends this class: Translation_Lookup_Provider_GlotPress
 * now, others later. An instance works on one project; the editor's searches
 * only need its base_url.
 */
abstract class Translation_Lookup_Provider {

	/**
	 * Provider id, stored in each project: glotpress, ...
	 */
	const ID = '';

	/**
	 * User agent of the plugin's requests.
	 */
	const USER_AGENT = 'Translation-Lookup';

	/**
	 * Project being read, as Translation_Lookup_Projects stores it.
	 *
	 * @var array
	 */
	protected $project;

	/**
	 * Constructor.
	 *
	 * @param array $project Project, or at least its base_url for the
	 *                       editor's searches.
	 */
	public function __construct( array $project ) {
		$this->project = $project + array(
			'base_url'    => static::default_base_url(),
			'path'        => '',
			'locale'      => '',
			'options'     => array(),
			'subprojects' => false,
		);
	}

	/**
	 * The providers, keyed by id.
	 *
	 * @return string[] Class names keyed by provider id.
	 */
	public static function providers() {
		/**
		 * Filters the translation platforms the plugin can download from.
		 *
		 * @param string[] $providers Names of classes extending
		 *                            Translation_Lookup_Provider, keyed by
		 *                            provider id.
		 */
		$providers = (array) apply_filters(
			'translation_lookup_providers',
			array( Translation_Lookup_Provider_GlotPress::ID => 'Translation_Lookup_Provider_GlotPress' )
		);
		return array_filter( $providers, array( __CLASS__, 'is_provider_class' ) );
	}

	/**
	 * Whether a value from the translation_lookup_providers filter names a
	 * class extending this one.
	 *
	 * @param mixed $class_name Value from the filter.
	 * @return bool
	 */
	public static function is_provider_class( $class_name ) {
		return is_string( $class_name ) && is_subclass_of( $class_name, __CLASS__ );
	}

	/**
	 * Id of the provider used when a project names none.
	 *
	 * @return string
	 */
	public static function default_id() {
		return Translation_Lookup_Provider_GlotPress::ID;
	}

	/**
	 * Class name of a provider.
	 *
	 * @param string $id Provider id; '' for the default one.
	 * @return string|null Null when there is no such provider.
	 */
	public static function class_of( $id ) {
		$providers = self::providers();
		$id        = '' === (string) $id ? self::default_id() : (string) $id;
		return isset( $providers[ $id ] ) ? $providers[ $id ] : null;
	}

	/**
	 * The provider of a project.
	 *
	 * @param array $project Project; its provider, or the default one.
	 * @return Translation_Lookup_Provider|WP_Error
	 */
	public static function for_project( array $project ) {
		$class_name = self::class_of( $project['provider'] ?? '' );
		if ( null === $class_name ) {
			return new WP_Error( 'translation_lookup_provider', __( 'Unknown translation platform.', 'translation-lookup' ) );
		}
		/**
		 * One of the classes providers() checked.
		 *
		 * @var Translation_Lookup_Provider $provider
		 */
		$provider = new $class_name( $project );
		return $provider;
	}

	/**
	 * User agent of the plugin's requests.
	 *
	 * @return string
	 */
	public static function user_agent() {
		return self::USER_AGENT . '/' . TRANSLATION_LOOKUP_VERSION . '; ' . home_url( '/' );
	}

	/**
	 * Case and accent insensitive "contains", for the editor's searches.
	 *
	 * @param string $text  Text.
	 * @param string $query Search.
	 * @return bool
	 */
	public static function matches( $text, $query ) {
		$fold = function ( $value ) {
			return strtolower( remove_accents( (string) $value ) );
		};
		return false !== strpos( $fold( $text ), $fold( $query ) );
	}

	// What each provider says about itself.

	/**
	 * Name of the platform, as users know it: GlotPress, ...
	 *
	 * @return string
	 */
	abstract public static function name();

	/**
	 * Base URL of a new project: the platform's best-known install.
	 *
	 * @return string
	 */
	abstract public static function default_base_url();

	/**
	 * What the platform calls a catalog, for the settings page: "GlotPress
	 * project", "File", ...
	 *
	 * @return string
	 */
	abstract public static function catalog_label();

	/**
	 * Options a project of this platform has besides its path and locale,
	 * such as GlotPress's translation set. The settings page shows one field
	 * for each.
	 *
	 * @return array[] Keyed by option name: { label, default, pattern }.
	 */
	public static function option_fields() {
		return array();
	}

	// Projects.

	/**
	 * Cleans the provider's options of a project definition, filling in the
	 * defaults.
	 *
	 * @param array $definition Raw definition, with options in "options".
	 * @return array Options.
	 */
	public static function sanitize_options( array $definition ) {
		$raw     = isset( $definition['options'] ) && is_array( $definition['options'] ) ? $definition['options'] : array();
		$options = array();
		foreach ( static::option_fields() as $name => $field ) {
			$value            = strtolower( trim( Translation_Lookup_Input::to_string( $raw[ $name ] ?? '' ) ) );
			$options[ $name ] = '' !== $value ? $value : (string) $field['default'];
		}
		return $options;
	}

	/**
	 * Why a project's options are not valid.
	 *
	 * @param array $options Options, from sanitize_options().
	 * @return string Message; empty when they are valid.
	 */
	public static function validate_options( array $options ) {
		foreach ( static::option_fields() as $name => $field ) {
			if ( ! preg_match( '/' . $field['pattern'] . '/', (string) ( $options[ $name ] ?? '' ) ) ) {
				/* translators: %s: option name, such as Set. */
				return sprintf( __( 'invalid %s.', 'translation-lookup' ), strtolower( $field['label'] ) );
			}
		}
		return '';
	}

	/**
	 * Whether a project is on the install this provider works on.
	 *
	 * @param array $project Project.
	 * @return bool
	 */
	public function is_install_of( array $project ) {
		return ( $project['provider'] ?? '' ) === static::ID && ( $project['base_url'] ?? '' ) === $this->project['base_url'];
	}

	/**
	 * The project's language, as short as users know it: pt/default, pt, ...
	 *
	 * @return string
	 */
	public function language_code() {
		return implode( '/', array_merge( array( $this->project['locale'] ), array_values( (array) $this->project['options'] ) ) );
	}

	// Downloading.

	/**
	 * The catalogs of the project, with their state in its language.
	 *
	 * @return array[]|WP_Error List of { path, name, last_modified, language,
	 *                          wp_locale, translated_count, total_count },
	 *                          where last_modified is '' and the counts 0
	 *                          when the platform does not say.
	 */
	abstract public function resolve_catalogs();

	/**
	 * Downloads a catalog's current translations as a PO file.
	 *
	 * @param string $path Catalog path.
	 * @return string|WP_Error Path of a temporary file the caller must delete.
	 */
	abstract public function download_po( $path );

	// Links.

	/**
	 * A catalog's translations on the platform.
	 *
	 * @param string $path Catalog path.
	 * @return string
	 */
	abstract public function catalog_url( $path );

	/**
	 * Where the block's title links to.
	 *
	 * @param bool $has_root Whether the project's own path is a catalog.
	 * @return string
	 */
	public function title_url( $has_root ) {
		unset( $has_root );
		return $this->catalog_url( $this->project['path'] );
	}

	/**
	 * A string on the platform.
	 *
	 * @param string $path     Catalog path.
	 * @param string $singular Original text.
	 * @return string
	 */
	abstract public function string_url( $path, $singular );

	// The block editor's searches.

	/**
	 * Projects on the install matching a search.
	 *
	 * @param string $query Search, at least two characters.
	 * @return array { results: [{ path, name, type, local }] keyed by path,
	 *               errors: string[] }
	 */
	abstract public function search( $query );

	/**
	 * Languages of a project.
	 *
	 * @param string $path Project path.
	 * @return array[]|WP_Error List of { locale, options, name, wp_locale,
	 *                          percent }, sorted by name.
	 */
	abstract public function languages( $path );

	/**
	 * Kind of project, for the icon next to a search result: plugin, theme,
	 * core or other.
	 *
	 * @param string $path Project path.
	 * @return string
	 */
	public function type_of( $path ) {
		unset( $path );
		return 'other';
	}
}
