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
use Morbeus_DevTools\Dashboard_Widget;
use Morbeus_DevTools\Module_Registry;
use Morbeus_DevTools\Plugin;
use Morbeus_DevTools\Settings;
use Morbeus_DevTools\UI;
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

$morbeus_devtools_saved_transient  = get_transient( Lint_Runner::TRANSIENT );
$morbeus_devtools_saved_pre_launch = get_transient( Pre_Launch_Module::TRANSIENT );
$morbeus_devtools_original_user    = get_current_user_id();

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
$morbeus_devtools_check( array( 'site-status', 'lint', 'pre-launch' ) === $morbeus_devtools_tabs, 'administrator sees the three module tabs in order, no Modules tab (got ' . implode( ',', $morbeus_devtools_tabs ) . ')' );
$morbeus_devtools_check( 'site-status' === $morbeus_devtools_page_admin->current_tab(), 'default tab is Site status' );

$_GET['tab'] = 'pre-launch';
$morbeus_devtools_check( 'pre-launch' === $morbeus_devtools_page_admin->current_tab(), 'requested tab is shown' );
$_GET['tab'] = '../../etc';
$morbeus_devtools_check( 'site-status' === $morbeus_devtools_page_admin->current_tab(), 'unknown tab falls back to the first one' );
$_GET['tab'] = 'overview';
$morbeus_devtools_check( 'site-status' === $morbeus_devtools_page_admin->current_tab(), 'old Overview links land on Site status' );
$_GET['tab'] = 'settings';
$morbeus_devtools_check( Admin_Page::VIEW_SETTINGS === $morbeus_devtools_page_admin->current_tab(), 'the Settings view opens with ?tab=settings' );
$_GET['tab'] = 'modules';
$morbeus_devtools_check( Admin_Page::VIEW_SETTINGS === $morbeus_devtools_page_admin->current_tab(), 'old Modules links open the Settings view' );
unset( $_GET['tab'] );

// The tab bar ends with the Settings link; a module cannot take its id.
ob_start();
$morbeus_devtools_page_admin->render();
$morbeus_devtools_html = (string) ob_get_clean();
$morbeus_devtools_check( 1 === substr_count( $morbeus_devtools_html, 'morbeus-devtools-tabs__settings' ) && false !== strpos( $morbeus_devtools_html, esc_url( Admin_Page::url( Admin_Page::VIEW_SETTINGS ) ) ), 'tab bar has one Settings link' );
$morbeus_devtools_check( strpos( $morbeus_devtools_html, 'morbeus-devtools-tabs__settings' ) > strrpos( $morbeus_devtools_html, 'tab=pre-launch' ), 'Settings link comes after the module tabs' );
$morbeus_devtools_check( false === strpos( $morbeus_devtools_html, 'name="morbeus_devtools_modules[]"' ), 'module toggles are not on the default tab' );
$morbeus_devtools_hijack = function ( $tabs ) {
	$tabs['settings'] = array(
		'label'  => 'Fake',
		'render' => '__return_null',
	);
	return $tabs;
};
add_filter( 'morbeus_devtools_admin_tabs', $morbeus_devtools_hijack );
$morbeus_devtools_tabs = ( new Admin_Page( new Settings( new Module_Registry() ) ) )->get_tabs();
remove_filter( 'morbeus_devtools_admin_tabs', $morbeus_devtools_hijack );
$morbeus_devtools_check( ! isset( $morbeus_devtools_tabs['settings'] ), 'a module cannot add a tab with the Settings id' );

// With no module tab, the page opens on the Settings view.
$morbeus_devtools_no_tabs = function () {
	return array();
};
add_filter( 'morbeus_devtools_admin_tabs', $morbeus_devtools_no_tabs, 999 );
$morbeus_devtools_check( Admin_Page::VIEW_SETTINGS === ( new Admin_Page( new Settings( new Module_Registry() ) ) )->current_tab(), 'Settings is the default view when no module has a tab' );
remove_filter( 'morbeus_devtools_admin_tabs', $morbeus_devtools_no_tabs, 999 );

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

// The messages of a result are text in the language of who ran it.
$morbeus_devtools_own = Lint_Runner::build_result(
	array(
		'findings'      => array(),
		'files_checked' => 1,
		'skipped'       => array(),
	),
	get_stylesheet(),
	'Test',
	time()
);
foreach ( array(
	'en_US' => true,
	'xx_XX' => false,
) as $morbeus_devtools_locale => $morbeus_devtools_used ) {
	set_transient( Lint_Runner::TRANSIENT, array( 'locale' => $morbeus_devtools_locale ) + $morbeus_devtools_own, Lint_Runner::MAX_AGE );
	$morbeus_devtools_check( is_array( Lint_Runner::get_cached() ) === $morbeus_devtools_used, 'lint result saved in ' . $morbeus_devtools_locale . ( $morbeus_devtools_used ? ' is used' : ' is ignored' ) . ' in English' );
}
$morbeus_devtools_check( isset( $morbeus_devtools_own['locale'] ) && 'en_US' === $morbeus_devtools_own['locale'], 'lint result stores its language' );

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
 * Pure helpers of the dashboard widget, the lint and the pre-launch scores.
 */
$morbeus_devtools_rows = array(
	array(
		'name'    => 'A',
		'enabled' => true,
		'score'   => 100,
	),
	array(
		'name'    => 'B',
		'enabled' => true,
		'score'   => 60,
	),
	array(
		'name'    => 'C',
		'enabled' => true,
		'score'   => 40,
	),
	array(
		'name'    => 'D',
		'enabled' => true,
		'score'   => null,
	),
	array(
		'name'    => 'E',
		'enabled' => false,
		'score'   => null,
	),
);
$morbeus_devtools_check( 40 === Dashboard_Widget::overall_score( $morbeus_devtools_rows ), 'overall score is the weakest area' );
$morbeus_devtools_check( 'C' === Dashboard_Widget::top_priority( $morbeus_devtools_rows )['name'], 'top priority is the lowest score' );
$morbeus_devtools_check( null === Dashboard_Widget::overall_score( array_slice( $morbeus_devtools_rows, 3 ) ), 'no score without results' );
$morbeus_devtools_check( null === Dashboard_Widget::top_priority( array_slice( $morbeus_devtools_rows, 0, 1 ) ), 'no priority when everything is good' );
$morbeus_devtools_check( null === Dashboard_Widget::normalize( 'x' ), 'a summary that is not an array is dropped' );
$morbeus_devtools_norm = Dashboard_Widget::normalize(
	array(
		'score' => 140,
		'count' => -3,
		'value' => array( 'x' ),
	)
);
$morbeus_devtools_check( 100 === $morbeus_devtools_norm['score'] && 0 === $morbeus_devtools_norm['count'] && '' === $morbeus_devtools_norm['value'], 'summary values are clamped and typed' );
$morbeus_devtools_check( UI::FAIR === UI::rate( 79 ) && UI::GOOD === UI::rate( 80 ) && UI::POOR === UI::rate( 49 ) && UI::NONE === UI::rate( null ), 'rating thresholds' );

$morbeus_devtools_check( 100 === Lint_Runner::score( 0, 0 ) && 90 === Lint_Runner::score( 0, 2 ) && 0 === Lint_Runner::score( 5, 0 ), 'lint score: 25 per error, 5 per warning' );
$morbeus_devtools_check( '0 errors, 2 warnings' === Lint_Runner::counts_text( 0, 2 ) && '1 error, 1 warning' === Lint_Runner::counts_text( 1, 1 ), 'lint counts text' );

$morbeus_devtools_check(
	100 === Pre_Launch_Module::score(
		array(
			'good' => 10,
			'info' => 3,
		)
	),
	'pre-launch: notes do not count'
);
$morbeus_devtools_check(
	79 === Pre_Launch_Module::score(
		array(
			'good'    => 20,
			'warning' => 1,
		)
	),
	'pre-launch: anything to check stays below good'
);
$morbeus_devtools_check(
	49 === Pre_Launch_Module::score(
		array(
			'good'     => 20,
			'critical' => 1,
		)
	),
	'pre-launch: anything critical is poor'
);
$morbeus_devtools_check(
	50 === Pre_Launch_Module::score(
		array(
			'good'    => 5,
			'warning' => 5,
		)
	),
	'pre-launch: share of passed checks'
);

/*
 * Dashboard widget: registration, rows, links, disabled modules.
 */
wp_set_current_user( $morbeus_devtools_admin->ID );
delete_transient( Lint_Runner::TRANSIENT );
delete_transient( Pre_Launch_Module::TRANSIENT );

$morbeus_devtools_widget = new Dashboard_Widget( Plugin::instance()->modules() );
$morbeus_devtools_check( $morbeus_devtools_widget->should_show(), 'widget is shown to an administrator' );
$morbeus_devtools_names = wp_list_pluck( $morbeus_devtools_widget->rows(), 'name' );
$morbeus_devtools_check( array( 'Site status', 'Lint', 'Pre-launch check' ) === $morbeus_devtools_names, 'one row per area, site status first (got ' . implode( ',', $morbeus_devtools_names ) . ')' );

ob_start();
$morbeus_devtools_widget->render();
$morbeus_devtools_html = (string) ob_get_clean();
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, esc_url( Admin_Page::url( 'site-status' ) ) ), 'widget row links to the Site status tab' );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, esc_url( Admin_Page::url( 'lint' ) ) ) && false !== strpos( $morbeus_devtools_html, 'Not analysed yet' ), 'lint row without a result says so' );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, 'Not run yet' ), 'pre-launch row without a result says so' );
$morbeus_devtools_check( false === get_transient( Lint_Runner::TRANSIENT ) && false === get_transient( Pre_Launch_Module::TRANSIENT ), 'rendering the widget runs nothing' );
$morbeus_devtools_check( false === strpos( $morbeus_devtools_html, ABSPATH ), 'widget has no absolute path' );

// Cached results feed the rows.
set_transient(
	Pre_Launch_Module::TRANSIENT,
	array(
		'home'        => get_option( 'home' ),
		'environment' => wp_get_environment_type(),
		'timestamp'   => time() - HOUR_IN_SECONDS,
		'counts'      => array(
			'good'     => 8,
			'warning'  => 1,
			'critical' => 1,
			'info'     => 2,
		),
		'groups'      => array(),
	),
	Pre_Launch_Module::MAX_AGE
);
// After a migration the stored result belongs to another address or environment.
$morbeus_devtools_stored = get_transient( Pre_Launch_Module::TRANSIENT );
$morbeus_devtools_check( null !== Pre_Launch_Module::get_cached(), 'a pre-launch result of this site is used' );
foreach ( array( 'home', 'environment', 'locale' ) as $morbeus_devtools_key ) {
	set_transient( Pre_Launch_Module::TRANSIENT, array( $morbeus_devtools_key => 'other' ) + $morbeus_devtools_stored, Pre_Launch_Module::MAX_AGE );
	$morbeus_devtools_check( null === Pre_Launch_Module::get_cached(), 'a pre-launch result with another ' . $morbeus_devtools_key . ' is ignored' );
	$morbeus_devtools_saved = Pre_Launch_Module::add_saved_result( array() );
	$morbeus_devtools_check( null !== $morbeus_devtools_saved['pre-launch']['time'], 'but it can still be cleared in the settings' );
}
set_transient( Pre_Launch_Module::TRANSIENT, $morbeus_devtools_stored, Pre_Launch_Module::MAX_AGE );
$morbeus_devtools_summary = $morbeus_devtools_prelaunch->get_dashboard_summary();
$morbeus_devtools_check( 49 === $morbeus_devtools_summary['score'] && 2 === $morbeus_devtools_summary['count'], 'pre-launch summary from the cached result' );
$morbeus_devtools_check( 0 === strpos( $morbeus_devtools_summary['value'], '8/10 OK' ), 'pre-launch summary reads 8/10 OK (got ' . $morbeus_devtools_summary['value'] . ')' );
$morbeus_devtools_badge = Admin_Page::badge_from_summary( $morbeus_devtools_summary );
$morbeus_devtools_check( 2 === $morbeus_devtools_badge['count'] && UI::POOR === $morbeus_devtools_badge['rating'], 'pre-launch tab badge is red with a critical check' );

// Badge colour follows the most serious finding, never the score.
$morbeus_devtools_check(
	UI::FAIR === Admin_Page::badge_from_summary(
		array(
			'score' => 90,
			'count' => 2,
		)
	)['rating'],
	'badge is amber for warnings, even with a good score'
);
$morbeus_devtools_check(
	UI::POOR === Admin_Page::badge_from_summary(
		array(
			'score'    => 75,
			'count'    => 3,
			'critical' => 1,
		)
	)['rating'],
	'badge is red when one finding is an error'
);
$morbeus_devtools_check(
	null === Admin_Page::badge_from_summary(
		array(
			'score' => 100,
			'count' => 0,
		)
	),
	'no badge without findings'
);
$morbeus_devtools_check(
	2 === Dashboard_Widget::normalize(
		array(
			'count'    => 2,
			'critical' => 9,
		)
	)['critical'],
	'critical never exceeds the count'
);
ob_start();
$morbeus_devtools_widget->render();
$morbeus_devtools_html = (string) ob_get_clean();
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, 'Start with <strong>Pre-launch check</strong>' ), 'verdict points to the weakest area' );

// A disabled module shows an "enable" row; with every source disabled there is no widget.
$morbeus_devtools_only = function () {
	return array( 'site-status' );
};
add_filter( 'pre_option_' . Module_Registry::OPTION, $morbeus_devtools_only );
ob_start();
$morbeus_devtools_widget->render();
$morbeus_devtools_html = (string) ob_get_clean();
$morbeus_devtools_check( 2 === substr_count( $morbeus_devtools_html, 'Enable it in the DevTools settings' ) && false !== strpos( $morbeus_devtools_html, esc_url( Admin_Page::url( Admin_Page::VIEW_SETTINGS ) ) ), 'disabled modules link to the Settings view' );
remove_filter( 'pre_option_' . Module_Registry::OPTION, $morbeus_devtools_only );
add_filter( 'pre_option_' . Module_Registry::OPTION, '__return_empty_array' );
$morbeus_devtools_check( ! $morbeus_devtools_widget->should_show(), 'no widget when every summary module is disabled' );
remove_filter( 'pre_option_' . Module_Registry::OPTION, '__return_empty_array' );

wp_set_current_user( $morbeus_devtools_editor->ID );
$GLOBALS['current_user'] = $morbeus_devtools_editor; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- In-memory user for the test.
$morbeus_devtools_check( ! $morbeus_devtools_widget->should_show(), 'no widget for an editor' );
ob_start();
$morbeus_devtools_widget->render();
$morbeus_devtools_check( '' === ob_get_clean(), 'widget prints nothing for an editor' );
wp_set_current_user( $morbeus_devtools_admin->ID );

/*
 * Clean up.
 */
if ( false === $morbeus_devtools_saved_transient ) {
	delete_transient( Lint_Runner::TRANSIENT );
} else {
	set_transient( Lint_Runner::TRANSIENT, $morbeus_devtools_saved_transient, Lint_Runner::MAX_AGE );
}
if ( false === $morbeus_devtools_saved_pre_launch ) {
	delete_transient( Pre_Launch_Module::TRANSIENT );
} else {
	set_transient( Pre_Launch_Module::TRANSIENT, $morbeus_devtools_saved_pre_launch, Pre_Launch_Module::MAX_AGE );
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
