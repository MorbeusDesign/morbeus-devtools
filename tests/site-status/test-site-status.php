<?php
/**
 * Tests for the Site status report, its tab and its dashboard summary.
 *
 * Run from a WordPress install with the plugin active:
 *
 *     wp eval-file wp-content/plugins/morbeus-devtools/tests/site-status/test-site-status.php
 *
 * Read-only: it builds hints from hand-made facts, collects the real facts
 * of the site and renders the tab into a buffer. It changes neither the
 * database nor any file; the current user is switched in memory only.
 * Exits with code 1 when an assertion fails.
 *
 * @package Morbeus_DevTools
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once dirname( __DIR__, 2 ) . '/includes/site-status/class-site-status-module.php';
require_once dirname( __DIR__, 2 ) . '/includes/site-status/class-site-status-report.php';
require_once dirname( __DIR__, 2 ) . '/includes/site-status/class-site-status-view.php';

use Morbeus_DevTools\Modules\Site_Status\Site_Status_Module;
use Morbeus_DevTools\Modules\Site_Status\Site_Status_Report;
use Morbeus_DevTools\Modules\Site_Status\Site_Status_View;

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

$morbeus_devtools_report = new Site_Status_Report();

// Facts of a healthy production site; each case below changes a few.
$morbeus_devtools_base = array(
	'theme'    => array(
		'name'               => 'Fixture',
		'version'            => '1.0',
		'is_block_theme'     => true,
		'parent_name'        => '',
		'parent_version'     => '',
		'theme_json_version' => '3',
	),
	'versions' => array(
		'wordpress' => '7.2',
		'php'       => '8.3.0',
		'database'  => array(
			'type'    => 'MySQL',
			'version' => '8.0.36',
		),
	),
	'debug'    => array(
		'wp_debug'         => false,
		'wp_debug_log'     => 'off',
		'wp_debug_display' => true,
		'script_debug'     => false,
		'environment'      => 'production',
		'development_mode' => '',
	),
	'caching'  => array(
		'permalink_structure' => '/%postname%/',
		'object_cache'        => true,
		'wp_cache'            => true,
		'advanced_cache'      => true,
		'opcache'             => true,
	),
);

// Returns the hint ids for the base facts with some values replaced.
$morbeus_devtools_ids = function ( array $changes ) use ( $morbeus_devtools_report, $morbeus_devtools_base ) {
	$facts = array_replace_recursive( $morbeus_devtools_base, $changes );
	return wp_list_pluck( $morbeus_devtools_report->build_hints( $facts ), 'id' );
};

// ---------------------------------------------------------------------------
// Hints.
// ---------------------------------------------------------------------------
$morbeus_devtools_check( array() === $morbeus_devtools_ids( array() ), 'healthy production site: no hints' );

$morbeus_devtools_got = $morbeus_devtools_ids(
	array(
		'debug' => array(
			'wp_debug'     => true,
			'wp_debug_log' => 'default',
		),
	)
);
$morbeus_devtools_check( array( 'debug-in-production', 'debug-display', 'debug-log-public' ) === $morbeus_devtools_got, 'production debug: three warnings, got ' . implode( ',', $morbeus_devtools_got ) );

$morbeus_devtools_got = $morbeus_devtools_ids(
	array(
		'debug' => array(
			'wp_debug'         => true,
			'wp_debug_log'     => 'custom',
			'wp_debug_display' => false,
		),
	)
);
$morbeus_devtools_check( array( 'debug-in-production' ) === $morbeus_devtools_got, 'production debug, display off, custom log: one warning, got ' . implode( ',', $morbeus_devtools_got ) );

// The same debug settings are normal on a development site.
$morbeus_devtools_facts = array_replace_recursive(
	$morbeus_devtools_base,
	array(
		'debug' => array(
			'wp_debug'         => true,
			'wp_debug_log'     => 'default',
			'script_debug'     => true,
			'environment'      => 'local',
			'development_mode' => 'theme',
		),
	)
);
$morbeus_devtools_hints = $morbeus_devtools_report->build_hints( $morbeus_devtools_facts );
$morbeus_devtools_check( array( 'debug-log-public', 'page-cache-development' ) === wp_list_pluck( $morbeus_devtools_hints, 'id' ), 'local debug: log and page cache notes only, got ' . implode( ',', wp_list_pluck( $morbeus_devtools_hints, 'id' ) ) );
$morbeus_devtools_check( array( 'info', 'info' ) === wp_list_pluck( $morbeus_devtools_hints, 'level' ), 'local debug: both hints are notes' );
$morbeus_devtools_check( false === strpos( wp_json_encode( $morbeus_devtools_hints ), ABSPATH ), 'debug log hint has no absolute path' );

$morbeus_devtools_got = $morbeus_devtools_ids(
	array(
		'debug' => array(
			'script_debug'     => true,
			'development_mode' => 'all',
		),
	)
);
$morbeus_devtools_check( array( 'development-mode', 'script-debug' ) === $morbeus_devtools_got, 'production SCRIPT_DEBUG and development mode, got ' . implode( ',', $morbeus_devtools_got ) );

$morbeus_devtools_hints = $morbeus_devtools_report->build_hints( array_replace_recursive( $morbeus_devtools_base, array( 'caching' => array( 'permalink_structure' => '' ) ) ) );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_hints ) && 'plain-permalinks' === $morbeus_devtools_hints[0]['id'], 'plain permalinks: one warning' );
$morbeus_devtools_check( isset( $morbeus_devtools_hints[0] ) && admin_url( 'options-permalink.php' ) === $morbeus_devtools_hints[0]['link'], 'plain permalinks: links to Settings > Permalinks' );

$morbeus_devtools_got = $morbeus_devtools_ids( array( 'caching' => array( 'advanced_cache' => false ) ) );
$morbeus_devtools_check( array( 'page-cache-dropin-missing' ) === $morbeus_devtools_got, 'WP_CACHE without drop-in' );
$morbeus_devtools_got = $morbeus_devtools_ids( array( 'caching' => array( 'wp_cache' => false ) ) );
$morbeus_devtools_check( array( 'page-cache-off' ) === $morbeus_devtools_got, 'drop-in without WP_CACHE' );
$morbeus_devtools_got = $morbeus_devtools_ids(
	array(
		'caching' => array(
			'wp_cache'       => false,
			'advanced_cache' => false,
		),
	)
);
$morbeus_devtools_check( array() === $morbeus_devtools_got, 'no page cache at all: no hint' );

$morbeus_devtools_got = $morbeus_devtools_ids(
	array(
		'caching' => array(
			'object_cache' => false,
			'opcache'      => false,
		),
	)
);
$morbeus_devtools_check( array( 'object-cache', 'opcache' ) === $morbeus_devtools_got, 'production without object cache and OPcache: two notes' );

$morbeus_devtools_got = $morbeus_devtools_ids(
	array(
		'caching' => array(
			'object_cache' => false,
			'opcache'      => false,
		),
		'debug'   => array( 'environment' => 'development' ),
	)
);
$morbeus_devtools_check( ! in_array( 'object-cache', $morbeus_devtools_got, true ) && ! in_array( 'opcache', $morbeus_devtools_got, true ), 'development: no object cache or OPcache notes' );

$morbeus_devtools_got = $morbeus_devtools_ids( array( 'theme' => array( 'is_block_theme' => false ) ) );
$morbeus_devtools_check( array( 'classic-theme' ) === $morbeus_devtools_got, 'classic theme: one note' );

// Warnings come before notes, whatever order the checks run in.
$morbeus_devtools_hints = $morbeus_devtools_report->build_hints(
	array_replace_recursive(
		$morbeus_devtools_base,
		array(
			'theme'   => array( 'is_block_theme' => false ),
			'caching' => array(
				'object_cache'        => false,
				'permalink_structure' => '',
			),
			'debug'   => array( 'wp_debug' => true ),
		)
	)
);
$morbeus_devtools_check( array( 'warning', 'warning', 'warning', 'info', 'info' ) === wp_list_pluck( $morbeus_devtools_hints, 'level' ), 'warnings are listed first' );
$morbeus_devtools_check( array( 'debug-in-production', 'debug-display', 'plain-permalinks', 'object-cache', 'classic-theme' ) === wp_list_pluck( $morbeus_devtools_hints, 'id' ), 'order within a level is kept' );

// ---------------------------------------------------------------------------
// Score and rating.
// ---------------------------------------------------------------------------
$morbeus_devtools_level       = function ( $level, $count ) {
	return array_fill( 0, $count, array( 'level' => $level ) );
};
$morbeus_devtools_score_cases = array(
	array( array(), 100, 'good' ),
	array( $morbeus_devtools_level( 'info', 1 ), 95, 'good' ),
	array( $morbeus_devtools_level( 'info', 4 ), 80, 'good' ),
	array( $morbeus_devtools_level( 'warning', 1 ), 75, 'fair' ),
	array( array_merge( $morbeus_devtools_level( 'warning', 2 ), $morbeus_devtools_level( 'info', 1 ) ), 45, 'poor' ),
	array( $morbeus_devtools_level( 'warning', 5 ), 0, 'poor' ),
	array( $morbeus_devtools_level( 'unknown', 2 ), 100, 'good' ),
);
foreach ( $morbeus_devtools_score_cases as $morbeus_devtools_case ) {
	$morbeus_devtools_score = Site_Status_Report::score( $morbeus_devtools_case[0] );
	$morbeus_devtools_check( $morbeus_devtools_case[1] === $morbeus_devtools_score, 'score ' . $morbeus_devtools_case[1] . ', got ' . $morbeus_devtools_score );
	$morbeus_devtools_check( \Morbeus_DevTools\UI::rate( $morbeus_devtools_score ) === $morbeus_devtools_case[2], 'rating ' . $morbeus_devtools_case[2] . ' for ' . $morbeus_devtools_score );
}

// ---------------------------------------------------------------------------
// WP_DEBUG_LOG is read like wp_debug_mode() does, and a path never leaks.
// ---------------------------------------------------------------------------
$morbeus_devtools_log_cases = array(
	array( true, 'default' ),
	array( 1, 'default' ),
	array( 'true', 'default' ),
	array( 'TRUE', 'default' ),
	array( '1', 'default' ),
	array( false, 'off' ),
	array( 0, 'off' ),
	array( '', 'off' ),
	array( '0', 'off' ),
	array( null, 'off' ),
	array( '/srv/logs/wp-errors.log', 'custom' ),
);
foreach ( $morbeus_devtools_log_cases as $morbeus_devtools_case ) {
	$morbeus_devtools_check(
		Site_Status_Report::classify_debug_log( $morbeus_devtools_case[0] ) === $morbeus_devtools_case[1],
		'WP_DEBUG_LOG ' . wp_json_encode( $morbeus_devtools_case[0] ) . ' is ' . $morbeus_devtools_case[1]
	);
}

// ---------------------------------------------------------------------------
// Real facts of this site.
// ---------------------------------------------------------------------------
$morbeus_devtools_facts = $morbeus_devtools_report->collect_facts();
$morbeus_devtools_check( array( 'theme', 'versions', 'debug', 'caching' ) === array_keys( $morbeus_devtools_facts ), 'facts have four sections' );
$morbeus_devtools_check( get_bloginfo( 'version' ) === $morbeus_devtools_facts['versions']['wordpress'], 'WordPress version' );
$morbeus_devtools_check( PHP_VERSION === $morbeus_devtools_facts['versions']['php'], 'PHP version' );
$morbeus_devtools_check( in_array( $morbeus_devtools_facts['versions']['database']['type'], array( 'MySQL', 'MariaDB', 'SQLite' ), true ), 'database type' );
$morbeus_devtools_check( '' !== $morbeus_devtools_facts['versions']['database']['version'], 'database version' );
$morbeus_devtools_check( wp_get_theme()->get( 'Name' ) === $morbeus_devtools_facts['theme']['name'], 'theme name' );
$morbeus_devtools_check( wp_get_environment_type() === $morbeus_devtools_facts['debug']['environment'], 'environment type' );
$morbeus_devtools_check( is_array( $morbeus_devtools_report->build_hints( $morbeus_devtools_facts ) ), 'real facts build hints' );

// Exactly the documented fields: a new fact must be added here on purpose.
$morbeus_devtools_fields = array(
	'theme'    => array( 'name', 'version', 'is_block_theme', 'parent_name', 'parent_version', 'theme_json_version' ),
	'versions' => array( 'wordpress', 'php', 'database' ),
	'debug'    => array( 'wp_debug', 'wp_debug_log', 'wp_debug_display', 'script_debug', 'environment', 'development_mode' ),
	'caching'  => array( 'permalink_structure', 'object_cache', 'wp_cache', 'advanced_cache', 'opcache' ),
);
foreach ( $morbeus_devtools_fields as $morbeus_devtools_section => $morbeus_devtools_keys ) {
	$morbeus_devtools_check( array_keys( $morbeus_devtools_facts[ $morbeus_devtools_section ] ) === $morbeus_devtools_keys, 'facts: ' . $morbeus_devtools_section . ' has only the documented fields' );
}
$morbeus_devtools_check( array( 'type', 'version' ) === array_keys( $morbeus_devtools_facts['versions']['database'] ), 'facts: database has only type and version' );
$morbeus_devtools_check( in_array( $morbeus_devtools_facts['debug']['wp_debug_log'], array( 'off', 'default', 'custom' ), true ), 'facts: WP_DEBUG_LOG is a status, never a path' );

$morbeus_devtools_check( in_array( $morbeus_devtools_facts['debug']['environment'], array( 'local', 'development', 'staging', 'production' ), true ), 'facts: environment type is one of the core values' );
$morbeus_devtools_check( in_array( $morbeus_devtools_facts['debug']['development_mode'], array( '', 'core', 'plugin', 'theme', 'all' ), true ), 'facts: development mode is one of the core values' );

// Compare the raw values, not a JSON string: JSON escapes "/" and would
// hide a path, and short credentials such as "local" or "wp" could match
// unrelated text by chance. The fields checked against a fixed list just
// above are left out, so a database called "local" does not clash with
// the environment type "local".
$morbeus_devtools_free_text = $morbeus_devtools_facts;
unset( $morbeus_devtools_free_text['debug']['environment'], $morbeus_devtools_free_text['debug']['development_mode'], $morbeus_devtools_free_text['debug']['wp_debug_log'] );
$morbeus_devtools_values = array();
array_walk_recursive(
	$morbeus_devtools_free_text,
	function ( $value ) use ( &$morbeus_devtools_values ) {
		if ( is_string( $value ) ) {
			$morbeus_devtools_values[] = $value;
		}
	}
);
$morbeus_devtools_paths = array_filter( array( untrailingslashit( ABSPATH ), untrailingslashit( WP_CONTENT_DIR ) ) );
$morbeus_devtools_creds = array_filter(
	array(
		defined( 'DB_NAME' ) ? (string) DB_NAME : '',
		defined( 'DB_USER' ) ? (string) DB_USER : '',
		defined( 'DB_PASSWORD' ) ? (string) DB_PASSWORD : '',
		defined( 'DB_HOST' ) ? (string) DB_HOST : '',
	),
	'strlen'
);
$morbeus_devtools_leaks = array(
	'paths'       => 0,
	'credentials' => 0,
);
foreach ( $morbeus_devtools_values as $morbeus_devtools_value ) {
	foreach ( $morbeus_devtools_paths as $morbeus_devtools_path ) {
		if ( false !== strpos( $morbeus_devtools_value, $morbeus_devtools_path ) ) {
			++$morbeus_devtools_leaks['paths'];
		}
	}
	if ( in_array( $morbeus_devtools_value, $morbeus_devtools_creds, true ) ) {
		++$morbeus_devtools_leaks['credentials'];
	}
}
$morbeus_devtools_check( 0 === $morbeus_devtools_leaks['paths'], 'facts contain no absolute path' );
$morbeus_devtools_check( 0 === $morbeus_devtools_leaks['credentials'], 'no fact is a database name, user, password or host' );

// ---------------------------------------------------------------------------
// Rendering and access.
// ---------------------------------------------------------------------------
$morbeus_devtools_module = new Site_Status_Module();
$morbeus_devtools_render = function () use ( $morbeus_devtools_module ) {
	ob_start();
	$morbeus_devtools_module->render_tab();
	return (string) ob_get_clean();
};

// Logged-out: is_admin() can be true on admin-ajax.php for visitors too.
wp_set_current_user( 0 );
$morbeus_devtools_check( ! Site_Status_Module::can_view(), 'logged-out user cannot view' );
$morbeus_devtools_check( '' === $morbeus_devtools_render(), 'logged-out user: render prints nothing' );
$morbeus_devtools_check( null === $morbeus_devtools_module->get_dashboard_summary(), 'logged-out user: no dashboard summary' );

$morbeus_devtools_admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);

if ( ! is_multisite() && $morbeus_devtools_admins ) {
	wp_set_current_user( (int) $morbeus_devtools_admins[0] );
	$morbeus_devtools_check( Site_Status_Module::can_view(), 'administrator can view' );

	$morbeus_devtools_html = $morbeus_devtools_render();
	$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, 'morbeus-devtools-site-status' ), 'administrator: tab rendered' );
	$morbeus_devtools_check( 5 === substr_count( $morbeus_devtools_html, '<section class="morbeus-devtools-card' ), 'five cards: score, hints, versions, debugging, caching' );
	$morbeus_devtools_check( 1 === substr_count( $morbeus_devtools_html, '<svg' ) && false !== strpos( $morbeus_devtools_html, 'aria-hidden="true" focusable="false"' ), 'one decorative gauge' );
	$morbeus_devtools_check( 1 === preg_match( '#<span class="screen-reader-text">Score: </span>\d+<#', $morbeus_devtools_html ), 'score is printed as text' );
	$morbeus_devtools_check( false === strpos( $morbeus_devtools_html, ABSPATH ), 'rendered tab has no absolute path' );
	$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, esc_html( wp_get_theme()->get( 'Name' ) ) ), 'theme name is shown' );

	$morbeus_devtools_summary = $morbeus_devtools_module->get_dashboard_summary();
	$morbeus_devtools_report  = new Site_Status_Report();
	$morbeus_devtools_hints   = $morbeus_devtools_report->build_hints( $morbeus_devtools_report->collect_facts() );
	$morbeus_devtools_check( is_array( $morbeus_devtools_summary ) && Site_Status_Report::score( $morbeus_devtools_hints ) === $morbeus_devtools_summary['score'], 'summary score is the report score' );
	$morbeus_devtools_check( Site_Status_Report::count_levels( $morbeus_devtools_hints )['warning'] === $morbeus_devtools_summary['count'], 'summary count is the number of warnings' );
	$morbeus_devtools_check( false !== strpos( $morbeus_devtools_summary['url'], 'tab=site-status' ), 'summary links to the Site status tab' );
} else {
	WP_CLI::warning( 'Multisite or no administrator: administrator checks skipped.' );
}

// counts_text(): only the levels that occur.
$morbeus_devtools_check( 'No problems found' === Site_Status_Report::counts_text( array() ), 'counts text without hints' );
$morbeus_devtools_check(
	'1 warning, 2 notes' === Site_Status_Report::counts_text(
		array(
			array( 'level' => Site_Status_Report::LEVEL_WARNING ),
			array( 'level' => Site_Status_Report::LEVEL_INFO ),
			array( 'level' => Site_Status_Report::LEVEL_INFO ),
		)
	),
	'counts text with a warning and two notes'
);

// Hint text and links are escaped.
$morbeus_devtools_fake = new class() extends Site_Status_Report {
	/**
	 * Hands back one hint with markup in it.
	 *
	 * @param array $facts Ignored.
	 * @return array
	 */
	public function build_hints( array $facts ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same signature as the parent.
		return array(
			array(
				'id'      => 'x',
				'level'   => self::LEVEL_WARNING,
				'message' => '<script>alert(1)</script>',
				'link'    => 'javascript:alert(1)',
			),
		);
	}
};
ob_start();
( new Site_Status_View( $morbeus_devtools_fake ) )->render();
$morbeus_devtools_html = (string) ob_get_clean();
$morbeus_devtools_check( false === strpos( $morbeus_devtools_html, '<script>' ) && false !== strpos( $morbeus_devtools_html, '&lt;script&gt;' ), 'hint message is escaped' );
$morbeus_devtools_check( false === strpos( $morbeus_devtools_html, 'javascript:' ), 'hint link is escaped' );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, 'is-fair' ) && false !== strpos( $morbeus_devtools_html, 'stroke-dasharray="75 100"' ), 'one warning: fair gauge at 75' );

// Core reads WP_DEBUG_LOG and WP_DEBUG_DISPLAY together with WP_DEBUG: with
// it off, their pills are light and say why. SCRIPT_DEBUG is independent.
$morbeus_devtools_debug_view = new class() extends Site_Status_Report {
	/**
	 * Debug facts to use instead of the real ones.
	 *
	 * @var array<string, mixed>
	 */
	public $debug = array();

	/**
	 * Real facts with the chosen debug facts.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function collect_facts() {
		$facts          = parent::collect_facts();
		$facts['debug'] = array_merge( $facts['debug'], $this->debug );
		return $facts;
	}
};
// Columns: WP_DEBUG, WP_DEBUG_LOG, WP_DEBUG_DISPLAY, SCRIPT_DEBUG, then the four expected pills.
$morbeus_devtools_pill_cases = array(
	array( false, 'off', true, true, 'off:Off', 'off:Off', 'off:On (WP_DEBUG is off)', 'on:On' ),
	array( false, 'default', false, false, 'off:Off', 'off:On (WP_DEBUG is off)', 'off:Off', 'off:Off' ),
	array( false, 'custom', true, false, 'off:Off', 'off:Custom file (WP_DEBUG is off)', 'off:On (WP_DEBUG is off)', 'off:Off' ),
	array( true, 'default', true, false, 'on:On', 'on:On', 'on:On', 'off:Off' ),
	array( true, 'custom', false, false, 'on:On', 'on:Custom file', 'off:Off', 'off:Off' ),
);
foreach ( $morbeus_devtools_pill_cases as $morbeus_devtools_case ) {
	$morbeus_devtools_debug_view->debug = array_combine( array( 'wp_debug', 'wp_debug_log', 'wp_debug_display', 'script_debug' ), array_slice( $morbeus_devtools_case, 0, 4 ) );
	ob_start();
	( new Site_Status_View( $morbeus_devtools_debug_view ) )->render();
	$morbeus_devtools_html = (string) ob_get_clean();
	foreach ( array( 'WP_DEBUG', 'WP_DEBUG_LOG', 'WP_DEBUG_DISPLAY', 'SCRIPT_DEBUG' ) as $morbeus_devtools_index => $morbeus_devtools_name ) {
		$morbeus_devtools_found = preg_match( '#<dt>' . $morbeus_devtools_name . '</dt><dd><span class="morbeus-devtools-pill is-(on|off)">([^<]*)</span>#', $morbeus_devtools_html, $morbeus_devtools_match ) ? $morbeus_devtools_match[1] . ':' . $morbeus_devtools_match[2] : 'no pill';
		$morbeus_devtools_check(
			$morbeus_devtools_case[ 4 + $morbeus_devtools_index ] === $morbeus_devtools_found,
			$morbeus_devtools_name . ' pill with ' . wp_json_encode( $morbeus_devtools_debug_view->debug ) . ': expected ' . $morbeus_devtools_case[ 4 + $morbeus_devtools_index ] . ', got ' . $morbeus_devtools_found
		);
	}
}

wp_set_current_user( 0 );

if ( $morbeus_devtools_state['failures'] ) {
	foreach ( $morbeus_devtools_state['failures'] as $morbeus_devtools_failure ) {
		WP_CLI::warning( 'FAIL: ' . $morbeus_devtools_failure );
	}
	WP_CLI::error( sprintf( '%d of %d assertions failed.', count( $morbeus_devtools_state['failures'] ), count( $morbeus_devtools_state['failures'] ) + $morbeus_devtools_state['passed'] ) );
}

WP_CLI::success( sprintf( 'All %d assertions passed.', $morbeus_devtools_state['passed'] ) );
