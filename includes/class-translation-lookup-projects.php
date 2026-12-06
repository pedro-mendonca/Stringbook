<?php
/**
 * Projects: what the plugin downloads translations of.
 *
 * @package Translation_Lookup
 */

defined( 'ABSPATH' ) || exit;

/**
 * A project is a project on a translation platform (see
 * Translation_Lookup_Provider), optionally with its sub-projects, in one
 * language, on an install whose address is allowed.
 *
 * Its fields, for example:
 *
 *     provider     glotpress
 *     base_url     https://translate.wordpress.org
 *     path         wp/dev
 *     locale       pt
 *     options      the provider's own, such as array( 'set' => 'default' )
 *     subprojects  true
 *     label        name in the settings page and the block editor
 *
 * Projects come from two places: the settings page ("manual", option
 * translation_lookup_projects) and the blocks that use them ("block", option
 * translation_lookup_block_projects, managed by
 * Translation_Lookup_Block_Projects). Each is downloaded as one catalog, or
 * one per sub-project; see Translation_Lookup_Sync.
 *
 * Projects added by blocks also have used_in (post ids) and added (time); a
 * project from get_all() has its origin; a block's definition, from
 * normalize(), its include (sub-project paths).
 *
 * @phpstan-type Project array{label: string, provider: string, base_url: string, path: string, locale: string, options: array<string>, subprojects: bool, origin?: string, include?: list<string>, used_in?: list<int>, added?: int}
 */
class Translation_Lookup_Projects {

	const OPTION       = 'translation_lookup_projects';
	const BLOCK_OPTION = 'translation_lookup_block_projects';
	const HOSTS_OPTION = 'translation_lookup_allowed_hosts';

	/**
	 * Every project, keyed by id: the settings page's first, in their order,
	 * then those added by blocks. Each has an "origin" of manual or block.
	 *
	 * @return array[]
	 * @phpstan-return array<Project>
	 */
	public static function get_all() {
		return self::merge( self::get_manual(), self::get_block() );
	}

	/**
	 * Projects from the settings page.
	 *
	 * @return array[]
	 * @phpstan-return array<Project>
	 */
	public static function get_manual() {
		return self::typed_list( get_option( self::OPTION, array() ) );
	}

	/**
	 * The projects of an option, each with the type of its fields.
	 *
	 * @param mixed $value Option value.
	 * @return array[]
	 * @phpstan-return array<Project>
	 */
	public static function typed_list( $value ) {
		return array_map( array( __CLASS__, 'typed' ), is_array( $value ) ? array_filter( $value, 'is_array' ) : array() );
	}

	/**
	 * A stored project with the type of each field. The fields were cleaned
	 * when it was saved; they are not cleaned again, so a project of a
	 * provider that is not active stays as it is.
	 *
	 * @param array $raw Stored project.
	 * @return array
	 * @phpstan-param array<mixed> $raw
	 * @phpstan-return Project
	 */
	public static function typed( array $raw ) {
		$project = array(
			'label'       => Translation_Lookup_Input::to_string( $raw['label'] ?? '' ),
			'provider'    => Translation_Lookup_Input::to_string( $raw['provider'] ?? '' ),
			'base_url'    => Translation_Lookup_Input::to_string( $raw['base_url'] ?? '' ),
			'path'        => Translation_Lookup_Input::to_string( $raw['path'] ?? '' ),
			'locale'      => Translation_Lookup_Input::to_string( $raw['locale'] ?? '' ),
			'options'     => is_array( $raw['options'] ?? null ) ? array_map( array( 'Translation_Lookup_Input', 'to_string' ), $raw['options'] ) : array(),
			'subprojects' => ! empty( $raw['subprojects'] ),
		);
		if ( isset( $raw['origin'] ) ) {
			$project['origin'] = Translation_Lookup_Input::to_string( $raw['origin'] );
		}
		if ( isset( $raw['include'] ) ) {
			$project['include'] = array_values( array_filter( Translation_Lookup_Input::to_list( $raw['include'] ) ) );
		}
		if ( isset( $raw['used_in'] ) ) {
			$project['used_in'] = array_values( array_filter( array_map( 'absint', Translation_Lookup_Input::to_list( $raw['used_in'] ) ) ) );
		}
		if ( isset( $raw['added'] ) ) {
			$project['added'] = absint( Translation_Lookup_Input::to_string( $raw['added'] ) );
		}
		return $project;
	}

	/**
	 * Removes a settings page project. Its strings go with it (through the
	 * option's update hook, Translation_Lookup_Sync::manual_projects_updated()).
	 *
	 * @param string $id Project id.
	 * @return bool Whether it existed.
	 */
	public static function remove_manual( $id ) {
		$projects = self::get_manual();
		if ( ! isset( $projects[ $id ] ) ) {
			return false;
		}
		unset( $projects[ $id ] );
		// Saved as they are: the sanitize callback is for the form's rows.
		remove_filter( 'sanitize_option_' . self::OPTION, array( __CLASS__, 'sanitize' ) );
		update_option( self::OPTION, $projects );
		return true;
	}

	/**
	 * Projects added by blocks.
	 *
	 * @return array[]
	 * @phpstan-return array<Project>
	 */
	public static function get_block() {
		return self::typed_list( get_option( self::BLOCK_OPTION, array() ) );
	}

	/**
	 * Combines both lists, marking each project with its origin.
	 *
	 * @param array $manual Manual projects.
	 * @param array $block  Block projects.
	 * @return array[]
	 * @phpstan-param array<Project> $manual
	 * @phpstan-param array<Project> $block
	 * @phpstan-return array<Project>
	 */
	public static function merge( array $manual, array $block ) {
		$all = array();
		foreach ( $manual as $id => $project ) {
			$all[ $id ] = array_merge( $project, array( 'origin' => 'manual' ) );
		}
		foreach ( $block as $id => $project ) {
			if ( ! isset( $all[ $id ] ) ) {
				$all[ $id ] = array_merge( $project, array( 'origin' => 'block' ) );
			}
		}
		return $all;
	}

	/**
	 * One project.
	 *
	 * @param string $id Project id.
	 * @return array|null
	 * @phpstan-return Project|null
	 */
	public static function get( $id ) {
		$all = self::get_all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * The provider of a project.
	 *
	 * @param array $project Project.
	 * @return Translation_Lookup_Provider|WP_Error
	 * @phpstan-param Project $project
	 */
	public static function provider( array $project ) {
		return Translation_Lookup_Provider::for_project( $project );
	}

	/**
	 * Options of a project, sorted by name, so equal options compare equal.
	 *
	 * @param array $project Project.
	 * @return array
	 * @phpstan-param Project $project
	 * @phpstan-return array<string>
	 */
	protected static function sorted_options( array $project ) {
		$options = $project['options'];
		ksort( $options );
		return $options;
	}

	/**
	 * Identifies what a project downloads, whatever its id or label.
	 *
	 * @param array $project Project or block definition, normalized.
	 * @return string
	 * @phpstan-param Project $project
	 */
	public static function key( array $project ) {
		return md5(
			implode(
				'|',
				array(
					'' !== $project['provider'] ? $project['provider'] : Translation_Lookup_Provider::default_id(),
					$project['base_url'],
					$project['path'],
					$project['locale'],
					wp_json_encode( self::sorted_options( $project ) ),
					empty( $project['subprojects'] ) ? '0' : '1',
				)
			)
		);
	}

	/**
	 * Identifies what a catalog's stored strings were fetched from: the same
	 * install and language. A change of either forces a fresh download.
	 *
	 * @param array $project Project.
	 * @return string
	 * @phpstan-param Project $project
	 */
	public static function fingerprint( array $project ) {
		return md5(
			implode(
				'|',
				array(
					'' !== $project['provider'] ? $project['provider'] : Translation_Lookup_Provider::default_id(),
					$project['base_url'],
					$project['locale'],
					wp_json_encode( self::sorted_options( $project ) ),
				)
			)
		);
	}

	/**
	 * Finds the id of the project, of either origin, that downloads the same
	 * thing as a definition.
	 *
	 * @param array $definition Normalized definition.
	 * @return string|null
	 * @phpstan-param Project $definition
	 */
	public static function find_id( array $definition ) {
		$key = self::key( $definition );
		foreach ( self::get_all() as $id => $project ) {
			if ( self::key( $project ) === $key ) {
				return $id;
			}
		}
		return null;
	}

	/**
	 * Cleans the fields of a project definition and fills in the defaults,
	 * without validating it.
	 *
	 * @param array $definition Raw definition.
	 * @return array|null Project; null without a path or for an unknown
	 *                    provider.
	 * @phpstan-param array<mixed> $definition
	 * @phpstan-return Project|null
	 */
	public static function clean( array $definition ) {
		$provider   = sanitize_key( Translation_Lookup_Input::to_string( $definition['provider'] ?? '' ) );
		$provider   = '' !== $provider ? $provider : Translation_Lookup_Provider::default_id();
		$class_name = Translation_Lookup_Provider::class_of( $provider );
		$path       = strtolower( trim( Translation_Lookup_Input::to_string( $definition['path'] ?? '' ), "/ \t\n\r" ) );
		if ( null === $class_name || '' === $path ) {
			return null;
		}
		$base_url = self::base_url( Translation_Lookup_Input::to_string( $definition['base_url'] ?? '' ) );
		return array(
			'label'       => sanitize_text_field( Translation_Lookup_Input::to_string( $definition['label'] ?? '' ) ),
			'provider'    => $provider,
			'base_url'    => '' !== $base_url ? $base_url : $class_name::default_base_url(),
			'path'        => $path,
			'locale'      => strtolower( trim( Translation_Lookup_Input::to_string( $definition['locale'] ?? '' ) ) ),
			'options'     => $class_name::sanitize_options( $definition ),
			'subprojects' => ! empty( $definition['subprojects'] ),
		);
	}

	/**
	 * Why a clean project is not valid.
	 *
	 * @param array $project Project, from clean().
	 * @return string Message; empty when it is valid.
	 * @phpstan-param Project $project
	 */
	public static function validate( array $project ) {
		if ( ! self::is_allowed_url( $project['base_url'] ) ) {
			return __( 'the address is not in the allowed addresses list.', 'translation-lookup' );
		}
		if ( ! self::is_valid_path( $project['path'] ) ) {
			return __( 'invalid project path.', 'translation-lookup' );
		}
		if ( ! preg_match( '/^[a-z0-9_-]+$/', $project['locale'] ) ) {
			return __( 'invalid locale.', 'translation-lookup' );
		}
		$class_name = Translation_Lookup_Provider::class_of( $project['provider'] );
		return null === $class_name ? __( 'Unknown translation platform.', 'translation-lookup' ) : $class_name::validate_options( $project['options'] );
	}

	/**
	 * Cleans a project definition coming from a block attribute.
	 *
	 * @param mixed $definition Raw definition.
	 * @return array|WP_Error Project without id, with "include": the
	 *                        sub-projects the block shows, empty for all.
	 * @phpstan-return Project|WP_Error
	 */
	public static function normalize( $definition ) {
		$project = is_array( $definition ) ? self::clean( $definition ) : null;
		if ( null === $project ) {
			return new WP_Error( 'translation_lookup_invalid', __( 'invalid project.', 'translation-lookup' ) );
		}
		$error = self::validate( $project );
		if ( $error ) {
			return new WP_Error( 'translation_lookup_invalid', $error );
		}
		if ( '' === $project['label'] ) {
			$project['label'] = $project['path'];
		}
		$project['include'] = self::included_paths( $project['path'], Translation_Lookup_Input::to_list( $definition['include'] ?? array() ) );
		return $project;
	}

	/**
	 * The paths of a block's sub-project choice that are in the project.
	 *
	 * @param string $path  Project path.
	 * @param array  $paths Paths chosen.
	 * @return string[]
	 * @phpstan-param array<string> $paths
	 * @phpstan-return list<string>
	 */
	public static function included_paths( $path, array $paths ) {
		$kept = array();
		foreach ( $paths as $include ) {
			$include = strtolower( trim( $include, '/ ' ) );
			if ( self::is_valid_path( $include ) && ( $include === $path || 0 === strpos( $include, $path . '/' ) ) ) {
				$kept[] = $include;
			}
		}
		return array_values( array_unique( $kept ) );
	}

	/**
	 * Sanitizes the projects setting from the admin form rows.
	 *
	 * @param mixed $rows Raw rows.
	 * @return array[]
	 * @phpstan-return array<Project>
	 */
	public static function sanitize( $rows ) {
		$clean = array();
		if ( ! is_array( $rows ) ) {
			return $clean;
		}

		foreach ( $rows as $key => $row ) {
			$project = self::sanitize_row( $row );
			if ( ! $project || ! is_array( $row ) ) {
				continue; // Removed or empty "add" row.
			}

			$error = self::validate( $project );
			if ( $error ) {
				if ( function_exists( 'add_settings_error' ) ) {
					add_settings_error( self::OPTION, 'translation_lookup_invalid_' . count( $clean ), sprintf( '%s: %s', esc_html( $project['path'] ), esc_html( $error ) ) );
				}
				continue;
			}
			if ( '' === $project['label'] ) {
				$project['label'] = $project['path'];
			}

			// Existing rows keep their id; already-clean values are keyed by it.
			$id           = self::unique_id( self::row_id( $row, $key, $project ), $clean );
			$clean[ $id ] = $project;
		}
		return $clean;
	}

	/**
	 * Cleans one submitted row, before validation.
	 *
	 * @param mixed $row Submitted row.
	 * @return array|null Project, or null for a removed or empty row.
	 * @phpstan-return Project|null
	 */
	public static function sanitize_row( $row ) {
		if ( ! is_array( $row ) || ! empty( $row['delete'] ) ) {
			return null;
		}
		return self::clean( $row );
	}

	/**
	 * Id of a row: the one it has, or one made from its path and language.
	 *
	 * @param array      $row     Submitted row.
	 * @param int|string $key     Its key in the submitted rows.
	 * @param array      $project Clean project.
	 * @return string
	 * @phpstan-param array<mixed> $row
	 * @phpstan-param Project $project
	 */
	public static function row_id( array $row, $key, array $project ) {
		$id = sanitize_key( Translation_Lookup_Input::to_string( $row['id'] ?? ( is_string( $key ) ? $key : '' ) ) );
		if ( '' !== $id ) {
			return $id;
		}
		$parts = array_merge( array( str_replace( '/', '-', $project['path'] ), $project['locale'] ), array_values( $project['options'] ) );
		return (string) substr( sanitize_key( implode( '-', $parts ) ), 0, 56 );
	}

	/**
	 * An id not used yet: the one given, or it with -2, -3, … appended.
	 *
	 * @param string $id    Wanted id.
	 * @param array  $taken Rows keyed by id.
	 * @return string
	 */
	public static function unique_id( $id, array $taken ) {
		$unique = $id;
		for ( $i = 2; isset( $taken[ $unique ] ); $i++ ) {
			$unique = $id . '-' . $i;
		}
		return $unique;
	}

	/**
	 * Whether a project path is made of plain segments (no "." or "..").
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_valid_path( $path ) {
		if ( ! preg_match( '#^[a-z0-9._-]+(/[a-z0-9._-]+)*$#', $path ) ) {
			return false;
		}
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '.' === $segment || '..' === $segment ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Allowed addresses before the setting is saved: the hosts of the
	 * providers' best-known installs.
	 *
	 * @return string[]
	 */
	public static function default_hosts() {
		$hosts = array();
		foreach ( Translation_Lookup_Provider::providers() as $class_name ) {
			$hosts[] = self::address( $class_name::default_base_url() );
		}
		return array_values( array_unique( array_filter( $hosts ) ) );
	}

	/**
	 * Addresses the plugin may download translations from: a host,
	 * or a host and a folder (see address()).
	 *
	 * @return string[]
	 */
	public static function allowed_hosts() {
		$hosts = get_option( self::HOSTS_OPTION, null );
		$hosts = null === $hosts ? self::default_hosts() : Translation_Lookup_Input::to_list( $hosts );
		/**
		 * Filters the addresses the plugin may download translations from.
		 *
		 * @param string[] $hosts Host names, or a host and a folder such as
		 *                        translate.example.com/glotpress.
		 */
		return array_values( array_unique( array_filter( array_map( array( __CLASS__, 'address' ), (array) apply_filters( 'translation_lookup_allowed_hosts', $hosts ) ) ) ) );
	}

	/**
	 * Whether a base URL is http(s) on an allowed host.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_allowed_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		$address = self::address( $url );
		foreach ( self::allowed_hosts() as $allowed ) {
			// A host allows every folder on it; a host and folder, that folder.
			if ( $address === $allowed || 0 === strpos( $address . '/', $allowed . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sanitizes the allowed hosts setting (one per line).
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	public static function sanitize_hosts( $value ) {
		$lines = is_array( $value ) ? $value : preg_split( '/[\s,]+/', Translation_Lookup_Input::to_string( $value ) );
		if ( false === $lines ) {
			$lines = array();
		}
		$addresses = array();
		foreach ( $lines as $line ) {
			$address = self::address( Translation_Lookup_Input::to_string( $line ) );
			if ( '' !== $address ) {
				$addresses[] = $address;
			}
		}
		return array_values( array_unique( $addresses ) );
	}

	/**
	 * The address of a translation platform install, without the scheme: its host, and
	 * the folder it is in, if any (translate.example.com/glotpress). Accepts
	 * a bare host and any URL of the install, such as a pasted projects page.
	 *
	 * @param string $url Host or URL.
	 * @return string Empty when it is not a valid address.
	 */
	public static function address( $url ) {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( false === strpos( $url, '://' ) ? 'https://' . $url : $url );
		$host  = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		if ( ! preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
			return '';
		}
		$path = isset( $parts['path'] ) ? strtolower( $parts['path'] ) : '';
		// Everything from GlotPress's own pages on: /projects/…, /api/…, /languages/….
		$path = (string) preg_replace( '#/(projects|api|languages|profile|login)(/.*)?$#', '', $path );
		$path = trim( $path, '/' );
		if ( '' !== $path && ! preg_match( '#^[a-z0-9._~-]+(/[a-z0-9._~-]+)*$#', $path ) ) {
			return '';
		}
		return $host . ( '' !== $path ? '/' . $path : '' );
	}

	/**
	 * A project's base URL from what was typed or chosen: https, no trailing
	 * slash and no GlotPress page after it.
	 *
	 * @param string $url Host or URL.
	 * @return string Empty when invalid.
	 */
	public static function base_url( $url ) {
		$url     = trim( (string) $url );
		$address = self::address( $url );
		if ( '' === $address ) {
			return '';
		}
		$scheme = 0 === strpos( strtolower( $url ), 'http://' ) ? 'http://' : 'https://';
		return $scheme . $address;
	}
}
