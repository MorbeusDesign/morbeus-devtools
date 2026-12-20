<?php
/**
 * Tests for the DevTools admin page, its REST routes and Site Health tests.
 *
 * Run from a WordPress install with the plugin active and the Lint,
 * Site status and Pre-launch check modules enabled:
 *
 *     wp eval-file wp-content/plugins/morbeus-devtools/tests/admin/test-admin-page.php
 *
 * It switches the current user in memory only and creates no user or post.
 * Running the linter writes the morbeus_devtools_lint transient, as the Lint
 * tab does; the transient found before the test is put back at the end.
 * Exits with code 1 when an assertion fails.
 *
 * @package Morbeus_DevTools
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

use Morbeus_DevTools\Admin_Page;
use Morbeus_DevTools\Module_Registry;
use Morbeus_DevTools\Plugin;
use Morbeus_DevTools\Settings;
use Morbeus_DevTools\Modules\Lint\Lint_Admin;
use Morbeus_DevTools\Modules\Lint\Lint_Module;
use Morbeus_DevTools\Modules\Lint\Lint_Runner;
use Morbeus_DevTools\Modules\Pre_Launch\Pre_Launch_Module;

foreach ( array( 'lint', 'site-status', 'pre-launch' ) as $morbeus_devtools_module ) {
	if ( ! Plugin::instance()->modules()->is_enabled( $morbeus_devtools_module ) ) {
		WP_CLI::error( 'Enable the module first: wp devtools module enable ' . $morbeus_devtools_module );
	}
}

// Messages are compared in English.
switch_to_locale( 'en_US' );

Lint_Module::load_engine();
require_once dirname( __DIR__, 2 ) . '/includes/lint/class-lint-admin.php';
require_once dirname( __DIR__, 2 ) . '/includes/site-status/class-site-status-module.php';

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

$morbeus_devtools_saved_transient = get_transient( Lint_Runner::TRANSIENT );
$morbeus_devtools_original_user   = get_current_user_id();

// In-memory users: no row is written to the database.
$morbeus_devtools_admin = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
	)
);
$morbeus_devtools_admin = $morbeus_devtools_admin ? $morbeus_devtools_admin[0] : null;
if ( ! $morbeus_devtools_admin ) {
	WP_CLI::error( 'The site needs an administrator.' );
}
$morbeus_devtools_editor = new WP_User( 0 );
$morbeus_devtools_editor->init( (object) array( 'ID' => PHP_INT_MAX ) );
$morbeus_devtools_editor->set_role( 'editor' );

/*
 * Tabs.
 */
// The page builds its tabs from the filter; the modules hook it when booted in wp-admin.
$morbeus_devtools_page_admin = new Admin_Page( new Settings( new Module_Registry() ) );
( new Lint_Admin() )->register_admin();
$morbeus_devtools_prelaunch = new Pre_Launch_Module();
add_filter( 'morbeus_devtools_admin_tabs', array( $morbeus_devtools_prelaunch, 'add_tab' ) );
add_filter( 'site_status_tests', array( $morbeus_devtools_prelaunch, 'add_health_tests' ) );
$morbeus_devtools_status = new Morbeus_DevTools\Modules\Site_Status\Site_Status_Module();
add_filter( 'morbeus_devtools_admin_tabs', array( $morbeus_devtools_status, 'add_tab' ) );

wp_set_current_user( $morbeus_devtools_admin->ID );
$morbeus_devtools_tabs = array_keys( $morbeus_devtools_page_admin->get_tabs() );
$morbeus_devtools_check( array( 'overview', 'lint', 'pre-launch', 'modules' ) === $morbeus_devtools_tabs, 'administrator sees the four tabs in order (got ' . implode( ',', $morbeus_devtools_tabs ) . ')' );
$morbeus_devtools_check( 'overview' === $morbeus_devtools_page_admin->current_tab(), 'default tab is Overview' );

$_GET['tab'] = 'pre-launch';
$morbeus_devtools_check( 'pre-launch' === $morbeus_devtools_page_admin->current_tab(), 'requested tab is shown' );
$_GET['tab'] = '../../etc';
$morbeus_devtools_check( 'overview' === $morbeus_devtools_page_admin->current_tab(), 'unknown tab falls back to the first one' );
unset( $_GET['tab'] );

wp_set_current_user( $morbeus_devtools_editor->ID );
$GLOBALS['current_user']      = $morbeus_devtools_editor; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- In-memory user for the test.
$morbeus_devtools_page_editor = new Admin_Page( new Settings( new Module_Registry() ) );
$morbeus_devtools_check( array() === $morbeus_devtools_page_editor->get_tabs(), 'editor sees no tab' );
ob_start();
$morbeus_devtools_page_editor->render();
$morbeus_devtools_check( '' === ob_get_clean(), 'page prints nothing for an editor' );

// A tab with a string capability that is also a function name stays a capability.
$morbeus_devtools_odd = function ( $tabs ) {
	$tabs['odd']    = array(
		'label'      => 'Odd',
		'render'     => '__return_null',
		'capability' => 'phpinfo',
	);
	$tabs['Bad Id'] = array(
		'label'  => 'Bad',
		'render' => '__return_null',
	);
	return $tabs;
};
add_filter( 'morbeus_devtools_admin_tabs', $morbeus_devtools_odd );
wp_set_current_user( $morbeus_devtools_admin->ID );
$morbeus_devtools_tabs = ( new Admin_Page( new Settings( new Module_Registry() ) ) )->get_tabs();
remove_filter( 'morbeus_devtools_admin_tabs', $morbeus_devtools_odd );
$morbeus_devtools_check( ! isset( $morbeus_devtools_tabs['odd'] ), 'a capability string is never called as a function' );
$morbeus_devtools_check( ! isset( $morbeus_devtools_tabs['Bad Id'] ), 'invalid tab ids are dropped' );

/*
 * REST permissions.
 */
$morbeus_devtools_routes     = array(
	array( 'POST', '/morbeus-devtools/v1/lint' ),
	array( 'GET', '/morbeus-devtools/v1/lint' ),
	array( 'POST', '/morbeus-devtools/v1/pre-launch' ),
	array( 'GET', '/morbeus-devtools/v1/lint/site-health' ),
);
$morbeus_devtools_registered = rest_get_server()->get_routes();
foreach ( array( '/morbeus-devtools/v1/lint', '/morbeus-devtools/v1/pre-launch', '/morbeus-devtools/v1/lint/site-health' ) as $morbeus_devtools_route ) {
	$morbeus_devtools_check( isset( $morbeus_devtools_registered[ $morbeus_devtools_route ] ), 'route registered: ' . $morbeus_devtools_route );
}

foreach ( $morbeus_devtools_routes as $morbeus_devtools_route ) {
	wp_set_current_user( 0 );
	$morbeus_devtools_response = rest_do_request( new WP_REST_Request( $morbeus_devtools_route[0], $morbeus_devtools_route[1] ) );
	$morbeus_devtools_check( 401 === $morbeus_devtools_response->get_status(), 'anonymous gets 401 on ' . implode( ' ', $morbeus_devtools_route ) );

	wp_set_current_user( $morbeus_devtools_editor->ID );
	$GLOBALS['current_user']   = $morbeus_devtools_editor; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- In-memory user for the test.
	$morbeus_devtools_response = rest_do_request( new WP_REST_Request( $morbeus_devtools_route[0], $morbeus_devtools_route[1] ) );
	$morbeus_devtools_check( 403 === $morbeus_devtools_response->get_status(), 'editor gets 403 on ' . implode( ' ', $morbeus_devtools_route ) );
}

wp_set_current_user( $morbeus_devtools_admin->ID );

/*
 * Lint through REST.
 */
delete_transient( Lint_Runner::TRANSIENT );
$morbeus_devtools_response = rest_do_request( new WP_REST_Request( 'GET', '/morbeus-devtools/v1/lint' ) );
$morbeus_devtools_check( 200 === $morbeus_devtools_response->get_status() && null === $morbeus_devtools_response->get_data(), 'GET lint without cache returns null' );

$morbeus_devtools_response = rest_do_request( new WP_REST_Request( 'POST', '/morbeus-devtools/v1/lint' ) );
$morbeus_devtools_data     = $morbeus_devtools_response->get_data();
if ( wp_get_theme()->is_block_theme() ) {
	$morbeus_devtools_check( 200 === $morbeus_devtools_response->get_status(), 'POST lint returns 200 on a block theme' );
	$morbeus_devtools_check( isset( $morbeus_devtools_data['errors'], $morbeus_devtools_data['warnings'], $morbeus_devtools_data['files_checked'], $morbeus_devtools_data['age'] ), 'lint result has counts and age' );
	$morbeus_devtools_check( get_stylesheet() === $morbeus_devtools_data['theme'], 'lint result names the active theme' );
	$morbeus_devtools_check( is_array( Lint_Runner::get_cached() ), 'lint result is cached' );
	$morbeus_devtools_json = wp_json_encode( $morbeus_devtools_data, JSON_UNESCAPED_SLASHES );
	$morbeus_devtools_check( false === strpos( $morbeus_devtools_json, untrailingslashit( ABSPATH ) ) && false === strpos( $morbeus_devtools_json, get_theme_root() ), 'lint result has no absolute path' );

	$morbeus_devtools_response = rest_do_request( new WP_REST_Request( 'GET', '/morbeus-devtools/v1/lint' ) );
	$morbeus_devtools_check( $morbeus_devtools_data['time'] === $morbeus_devtools_response->get_data()['time'], 'GET lint returns the cached result' );
}

// A cached result of another theme is ignored.
$morbeus_devtools_other          = Lint_Runner::get_cached();
$morbeus_devtools_other          = is_array( $morbeus_devtools_other ) ? $morbeus_devtools_other : array(
	'findings' => array(),
	'time'     => time(),
);
$morbeus_devtools_other['theme'] = 'not-the-active-theme';
set_transient( Lint_Runner::TRANSIENT, $morbeus_devtools_other, Lint_Runner::MAX_AGE );
$morbeus_devtools_check( null === Lint_Runner::get_cached(), 'cached result of another theme is ignored' );

// Old results are ignored when an age limit is given.
$morbeus_devtools_other['theme'] = get_stylesheet();
$morbeus_devtools_other['time']  = time() - 2 * DAY_IN_SECONDS;
set_transient( Lint_Runner::TRANSIENT, $morbeus_devtools_other, Lint_Runner::MAX_AGE );
$morbeus_devtools_check( null === Lint_Runner::get_cached( Lint_Runner::MAX_AGE ) && is_array( Lint_Runner::get_cached() ), 'age limit applies only when asked' );

// build_result(): errors first, stable order, truncation.
$morbeus_devtools_findings = array();
for ( $morbeus_devtools_i = 0; $morbeus_devtools_i < Lint_Runner::MAX_FINDINGS + 5; $morbeus_devtools_i++ ) {
	$morbeus_devtools_findings[] = array(
		'level'   => 0 === $morbeus_devtools_i % 3 ? 'error' : 'warning',
		'rule'    => 'r',
		'file'    => 't/f.html',
		'line'    => $morbeus_devtools_i,
		'message' => 'm',
	);
}
$morbeus_devtools_built = Lint_Runner::build_result(
	array(
		'findings'      => $morbeus_devtools_findings,
		'files_checked' => 3,
		'skipped'       => array(),
	),
	'slug',
	'Name',
	123
);
$morbeus_devtools_check( Lint_Runner::MAX_FINDINGS === count( $morbeus_devtools_built['findings'] ) && $morbeus_devtools_built['truncated'], 'findings are truncated' );
$morbeus_devtools_check( 335 === $morbeus_devtools_built['errors'] && 670 === $morbeus_devtools_built['warnings'], 'counts cover every finding' );
$morbeus_devtools_check( 'error' === $morbeus_devtools_built['findings'][0]['level'] && 0 === $morbeus_devtools_built['findings'][0]['line'] && 3 === $morbeus_devtools_built['findings'][1]['line'], 'errors first, in their original order' );
$morbeus_devtools_check( 'warning' === $morbeus_devtools_built['findings'][335]['level'] && 1 === $morbeus_devtools_built['findings'][335]['line'], 'warnings follow in their original order' );

/*
 * Site Health.
 */
// Core filter, applied as Site Health does.
$morbeus_devtools_tests = apply_filters(
	'site_status_tests', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	array(
		'direct' => array(),
		'async'  => array(),
	)
);
$morbeus_devtools_check( isset( $morbeus_devtools_tests['async'][ Lint_Admin::HEALTH_TEST ]['has_rest'] ), 'lint Site Health test is asynchronous over REST' );
$morbeus_devtools_check( isset( $morbeus_devtools_tests['direct']['morbeus_devtools_file_edit'], $morbeus_devtools_tests['direct']['morbeus_devtools_template_overrides'] ), 'pre-launch Site Health tests are registered' );

foreach ( array( 'morbeus_devtools_file_edit', 'morbeus_devtools_template_overrides' ) as $morbeus_devtools_test ) {
	$morbeus_devtools_result = call_user_func( $morbeus_devtools_tests['direct'][ $morbeus_devtools_test ]['test'] );
	$morbeus_devtools_check( in_array( $morbeus_devtools_result['status'], array( 'good', 'recommended', 'critical' ), true ) && $morbeus_devtools_test === $morbeus_devtools_result['test'], 'valid Site Health result for ' . $morbeus_devtools_test );
}

$morbeus_devtools_response = rest_do_request( new WP_REST_Request( 'GET', '/morbeus-devtools/v1/lint/site-health' ) );
$morbeus_devtools_result   = $morbeus_devtools_response->get_data();
$morbeus_devtools_check( 200 === $morbeus_devtools_response->get_status() && Lint_Admin::HEALTH_TEST === $morbeus_devtools_result['test'], 'lint Site Health route answers' );

/*
 * Dashboard widget links to the page.
 */
require_once dirname( __DIR__, 2 ) . '/includes/site-status/class-site-status-report.php';
require_once dirname( __DIR__, 2 ) . '/includes/site-status/class-site-status-widget.php';
ob_start();
$morbeus_devtools_status->render_widget();
$morbeus_devtools_html = ob_get_clean();
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, esc_url( Admin_Page::url( 'overview' ) ) ), 'widget links to the Overview tab' );
ob_start();
$morbeus_devtools_status->render_tab();
$morbeus_devtools_html = ob_get_clean();
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, 'morbeus-devtools-site-status' ) && false === strpos( $morbeus_devtools_html, 'Open DevTools' ), 'Overview tab shows the report without a link to itself' );

/*
 * Clean up.
 */
if ( false === $morbeus_devtools_saved_transient ) {
	delete_transient( Lint_Runner::TRANSIENT );
} else {
	set_transient( Lint_Runner::TRANSIENT, $morbeus_devtools_saved_transient, Lint_Runner::MAX_AGE );
}
wp_set_current_user( $morbeus_devtools_original_user );

$morbeus_devtools_total = $morbeus_devtools_state['passed'] + count( $morbeus_devtools_state['failures'] );
if ( $morbeus_devtools_state['failures'] ) {
	foreach ( $morbeus_devtools_state['failures'] as $morbeus_devtools_failure ) {
		WP_CLI::warning( 'FAILED: ' . $morbeus_devtools_failure );
	}
	WP_CLI::error( sprintf( '%d of %d assertions failed.', count( $morbeus_devtools_state['failures'] ), $morbeus_devtools_total ) );
}
WP_CLI::success( sprintf( 'All %d assertions passed.', $morbeus_devtools_total ) );
