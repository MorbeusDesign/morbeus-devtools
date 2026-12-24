<?php
/**
 * Tests for the DevTools settings: validation, the effect of each setting,
 * saved results, the Settings view and uninstall.
 *
 * Run from a WordPress install with the plugin active and the Lint and
 * Pre-launch check modules enabled:
 *
 *     wp eval-file wp-content/plugins/morbeus-devtools/tests/settings/test-settings.php
 *
 * It changes the settings, the list of modules and the two saved results
 * while it runs and puts back the values found before, also after the
 * uninstall test. It writes a small theme folder in the system temp
 * directory and removes it. Exits with code 1 when an assertion fails.
 *
 * @package Morbeus_DevTools
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

use Morbeus_DevTools\Admin_Page;
use Morbeus_DevTools\Module_Registry;
use Morbeus_DevTools\Options;
use Morbeus_DevTools\Plugin;
use Morbeus_DevTools\Settings;
use Morbeus_DevTools\Modules\Lint\Lint_Config;
use Morbeus_DevTools\Modules\Lint\Lint_Module;
use Morbeus_DevTools\Modules\Lint\Lint_Runner;
use Morbeus_DevTools\Modules\Lint\Linter;
use Morbeus_DevTools\Modules\Pre_Launch\Pre_Launch_Checks;
use Morbeus_DevTools\Modules\Pre_Launch\Pre_Launch_Module;
use Morbeus_DevTools\Modules\Site_Status\Site_Status_Report;

foreach ( array( 'lint', 'pre-launch' ) as $morbeus_devtools_module ) {
	if ( ! Plugin::instance()->modules()->is_enabled( $morbeus_devtools_module ) ) {
		WP_CLI::error( 'Enable the module first: wp devtools module enable ' . $morbeus_devtools_module );
	}
}

// Messages are compared in English.
switch_to_locale( 'en_US' );

Lint_Module::load_engine();
require_once dirname( __DIR__, 2 ) . '/includes/pre-launch/class-pre-launch-checks.php';
require_once dirname( __DIR__, 2 ) . '/includes/site-status/class-site-status-report.php';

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

$morbeus_devtools_saved = array(
	'settings'   => get_option( Options::OPTION, null ),
	'modules'    => get_option( Module_Registry::OPTION, null ),
	'lint'       => get_transient( Lint_Runner::TRANSIENT ),
	'pre-launch' => get_transient( Pre_Launch_Module::TRANSIENT ),
	'user'       => get_current_user_id(),
);
delete_option( Options::OPTION );
global $wp_settings_errors;

/*
 * Defaults and validation.
 */
$morbeus_devtools_check( Options::DEFAULTS === Options::all(), 'defaults without a stored option' );
$morbeus_devtools_check( '256M' === Options::get( 'memory_limit' ) && 25 === Options::get( 'weight_major' ) && 5 === Options::get( 'weight_minor' ) && false === Options::get( 'keep_data' ), 'default values' );
$morbeus_devtools_check( null === Options::get( 'nope' ), 'unknown setting is null' );

$morbeus_devtools_check( 'warning' === Options::preset_entry( ' warning ' ), 'slug entry' );
$morbeus_devtools_check( 'color|warning' === Options::preset_entry( 'color | warning' ), 'type|slug entry, spaces removed' );
$morbeus_devtools_check( 'font-size|xLarge_2' === Options::preset_entry( 'font-size|xLarge_2' ), 'camel case and underscores in slugs' );
foreach ( array( '', '|x', 'Color|x', 'a|b|c', '<script>', 'var:preset|color|x', '-x', str_repeat( 'a', 101 ) ) as $morbeus_devtools_bad ) {
	$morbeus_devtools_check( null === Options::preset_entry( $morbeus_devtools_bad ), 'invalid entry refused: ' . $morbeus_devtools_bad );
}
$morbeus_devtools_list = Options::preset_list( "warning\r\ncolor|error, warning\n\n<b>x</b>" );
$morbeus_devtools_check( array( 'warning', 'color|error' ) === $morbeus_devtools_list['valid'], 'list split on lines and commas, duplicates dropped' );
$morbeus_devtools_check( array( 'x' ) === $morbeus_devtools_list['invalid'], 'invalid entries reported as plain text' );
$morbeus_devtools_check( array() === Options::preset_list( array( array( 'x' ), null ) )['valid'], 'nested values ignored' );

$morbeus_devtools_check( '512M' === Options::memory_limit( ' 512m ' ) && '1G' === Options::memory_limit( '1G' ) && '268435456' === Options::memory_limit( 268435456 ), 'memory sizes normalised' );
foreach ( array( '0', '-1', '256 MB', '1T', 'abc', '', array( '1M' ) ) as $morbeus_devtools_bad ) {
	$morbeus_devtools_check( null === Options::memory_limit( $morbeus_devtools_bad ), 'invalid memory size refused: ' . wp_json_encode( $morbeus_devtools_bad ) );
}
$morbeus_devtools_check( 0 === Options::weight( '0' ) && 100 === Options::weight( '100' ) && 7 === Options::weight( 7 ), 'weights from 0 to 100' );
foreach ( array( '101', '-1', '2.5', 'x', '', array( 1 ), true ) as $morbeus_devtools_bad ) {
	$morbeus_devtools_check( null === Options::weight( $morbeus_devtools_bad ), 'invalid weight refused: ' . wp_json_encode( $morbeus_devtools_bad ) );
}

$wp_settings_errors     = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset the Settings API messages for the test.
$morbeus_devtools_clean = Options::sanitize(
	array(
		'lint_allow_unused' => "warning\ncolor|error\nbad entry",
		'memory_limit'      => '512m',
		'weight_major'      => '30',
		'weight_minor'      => '2',
		'keep_data'         => '1',
		'unknown'           => 'x',
	)
);
$morbeus_devtools_check(
	array(
		'lint_allow_unused' => array( 'warning', 'color|error' ),
		'memory_limit'      => '512M',
		'weight_major'      => 30,
		'weight_minor'      => 2,
		'keep_data'         => true,
	) === $morbeus_devtools_clean,
	'sanitize keeps valid values and drops unknown keys'
);
$morbeus_devtools_check( 1 === count( get_settings_errors( Options::OPTION ) ), 'one error message for the invalid preset' );
update_option( Options::OPTION, $morbeus_devtools_clean );

$wp_settings_errors     = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset the Settings API messages for the test.
$morbeus_devtools_clean = Options::sanitize(
	array(
		'memory_limit' => 'lots',
		'weight_major' => '500',
		'keep_data'    => '0',
	)
);
$morbeus_devtools_check( '512M' === $morbeus_devtools_clean['memory_limit'] && 30 === $morbeus_devtools_clean['weight_major'], 'invalid values keep the stored ones' );
$morbeus_devtools_check( array( 'warning', 'color|error' ) === $morbeus_devtools_clean['lint_allow_unused'] && 2 === $morbeus_devtools_clean['weight_minor'], 'missing fields keep the stored ones' );
$morbeus_devtools_check( false === $morbeus_devtools_clean['keep_data'], 'keep_data can be switched off' );
$morbeus_devtools_check( 2 === count( get_settings_errors( Options::OPTION ) ), 'an error message per invalid value' );
$morbeus_devtools_check( Options::sanitize( $morbeus_devtools_clean ) === $morbeus_devtools_clean, 'sanitize is idempotent (WordPress may run it twice)' );
$morbeus_devtools_picked = Options::sanitize(
	array(
		'lint_allow_unused'      => 'warning',
		'lint_allow_unused_pick' => array( 'gradient|gradient-1', 'warning', '<bad>' ),
	)
);
$morbeus_devtools_check( array( 'warning', 'gradient|gradient-1' ) === $morbeus_devtools_picked['lint_allow_unused'], 'ticked presets are added to the list, once, invalid ones dropped' );
$morbeus_devtools_check( ! isset( $morbeus_devtools_picked['lint_allow_unused_pick'] ), 'the ticked list itself is not stored' );
$morbeus_devtools_check( is_array( Options::sanitize( 'x' ) ), 'a value that is not an array gives the stored settings' );

update_option(
	Options::OPTION,
	array(
		'memory_limit' => 'oops',
		'weight_major' => 900,
		'keep_data'    => 1,
	)
);
$morbeus_devtools_check( '256M' === Options::get( 'memory_limit' ) && 25 === Options::get( 'weight_major' ) && true === Options::get( 'keep_data' ), 'invalid stored values fall back to the defaults' );
$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset the Settings API messages for the test.

/*
 * Lint: presets allowed to stay unused.
 */
$morbeus_devtools_config = Lint_Config::from_array( array( 'allowUnused' => array( 'warning', 'font-size|xLarge' ) ) );
$morbeus_devtools_check( ! is_wp_error( $morbeus_devtools_config ) && $morbeus_devtools_config->has_allow_unused_in_file(), 'allowUnused accepted in the configuration' );
$morbeus_devtools_check( $morbeus_devtools_config->allows_unused( 'color', 'warning' ) && $morbeus_devtools_config->allows_unused( 'spacing', 'warning' ), 'a bare slug matches every type' );
$morbeus_devtools_check( $morbeus_devtools_config->allows_unused( 'font-size', 'x-large' ) && ! $morbeus_devtools_config->allows_unused( 'color', 'x-large' ), 'type|slug matches its type only, slugs in kebab case' );
$morbeus_devtools_check( is_wp_error( Lint_Config::from_array( array( 'allowUnused' => 'warning' ) ) ), 'allowUnused must be a list' );
$morbeus_devtools_check( is_wp_error( Lint_Config::from_array( array( 'allowUnused' => array( 'a' => 'b' ) ) ) ), 'allowUnused must not be an object' );
$morbeus_devtools_error = Lint_Config::from_array( array( 'allowUnused' => array( 'ok', '../x' ) ) );
$morbeus_devtools_check( is_wp_error( $morbeus_devtools_error ) && false !== strpos( $morbeus_devtools_error->get_error_message(), '"../x"' ), 'invalid allowUnused entry named in the error' );
$morbeus_devtools_check( ! Lint_Config::from_array( array() )->has_allow_unused_in_file(), 'no allowUnused without the key' );

$morbeus_devtools_fixture = array(
	'slug' => 'lint-fixture',
	'dir'  => dirname( __DIR__ ) . '/fixtures/lint-fixture',
);
$morbeus_devtools_unused  = function ( Lint_Config $config ) use ( $morbeus_devtools_fixture ) {
	$result = ( new Linter( $morbeus_devtools_fixture, null, $config, array( 'unused-presets' => null ) ) )->run();
	return array_values( array_filter( wp_list_pluck( $result['findings'], 'message' ) ) );
};

update_option( Options::OPTION, array( 'lint_allow_unused' => array( 'unused-color', 'font-size|large' ) ) );
$morbeus_devtools_check( 3 === count( $morbeus_devtools_unused( Lint_Config::from_theme_dir( $morbeus_devtools_fixture['dir'] ) ) ), 'from_theme_dir ignores the settings: 3 unused presets' );
$morbeus_devtools_messages = $morbeus_devtools_unused( Lint_Config::for_site( $morbeus_devtools_fixture['dir'] ) );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_messages ) && false !== strpos( $morbeus_devtools_messages[0], 'spacing preset "40"' ), 'the settings list hides two of them (got ' . implode( ' | ', $morbeus_devtools_messages ) . ')' );

// A theme whose morbeus-devtools.json sets allowUnused wins over the settings.
$morbeus_devtools_tmp = trailingslashit( get_temp_dir() ) . 'morbeus-devtools-settings-' . wp_generate_password( 8, false );
wp_mkdir_p( $morbeus_devtools_tmp );
file_put_contents( $morbeus_devtools_tmp . '/morbeus-devtools.json', '{ "lint": { "allowUnused": [ "only-this" ] } }' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$morbeus_devtools_config = Lint_Config::for_site( $morbeus_devtools_tmp );
$morbeus_devtools_check( ! is_wp_error( $morbeus_devtools_config ) && array( 'only-this' ) === $morbeus_devtools_config->get_allow_unused(), 'the theme file takes precedence over the settings' );
file_put_contents( $morbeus_devtools_tmp . '/morbeus-devtools.json', '{ "lint": { "allowUnused": [] } }' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
$morbeus_devtools_check( array() === Lint_Config::for_site( $morbeus_devtools_tmp )->get_allow_unused(), 'an empty list in the file also wins' );
wp_delete_file( $morbeus_devtools_tmp . '/morbeus-devtools.json' );
$morbeus_devtools_check( array( 'unused-color', 'font-size|large' ) === Lint_Config::for_site( $morbeus_devtools_tmp )->get_allow_unused(), 'without a file the settings apply' );
rmdir( $morbeus_devtools_tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

/*
 * Pre-launch threshold and score weights.
 */
$morbeus_devtools_thresholds = new ReflectionMethod( Pre_Launch_Checks::class, 'thresholds' );
$morbeus_devtools_thresholds->setAccessible( true );
update_option( Options::OPTION, array( 'memory_limit' => '1G' ) );
$morbeus_devtools_values = $morbeus_devtools_thresholds->invoke( new Pre_Launch_Checks() );
$morbeus_devtools_check( '1G' === $morbeus_devtools_values['memory_limit'], 'memory_limit threshold from the settings' );
$morbeus_devtools_check( Pre_Launch_Checks::THRESHOLDS['max_execution_time'] === $morbeus_devtools_values['max_execution_time'], 'other thresholds unchanged' );
$morbeus_devtools_filter = function ( $thresholds ) {
	$thresholds['memory_limit'] = '64M';
	return $thresholds;
};
add_filter( 'morbeus_devtools_pre_launch_thresholds', $morbeus_devtools_filter );
$morbeus_devtools_check( '64M' === $morbeus_devtools_thresholds->invoke( new Pre_Launch_Checks() )['memory_limit'], 'the filter still has the last word' );
remove_filter( 'morbeus_devtools_pre_launch_thresholds', $morbeus_devtools_filter );
$morbeus_devtools_check( 'warning' === Pre_Launch_Checks::evaluate_memory_limit( '512M', '1G' )['status'], '512M is below a 1G threshold' );

$morbeus_devtools_hints = array(
	array( 'level' => Site_Status_Report::LEVEL_WARNING ),
	array( 'level' => Site_Status_Report::LEVEL_INFO ),
);
delete_option( Options::OPTION );
$morbeus_devtools_check( 70 === Site_Status_Report::score( $morbeus_devtools_hints ) && 70 === Lint_Runner::score( 1, 1 ), 'default weights: 25 and 5' );
update_option(
	Options::OPTION,
	array(
		'weight_major' => 10,
		'weight_minor' => 2,
	)
);
$morbeus_devtools_check( 88 === Site_Status_Report::score( $morbeus_devtools_hints ), 'site status score uses the weights' );
$morbeus_devtools_check( 88 === Lint_Runner::score( 1, 1 ) && 0 === Lint_Runner::score( 20, 0 ), 'lint score uses the weights, never below 0' );
delete_option( Options::OPTION );

/*
 * Saved results.
 */
( new Settings( new Module_Registry() ) )->register();
delete_transient( Lint_Runner::TRANSIENT );
delete_transient( Pre_Launch_Module::TRANSIENT );

$morbeus_devtools_results = Settings::saved_results();
$morbeus_devtools_check( array( 'lint', 'pre-launch' ) === array_keys( $morbeus_devtools_results ), 'Lint and Pre-launch list their saved result, also when the module is disabled' );
$morbeus_devtools_check( null === $morbeus_devtools_results['lint']['time'] && null === $morbeus_devtools_results['pre-launch']['time'], 'no time without a result' );

$morbeus_devtools_now = time() - 2 * HOUR_IN_SECONDS;
set_transient(
	Lint_Runner::TRANSIENT,
	array(
		'theme'      => 'other-theme',
		'theme_name' => 'Other Theme',
		'time'       => $morbeus_devtools_now,
		'findings'   => array(),
	),
	HOUR_IN_SECONDS
);
set_transient(
	Pre_Launch_Module::TRANSIENT,
	array(
		'timestamp' => $morbeus_devtools_now,
		'counts'    => array(),
		'groups'    => array(),
	),
	HOUR_IN_SECONDS
);
$morbeus_devtools_results = Settings::saved_results();
$morbeus_devtools_check( $morbeus_devtools_now === $morbeus_devtools_results['lint']['time'] && 'Other Theme' === $morbeus_devtools_results['lint']['detail'], 'a lint result of another theme is listed too, so it can be cleared' );
$morbeus_devtools_check( $morbeus_devtools_now === $morbeus_devtools_results['pre-launch']['time'], 'pre-launch result time' );

$morbeus_devtools_bad = function ( $results ) {
	$results['Bad Id']  = array(
		'label' => 'x',
		'clear' => '__return_null',
	);
	$results['nolabel'] = array( 'clear' => '__return_null' );
	$results['noclear'] = array( 'label' => 'x' );
	return $results;
};
add_filter( 'morbeus_devtools_saved_results', $morbeus_devtools_bad );
$morbeus_devtools_check( array( 'lint', 'pre-launch' ) === array_keys( Settings::saved_results() ), 'invalid saved results are dropped' );
remove_filter( 'morbeus_devtools_saved_results', $morbeus_devtools_bad );

$morbeus_devtools_settings = new Settings( new Module_Registry() );
$morbeus_devtools_check( ! $morbeus_devtools_settings->clear( 'unknown' ), 'an unknown id clears nothing' );
$morbeus_devtools_check( $morbeus_devtools_settings->clear( 'lint' ) && false === get_transient( Lint_Runner::TRANSIENT ), 'Clear removes the lint result' );
$morbeus_devtools_check( false !== get_transient( Pre_Launch_Module::TRANSIENT ), 'only the chosen result is removed' );

/*
 * The Settings view.
 */
$morbeus_devtools_admin = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
	)
);
if ( ! $morbeus_devtools_admin ) {
	WP_CLI::error( 'The site needs an administrator.' );
}
wp_set_current_user( $morbeus_devtools_admin[0]->ID );
update_option(
	Options::OPTION,
	array(
		'lint_allow_unused' => array( 'warning', 'color|error' ),
		'memory_limit'      => '512M',
		'keep_data'         => true,
	)
);
ob_start();
$morbeus_devtools_settings->render_tab();
$morbeus_devtools_html = (string) ob_get_clean();
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, 'action="options.php"' ) && false !== strpos( $morbeus_devtools_html, "name='option_page' value='morbeus_devtools'" ), 'settings form posts to options.php with the Settings API fields' );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, 'name="morbeus_devtools_modules[]"' ), 'module toggles are in the Settings view' );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, ">warning\ncolor|error</textarea>" ), 'presets list, one per line' );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, 'value="512M"' ), 'memory_limit value' );
$morbeus_devtools_check( 1 === preg_match( '/name="morbeus_devtools_settings\[keep_data\]" value="1"\s+checked/', $morbeus_devtools_html ), '"Keep the settings" is checked' );
$morbeus_devtools_check( 2 === substr_count( $morbeus_devtools_html, 'value="morbeus_devtools_clear_result"' ) && 4 === substr_count( $morbeus_devtools_html, 'name="_wpnonce"' ), 'one Clear form with its nonce per saved result (plus the settings and Start over forms)' );
$morbeus_devtools_check( 1 === substr_count( $morbeus_devtools_html, "disabled='disabled'" ), 'Clear is disabled when there is no result' );
$morbeus_devtools_check( false === strpos( $morbeus_devtools_html, untrailingslashit( ABSPATH ) ) && false === strpos( $morbeus_devtools_html, get_temp_dir() ), 'no absolute path in the Settings view' );

$_GET['cleared'] = 'lint';
ob_start();
$morbeus_devtools_settings->render_tab();
$morbeus_devtools_check( false !== strpos( (string) ob_get_clean(), 'Saved result cleared: Lint.' ), 'notice after clearing' );
$_GET['cleared'] = '<b>x</b>';
ob_start();
$morbeus_devtools_settings->render_tab();
$morbeus_devtools_check( false === strpos( (string) ob_get_clean(), 'Saved result cleared' ), 'no notice for an unknown id' );
unset( $_GET['cleared'] );

$morbeus_devtools_links = $morbeus_devtools_settings->action_links( array( 'deactivate' => 'x' ) );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_links[0], esc_url( Admin_Page::url( Admin_Page::VIEW_SETTINGS ) ) ), 'Plugins screen link opens the Settings view' );

$morbeus_devtools_editor = new WP_User( 0 );
$morbeus_devtools_editor->init( (object) array( 'ID' => PHP_INT_MAX ) );
$morbeus_devtools_editor->set_role( 'editor' );
wp_set_current_user( $morbeus_devtools_editor->ID );
$GLOBALS['current_user'] = $morbeus_devtools_editor; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- In-memory user for the test.
ob_start();
$morbeus_devtools_settings->render_tab();
$morbeus_devtools_check( '' === ob_get_clean(), 'Settings view prints nothing for an editor' );
wp_set_current_user( $morbeus_devtools_admin[0]->ID );

/*
 * Lint suggestions: presets the last analysis found unused.
 */
$morbeus_devtools_theme_result = Lint_Runner::build_result(
	array(
		'findings'      => array(),
		'files_checked' => 1,
		'skipped'       => array(),
		'unused'        => array( 'color|accent-9', 'gradient|gradient-1' ),
	),
	get_stylesheet(),
	'Test Theme',
	time() - 60
);
$morbeus_devtools_check( array( 'color|accent-9', 'gradient|gradient-1' ) === $morbeus_devtools_theme_result['unused'], 'the runner stores the unused presets' );
update_option( Options::OPTION, array( 'lint_allow_unused' => array( 'gradient-1' ) ) );
set_transient( Lint_Runner::TRANSIENT, $morbeus_devtools_theme_result, HOUR_IN_SECONDS );
ob_start();
$morbeus_devtools_settings->render_tab();
$morbeus_devtools_html = (string) ob_get_clean();
$morbeus_devtools_check( false === strpos( $morbeus_devtools_html, 'Unused in the last analysis' ), 'no list when the Lint module is not in the registry' );
$morbeus_devtools_settings_lint = new Settings( Plugin::instance()->modules() );
ob_start();
$morbeus_devtools_settings_lint->render_tab();
$morbeus_devtools_html = (string) ob_get_clean();
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, 'Unused in the last analysis' ) && false !== strpos( $morbeus_devtools_html, 'value="color|accent-9"' ), 'unused presets of the last analysis offered as checkboxes' );
$morbeus_devtools_check( false === strpos( $morbeus_devtools_html, 'value="gradient|gradient-1"' ), 'presets already kept are not offered again' );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, 'placeholder="warning' ), 'the list shows an example as placeholder' );
delete_transient( Lint_Runner::TRANSIENT );
ob_start();
$morbeus_devtools_settings_lint->render_tab();
$morbeus_devtools_check( false !== strpos( (string) ob_get_clean(), 'Run an analysis in the' ), 'without an analysis the view says how to get the list' );

/*
 * Rows of disabled modules.
 */
update_option( Module_Registry::OPTION, array( 'pre-launch' ) );
ob_start();
$morbeus_devtools_settings_lint->render_tab();
$morbeus_devtools_html = (string) ob_get_clean();
$morbeus_devtools_check( false === strpos( $morbeus_devtools_html, 'name="result" value="lint"' ) && false !== strpos( $morbeus_devtools_html, 'name="result" value="pre-launch"' ), 'a disabled module without a saved result has no row' );
set_transient( Lint_Runner::TRANSIENT, $morbeus_devtools_theme_result, HOUR_IN_SECONDS );
ob_start();
$morbeus_devtools_settings_lint->render_tab();
$morbeus_devtools_check( false !== strpos( (string) ob_get_clean(), 'name="result" value="lint"' ), 'the saved result of a disabled module can be cleared' );
update_option( Module_Registry::OPTION, array( 'lint', 'pre-launch' ) );

/*
 * The saved analysis follows the presets you keep.
 */
delete_option( Options::OPTION );
if ( is_wp_error( ( new Lint_Runner() )->run_active_theme() ) ) {
	WP_CLI::error( 'The active theme needs a theme.json.' );
}
$morbeus_devtools_unused = Lint_Runner::get_cached()['unused'];
if ( $morbeus_devtools_unused && ! Lint_Config::from_theme_dir( get_stylesheet_directory() )->has_allow_unused_in_file() ) {
	$morbeus_devtools_kept = $morbeus_devtools_unused[0];
	update_option( Options::OPTION, array( 'lint_allow_unused' => array( $morbeus_devtools_kept ) ) );
	$morbeus_devtools_check( ! in_array( $morbeus_devtools_kept, Lint_Runner::get_cached()['unused'], true ), 'keeping a preset for the first time updates the saved analysis' );
	update_option( Options::OPTION, array( 'lint_allow_unused' => array( 'nothing-like-it' ) ) );
	$morbeus_devtools_check( in_array( $morbeus_devtools_kept, Lint_Runner::get_cached()['unused'], true ), 'changing the list updates the saved analysis' );
	update_option( Options::OPTION, array( 'lint_allow_unused' => array( $morbeus_devtools_kept ) ) );
	delete_option( Options::OPTION );
	$morbeus_devtools_check( in_array( $morbeus_devtools_kept, Lint_Runner::get_cached()['unused'], true ), 'resetting the settings updates the saved analysis' );
} else {
	WP_CLI::warning( 'Skipped 3 assertions: they need an active theme with an unused preset and no "allowUnused" of its own.' );
}
update_option( Options::OPTION, array( 'memory_limit' => '512M' ) );
set_transient( Lint_Runner::TRANSIENT, $morbeus_devtools_theme_result, HOUR_IN_SECONDS );
update_option( Options::OPTION, array( 'memory_limit' => '128M' ) );
$morbeus_devtools_check( Lint_Runner::get_cached()['time'] === $morbeus_devtools_theme_result['time'], 'a saved analysis survives other settings' );
delete_transient( Lint_Runner::TRANSIENT );
update_option( Options::OPTION, array( 'lint_allow_unused' => array( 'x' ) ) );
$morbeus_devtools_check( null === Lint_Runner::get_cached(), 'saving the settings does not start a first analysis' );

/*
 * Start over.
 */
$morbeus_devtools_check( array( 'settings', 'results', 'modules' ) === Settings::reset_parts( array( 'modules', 'x', 'results', 'settings', array( 'settings' ) ) ), 'reset parts whitelisted, in a fixed order' );
$morbeus_devtools_check( array() === Settings::reset_parts( 'settings' ), 'reset parts must be a list' );

update_option(
	Options::OPTION,
	array(
		'lint_allow_unused' => array( 'warning' ),
		'memory_limit'      => '512M',
	)
);
update_option( Module_Registry::OPTION, array( 'lint', 'pre-launch' ) );
set_transient( Lint_Runner::TRANSIENT, $morbeus_devtools_theme_result, HOUR_IN_SECONDS );
delete_transient( Pre_Launch_Module::TRANSIENT );

$morbeus_devtools_plan = $morbeus_devtools_settings_lint->reset_plan( array( 'settings', 'results' ) );
$morbeus_devtools_rows = wp_list_pluck( $morbeus_devtools_plan, 'from', 'label' );
$morbeus_devtools_check( 3 === count( $morbeus_devtools_plan ), 'plan lists only what changes: 2 settings and 1 saved result (got ' . count( $morbeus_devtools_plan ) . ')' );
$morbeus_devtools_check( isset( $morbeus_devtools_rows['Presets you keep'], $morbeus_devtools_rows['Minimum PHP memory'], $morbeus_devtools_rows['Saved result: Lint'] ) && '512M' === $morbeus_devtools_rows['Minimum PHP memory'], 'plan rows name the setting and its current value' );
$morbeus_devtools_check( 2 === count( $morbeus_devtools_settings_lint->reset_plan( array( 'modules' ) ) ), 'plan lists each enabled module' );

$_GET['reset'] = 'settings,results';
ob_start();
$morbeus_devtools_settings_lint->render_tab();
$morbeus_devtools_html = (string) ob_get_clean();
unset( $_GET['reset'] );
$morbeus_devtools_check( false !== strpos( $morbeus_devtools_html, 'Confirm the reset' ) && false !== strpos( $morbeus_devtools_html, 'value="apply"' ) && false !== strpos( $morbeus_devtools_html, 'Reset now' ), 'confirmation step with the apply form' );
$morbeus_devtools_check( '512M' === Options::get( 'memory_limit' ) && false !== get_transient( Lint_Runner::TRANSIENT ), 'showing the confirmation changes nothing' );

$morbeus_devtools_settings_lint->reset( array( 'settings', 'results' ) );
$morbeus_devtools_check( null === get_option( Options::OPTION, null ) && Options::DEFAULTS === Options::all(), 'reset restores the default settings' );
$morbeus_devtools_check( false === get_transient( Lint_Runner::TRANSIENT ), 'reset clears the saved results' );
$morbeus_devtools_check( array( 'lint', 'pre-launch' ) === get_option( Module_Registry::OPTION ), 'modules kept unless chosen' );
$morbeus_devtools_check( array() === $morbeus_devtools_settings_lint->reset_plan( array( 'settings', 'results' ) ), 'nothing left to reset' );
$morbeus_devtools_settings_lint->reset( array( 'modules' ) );
$morbeus_devtools_check( array() === get_option( Module_Registry::OPTION ), 'reset can turn off every module' );
update_option( Module_Registry::OPTION, array( 'lint', 'pre-launch' ) );

$_GET['reset'] = 'done';
ob_start();
$morbeus_devtools_settings_lint->render_tab();
$morbeus_devtools_check( false !== strpos( (string) ob_get_clean(), 'Reset done.' ), 'notice after the reset' );
$_GET['reset'] = '<script>';
ob_start();
$morbeus_devtools_settings_lint->render_tab();
$morbeus_devtools_html = (string) ob_get_clean();
unset( $_GET['reset'] );
$morbeus_devtools_check( false === strpos( $morbeus_devtools_html, 'Confirm the reset' ) && false === strpos( $morbeus_devtools_html, '<script>' ), 'an unknown reset value shows nothing' );

/*
 * Uninstall.
 */
set_transient( Lint_Runner::TRANSIENT, array( 'time' => time() ), HOUR_IN_SECONDS );
update_option( Options::OPTION, array( 'keep_data' => true ) );
update_option( Module_Registry::OPTION, array( 'lint' ) );
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', 'morbeus-devtools/morbeus-devtools.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core constant that uninstall.php checks.
}
require dirname( __DIR__, 2 ) . '/uninstall.php';
$morbeus_devtools_check( false === get_transient( Lint_Runner::TRANSIENT ) && false === get_transient( Pre_Launch_Module::TRANSIENT ), 'uninstall always removes the saved results' );
$morbeus_devtools_check( array( 'keep_data' => true ) === get_option( Options::OPTION ) && array( 'lint' ) === get_option( Module_Registry::OPTION ), '"Keep the settings" keeps both options' );
update_option( Options::OPTION, array( 'keep_data' => false ) );
morbeus_devtools_uninstall_site();
$morbeus_devtools_check( null === get_option( Options::OPTION, null ) && null === get_option( Module_Registry::OPTION, null ), 'by default uninstall removes both options' );

/*
 * Clean up.
 */
foreach ( array(
	'settings' => Options::OPTION,
	'modules'  => Module_Registry::OPTION,
) as $morbeus_devtools_key => $morbeus_devtools_option ) {
	if ( null === $morbeus_devtools_saved[ $morbeus_devtools_key ] ) {
		delete_option( $morbeus_devtools_option );
	} else {
		update_option( $morbeus_devtools_option, $morbeus_devtools_saved[ $morbeus_devtools_key ] );
	}
}
foreach ( array(
	'lint'       => array( Lint_Runner::TRANSIENT, Lint_Runner::MAX_AGE ),
	'pre-launch' => array( Pre_Launch_Module::TRANSIENT, Pre_Launch_Module::MAX_AGE ),
) as $morbeus_devtools_key => $morbeus_devtools_transient ) {
	if ( false === $morbeus_devtools_saved[ $morbeus_devtools_key ] ) {
		delete_transient( $morbeus_devtools_transient[0] );
	} else {
		set_transient( $morbeus_devtools_transient[0], $morbeus_devtools_saved[ $morbeus_devtools_key ], $morbeus_devtools_transient[1] );
	}
}
wp_set_current_user( $morbeus_devtools_saved['user'] );

$morbeus_devtools_total = $morbeus_devtools_state['passed'] + count( $morbeus_devtools_state['failures'] );
if ( $morbeus_devtools_state['failures'] ) {
	foreach ( $morbeus_devtools_state['failures'] as $morbeus_devtools_failure ) {
		WP_CLI::warning( 'FAILED: ' . $morbeus_devtools_failure );
	}
	WP_CLI::error( sprintf( '%d of %d assertions failed.', count( $morbeus_devtools_state['failures'] ), $morbeus_devtools_total ) );
}
WP_CLI::success( sprintf( 'All %d assertions passed.', $morbeus_devtools_total ) );
