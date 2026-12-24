<?php
/**
 * Tests for the Pre-launch check.
 *
 * Run from a WordPress install with the plugin active:
 *
 *     wp eval-file wp-content/plugins/morbeus-devtools/tests/pre-launch/test-pre-launch.php
 *
 * Read-only: it checks every evaluator on hand-made input and runs the real
 * checks once (two loopback requests to robots.txt and the sitemap). It
 * changes neither the database nor any file. Exits with code 1 when an
 * assertion fails.
 *
 * @package Morbeus_DevTools
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once dirname( __DIR__, 2 ) . '/includes/pre-launch/class-pre-launch-module.php';
require_once dirname( __DIR__, 2 ) . '/includes/pre-launch/class-pre-launch-checks.php';

use Morbeus_DevTools\Modules\Pre_Launch\Pre_Launch_Checks as Checks;
use Morbeus_DevTools\Modules\Pre_Launch\Pre_Launch_Module;

// Messages are compared in English.
switch_to_locale( 'en_US' );

$morbeus_devtools_state = array(
	'passed'   => 0,
	'failures' => array(),
);

// Assertion helper, as a closure so that this script declares no global functions.
$morbeus_devtools_check = function ( $condition, $label ) use ( &$morbeus_devtools_state ) {
	if ( $condition ) {
		++$morbeus_devtools_state['passed'];
	} else {
		$morbeus_devtools_state['failures'][] = $label;
	}
};
$morbeus_devtools_is    = function ( $check, $status, $label ) use ( $morbeus_devtools_check ) {
	$morbeus_devtools_check( is_array( $check ) && $status === $check['status'], $label . ' (got ' . ( is_array( $check ) ? $check['status'] : 'no check' ) . ')' );
};

/*
 * Search engine visibility.
 */
$morbeus_devtools_is( Checks::evaluate_search_visibility( false, true ), Checks::CRITICAL, 'discouraged in production is critical' );
$morbeus_devtools_is( Checks::evaluate_search_visibility( true, true ), Checks::GOOD, 'public in production is good' );
$morbeus_devtools_is( Checks::evaluate_search_visibility( true, false ), Checks::WARNING, 'public outside production is a warning' );
$morbeus_devtools_is( Checks::evaluate_search_visibility( false, false ), Checks::GOOD, 'discouraged outside production is good' );

/*
 * robots.txt parsing.
 */
$morbeus_devtools_check( Checks::robots_blocks_all( "User-agent: *\nDisallow: /\n" ), 'robots: Disallow: / for * blocks all' );
$morbeus_devtools_check( Checks::robots_blocks_all( "user-agent: *\r\ndisallow: /   # everything\r\n" ), 'robots: case, CRLF and comments' );
$morbeus_devtools_check( ! Checks::robots_blocks_all( "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n" ), 'robots: core default does not block all' );
$morbeus_devtools_check( ! Checks::robots_blocks_all( "User-agent: BadBot\nDisallow: /\n\nUser-agent: *\nDisallow:\n" ), 'robots: Disallow: / for one bot only does not block all' );
$morbeus_devtools_check( Checks::robots_blocks_all( "User-agent: Googlebot\nUser-agent: *\nDisallow: /\n" ), 'robots: group with several agents including *' );
$morbeus_devtools_check( ! Checks::robots_blocks_all( "User-agent: *\nDisallow: /\nAllow: /\n" ), 'robots: Allow: / lifts the block' );
$morbeus_devtools_check( ! Checks::robots_blocks_all( '' ), 'robots: empty file does not block' );
$morbeus_devtools_check( Checks::robots_blocks_all( "User-agent: *\nDisallow: /*\n" ), 'robots: Disallow: /* blocks all' );
$morbeus_devtools_check( Checks::robots_blocks_all( "User-agent: *\nDisallow: *\n" ), 'robots: Disallow: * blocks all' );
$morbeus_devtools_check( ! Checks::robots_blocks_all( "User-agent: *\nDisallow: /*.pdf\n" ), 'robots: a pattern for some files does not block all' );
$morbeus_devtools_check( ! Checks::robots_blocks_all( "User-agent: *\nDisallow: /\nAllow: /*\n" ), 'robots: Allow: /* lifts the block' );
$morbeus_devtools_check( Checks::robots_blocks_all( "\xEF\xBB\xBFUser-agent: *\nDisallow: /\n" ), 'robots: a byte order mark does not hide the first line' );

$morbeus_devtools_ok_robots = array(
	'code' => 200,
	'body' => "User-agent: *\nDisallow: /wp-admin/\n",
);
$morbeus_devtools_blocked   = array(
	'code' => 200,
	'body' => "User-agent: *\nDisallow: /\n",
);
$morbeus_devtools_is( Checks::evaluate_robots( $morbeus_devtools_ok_robots, true ), Checks::GOOD, 'robots 200 is good' );
$morbeus_devtools_is( Checks::evaluate_robots( $morbeus_devtools_blocked, true ), Checks::CRITICAL, 'robots blocking all in production is critical' );
$morbeus_devtools_is( Checks::evaluate_robots( $morbeus_devtools_blocked, false ), Checks::GOOD, 'robots blocking all outside production is good' );
$morbeus_devtools_is(
	Checks::evaluate_robots(
		array(
			'code' => 404,
			'body' => '',
		),
		true
	),
	Checks::WARNING,
	'robots 404 is a warning'
);

$morbeus_devtools_timeout = Checks::evaluate_robots( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 5001 milliseconds with 0 bytes received from secret-host.example' ), true );
$morbeus_devtools_is( $morbeus_devtools_timeout, Checks::WARNING, 'loopback timeout is a warning' );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_timeout['message'], '5 seconds' ), 'loopback timeout message names the timeout' );
$morbeus_devtools_check( false === strpos( $morbeus_devtools_timeout['message'], 'secret-host' ), 'loopback error text is not shown' );
$morbeus_devtools_is( Checks::evaluate_robots( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ), false ), Checks::INFO, 'loopback timeout outside production is only a note' );
$morbeus_devtools_is( Checks::evaluate_sitemap( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ), true, '/wp-sitemap.xml', false ), Checks::INFO, 'sitemap loopback timeout outside production is only a note' );
$morbeus_devtools_is( Checks::evaluate_sitemap( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ), true, '/wp-sitemap.xml', true ), Checks::WARNING, 'sitemap loopback timeout in production is a warning' );

$morbeus_devtools_failed = Checks::evaluate_robots( new WP_Error( 'http_request_failed', 'Could not resolve host: secret-host.example' ), true );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_failed['message'], 'loopback' ) && false === strpos( $morbeus_devtools_failed['message'], 'secret-host' ), 'loopback failure message is generic' );

/*
 * Sitemap.
 */
$morbeus_devtools_is( Checks::evaluate_sitemap( null, true, '' ), Checks::INFO, 'sitemaps off on a public site is info' );
$morbeus_devtools_is( Checks::evaluate_sitemap( null, false, '' ), Checks::INFO, 'sitemaps off while discouraged is info' );
$morbeus_devtools_is( Checks::evaluate_sitemap( $morbeus_devtools_ok_robots, true, '/wp-sitemap.xml' ), Checks::GOOD, 'sitemap 200 is good' );
$morbeus_devtools_is(
	Checks::evaluate_sitemap(
		array(
			'code' => 500,
			'body' => '',
		),
		true,
		'/wp-sitemap.xml'
	),
	Checks::WARNING,
	'sitemap 500 is a warning'
);

/*
 * Keys and salts. The values below are made up for the test.
 */
$morbeus_devtools_keys = array();
foreach ( Checks::KEYS as $morbeus_devtools_i => $morbeus_devtools_name ) {
	$morbeus_devtools_keys[ $morbeus_devtools_name ] = str_repeat( chr( 65 + $morbeus_devtools_i ), 64 );
}
$morbeus_devtools_placeholders = array( 'put your unique phrase here' );

$morbeus_devtools_is( Checks::evaluate_keys( $morbeus_devtools_keys, $morbeus_devtools_placeholders ), Checks::GOOD, 'eight long unique keys are good' );

$morbeus_devtools_case               = $morbeus_devtools_keys;
$morbeus_devtools_case['NONCE_SALT'] = 'put your unique phrase here';
$morbeus_devtools_case['AUTH_KEY']   = null;
$morbeus_devtools_result             = Checks::evaluate_keys( $morbeus_devtools_case, $morbeus_devtools_placeholders );
$morbeus_devtools_is( $morbeus_devtools_result, Checks::CRITICAL, 'missing or sample keys are critical' );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_result['message'], 'AUTH_KEY, NONCE_SALT' ), 'missing keys are named' );
$morbeus_devtools_check( 'https://api.wordpress.org/secret-key/1.1/salt/' === $morbeus_devtools_result['link'], 'keys link to the generator' );

$morbeus_devtools_case              = $morbeus_devtools_keys;
$morbeus_devtools_case['AUTH_SALT'] = 'short-value-xyz';
$morbeus_devtools_result            = Checks::evaluate_keys( $morbeus_devtools_case, $morbeus_devtools_placeholders );
$morbeus_devtools_is( $morbeus_devtools_result, Checks::WARNING, 'a short key is a warning' );
$morbeus_devtools_check( false === strpos( $morbeus_devtools_result['message'], 'short-value-xyz' ), 'key values are never shown' );

$morbeus_devtools_case                   = $morbeus_devtools_keys;
$morbeus_devtools_case['LOGGED_IN_SALT'] = $morbeus_devtools_case['AUTH_KEY'];
$morbeus_devtools_result                 = Checks::evaluate_keys( $morbeus_devtools_case, $morbeus_devtools_placeholders );
$morbeus_devtools_is( $morbeus_devtools_result, Checks::WARNING, 'a duplicated key is a warning' );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_result['message'], 'AUTH_KEY, LOGGED_IN_SALT' ), 'duplicated keys are named' );
$morbeus_devtools_check( false === strpos( $morbeus_devtools_result['message'], str_repeat( 'A', 20 ) ), 'duplicated values are not shown' );

/*
 * Files and permissions.
 */
$morbeus_devtools_config = array(
	'found'          => true,
	'above_root'     => false,
	'writable'       => false,
	'world_writable' => false,
);
$morbeus_devtools_is( Checks::evaluate_wp_config( $morbeus_devtools_config, true ), Checks::GOOD, 'read-only wp-config is good' );
$morbeus_devtools_is( Checks::evaluate_wp_config( array_merge( $morbeus_devtools_config, array( 'writable' => true ) ), true ), Checks::WARNING, 'writable wp-config in production is a warning' );
$morbeus_devtools_is( Checks::evaluate_wp_config( array_merge( $morbeus_devtools_config, array( 'writable' => true ) ), false ), Checks::INFO, 'writable wp-config outside production is info' );
$morbeus_devtools_is(
	Checks::evaluate_wp_config(
		array_merge(
			$morbeus_devtools_config,
			array(
				'writable'       => true,
				'world_writable' => true,
			)
		),
		false
	),
	Checks::CRITICAL,
	'world-writable wp-config is critical'
);
$morbeus_devtools_is( Checks::evaluate_wp_config( array_merge( $morbeus_devtools_config, array( 'found' => false ) ), true ), Checks::INFO, 'wp-config not found is info' );
$morbeus_devtools_check( false !== strpos( Checks::evaluate_wp_config( array_merge( $morbeus_devtools_config, array( 'above_root' => true ) ), true )['message'], 'one folder above' ), 'wp-config above the root is mentioned' );

$morbeus_devtools_is(
	Checks::evaluate_folders(
		array(
			'uploads' => true,
			'themes'  => false,
		)
	),
	Checks::WARNING,
	'a world-writable folder is a warning'
);
$morbeus_devtools_is( Checks::evaluate_folders( array( 'uploads' => false ) ), Checks::GOOD, 'no world-writable folder is good' );
$morbeus_devtools_is(
	Checks::evaluate_folders(
		array(
			'uploads' => null,
			'themes'  => null,
		)
	),
	Checks::INFO,
	'Windows folders are info'
);

$morbeus_devtools_is( Checks::evaluate_debug_log_file( true, true ), Checks::WARNING, 'debug.log in production is a warning' );
$morbeus_devtools_is( Checks::evaluate_debug_log_file( true, false ), Checks::INFO, 'debug.log outside production is info' );
$morbeus_devtools_is( Checks::evaluate_debug_log_file( false, true ), Checks::GOOD, 'no debug.log is good' );
$morbeus_devtools_is( Checks::evaluate_content_location( true ), Checks::GOOD, 'standard wp-content is good' );
$morbeus_devtools_is( Checks::evaluate_content_location( false ), Checks::INFO, 'custom wp-content is info' );
$morbeus_devtools_is( Checks::evaluate_file_edit( false, true ), Checks::WARNING, 'file editors on in production are a warning' );
$morbeus_devtools_is( Checks::evaluate_file_edit( false, false ), Checks::INFO, 'file editors on outside production are info' );
$morbeus_devtools_is( Checks::evaluate_file_edit( true, true ), Checks::GOOD, 'file editors off are good' );

/*
 * PHP and server.
 */
$morbeus_devtools_is( Checks::evaluate_php_version( '8.1.30', '2026-12-20', true ), Checks::CRITICAL, 'PHP 8.1 after its end of life is critical in production' );
$morbeus_devtools_is( Checks::evaluate_php_version( '8.1.30', '2026-12-20', false ), Checks::WARNING, 'PHP 8.1 after its end of life is a warning outside production' );
$morbeus_devtools_is( Checks::evaluate_php_version( '8.2.28', '2026-12-20', true ), Checks::WARNING, 'PHP 8.2 eleven days before its end of life is a warning' );
$morbeus_devtools_is( Checks::evaluate_php_version( '8.2.28', '2026-06-01', true ), Checks::GOOD, 'PHP 8.2 seven months before its end of life is good' );
$morbeus_devtools_is( Checks::evaluate_php_version( '8.5.1', '2026-12-20', true ), Checks::GOOD, 'PHP 8.5 is good' );
$morbeus_devtools_is( Checks::evaluate_php_version( '9.0.0', '2026-12-20', true ), Checks::GOOD, 'a PHP newer than the table is good' );
$morbeus_devtools_is( Checks::evaluate_php_version( '7.3.33', '2026-12-20', true ), Checks::CRITICAL, 'a PHP older than the table is critical' );

$morbeus_devtools_is( Checks::evaluate_opcache( true, true ), Checks::GOOD, 'OPcache on is good' );
$morbeus_devtools_is( Checks::evaluate_opcache( false, true ), Checks::WARNING, 'OPcache off in production is a warning' );
$morbeus_devtools_is( Checks::evaluate_opcache( false, false ), Checks::INFO, 'OPcache off outside production is info' );

$morbeus_devtools_is( Checks::evaluate_memory_limit( '128M', '256M' ), Checks::WARNING, 'memory_limit 128M is a warning' );
$morbeus_devtools_is( Checks::evaluate_memory_limit( '256M', '256M' ), Checks::GOOD, 'memory_limit 256M is good' );
$morbeus_devtools_is( Checks::evaluate_memory_limit( '1G', '256M' ), Checks::GOOD, 'memory_limit 1G is good' );
$morbeus_devtools_is( Checks::evaluate_memory_limit( '-1', '256M' ), Checks::GOOD, 'no memory limit is good' );

$morbeus_devtools_is( Checks::evaluate_max_execution_time( 0, 30 ), Checks::GOOD, 'no time limit is good' );
$morbeus_devtools_is( Checks::evaluate_max_execution_time( 20, 30 ), Checks::WARNING, 'max_execution_time 20 is a warning' );
$morbeus_devtools_is( Checks::evaluate_max_execution_time( 60, 30 ), Checks::GOOD, 'max_execution_time 60 is good' );

$morbeus_devtools_is( Checks::evaluate_upload_size( 2 * MB_IN_BYTES, '16M' ), Checks::WARNING, '2 MB uploads are a warning' );
$morbeus_devtools_is( Checks::evaluate_upload_size( 64 * MB_IN_BYTES, '16M' ), Checks::GOOD, '64 MB uploads are good' );

/*
 * Theme.
 */
$morbeus_devtools_is( Checks::evaluate_template_overrides( array(), array() ), Checks::GOOD, 'no override is good' );
$morbeus_devtools_result = Checks::evaluate_template_overrides( array( 'home', 'single' ), array( 'header' ) );
$morbeus_devtools_is( $morbeus_devtools_result, Checks::WARNING, 'overrides are a warning' );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_result['message'], 'home, single, header' ), 'override slugs are listed' );
$morbeus_devtools_result = Checks::evaluate_template_overrides( array_map( fn( $n ) => 'template-' . $n, range( 1, 12 ) ), array() );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_result['message'], '…' ) && false === strpos( $morbeus_devtools_result['message'], 'template-11' ), 'long override lists are shortened' );

/*
 * Output normalisation for the REST response.
 */
$morbeus_devtools_norm = Pre_Launch_Module::normalize_check(
	array(
		'id'      => 'x',
		'status'  => 'purple',
		'label'   => array( 'not', 'a', 'string' ),
		'message' => 'm',
		'link'    => 'javascript:alert(1)',
	)
);
$morbeus_devtools_check( Checks::INFO === $morbeus_devtools_norm['status'], 'unknown status becomes info' );
$morbeus_devtools_check( '' === $morbeus_devtools_norm['label'], 'non-scalar label is dropped' );
$morbeus_devtools_check( '' === $morbeus_devtools_norm['link'], 'javascript: link is dropped' );

/*
 * Real run: every check has a valid shape and no absolute path leaks.
 */
$morbeus_devtools_groups = ( new Checks() )->run();
$morbeus_devtools_ids    = array();
foreach ( $morbeus_devtools_groups as $morbeus_devtools_group ) {
	foreach ( $morbeus_devtools_group['checks'] as $morbeus_devtools_row ) {
		$morbeus_devtools_ids[] = $morbeus_devtools_row['id'];
		$morbeus_devtools_check( in_array( $morbeus_devtools_row['status'], array( Checks::GOOD, Checks::WARNING, Checks::CRITICAL, Checks::INFO ), true ), 'valid status for ' . $morbeus_devtools_row['id'] );
	}
}
foreach ( array( 'search-visibility', 'robots-txt', 'sitemap', 'keys', 'wp-config', 'folders', 'debug-log-file', 'content-location', 'file-edit', 'php-version', 'opcache', 'memory-limit', 'max-execution-time', 'upload-size', 'template-overrides' ) as $morbeus_devtools_id ) {
	$morbeus_devtools_check( in_array( $morbeus_devtools_id, $morbeus_devtools_ids, true ), 'real run has check ' . $morbeus_devtools_id );
}

$morbeus_devtools_json = wp_json_encode( $morbeus_devtools_groups, JSON_UNESCAPED_SLASHES );
$morbeus_devtools_check( false === strpos( $morbeus_devtools_json, untrailingslashit( ABSPATH ) ), 'no absolute WordPress path in the output' );
$morbeus_devtools_check( false === strpos( $morbeus_devtools_json, WP_CONTENT_DIR ), 'no absolute wp-content path in the output' );
foreach ( Checks::KEYS as $morbeus_devtools_name ) {
	if ( defined( $morbeus_devtools_name ) && strlen( (string) constant( $morbeus_devtools_name ) ) > 8 ) {
		$morbeus_devtools_check( false === strpos( $morbeus_devtools_json, (string) constant( $morbeus_devtools_name ) ), $morbeus_devtools_name . ' value is not in the output' );
	}
}

/*
 * Thresholds filter.
 */
$morbeus_devtools_filter = function () {
	return array( 'memory_limit' => '64G' );
};
add_filter( 'morbeus_devtools_pre_launch_thresholds', $morbeus_devtools_filter );
$morbeus_devtools_groups = ( new Checks() )->run();
remove_filter( 'morbeus_devtools_pre_launch_thresholds', $morbeus_devtools_filter );
$morbeus_devtools_memory = wp_list_filter( $morbeus_devtools_groups['server']['checks'], array( 'id' => 'memory-limit' ) );
$morbeus_devtools_memory = reset( $morbeus_devtools_memory );
$morbeus_devtools_check( '-1' === trim( (string) ini_get( 'memory_limit' ) ) || Checks::WARNING === $morbeus_devtools_memory['status'], 'memory threshold can be raised by the filter' );

$morbeus_devtools_total = $morbeus_devtools_state['passed'] + count( $morbeus_devtools_state['failures'] );
if ( $morbeus_devtools_state['failures'] ) {
	foreach ( $morbeus_devtools_state['failures'] as $morbeus_devtools_failure ) {
		WP_CLI::warning( 'FAILED: ' . $morbeus_devtools_failure );
	}
	WP_CLI::error( sprintf( '%d of %d assertions failed.', count( $morbeus_devtools_state['failures'] ), $morbeus_devtools_total ) );
}
WP_CLI::success( sprintf( 'All %d assertions passed.', $morbeus_devtools_total ) );
