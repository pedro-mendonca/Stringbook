<?php
/**
 * Database schema and queries.
 *
 * @package Stringbook
 */

namespace Stringbook;

use WP_Error;
use wpdb;

defined( 'ABSPATH' ) || exit;

// The plugin's data lives in its own tables, which only $wpdb can reach, and
// their names come from $wpdb->prefix. Values always go through prepare().
// Pages and searches read live rows; the sync replaces them.
// phpcs:disable WordPress.DB.DirectDatabaseQuery

/**
 * Two tables: one row per catalog (a set of translations downloaded as one PO
 * file, see Provider), one row per translated string.
 *
 * The rows as $wpdb returns them, with every column as a string:
 *
 * @phpstan-type Catalog_Row object{id: string, project_id: string, path: string, name: string, fingerprint: string, last_modified: string, string_count: string, plural_forms: string, language: string, wp_locale: string, translated_count: string, total_count: string, synced_at: string|null}
 * @phpstan-type Search_Args array{search: string, scope: string, with: list<string>, case: bool, orderby: string, order: string, catalogs: list<int>, projects: list<string>, page: int, per_page: int}
 * @phpstan-type Po_Row array{context: string|null, singular: string, plural: string|null, translations: list<string>, comments: string|null, refs: string|null}
 * @phpstan-type String_Row object{id: string, catalog_id: string, position: string, context: string|null, singular: string, plural: string|null, translations: string, translation: string, comments: string|null, refs: string|null, project_id: string, path: string, catalog_name: string, plural_forms: string}
 */
class Database {

	/**
	 * Rows per multi-row INSERT.
	 */
	const INSERT_BATCH = 200;

	/**
	 * Option with the database's error when the tables could not be created.
	 */
	const ERROR_OPTION = 'stringbook_install_error';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );
	}

	/**
	 * WordPress's database object, typed.
	 *
	 * @return wpdb
	 */
	public static function wpdb() {
		/**
		 * The global set up by WordPress.
		 *
		 * @var wpdb $wpdb
		 */
		global $wpdb;
		return $wpdb;
	}

	/**
	 * Catalogs table name.
	 *
	 * @return string
	 */
	public static function catalogs_table() {
		$wpdb = self::wpdb();
		return $wpdb->prefix . 'stringbook_catalogs';
	}

	/**
	 * Strings table name.
	 *
	 * @return string
	 */
	public static function strings_table() {
		$wpdb = self::wpdb();
		return $wpdb->prefix . 'stringbook_strings';
	}

	/**
	 * Runs the installer when the schema version changed, or when the tables
	 * could not be created before. In the admin only, as core upgrades its
	 * own tables: a site whose database refuses the tables does not try again
	 * on every visit.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$version = get_option( 'stringbook_db_version' );
		if ( STRINGBOOK_DB_VERSION === $version ) {
			return;
		}
		self::install();
	}

	/**
	 * Creates or updates the tables.
	 *
	 * The site's default collation (utf8mb4_unicode_ci or _520_ci) makes LIKE
	 * searches case and accent insensitive: "accao" finds "acção".
	 *
	 * Indexes stay within 1000 bytes in utf8mb4, so that they work on MyISAM
	 * too: varchar(191) for a single column, as in core, and project_id
	 * (Projects::ID_LENGTH) and path together for the unique key.
	 *
	 * The database version is saved only once both tables exist. Otherwise
	 * the database's error is kept for the admin notice, and maybe_upgrade()
	 * tries again on the next admin page.
	 *
	 * @return bool Whether both tables exist.
	 */
	public static function install() {
		$wpdb = self::wpdb();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate  = $wpdb->get_charset_collate();
		$catalogs = self::catalogs_table();
		$strings  = self::strings_table();

		$tables = array(
			$catalogs => "CREATE TABLE {$catalogs} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	project_id varchar(" . Projects::ID_LENGTH . ") NOT NULL,
	path varchar(191) NOT NULL,
	name varchar(255) NOT NULL DEFAULT '',
	fingerprint char(32) NOT NULL DEFAULT '',
	last_modified varchar(64) NOT NULL DEFAULT '',
	string_count int(10) unsigned NOT NULL DEFAULT 0,
	plural_forms varchar(255) NOT NULL DEFAULT '',
	language varchar(255) NOT NULL DEFAULT '',
	wp_locale varchar(32) NOT NULL DEFAULT '',
	translated_count int(10) unsigned NOT NULL DEFAULT 0,
	total_count int(10) unsigned NOT NULL DEFAULT 0,
	synced_at datetime DEFAULT NULL,
	PRIMARY KEY  (id),
	UNIQUE KEY project_path (project_id,path)
) {$collate};",
			$strings  => "CREATE TABLE {$strings} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	catalog_id bigint(20) unsigned NOT NULL,
	position int(10) unsigned NOT NULL DEFAULT 0,
	context text DEFAULT NULL,
	singular text NOT NULL,
	plural text DEFAULT NULL,
	translations longtext NOT NULL,
	translation text NOT NULL,
	comments text DEFAULT NULL,
	refs text DEFAULT NULL,
	PRIMARY KEY  (id),
	KEY catalog_position (catalog_id,position)
) {$collate};",
		);

		// One table at a time: $wpdb->last_error only holds the last query's
		// error. Errors are kept, not printed: output during the activation
		// makes WordPress report "unexpected output".
		$errors   = array();
		$suppress = $wpdb->suppress_errors();
		foreach ( $tables as $table => $sql ) {
			dbDelta( $sql );
			$error = $wpdb->last_error;
			if ( ! self::table_exists( $table ) ) {
				$errors[] = '' !== $error ? $error : $table;
			}
		}
		$wpdb->suppress_errors( $suppress );

		if ( $errors ) {
			update_option( self::ERROR_OPTION, implode( ' ', $errors ), false );
			return false;
		}

		delete_option( self::ERROR_OPTION );
		update_option( 'stringbook_db_version', STRINGBOOK_DB_VERSION, false );
		return true;
	}

	/**
	 * Whether a table exists. A query rather than SHOW TABLES, which does not
	 * list temporary tables (the test suite makes every table temporary).
	 *
	 * Call it with errors suppressed: a missing table is an error.
	 *
	 * @param string $table Table name, from catalogs_table() or strings_table().
	 * @return bool
	 */
	protected static function table_exists( $table ) {
		$wpdb = self::wpdb();
		return false !== $wpdb->query( "SELECT 1 FROM {$table} LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Drops both tables, and removes the options about them.
	 *
	 * @return void
	 */
	public static function uninstall() {
		$wpdb = self::wpdb();
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::strings_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::catalogs_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		delete_option( 'stringbook_db_version' );
		delete_option( self::ERROR_OPTION );
	}

	/**
	 * All catalogs, ordered by project order and path.
	 *
	 * @param string[] $project_ids Limit to these projects; empty for all.
	 * @return object[]
	 * @phpstan-return Catalog_Row[]
	 */
	public static function get_catalogs( array $project_ids = array() ) {
		$wpdb  = self::wpdb();
		$table = self::catalogs_table();
		$sql   = "SELECT * FROM {$table}";
		if ( $project_ids ) {
			$sql .= ' WHERE project_id IN (' . implode( ',', array_fill( 0, count( $project_ids ), '%s' ) ) . ')';
			$sql  = $wpdb->prepare( $sql, $project_ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		/**
		 * The catalogs' rows.
		 *
		 * @var Catalog_Row[] $rows
		 */
		$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return self::sort_catalogs( $rows, array_keys( Projects::get_all() ) );
	}

	/**
	 * Sorts catalogs by the order of their projects, then by path.
	 *
	 * @param object[] $catalogs    Catalogs.
	 * @param string[] $project_ids Project ids, in order.
	 * @return object[]
	 * @phpstan-param Catalog_Row[] $catalogs
	 * @phpstan-return Catalog_Row[]
	 */
	public static function sort_catalogs( array $catalogs, array $project_ids ) {
		$order = array_flip( $project_ids );
		usort(
			$catalogs,
			function ( $a, $b ) use ( $order ) {
				$rank_a = isset( $order[ $a->project_id ] ) ? $order[ $a->project_id ] : PHP_INT_MAX;
				$rank_b = isset( $order[ $b->project_id ] ) ? $order[ $b->project_id ] : PHP_INT_MAX;
				return $rank_a === $rank_b ? strcmp( $a->path, $b->path ) : $rank_a - $rank_b;
			}
		);
		return $catalogs;
	}

	/**
	 * One catalog.
	 *
	 * @param string $project_id Project id.
	 * @param string $path       Catalog path.
	 * @return object|null
	 * @phpstan-return Catalog_Row|null
	 */
	public static function get_catalog( $project_id, $path ) {
		$wpdb  = self::wpdb();
		$table = self::catalogs_table();
		/**
		 * The catalog's row.
		 *
		 * @var Catalog_Row|null $row
		 */
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE project_id = %s AND path = %s", $project_id, $path ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $row;
	}

	/**
	 * Inserts or updates a catalog and returns its id.
	 *
	 * @param string $project_id Project id.
	 * @param string $path       Catalog path.
	 * @param array  $data       Columns to set.
	 * @return int
	 */
	public static function upsert_catalog( $project_id, $path, array $data ) {
		$wpdb     = self::wpdb();
		$existing = self::get_catalog( $project_id, $path );
		if ( $existing ) {
			$wpdb->update( self::catalogs_table(), $data, array( 'id' => $existing->id ) );
			return (int) $existing->id;
		}
		$wpdb->insert(
			self::catalogs_table(),
			array_merge(
				$data,
				array(
					'project_id' => $project_id,
					'path'       => $path,
				)
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Deletes catalogs and their strings.
	 *
	 * @param int[]|string[] $catalog_ids Catalog ids, as numbers or as the strings $wpdb returns.
	 * @return void
	 */
	public static function delete_catalogs( array $catalog_ids ) {
		$wpdb        = self::wpdb();
		$catalog_ids = array_map( 'intval', $catalog_ids );
		if ( ! $catalog_ids ) {
			return;
		}
		$placeholders = implode( ',', array_fill( 0, count( $catalog_ids ), '%d' ) );
		// Table names and a list of %d placeholders.
		$wpdb->query( (string) $wpdb->prepare( 'DELETE FROM ' . self::strings_table() . " WHERE catalog_id IN ({$placeholders})", $catalog_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$wpdb->query( (string) $wpdb->prepare( 'DELETE FROM ' . self::catalogs_table() . " WHERE id IN ({$placeholders})", $catalog_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	}

	/**
	 * Replaces all strings of a catalog in one transaction, so searches keep
	 * seeing the previous copy until the new one is complete.
	 *
	 * @param int   $catalog_id Catalog id.
	 * @param array $rows       Rows with keys context, singular, plural, translations (array), comments.
	 * @return true|WP_Error
	 * @phpstan-param list<Po_Row> $rows
	 */
	public static function replace_strings( $catalog_id, array $rows ) {
		$wpdb  = self::wpdb();
		$table = self::strings_table();

		$wpdb->query( 'START TRANSACTION' );
		$wpdb->query( (string) $wpdb->prepare( "DELETE FROM {$table} WHERE catalog_id = %d", $catalog_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$position = 0;
		foreach ( array_chunk( $rows, self::INSERT_BATCH ) as $chunk ) {
			$placeholders = array();
			$values       = array();
			foreach ( $chunk as $row ) {
				$placeholders[] = '(%d,%d,%s,%s,%s,%s,%s,%s,%s)';
				array_push(
					$values,
					$catalog_id,
					++$position,
					$row['context'],
					$row['singular'],
					$row['plural'],
					wp_json_encode( $row['translations'] ),
					implode( "\n", $row['translations'] ),
					$row['comments'],
					$row['refs']
				);
			}
			$sql = "INSERT INTO {$table} (catalog_id,position,context,singular,plural,translations,translation,comments,refs) VALUES " . implode( ',', $placeholders );
			if ( false === $wpdb->query( (string) $wpdb->prepare( $sql, $values ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$error = $wpdb->last_error;
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'stringbook_db', $error );
			}
		}

		$wpdb->query( 'COMMIT' );
		return true;
	}

	/**
	 * Splits a search into words and "quoted phrases", as web search engines
	 * do: `"add new" post` is the phrase "add new" and the word "post". A
	 * phrase opens with a quote at the start of a word and closes with a quote
	 * at the end of one, so quotes inside it stay part of it:
	 * `"All <span class="count">(%s)</span>"` is one phrase. An unclosed
	 * quote takes the rest of the search as a phrase.
	 *
	 * @param string $search Search as typed.
	 * @return string[] At most 10 terms, without duplicates.
	 */
	public static function parse_terms( $search ) {
		$terms = array();
		preg_match_all( '/(?<!\S)"(.*?)"(?!\S)|(?<!\S)"(.*)$|(\S+)/us', $search, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			// Group 3, the last one, is only set when it matched a word.
			if ( isset( $match[3] ) ) {
				$term = $match[3];
			} else {
				// A quoted phrase: group 1 closed, group 2 unclosed.
				$phrase = isset( $match[2] ) && '' !== $match[2] ? $match[2] : ( $match[1] ?? '' );
				$term   = trim( (string) preg_replace( '/\s+/u', ' ', $phrase ) );
			}
			if ( '' !== $term && ! in_array( $term, $terms, true ) ) {
				$terms[] = $term;
			}
		}
		return array_slice( $terms, 0, 10 );
	}

	/**
	 * The words of one character in a search, outside quotes: they count only
	 * as whole words (the "o" of `para o lixo`, not the one in "Move").
	 *
	 * @param string $search Search as typed.
	 * @return string[]
	 */
	public static function single_letters( $search ) {
		preg_match_all( '/(?<!\S)"(.*?)"(?!\S)|(?<!\S)"(.*)$|(\S+)/us', $search, $matches, PREG_SET_ORDER );
		$letters = array();
		foreach ( $matches as $match ) {
			if ( isset( $match[3] ) && preg_match( '/^\S$/u', $match[3] ) ) {
				$letters[] = $match[3];
			}
		}
		return $letters;
	}

	/**
	 * Searches strings.
	 *
	 * Exact matches come first, then matches at the start of the text, then
	 * the rest, each group in the order of the original file.
	 *
	 * @param array $args {
	 *     Search arguments.
	 *
	 *     @type string   $search     Search term.
	 *     @type string   $scope      any, both, original, translation, context,
	 *                                comments or references.
	 *     @type int[]    $catalogs   Catalog ids to search; empty for all allowed.
	 *     @type string[] $projects   Project ids to search; empty for all.
	 *     @type int      $page       Page, from 1.
	 *     @type int      $per_page   Rows per page.
	 * }
	 * @return array { total, items }
	 * @phpstan-param Search_Args $args
	 * @phpstan-return array{total: int, items: String_Row[]}
	 */
	public static function search( array $args ) {
		$wpdb = self::wpdb();

		list( $where, $params ) = self::filter_conditions( $args );
		$order                  = 's.catalog_id, s.position';
		$order_params           = array();

		$terms = self::parse_terms( $args['search'] );
		if ( $terms ) {
			// A word of one letter counts only as a whole word, which MySQL and
			// MariaDB cannot match alike and accent insensitively. Hardly any
			// string lacks the letter, so it is no condition, unless the search
			// has nothing else. It still ranks the exact phrase first.
			$conditions = array_values( array_diff( $terms, self::single_letters( $args['search'] ) ) );
			$conditions = $conditions ? $conditions : $terms;

			list( $sql, $values, $fields ) = self::scope_condition( $conditions, $args['scope'], $args['case'] );

			$where[]                          = $sql;
			$params                           = array_merge( $params, $values );
			list( $relevance, $order_params ) = self::relevance_order( $terms, $fields );
			$order                            = $relevance . ', ' . $order;
		}

		// A column order replaces relevance.
		$label_order  = 'project' === $args['orderby'] ? self::label_order( self::search_catalogs( $args ) ) : array();
		$column_order = self::column_order( $args['orderby'], $args['order'], $label_order );
		if ( '' !== $column_order ) {
			$order        = $column_order;
			$order_params = array();
		}

		$strings   = self::strings_table();
		$catalogs  = self::catalogs_table();
		$from      = "FROM {$strings} s INNER JOIN {$catalogs} c ON c.id = s.catalog_id WHERE " . implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) {$from}";
		$total     = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count_sql, $params ) : $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$per_page = max( 1, $args['per_page'] );
		$offset   = ( max( 1, $args['page'] ) - 1 ) * $per_page;
		$sql      = "SELECT s.*, c.project_id, c.path, c.name AS catalog_name, c.plural_forms {$from} ORDER BY {$order} LIMIT %d OFFSET %d";
		/**
		 * The strings' rows, with their catalogs' columns.
		 *
		 * @var String_Row[] $rows
		 */
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $params, $order_params, array( $per_page, $offset ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return array(
			'total' => $total,
			'items' => $rows,
		);
	}

	/**
	 * Conditions that do not depend on the search terms: projects, catalogs
	 * and the "with" filters (only strings with a comment, a context and/or
	 * plural forms).
	 *
	 * @param array $args Search arguments, see search().
	 * @return array SQL conditions and their placeholder values.
	 * @phpstan-param array<string, mixed> $args
	 * @phpstan-return array{0: list<string>, 1: list<string>}
	 */
	public static function filter_conditions( array $args ) {
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $args['projects'] ) ) {
			$params  = Input::to_list( $args['projects'] );
			$where[] = 'c.project_id IN (' . implode( ',', array_fill( 0, count( $params ), '%s' ) ) . ')';
		}
		if ( ! empty( $args['catalogs'] ) ) {
			// Numbers only, so they cannot inject SQL.
			$where[] = 's.catalog_id IN (' . implode( ',', array_map( 'intval', Input::to_list( $args['catalogs'] ) ) ) . ')';
		}
		$filters = array(
			'comment' => "s.comments <> ''",
			'context' => "s.context <> ''",
			'plural'  => "s.plural <> ''",
		);
		foreach ( isset( $args['with'] ) ? Input::to_list( $args['with'] ) : array() as $with ) {
			if ( isset( $filters[ $with ] ) ) {
				$where[] = $filters[ $with ];
			}
		}
		return array( $where, $params );
	}

	/**
	 * Where a search scope looks for the terms. Every word or quoted phrase
	 * must appear, in any order, in one of the scope's fields.
	 *
	 * @param string[] $terms Terms from parse_terms().
	 * @param string   $scope Scope: any, both, original,
	 *                        translation, context, comments or references.
	 * @param bool     $case_sensitive  Whether the search is case sensitive.
	 * @return array SQL condition, its values, and the fields that rank the
	 *               results.
	 * @phpstan-return array{0: string, 1: list<string>, 2: list<string>}
	 */
	public static function scope_condition( array $terms, $scope, $case_sensitive ) {
		$groups = array(
			'original'    => array( 's.singular', 's.plural' ),
			'translation' => array( 's.translation' ),
			'context'     => array( 's.context' ),
			'comments'    => array( 's.comments' ),
			'references'  => array( 's.refs' ),
		);
		if ( isset( $groups[ $scope ] ) ) {
			list( $sql, $values ) = self::terms_condition( $terms, $groups[ $scope ], $case_sensitive );
			return array( $sql, $values, array( $groups[ $scope ][0] ) );
		}
		if ( 'both' === $scope ) {
			// All the words in the original, or all in the translation.
			list( $in_original, $original_values )       = self::terms_condition( $terms, $groups['original'], $case_sensitive );
			list( $in_translation, $translation_values ) = self::terms_condition( $terms, $groups['translation'], $case_sensitive );
			return array( "({$in_original} OR {$in_translation})", array_merge( $original_values, $translation_values ), array( 's.singular', 's.translation' ) );
		}
		// Any: each word anywhere in the string.
		list( $sql, $values ) = self::terms_condition( $terms, array_merge( ...array_values( $groups ) ), $case_sensitive );
		return array( $sql, $values, array( 's.singular', 's.translation' ) );
	}

	/**
	 * Every term in at least one of the fields.
	 *
	 * @param string[] $terms  Terms.
	 * @param string[] $fields Columns.
	 * @param bool     $case_sensitive   Case sensitive: LIKE BINARY compares bytes, so
	 *                         it is case and accent sensitive.
	 * @return array SQL condition and its values.
	 * @phpstan-return array{0: string, 1: list<string>}
	 */
	public static function terms_condition( array $terms, array $fields, $case_sensitive ) {
		$like   = $case_sensitive ? 'LIKE BINARY' : 'LIKE';
		$sql    = array();
		$values = array();
		foreach ( $terms as $term ) {
			$tests = array();
			foreach ( $fields as $field ) {
				$tests[]  = "{$field} {$like} %s";
				$values[] = '%' . self::esc_like( $term ) . '%';
			}
			$sql[] = '(' . implode( ' OR ', $tests ) . ')';
		}
		return array( '(' . implode( ' AND ', $sql ) . ')', $values );
	}

	/**
	 * Relevance: strings equal to the words as typed first, then those that
	 * start with them, then those that have them together, then the rest.
	 *
	 * @param string[] $terms  Terms.
	 * @param string[] $fields Columns that rank.
	 * @return array ORDER BY expression and its values.
	 * @phpstan-return array{0: string, 1: list<string>}
	 */
	public static function relevance_order( array $terms, array $fields ) {
		$phrase = implode( ' ', $terms );
		$ranks  = array(
			array( '=', $phrase ),
			array( 'LIKE', self::esc_like( $phrase ) . '%' ),
			array( 'LIKE', '%' . self::esc_like( $phrase ) . '%' ),
		);
		$cases  = array();
		$values = array();
		foreach ( $ranks as $rank => $test ) {
			$tests = array();
			foreach ( $fields as $field ) {
				$tests[]  = "{$field} {$test[0]} %s";
				$values[] = $test[1];
			}
			$cases[] = 'WHEN ' . implode( ' OR ', $tests ) . ' THEN ' . $rank;
		}
		return array( 'CASE ' . implode( ' ', $cases ) . ' ELSE ' . count( $ranks ) . ' END', $values );
	}

	/**
	 * The catalogs a search looks in: those of its projects, or the ones it
	 * names.
	 *
	 * @param array $args Search arguments, see search().
	 * @return object[]
	 * @phpstan-param Search_Args $args
	 * @phpstan-return Catalog_Row[]
	 */
	public static function search_catalogs( array $args ) {
		$catalogs = self::get_catalogs( Input::to_list( $args['projects'] ) );
		if ( empty( $args['catalogs'] ) ) {
			return $catalogs;
		}
		$ids = array_map( 'intval', Input::to_list( $args['catalogs'] ) );
		return array_values(
			array_filter(
				$catalogs,
				function ( $catalog ) use ( $ids ) {
					return in_array( (int) $catalog->id, $ids, true );
				}
			)
		);
	}

	/**
	 * The ids of catalogs in the order of the labels a table shows for them
	 * (Block::catalog_labels()), case and accent
	 * insensitively, as the database sorts the other columns. A root's name
	 * starts the names of its sub-projects, so the names alone always put it
	 * first.
	 *
	 * @param object[] $catalogs Catalogs.
	 * @return int[] Their ids, empty for fewer than two catalogs.
	 * @phpstan-param Catalog_Row[] $catalogs
	 * @phpstan-return list<int>
	 */
	public static function label_order( array $catalogs ) {
		$labels = Block::catalog_labels( $catalogs );
		if ( ! $labels ) {
			return array();
		}
		usort(
			$catalogs,
			function ( $a, $b ) use ( $labels ) {
				$compare = strnatcasecmp( remove_accents( $labels[ $a->id ] ), remove_accents( $labels[ $b->id ] ) );
				return 0 !== $compare ? $compare : strcmp( $a->path, $b->path );
			}
		);
		return array_map(
			function ( $catalog ) {
				return (int) $catalog->id;
			},
			$catalogs
		);
	}

	/**
	 * ORDER BY for a column sort, or '' for none. The collation sorts case and
	 * accent insensitively, as it searches.
	 *
	 * The project column sorts by the labels the table shows, given as the
	 * catalog ids in that order; without them, by the catalogs' names.
	 *
	 * @param string $orderby     original, translation or project.
	 * @param string $order       asc or desc.
	 * @param int[]  $label_order Catalog ids in the order of their labels.
	 * @return string
	 */
	public static function column_order( $orderby, $order, array $label_order = array() ) {
		$columns = array(
			'original'    => 's.singular %1$s',
			'translation' => 's.translation %1$s',
			// Numbers only, so they cannot inject SQL.
			'project'     => $label_order ? 'FIELD(s.catalog_id, ' . implode( ',', array_map( 'intval', $label_order ) ) . ') %1$s' : 'c.name %1$s, c.path',
		);
		if ( ! isset( $columns[ $orderby ] ) ) {
			return '';
		}
		return sprintf( $columns[ $orderby ], 'desc' === $order ? 'DESC' : 'ASC' ) . ', s.catalog_id, s.position';
	}

	/**
	 * Escapes LIKE wildcards, as wpdb::esc_like() does.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}
}
