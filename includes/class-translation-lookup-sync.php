<?php
/**
 * Synchronisation of the local copy with the translation platforms.
 *
 * @package Translation_Lookup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Downloads each catalog's PO file and replaces its strings, but only when
 * the platform reports a change since the last sync.
 *
 * @phpstan-import-type Catalog_Row from Translation_Lookup_DB
 * @phpstan-import-type Project from Translation_Lookup_Projects
 * @phpstan-import-type Catalog_Info from Translation_Lookup_Provider
 * @phpstan-import-type Po_Row from Translation_Lookup_DB
 * @phpstan-type Log_Message array{level: string, message: string}
 * @phpstan-type Sync_Log array{time: int, completed: bool, messages: list<Log_Message>}
 */
class Translation_Lookup_Sync {

	const HOOK       = 'translation_lookup_sync';
	const LOCK       = 'translation_lookup_sync_lock';
	const LOG_OPTION = 'translation_lookup_sync_log';

	/**
	 * Option with the automatic sync's frequency.
	 */
	const FREQUENCY_OPTION = 'translation_lookup_sync_frequency';

	/**
	 * Messages of the current run.
	 *
	 * @var array[]
	 * @phpstan-var list<Log_Message>
	 */
	protected static $messages = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'scheduled_run' ) );
		add_action( 'update_option_' . Translation_Lookup_Projects::OPTION, array( __CLASS__, 'manual_projects_updated' ), 10, 2 );
		add_action( 'update_option_' . Translation_Lookup_Projects::BLOCK_OPTION, array( __CLASS__, 'block_projects_updated' ), 10, 2 );
		add_action( 'add_option_' . Translation_Lookup_Projects::OPTION, array( __CLASS__, 'schedule_soon' ) );
		add_action( 'add_option_' . Translation_Lookup_Projects::BLOCK_OPTION, array( __CLASS__, 'schedule_soon' ) );
		add_action( 'update_option_' . self::FREQUENCY_OPTION, array( __CLASS__, 'reschedule' ) );
		// Restores the event if it went missing (a symlinked or copied plugin is never activated).
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
		add_action( 'add_option_' . self::FREQUENCY_OPTION, array( __CLASS__, 'reschedule' ) );
	}

	/**
	 * How often the automatic sync can run: WordPress's cron schedules, and
	 * "manual" for none.
	 *
	 * @return string[] Labels keyed by schedule.
	 */
	public static function frequencies() {
		return array(
			'hourly'     => __( 'Every hour', 'translation-lookup' ),
			'twicedaily' => __( 'Twice a day', 'translation-lookup' ),
			'daily'      => __( 'Once a day', 'translation-lookup' ),
			'weekly'     => __( 'Once a week', 'translation-lookup' ),
			'manual'     => __( 'Never (only with "Sync now")', 'translation-lookup' ),
		);
	}

	/**
	 * The chosen frequency.
	 *
	 * @return string A key of frequencies().
	 */
	public static function frequency() {
		$frequency = Translation_Lookup_Input::to_string( get_option( self::FREQUENCY_OPTION, 'daily' ) );
		return isset( self::frequencies()[ $frequency ] ) ? $frequency : 'daily';
	}

	/**
	 * Sanitizes the frequency setting.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_frequency( $value ) {
		$value = is_string( $value ) ? $value : '';
		return isset( self::frequencies()[ $value ] ) ? $value : 'daily';
	}

	/**
	 * Replaces the automatic sync with one at the chosen frequency.
	 *
	 * @return void
	 */
	public static function reschedule() {
		self::unschedule_recurring();
		self::schedule();
	}

	/**
	 * The settings page's projects changed.
	 *
	 * @param mixed $old_value Before.
	 * @param mixed $value     After.
	 * @return void
	 */
	public static function manual_projects_updated( $old_value, $value ) {
		// Blocks keep showing projects just removed from the settings page.
		Translation_Lookup_Block_Projects::rebuild_usage( true );
		$block = Translation_Lookup_Projects::get_block();
		self::projects_updated(
			Translation_Lookup_Projects::merge( Translation_Lookup_Projects::typed_list( $old_value ), $block ),
			Translation_Lookup_Projects::merge( Translation_Lookup_Projects::typed_list( $value ), $block )
		);
	}

	/**
	 * The projects used by blocks changed.
	 *
	 * @param mixed $old_value Before.
	 * @param mixed $value     After.
	 * @return void
	 */
	public static function block_projects_updated( $old_value, $value ) {
		$manual = Translation_Lookup_Projects::get_manual();
		self::projects_updated(
			Translation_Lookup_Projects::merge( $manual, Translation_Lookup_Projects::typed_list( $old_value ) ),
			Translation_Lookup_Projects::merge( $manual, Translation_Lookup_Projects::typed_list( $value ) )
		);
	}

	/**
	 * When the projects change, deletes at once the strings that no longer
	 * belong to any project, and schedules a sync if there is something new
	 * to download.
	 *
	 * A removed project loses its catalogs. A project whose platform, address,
	 * path, language or sub-projects option changed loses them too, since
	 * they no longer match it; the sync downloads them again.
	 *
	 * @param array $old_all All projects before the change.
	 * @param array $new_all All projects after the change.
	 * @return void
	 * @phpstan-param array<Project> $old_all
	 * @phpstan-param array<Project> $new_all
	 */
	protected static function projects_updated( array $old_all, array $new_all ) {
		$stale = array();
		foreach ( Translation_Lookup_DB::get_catalogs() as $catalog ) {
			if ( self::changed( $catalog->project_id, $old_all, $new_all ) ) {
				$stale[] = $catalog->id;
			}
		}
		Translation_Lookup_DB::delete_catalogs( $stale );

		foreach ( array_keys( $new_all ) as $id ) {
			if ( self::changed( $id, $old_all, $new_all ) ) {
				self::schedule_soon();
				break;
			}
		}
	}

	/**
	 * Whether a project is new, removed or downloads something else now.
	 *
	 * @param string $id      Project id.
	 * @param array  $old_all All projects before the change.
	 * @param array  $new_all All projects after the change.
	 * @return bool
	 * @phpstan-param array<Project> $old_all
	 * @phpstan-param array<Project> $new_all
	 */
	public static function changed( $id, array $old_all, array $new_all ) {
		return ! isset( $new_all[ $id ], $old_all[ $id ] ) || Translation_Lookup_Projects::key( $old_all[ $id ] ) !== Translation_Lookup_Projects::key( $new_all[ $id ] );
	}

	/**
	 * Schedules the automatic sync at the chosen frequency, unless it is
	 * manual. A sync soon (schedule_soon()) has its own event.
	 *
	 * @return void
	 */
	public static function schedule() {
		$frequency = self::frequency();
		if ( 'manual' === $frequency ) {
			return;
		}
		$next = wp_next_scheduled( self::HOOK );
		if ( $next && wp_get_schedule( self::HOOK ) === $frequency ) {
			return;
		}
		if ( $next ) {
			self::unschedule_recurring();
		}
		// The first run one interval from now: changing the frequency does not sync at once.
		$schedules = wp_get_schedules();
		$interval  = isset( $schedules[ $frequency ]['interval'] ) ? (int) $schedules[ $frequency ]['interval'] : DAY_IN_SECONDS;
		wp_schedule_event( time() + $interval, $frequency, self::HOOK );
	}

	/**
	 * Removes the automatic sync, but not a sync scheduled soon.
	 *
	 * @return void
	 */
	protected static function unschedule_recurring() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Removes every scheduled sync.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::HOOK, array( false ) );
	}

	/**
	 * Runs a sync soon in the background, for example after the projects changed.
	 *
	 * @return void
	 */
	public static function schedule_soon() {
		if ( ! wp_next_scheduled( self::HOOK, array( false ) ) ) {
			wp_schedule_single_event( time() + 10, self::HOOK, array( false ) );
		}
	}

	/**
	 * Syncs every project from the cron: the automatic sync, or the sync soon
	 * after the projects changed. Actions return nothing; the log is saved.
	 *
	 * @param bool $force Download every catalog even if the platform reports no change.
	 * @return void
	 */
	public static function scheduled_run( $force = false ) {
		self::run( (bool) $force );
	}

	/**
	 * Syncs every project.
	 *
	 * @param bool        $force Download every catalog even if the platform reports no change.
	 * @param string|null $only  Sync only this project id.
	 * @return array Log of this run.
	 * @phpstan-return Sync_Log
	 */
	public static function run( $force = false, $only = null ) {
		self::$messages = array();

		if ( get_transient( self::LOCK ) ) {
			self::log( 'warning', __( 'A sync is already running.', 'translation-lookup' ) );
			return self::save_log( false );
		}
		set_transient( self::LOCK, time(), 30 * MINUTE_IN_SECONDS );

		// Disabled functions do not exist, so this does not warn where hosts turn it off.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a sync downloads every changed catalog and can take minutes.
		}
		require_once ABSPATH . WPINC . '/pomo/po.php';

		Translation_Lookup_Block_Projects::rebuild_usage();
		$projects = Translation_Lookup_Projects::get_all();

		// Drop the catalogs of projects that were removed.
		$orphans = array();
		foreach ( Translation_Lookup_DB::get_catalogs() as $catalog ) {
			if ( ! isset( $projects[ $catalog->project_id ] ) ) {
				$orphans[] = $catalog->id;
			}
		}
		Translation_Lookup_DB::delete_catalogs( $orphans );

		try {
			foreach ( $projects as $id => $project ) {
				if ( null === $only || $only === $id ) {
					self::sync_project( $id, $project, (bool) $force );
				}
			}
			if ( null !== $only && ! isset( $projects[ $only ] ) ) {
				self::log( 'error', __( 'This project no longer exists.', 'translation-lookup' ) );
			}
		} finally {
			delete_transient( self::LOCK );
		}
		return self::save_log( true );
	}

	/**
	 * Syncs one project.
	 *
	 * @param string $id      Project id.
	 * @param array  $project Project.
	 * @param bool   $force   Ignore the platform's last-modified date.
	 * @return void
	 * @phpstan-param Project $project
	 */
	protected static function sync_project( $id, array $project, $force ) {
		$provider = self::provider_of( $project );
		$catalogs = is_wp_error( $provider ) ? $provider : $provider->resolve_catalogs();
		if ( is_wp_error( $catalogs ) ) {
			self::log( 'error', $project['label'] . ': ' . $catalogs->get_error_message() );
			return;
		}

		$fingerprint = Translation_Lookup_Projects::fingerprint( $project );
		$keep        = array();

		foreach ( $catalogs as $catalog ) {
			$stored = Translation_Lookup_DB::get_catalog( $id, $catalog['path'] );
			if ( $stored ) {
				$keep[] = (int) $stored->id;
			}

			// The progress changes without new translations (new originals,
			// rejected strings), so it is saved on every run.
			if ( $stored && '' !== $catalog['language'] ) {
				Translation_Lookup_DB::upsert_catalog( $id, $catalog['path'], self::progress( $catalog ) );
			}

			$unchanged = ! $force && '' !== $catalog['last_modified'] && self::is_current( $stored, $fingerprint, $catalog['last_modified'] );
			if ( $unchanged ) {
				continue;
			}

			$catalog_id = self::sync_catalog( $provider, $id, $project, $catalog, $stored, $fingerprint, $force );
			if ( $catalog_id ) {
				$keep[] = $catalog_id;
			}
		}

		self::drop_unlisted( $id, $keep );
	}

	/**
	 * The provider to download a project with.
	 *
	 * @param array $project Project.
	 * @return Translation_Lookup_Provider|WP_Error An error when the address
	 *                                              was removed from the
	 *                                              allowed addresses after
	 *                                              the project was added.
	 * @phpstan-param Project $project
	 */
	protected static function provider_of( array $project ) {
		if ( ! Translation_Lookup_Projects::is_allowed_url( $project['base_url'] ) ) {
			return new WP_Error( 'translation_lookup_host', __( 'the address is not in the allowed addresses list.', 'translation-lookup' ) );
		}
		return Translation_Lookup_Projects::provider( $project );
	}

	/**
	 * Drops the catalogs of a project that the platform no longer lists.
	 *
	 * @param string $id   Project id.
	 * @param int[]  $keep Ids of the catalogs it lists.
	 * @return void
	 */
	protected static function drop_unlisted( $id, array $keep ) {
		$gone = array();
		foreach ( Translation_Lookup_DB::get_catalogs( array( $id ) ) as $catalog ) {
			if ( ! in_array( (int) $catalog->id, $keep, true ) ) {
				$gone[] = $catalog->id;
			}
		}
		Translation_Lookup_DB::delete_catalogs( $gone );
	}

	/**
	 * Downloads one catalog and replaces its strings.
	 *
	 * @param Translation_Lookup_Provider $provider    Provider of the project.
	 * @param string                      $id          Project id.
	 * @param array                       $project     Project.
	 * @param array                       $catalog     Catalog from resolve_catalogs().
	 * @param object|null                 $stored      Stored catalog.
	 * @param string                      $fingerprint Project fingerprint.
	 * @param bool                        $force       Rewrite even if the file is unchanged.
	 * @return int Catalog id, or 0 on failure.
	 * @phpstan-param Catalog_Row|null $stored
	 * @phpstan-param Project $project
	 * @phpstan-param Catalog_Info $catalog
	 */
	protected static function sync_catalog( Translation_Lookup_Provider $provider, $id, array $project, array $catalog, $stored, $fingerprint, $force ) {
		$label = $project['label'] . ' › ' . $catalog['path'];
		$file  = $provider->download_po( $catalog['path'] );
		if ( is_wp_error( $file ) ) {
			self::log( 'error', $label . ': ' . $file->get_error_message() );
			return self::stored_id( $stored );
		}

		// Without a date from the platform, the file's hash tells whether it changed.
		$version = '' !== $catalog['last_modified'] ? $catalog['last_modified'] : 'md5:' . md5_file( $file );
		if ( ! $force && self::is_current( $stored, $fingerprint, $version ) ) {
			wp_delete_file( $file );
			return self::stored_id( $stored );
		}

		$po = self::read_po( $file );
		if ( ! $po ) {
			self::log( 'error', $label . ': ' . __( 'could not read the PO file.', 'translation-lookup' ) );
			return self::stored_id( $stored );
		}

		$rows       = self::rows_from_po( $po );
		$catalog_id = Translation_Lookup_DB::upsert_catalog(
			$id,
			$catalog['path'],
			array(
				'name'          => self::catalog_name( $po->headers, $catalog ),
				'fingerprint'   => $fingerprint,
				'language'      => $catalog['language'],
				'wp_locale'     => $catalog['wp_locale'],
				'plural_forms'  => substr( trim( $po->headers['Plural-Forms'] ?? '' ), 0, 255 ),
				// Saved only after the strings, so a failed import is retried.
				'last_modified' => $stored ? $stored->last_modified : '',
			)
		);

		$result = Translation_Lookup_DB::replace_strings( $catalog_id, $rows );
		if ( is_wp_error( $result ) ) {
			self::log( 'error', $label . ': ' . $result->get_error_message() );
			return $catalog_id;
		}

		Translation_Lookup_DB::upsert_catalog(
			$id,
			$catalog['path'],
			array(
				'last_modified' => $version,
				'string_count'  => count( $rows ),
				'synced_at'     => current_time( 'mysql', true ),
			) + self::progress( $catalog, count( $rows ) )
		);

		/* translators: 1: catalog, 2: number of strings. */
		self::log( 'success', sprintf( _n( '%1$s: %2$s string updated.', '%1$s: %2$s strings updated.', count( $rows ), 'translation-lookup' ), $label, number_format_i18n( count( $rows ) ) ) );
		return $catalog_id;
	}

	/**
	 * Reads a PO file, then deletes it.
	 *
	 * @param string $file Temporary file.
	 * @return PO|null
	 */
	protected static function read_po( $file ) {
		$po       = new PO();
		$imported = $po->import_from_file( $file );
		wp_delete_file( $file );
		return $imported ? $po : null;
	}

	/**
	 * Id of a stored catalog.
	 *
	 * @param object|null $stored Stored catalog.
	 * @return int 0 when there is none.
	 * @phpstan-param Catalog_Row|null $stored
	 */
	public static function stored_id( $stored ) {
		return $stored ? (int) $stored->id : 0;
	}

	/**
	 * Whether the stored copy of a catalog is already this version.
	 *
	 * @param object|null $stored      Stored catalog.
	 * @param string      $fingerprint Fingerprint of the project.
	 * @param string      $version     Version from the API or the file hash.
	 * @return bool
	 * @phpstan-param Catalog_Row|null $stored
	 */
	public static function is_current( $stored, $fingerprint, $version ) {
		return $stored && $stored->fingerprint === $fingerprint && $stored->last_modified === $version;
	}

	/**
	 * Name of a catalog: the PO file's Project-Id-Version, else the name from
	 * the platform, else the path.
	 *
	 * @param array $headers PO headers.
	 * @param array $catalog Catalog from the platform.
	 * @return string
	 * @phpstan-param array<string> $headers
	 * @phpstan-param Catalog_Info $catalog
	 */
	public static function catalog_name( array $headers, array $catalog ) {
		$name = trim( $headers['Project-Id-Version'] ?? '' );
		if ( '' !== $name ) {
			return $name;
		}
		return '' !== $catalog['name'] ? $catalog['name'] : $catalog['path'];
	}

	/**
	 * The language and progress columns of a catalog.
	 *
	 * @param array    $catalog    Catalog from resolve_catalogs().
	 * @param int|null $translated Strings in the file, used when the platform gave
	 *                             no counts.
	 * @return array
	 * @phpstan-param Catalog_Info $catalog
	 * @phpstan-return array<string, int|string>
	 */
	public static function progress( array $catalog, $translated = null ) {
		$data = array(
			'language'  => self::language_name( (string) $catalog['language'], (string) $catalog['wp_locale'] ),
			'wp_locale' => (string) $catalog['wp_locale'],
		);
		if ( $catalog['total_count'] > 0 ) {
			$data['translated_count'] = (int) $catalog['translated_count'];
			$data['total_count']      = (int) $catalog['total_count'];
		} elseif ( null !== $translated ) {
			$data['translated_count'] = (int) $translated;
		}
		return $data;
	}

	/**
	 * The language's own name (Português, Deutsch) from WordPress.org, as on
	 * the Language setting, or else the language's name on the platform.
	 *
	 * @param string $set_name  Translation set name.
	 * @param string $wp_locale WordPress locale of the set.
	 * @return string
	 */
	public static function language_name( $set_name, $wp_locale ) {
		/**
		 * WordPress.org's languages, read once per request.
		 *
		 * @var array<string, array<string, mixed>>|null $translations
		 */
		static $translations = null;
		if ( '' === $wp_locale ) {
			return $set_name;
		}
		if ( null === $translations ) {
			require_once ABSPATH . 'wp-admin/includes/translation-install.php';
			// Cached by WordPress for a few hours; empty when it cannot connect.
			$translations = wp_get_available_translations();
		}
		$name = Translation_Lookup_Input::to_string( $translations[ $wp_locale ]['native_name'] ?? '' );
		if ( '' === $name && 'en_US' === $wp_locale ) {
			$name = 'English (United States)';
		}
		/**
		 * Filters the language name shown above a Translation Lookup table.
		 *
		 * @param string $name      Native name, or the set name when unknown.
		 * @param string $wp_locale WordPress locale.
		 * @param string $set_name  Language name on the platform.
		 */
		return (string) apply_filters( 'translation_lookup_language_name', '' !== $name ? $name : $set_name, $wp_locale, $set_name );
	}

	/**
	 * Turns PO entries into table rows, skipping untranslated strings.
	 *
	 * @param PO $po Parsed file.
	 * @return array[]
	 * @phpstan-return list<Po_Row>
	 */
	public static function rows_from_po( PO $po ) {
		$rows = array();
		foreach ( $po->entries as $entry ) {
			$translations = array_map( array( 'Translation_Lookup_Input', 'to_string' ), array_values( (array) $entry->translations ) );
			if ( '' === $entry->singular || '' === implode( '', $translations ) ) {
				continue;
			}
			$rows[] = array(
				'context'      => null !== $entry->context ? Translation_Lookup_Input::to_string( $entry->context ) : null,
				'singular'     => Translation_Lookup_Input::to_string( $entry->singular ),
				'plural'       => $entry->is_plural && null !== $entry->plural ? Translation_Lookup_Input::to_string( $entry->plural ) : null,
				'translations' => $translations,
				'comments'     => '' !== trim( Translation_Lookup_Input::to_string( $entry->extracted_comments ) ) ? trim( Translation_Lookup_Input::to_string( $entry->extracted_comments ) ) : null,
				'refs'         => $entry->references ? implode( "\n", array_map( array( 'Translation_Lookup_Input', 'to_string' ), (array) $entry->references ) ) : null,
			);
		}
		return $rows;
	}

	/**
	 * The last run's log.
	 *
	 * @return array { time, completed, messages }, with time 0 before the
	 *               first run.
	 * @phpstan-return Sync_Log
	 */
	public static function get_log() {
		$log      = get_option( self::LOG_OPTION, array() );
		$log      = is_array( $log ) ? $log : array();
		$messages = array();
		foreach ( is_array( $log['messages'] ?? null ) ? $log['messages'] : array() as $message ) {
			if ( is_array( $message ) ) {
				$messages[] = array(
					'level'   => Translation_Lookup_Input::to_string( $message['level'] ?? '' ),
					'message' => Translation_Lookup_Input::to_string( $message['message'] ?? '' ),
				);
			}
		}
		return array(
			'time'      => (int) Translation_Lookup_Input::to_string( $log['time'] ?? 0 ),
			'completed' => ! empty( $log['completed'] ),
			'messages'  => $messages,
		);
	}

	/**
	 * Adds a message to the current run.
	 *
	 * @param string $level   success, warning or error.
	 * @param string $message Message.
	 * @return void
	 */
	protected static function log( $level, $message ) {
		self::$messages[] = array(
			'level'   => $level,
			'message' => $message,
		);
	}

	/**
	 * Stores the current run's log.
	 *
	 * @param bool $completed Whether the run finished.
	 * @return array
	 * @phpstan-return Sync_Log
	 */
	protected static function save_log( $completed ) {
		$log = array(
			'time'      => time(),
			'completed' => $completed,
			'messages'  => self::$messages,
		);
		update_option( self::LOG_OPTION, $log, false );
		return $log;
	}
}
