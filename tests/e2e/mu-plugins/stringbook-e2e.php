<?php
/**
 * Plugin Name: Stringbook E2E
 * Description: Answers the translation platform's requests from the fixtures of the integration tests, for the same results without network requests.
 *
 * @package Stringbook
 */

/**
 * Fixture files, by URL path on translate.wordpress.org.
 */
const STRINGBOOK_E2E_ANSWERS = array(
	'/api/projects/'                                   => 'root.json',
	'/api/projects/wp/'                                => 'wp.json',
	'/api/projects/wp/dev/'                            => 'wp-dev.json',
	'/api/projects/wp/dev/admin/'                      => 'wp-dev-admin.json',
	'/projects/wp/dev/pt/default/export-translations/' => 'wp-dev-pt.po',
	'/projects/wp/dev/admin/pt/default/export-translations/' => 'wp-dev-admin-pt.po',
);

/**
 * Answers the requests to WordPress.org from the fixtures; other paths are
 * not found. Nothing leaves the site.
 *
 * @param false|array $preempt Response so far.
 * @param array       $args    Request arguments.
 * @param string      $url     URL.
 * @return false|array
 */
function stringbook_e2e_http( $preempt, $args, $url ) {
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	if ( ! in_array( $host, array( 'translate.wordpress.org', 'api.wordpress.org' ), true ) ) {
		return $preempt;
	}

	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	$file = 'translate.wordpress.org' === $host && isset( STRINGBOOK_E2E_ANSWERS[ $path ] )
		? WP_CONTENT_DIR . '/stringbook-fixtures/' . STRINGBOOK_E2E_ANSWERS[ $path ]
		: '';
	$code = $file && file_exists( $file ) ? 200 : 404;
	$body = 200 === $code ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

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
add_filter( 'pre_http_request', 'stringbook_e2e_http', 10, 3 );
