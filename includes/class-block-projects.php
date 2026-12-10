<?php
/**
 * Projects added by blocks.
 *
 * @package Stringbook
 */

namespace Stringbook;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the list of projects used by Stringbook blocks.
 *
 * When a post is saved, the projects its blocks use are added (if the user
 * may add projects) and the post is recorded as using them. A block project
 * that no post uses any more is removed, and with it its strings.
 *
 * @phpstan-import-type Project from Projects
 */
class Block_Projects {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_after_insert_post', array( __CLASS__, 'post_saved' ), 10, 2 );
		add_action( 'trashed_post', array( __CLASS__, 'post_removed' ) );
		add_action( 'deleted_post', array( __CLASS__, 'post_removed' ) );
	}

	/**
	 * Whether the current user may make the site download a new project.
	 *
	 * @return bool
	 */
	public static function current_user_can_add() {
		/**
		 * Filters the capability needed to add a project from a block.
		 * Users without it can only pick projects that are already on the site.
		 *
		 * @param string $capability Capability. Default manage_options.
		 */
		return current_user_can( apply_filters( 'stringbook_add_project_capability', 'manage_options' ) );
	}

	/**
	 * Project definitions used by the Stringbook blocks in some content.
	 *
	 * @param string $content Post content.
	 * @return array[] Normalized definitions, keyed by Projects::key().
	 * @phpstan-return array<string, Project>
	 */
	public static function definitions_in( $content ) {
		if ( false === strpos( (string) $content, '<!-- wp:' . Block::NAME ) ) {
			return array();
		}
		$found = array();
		self::collect( parse_blocks( $content ), $found );
		return $found;
	}

	/**
	 * Walks blocks and their inner blocks.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param array $found  Definitions found so far.
	 * @return void
	 * @phpstan-param array<mixed> $blocks
	 * @phpstan-param array<string, Project> $found
	 */
	protected static function collect( array $blocks, array &$found ) {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
			if ( Block::NAME === ( $block['blockName'] ?? null ) && ! empty( $attrs['projects'] ) && is_array( $attrs['projects'] ) ) {
				// A block shows one project: the first definition.
				$project = Projects::normalize( reset( $attrs['projects'] ) );
				if ( ! is_wp_error( $project ) ) {
					$found[ Projects::key( $project ) ] = $project;
				}
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::collect( $block['innerBlocks'], $found );
			}
		}
	}

	/**
	 * Whether a post's content counts as using its blocks' projects.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	protected static function counts( WP_Post $post ) {
		return 'revision' !== $post->post_type && ! in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true );
	}

	/**
	 * Registers the projects of a saved post and updates which posts use what.
	 *
	 * @param int   $post_id Post id.
	 * @param mixed $post    Post, from the save_post hook.
	 * @return void
	 */
	public static function post_saved( $post_id, $post ) {
		if ( ! $post instanceof WP_Post || 'revision' === $post->post_type ) {
			return;
		}
		$definitions = self::counts( $post ) ? self::definitions_in( $post->post_content ) : array();

		$manual  = Projects::get_manual();
		$changed = false;
		$can_add = self::current_user_can_add();

		// Forget this post everywhere, then record it again where it applies.
		$block = self::forget_post( Projects::get_block(), (int) $post_id, $changed );

		foreach ( $definitions as $key => $definition ) {
			$id = self::find_in( $key, $manual, $block );
			if ( null === $id && $can_add ) {
				$id           = self::block_id( $key );
				$block[ $id ] = self::new_project( $definition );
			}
			if ( null !== $id && isset( $block[ $id ] ) ) {
				$block[ $id ]['used_in'][] = (int) $post_id;
				$changed                   = true;
			}
		}

		$block = self::without_unused( $block, $changed );
		if ( $changed ) {
			update_option( Projects::BLOCK_OPTION, $block, false );
		}
	}

	/**
	 * A trashed or deleted post stops using its projects.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function post_removed( $post_id ) {
		$block   = Projects::get_block();
		$changed = false;
		foreach ( $block as $id => $project ) {
			$used = (array) ( $project['used_in'] ?? array() );
			if ( in_array( (int) $post_id, array_map( 'intval', $used ), true ) ) {
				$block[ $id ]['used_in'] = array_values( array_diff( array_map( 'intval', $used ), array( (int) $post_id ) ) );
				$changed                 = true;
			}
		}
		$block = self::without_unused( $block, $changed );
		if ( $changed ) {
			update_option( Projects::BLOCK_OPTION, $block, false );
		}
	}

	/**
	 * Recounts which posts use which block project by reading every post that
	 * has the block, and removes the projects no post uses. Run before each
	 * scheduled sync, so the list stays right even after imports or direct
	 * database changes.
	 *
	 * @param string[] $adopt Keys (Projects::key()) of projects an
	 *                        administrator just removed from the settings page.
	 *                        Blocks that still show one of them keep it as a
	 *                        block project. Other projects that blocks use but
	 *                        no project covers are never added here: they were
	 *                        saved by users who may not add projects.
	 * @return void
	 */
	public static function rebuild_usage( array $adopt = array() ) {
		$block = Projects::get_block();
		if ( ! $block && ! $adopt ) {
			return;
		}

		list( $usage, $definitions ) = self::usage_in_posts();

		$changed = false;
		if ( $adopt ) {
			$block = self::adopt( $block, array_intersect_key( $definitions, array_flip( $adopt ) ), Projects::get_manual(), $changed );
		}
		$block = self::apply_usage( $block, $usage, $changed );
		$block = self::without_unused( $block, $changed );
		if ( $changed ) {
			update_option( Projects::BLOCK_OPTION, $block, false );
		}
	}

	/**
	 * The blocks' projects in all posts that hold the block.
	 *
	 * @return array array( usage: post ids by project key, definitions by key ).
	 * @phpstan-return array{0: array<string, list<int>>, 1: array<string, Project>}
	 */
	protected static function usage_in_posts() {
		$wpdb = Database::wpdb();
		$like = '%' . $wpdb->esc_like( '<!-- wp:' . Block::NAME ) . '%';
		$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_type <> 'revision' AND post_status NOT IN ('trash','auto-draft','inherit')", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$usage       = array();
		$definitions = array();
		foreach ( $ids as $post_id ) {
			$post = get_post( (int) $post_id );
			if ( ! $post ) {
				continue;
			}
			foreach ( self::definitions_in( $post->post_content ) as $key => $definition ) {
				$usage[ $key ][]     = (int) $post_id;
				$definitions[ $key ] = $definition;
			}
		}
		return array( $usage, $definitions );
	}

	/**
	 * Adds a block project for each definition no project has yet.
	 *
	 * @param array $block       Block projects.
	 * @param array $definitions Definitions by key.
	 * @param array $manual      Manual projects.
	 * @param bool  $changed     Set to true when a project is added.
	 * @return array Block projects.
	 * @phpstan-param array<Project> $block
	 * @phpstan-param array<string, Project> $definitions
	 * @phpstan-param array<Project> $manual
	 * @phpstan-return array<Project>
	 */
	public static function adopt( array $block, array $definitions, array $manual, &$changed ) {
		foreach ( $definitions as $key => $definition ) {
			if ( null === self::find_in( $key, $manual, $block ) ) {
				$block[ self::block_id( $key ) ] = self::new_project( $definition );
				$changed                         = true;
			}
		}
		return $block;
	}

	/**
	 * Sets where each block project is used.
	 *
	 * @param array $block   Block projects.
	 * @param array $usage   Post ids by project key.
	 * @param bool  $changed Set to true when a project's posts change.
	 * @return array Block projects.
	 * @phpstan-param array<Project> $block
	 * @phpstan-param array<string, list<int>> $usage
	 * @phpstan-return array<Project>
	 */
	public static function apply_usage( array $block, array $usage, &$changed ) {
		foreach ( $block as $id => $project ) {
			$key  = Projects::key( $project );
			$used = isset( $usage[ $key ] ) ? array_values( array_unique( $usage[ $key ] ) ) : array();
			sort( $used );
			$before = self::used_in( $project );
			sort( $before );
			if ( $used !== $before ) {
				$block[ $id ]['used_in'] = $used;
				$changed                 = true;
			}
		}
		return $block;
	}

	/**
	 * Removes a post from the posts each block project is used in.
	 *
	 * @param array $block   Block projects.
	 * @param int   $post_id Post ID.
	 * @param bool  $changed Set to true when a project was used in the post.
	 * @return array Block projects.
	 * @phpstan-param array<Project> $block
	 * @phpstan-return array<Project>
	 */
	public static function forget_post( array $block, $post_id, &$changed ) {
		foreach ( $block as $id => $project ) {
			$before = self::used_in( $project );
			$used   = array_values( array_diff( $before, array( $post_id ) ) );
			if ( count( $used ) !== count( $before ) ) {
				$block[ $id ]['used_in'] = $used;
				$changed                 = true;
			}
		}
		return $block;
	}

	/**
	 * Posts a block project is used in.
	 *
	 * @param array $project Block project.
	 * @return int[]
	 * @phpstan-param Project $project
	 * @phpstan-return list<int>
	 */
	public static function used_in( array $project ) {
		return array_map( 'intval', (array) ( $project['used_in'] ?? array() ) );
	}

	/**
	 * Id of the block project made from a definition key.
	 *
	 * @param string $key Project key.
	 * @return string
	 */
	public static function block_id( $key ) {
		return 'blk_' . substr( $key, 0, 12 );
	}

	/**
	 * A new block project from a block's definition, used nowhere yet.
	 *
	 * @param array $definition Definition from the block.
	 * @return array
	 * @phpstan-param Project $definition
	 * @phpstan-return Project
	 */
	public static function new_project( array $definition ) {
		$project = $definition;
		unset( $project['include'] );
		$project['used_in'] = array();
		$project['added']   = time();
		return $project;
	}

	/**
	 * Finds a project with the given key in either list.
	 *
	 * @param string $key    Project key.
	 * @param array  $manual Manual projects.
	 * @param array  $block  Block projects.
	 * @return string|null Id.
	 * @phpstan-param array<Project> $manual
	 * @phpstan-param array<Project> $block
	 */
	protected static function find_in( $key, array $manual, array $block ) {
		foreach ( Projects::merge( $manual, $block ) as $id => $project ) {
			if ( Projects::key( $project ) === $key ) {
				return $id;
			}
		}
		return null;
	}

	/**
	 * Drops block projects that no post uses.
	 *
	 * @param array $block   Block projects.
	 * @param bool  $changed Set to true if any was dropped.
	 * @return array
	 * @phpstan-param array<Project> $block
	 * @phpstan-return array<Project>
	 */
	protected static function without_unused( array $block, &$changed ) {
		foreach ( $block as $id => $project ) {
			$block[ $id ]['used_in'] = array_values( array_unique( array_map( 'intval', (array) ( $project['used_in'] ?? array() ) ) ) );
			if ( ! $block[ $id ]['used_in'] ) {
				unset( $block[ $id ] );
				$changed = true;
			}
		}
		return $block;
	}
}
