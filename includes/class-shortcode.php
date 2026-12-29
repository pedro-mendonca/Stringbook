<?php
/**
 * The [stringbook] shortcode.
 *
 * @package Stringbook
 */

namespace Stringbook;

use WP_Block_Type_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the block's table where there are no blocks, such as the Classic
 * Editor: [stringbook path="wp/dev" locale="pt"]. The project must already be
 * on the site: unlike a block, a shortcode never adds one.
 *
 * @phpstan-import-type Project from Projects
 */
class Shortcode {

	const TAG = 'stringbook';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the shortcode.
	 *
	 * @return void
	 */
	public static function register() {
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Renders the shortcode as the block.
	 *
	 * It uses render_block(), not do_blocks(): inside the_content, do_blocks()
	 * turns wpautop() off, too late for this post, so the next post of the page
	 * would lose its paragraphs.
	 *
	 * @param mixed $atts Shortcode attributes; '' when there are none.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts    = is_array( $atts ) ? $atts : array();
		$project = self::find_project( $atts, Projects::get_all() );
		if ( null === $project ) {
			return '<div class="stringbook stringbook-empty"><p>' . esc_html( self::not_found_message() ) . '</p></div>';
		}

		$project['include'] = isset( $atts['include'] ) ? self::to_list( $atts['include'] ) : array();

		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( Block::NAME );
		$schema     = $block_type && is_array( $block_type->attributes ) ? $block_type->attributes : array();

		return render_block(
			array(
				'blockName'    => Block::NAME,
				'attrs'        => array( 'projects' => array( $project ) ) + self::block_attributes( $atts, $schema ),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}

	/**
	 * The first project that matches every attribute given: project (its id),
	 * address, path, locale, subprojects and the platform's options, such as
	 * GlotPress's set. Without any, the site's only project.
	 *
	 * @param array   $atts     Shortcode attributes.
	 * @param array[] $projects Projects, keyed by id.
	 * @return array|null
	 * @phpstan-param array<mixed> $atts
	 * @phpstan-param array<Project> $projects
	 * @phpstan-return Project|null
	 */
	public static function find_project( array $atts, array $projects ) {
		$matches = self::matching( $atts, $projects );
		$first   = reset( $matches );
		return false === $first ? null : $first;
	}

	/**
	 * A short shortcode that shows a project and no other: its path and locale,
	 * then only what tells it apart from similar projects of the site.
	 *
	 * @param string  $id       Project id.
	 * @param array[] $projects Projects, keyed by id.
	 * @return string '' when there is no such project.
	 * @phpstan-param array<Project> $projects
	 */
	public static function for_project( $id, array $projects ) {
		if ( ! isset( $projects[ $id ] ) ) {
			return '';
		}
		$fields = self::fields( $id, $projects[ $id ] );
		$atts   = array(
			'path'   => $fields['path'],
			'locale' => $fields['locale'],
		);
		$left   = self::matching( $atts, $projects );
		foreach ( array_merge( array_keys( $projects[ $id ]['options'] ), array( 'subprojects', 'address' ) ) as $name ) {
			$fewer = self::matching( array( $name => $fields[ $name ] ), $left );
			if ( count( $fewer ) < count( $left ) ) {
				$atts[ $name ] = $fields[ $name ];
				$left          = $fewer;
			}
		}
		if ( count( $left ) > 1 ) {
			$atts = array( 'project' => $id );
		}
		if ( isset( $atts['subprojects'] ) ) {
			$atts['subprojects'] = '1' === $atts['subprojects'] ? 'true' : 'false';
		}

		$shortcode = '[' . self::TAG;
		foreach ( $atts as $name => $value ) {
			$shortcode .= ' ' . $name . '="' . $value . '"';
		}
		return $shortcode . ']';
	}

	/**
	 * The projects that match every attribute given.
	 *
	 * @param array   $atts     Shortcode attributes.
	 * @param array[] $projects Projects, keyed by id.
	 * @return array[] Keyed by id.
	 * @phpstan-param array<mixed> $atts
	 * @phpstan-param array<Project> $projects
	 * @phpstan-return array<Project>
	 */
	protected static function matching( array $atts, array $projects ) {
		$wanted  = self::wanted( $atts );
		$matches = array();
		foreach ( $projects as $id => $project ) {
			$fields = self::fields( (string) $id, $project );
			$given  = array_intersect_key( $wanted, $fields );
			if ( ! $given && count( $projects ) > 1 ) {
				continue; // Nothing says which one.
			}
			if ( ! array_diff_assoc( $given, $fields ) ) {
				$matches[ $id ] = $project;
			}
		}
		return $matches;
	}

	/**
	 * What a shortcode can find a project by.
	 *
	 * @param string $id      Project id.
	 * @param array  $project Project.
	 * @return array<string>
	 * @phpstan-param Project $project
	 */
	protected static function fields( $id, array $project ) {
		return array(
			'project'     => $id,
			'address'     => $project['base_url'],
			'path'        => $project['path'],
			'locale'      => $project['locale'],
			'subprojects' => $project['subprojects'] ? '1' : '0',
		) + $project['options'];
	}

	/**
	 * The attributes as strings, written as projects store them.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return array<string>
	 * @phpstan-param array<mixed> $atts
	 */
	protected static function wanted( array $atts ) {
		$wanted = array_map( 'trim', array_map( array( Input::class, 'to_string' ), $atts ) );
		foreach ( array( 'path', 'locale' ) as $name ) {
			if ( isset( $wanted[ $name ] ) ) {
				$wanted[ $name ] = strtolower( trim( $wanted[ $name ], '/' ) );
			}
		}
		if ( isset( $wanted['address'] ) ) {
			$wanted['address'] = Projects::base_url( $wanted['address'] );
		}
		if ( isset( $wanted['subprojects'] ) ) {
			$wanted['subprojects'] = self::to_bool( $wanted['subprojects'] ) ? '1' : '0';
		}
		return $wanted;
	}

	/**
	 * Block attributes from the shortcode's, which have the same names in
	 * snake case: show_title is showTitle. WordPress drops invalid values and
	 * fills in the defaults when it renders the block.
	 *
	 * @param array $atts   Shortcode attributes.
	 * @param array $schema The block's attributes, as registered.
	 * @return array
	 * @phpstan-param array<mixed> $atts
	 * @phpstan-param array<mixed> $schema
	 * @phpstan-return array<string, mixed>
	 */
	public static function block_attributes( array $atts, array $schema ) {
		$attributes = array();
		foreach ( $schema as $name => $field ) {
			$name = (string) $name;
			$att  = strtolower( (string) preg_replace( '/[A-Z]/', '_$0', $name ) );
			if ( ! isset( $atts[ $att ] ) || ! is_array( $field ) || in_array( $name, array( 'projects', 'key' ), true ) ) {
				continue;
			}
			switch ( $field['type'] ?? '' ) {
				case 'boolean':
					$attributes[ $name ] = self::to_bool( $atts[ $att ] );
					break;
				case 'number':
					$attributes[ $name ] = absint( Input::to_string( $atts[ $att ] ) );
					break;
				case 'array':
					$attributes[ $name ] = self::to_list( $atts[ $att ] );
					break;
				case 'string':
					$attributes[ $name ] = Input::to_string( $atts[ $att ] );
					break;
			}
		}
		return $attributes;
	}

	/**
	 * A yes or no attribute.
	 *
	 * @param mixed $value Value.
	 * @return bool False for 0, false, no, off and an empty value.
	 */
	protected static function to_bool( $value ) {
		return ! in_array( strtolower( trim( Input::to_string( $value ) ) ), array( '', '0', 'false', 'no', 'off' ), true );
	}

	/**
	 * A comma-separated attribute, without spaces around the values.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 * @phpstan-return list<string>
	 */
	protected static function to_list( $value ) {
		return array_values( array_diff( array_map( 'trim', Input::to_list( $value ) ), array( '' ) ) );
	}

	/**
	 * What the shortcode says when it finds no project.
	 *
	 * @return string
	 */
	protected static function not_found_message() {
		return current_user_can( 'edit_posts' )
			? __( 'No project matches this shortcode. Check its attributes, and that the project is in Settings › Stringbook › Projects.', 'stringbook' )
			: __( 'The translations for this table are not available yet.', 'stringbook' );
	}
}
