<?php
/**
 * Base test case of the integration tests.
 *
 * @package Translation_Lookup
 */

/**
 * Translation Lookup test case: a fake translate.wordpress.org, served from
 * tests/phpunit/integration/data, and helpers to add projects.
 */
abstract class Translation_Lookup_TestCase extends WP_UnitTestCase {

	/**
	 * Base URL of the fake GlotPress install.
	 */
	const BASE_URL = 'https://translate.wordpress.org';

	/**
	 * URLs the plugin requested, in order.
	 *
	 * @var string[]
	 */
	protected $requests = array();

	/**
	 * Answers of the fake install, keyed by URL path: a file name in data/,
	 * an HTTP status code, or a WP_Error. The WordPress.org directory API has
	 * one path for every search, so a key may add its action:
	 * /plugins/info/1.2/?action=query_plugins.
	 *
	 * @var array
	 */
	protected $answers = array();

	/**
	 * Set up: the fake install answers every request.
	 */
	public function set_up() {
		parent::set_up();
		$this->requests = array();
		$this->answers  = array(
			'/api/projects/wp/dev/'       => 'wp-dev.json',
			'/api/projects/wp/dev/admin/' => 'wp-dev-admin.json',
			'/projects/wp/dev/pt/default/export-translations/' => 'wp-dev-pt.po',
			'/projects/wp/dev/admin/pt/default/export-translations/' => 'wp-dev-admin-pt.po',
		);
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
		add_filter( 'query', array( $this, 'keep_test_transaction' ) );
		delete_transient( Translation_Lookup_Sync::LOCK );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		remove_filter( 'query', array( $this, 'keep_test_transaction' ) );
		parent::tear_down();
	}

	/**
	 * Skips the plugin's own transaction (Translation_Lookup_DB::replace_strings()):
	 * its COMMIT would end the transaction each test is rolled back with.
	 *
	 * @param string $query SQL query.
	 * @return string Empty to skip the query.
	 */
	public function keep_test_transaction( $query ) {
		return in_array( trim( $query ), array( 'START TRANSACTION', 'COMMIT', 'ROLLBACK' ), true ) ? '' : $query;
	}

	/**
	 * Answers a request from data/, never from the network.
	 *
	 * @param false|array $response Response so far.
	 * @param array       $args     Request arguments.
	 * @param string      $url      URL.
	 * @return array|WP_Error
	 */
	public function fake_http( $response, $args, $url ) {
		unset( $response );
		$this->requests[] = $url;

		$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$query = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$action = isset( $query['action'] ) && is_string( $query['action'] ) ? $path . '?action=' . $query['action'] : '';
		if ( '' !== $action && isset( $this->answers[ $action ] ) ) {
			$path = $action;
		}
		$answer = isset( $this->answers[ $path ] ) ? $this->answers[ $path ] : 404;
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		$body = is_string( $answer ) ? file_get_contents( __DIR__ . '/data/' . $answer ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$code = is_string( $answer ) ? 200 : (int) $answer;
		if ( ! empty( $args['stream'] ) && ! empty( $args['filename'] ) ) {
			file_put_contents( $args['filename'], $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$body = '';
		}
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => get_status_header_desc( $code ),
			),
			'cookies'  => array(),
			'filename' => isset( $args['filename'] ) ? $args['filename'] : null,
		);
	}

	/**
	 * A project definition, as the settings page saves it.
	 *
	 * @param array $fields Fields to change.
	 * @return array
	 */
	protected static function definition( array $fields = array() ) {
		return array_merge(
			array(
				'label'       => 'WordPress',
				'provider'    => 'glotpress',
				'base_url'    => self::BASE_URL,
				'path'        => 'wp/dev',
				'locale'      => 'pt',
				'options'     => array( 'set' => 'default' ),
				'subprojects' => true,
			),
			$fields
		);
	}

	/**
	 * Saves projects on the settings page's option.
	 *
	 * @param array $projects Definitions keyed by id.
	 */
	protected function add_projects( array $projects ) {
		update_option( Translation_Lookup_Projects::OPTION, $projects );
	}

	/**
	 * Adds the core project and syncs it.
	 *
	 * @return array Sync log.
	 */
	protected function add_and_sync() {
		$this->add_projects( array( 'core' => self::definition() ) );
		return Translation_Lookup_Sync::run();
	}
}
