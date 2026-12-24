<?php
/**
 * Tests for the Lint module.
 *
 * Run from a WordPress install with the plugin active:
 *
 *     wp eval-file wp-content/plugins/morbeus-devtools/tests/lint/test-lint.php
 *
 * It lints the fixture themes in tests/fixtures in place and touches neither
 * the database nor the installed themes. One test makes a small folder in the
 * temporary directory and removes it. Exits with code 1 when an assertion fails.
 *
 * @package Morbeus_DevTools
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// Some assertions match English messages: run in English whatever the site language.
switch_to_locale( 'en_US' );

$morbeus_devtools_lint_dir = dirname( __DIR__, 2 ) . '/includes/lint/';
require_once $morbeus_devtools_lint_dir . 'class-lint-config.php';
require_once $morbeus_devtools_lint_dir . 'class-preset-catalog.php';
require_once $morbeus_devtools_lint_dir . 'class-markup-scanner.php';
require_once $morbeus_devtools_lint_dir . 'class-linter.php';
require_once $morbeus_devtools_lint_dir . 'class-lint-runner.php';
require_once $morbeus_devtools_lint_dir . 'class-lint-command.php';

use Morbeus_DevTools\Modules\Lint\Lint_Command;
use Morbeus_DevTools\Modules\Lint\Lint_Config;
use Morbeus_DevTools\Modules\Lint\Linter;
use Morbeus_DevTools\Modules\Lint\Markup_Scanner;
use Morbeus_DevTools\Modules\Lint\Preset_Catalog;

$morbeus_devtools_state = array(
	'passed'   => 0,
	'failures' => array(),
);

/*
 * Assertion helpers, as closures so that this script declares no global
 * functions or classes.
 */
$morbeus_devtools_check = function ( $condition, $label ) use ( &$morbeus_devtools_state ) {
	if ( $condition ) {
		++$morbeus_devtools_state['passed'];
	} else {
		$morbeus_devtools_state['failures'][] = $label;
	}
};

// Findings of a rule in a file (relative to the themes directory) whose message contains $needle.
$morbeus_devtools_find = function ( array $findings, $rule, $file, $needle = '' ) {
	return array_values(
		array_filter(
			$findings,
			function ( $finding ) use ( $rule, $file, $needle ) {
				return $finding['rule'] === $rule && $finding['file'] === $file && ( '' === $needle || false !== strpos( $finding['message'], $needle ) );
			}
		)
	);
};

$morbeus_devtools_dir   = dirname( __DIR__ ) . '/fixtures/lint-fixture';
$morbeus_devtools_theme = array(
	'slug' => 'lint-fixture',
	'dir'  => $morbeus_devtools_dir,
);
$morbeus_devtools_all   = array_fill_keys( Lint_Config::RULES, null );

// ---------------------------------------------------------------------------
// Full run on the fixture theme.
// ---------------------------------------------------------------------------
$morbeus_devtools_config = Lint_Config::from_theme_dir( $morbeus_devtools_dir );
$morbeus_devtools_result = ( new Linter( $morbeus_devtools_theme, null, $morbeus_devtools_config, $morbeus_devtools_all ) )->run();
$morbeus_devtools_f      = $morbeus_devtools_result['findings'];

$morbeus_devtools_check( 7 === $morbeus_devtools_result['files_checked'], 'files checked: 3 markup + 1 css + theme.json + 2 variations, got ' . $morbeus_devtools_result['files_checked'] );

// unknown-presets.
$morbeus_devtools_hit = $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', 'lint-fixture/templates/index.html', '"missing-slug"' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_hit ) && 'error' === $morbeus_devtools_hit[0]['level'] && 3 === $morbeus_devtools_hit[0]['line'], 'unknown textColor slug is an error on line 3' );
$morbeus_devtools_hit = $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', 'lint-fixture/templates/index.html', 'spacing preset "99"' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_hit ) && false !== strpos( $morbeus_devtools_hit[0]['message'], '(2 occurrences)' ), 'unknown spacing reference reported once with its count' );
$morbeus_devtools_check( ! $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', 'lint-fixture/templates/index.html', '"medium"' ), 'core default preset is known' );
$morbeus_devtools_check( ! $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', 'lint-fixture/templates/index.html', 'currentColor' ), 'CSS keyword in iconColor is not a slug' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', 'lint-fixture/style.css', '"ghost"' ) ), 'unknown CSS variable in style.css' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', 'lint-fixture/patterns/hero.php', '"nope"' ) ), 'attributes with PHP inside are still decoded' );
$morbeus_devtools_check( ! $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', 'lint-fixture/patterns/legacy-old.php' ), 'ignored pattern is skipped' );
$morbeus_devtools_check( ! $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', 'lint-fixture/node_modules/pkg/vendor.css' ), 'node_modules is skipped' );

// hardcoded-values.
$morbeus_devtools_hard = $morbeus_devtools_find( $morbeus_devtools_f, 'hardcoded-values', 'lint-fixture/templates/index.html' );
$morbeus_devtools_check( 3 === count( $morbeus_devtools_hard ), 'three hard-coded values, got ' . count( $morbeus_devtools_hard ) );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_find( $morbeus_devtools_hard, 'hardcoded-values', 'lint-fixture/templates/index.html', 'var:preset|color|base' ) ), '#FFF matches the base colour' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_find( $morbeus_devtools_hard, 'hardcoded-values', 'lint-fixture/templates/index.html', 'var:preset|font-size|large' ) ), '2rem matches the large font size' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_find( $morbeus_devtools_hard, 'hardcoded-values', 'lint-fixture/templates/index.html', 'var:preset|spacing|40' ) ), '1rem padding matches spacing 40' );

// unused-presets.
$morbeus_devtools_unused = wp_list_pluck( $morbeus_devtools_find( $morbeus_devtools_f, 'unused-presets', 'lint-fixture/theme.json' ), 'message' );
$morbeus_devtools_check( 3 === count( $morbeus_devtools_unused ), 'three unused presets, got ' . count( $morbeus_devtools_unused ) );
$morbeus_devtools_check( (bool) preg_grep( '/"unused-color"/', $morbeus_devtools_unused ), 'unused-color is unused' );
$morbeus_devtools_check( (bool) preg_grep( '/font-size preset "large"/', $morbeus_devtools_unused ) && (bool) preg_grep( '/spacing preset "40"/', $morbeus_devtools_unused ), 'a hard-coded value does not count as a use' );
$morbeus_devtools_check( ! preg_grep( '/"(base|contrast|accent|small|50)"/', $morbeus_devtools_unused ), 'presets used in markup, CSS or theme.json styles are not reported' );

// schema.
$morbeus_devtools_check( 1 === count( $morbeus_devtools_find( $morbeus_devtools_f, 'schema', 'lint-fixture/theme.json', '"bogus"' ) ), 'unknown top-level key' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_find( $morbeus_devtools_f, 'schema', 'lint-fixture/theme.json', '"settings.color.foo"' ) ), 'unknown settings key' );
$morbeus_devtools_check( ! $morbeus_devtools_find( $morbeus_devtools_f, 'schema', 'lint-fixture/theme.json', 'outdated' ), 'version 3 is current' );

// style-variations.
$morbeus_devtools_hit = $morbeus_devtools_find( $morbeus_devtools_f, 'style-variations', 'lint-fixture/styles/dark.json', '"accent"' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_hit ) && false === strpos( $morbeus_devtools_hit[0]['message'], 'unused-color' ), 'variation leaves out a used colour (and not an unused one)' );
$morbeus_devtools_hit = $morbeus_devtools_find( $morbeus_devtools_f, 'style-variations', 'lint-fixture/styles/broken.json', 'Invalid JSON' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_hit ) && 'error' === $morbeus_devtools_hit[0]['level'], 'invalid variation JSON is an error' );

$morbeus_devtools_levels = array_count_values( wp_list_pluck( $morbeus_devtools_f, 'level' ) );
// WordPress 6.5 reads theme.json up to version 2, so version 3 is one more error there.
$morbeus_devtools_errors = WP_Theme_JSON::LATEST_SCHEMA < 3 ? 6 : 5;
$morbeus_devtools_check( $morbeus_devtools_levels['error'] === $morbeus_devtools_errors, $morbeus_devtools_errors . ' errors in total, got ' . $morbeus_devtools_levels['error'] );

// ---------------------------------------------------------------------------
// Rule selection and level overrides.
// ---------------------------------------------------------------------------
$morbeus_devtools_only = ( new Linter( $morbeus_devtools_theme, null, $morbeus_devtools_config, array( 'unused-presets' => null ) ) )->run();
$morbeus_devtools_check( array( 'unused-presets' ) === array_values( array_unique( wp_list_pluck( $morbeus_devtools_only['findings'], 'rule' ) ) ), 'only the selected rule runs' );

$morbeus_devtools_up = ( new Linter( $morbeus_devtools_theme, null, $morbeus_devtools_config, array( 'unused-presets' => 'error' ) ) )->run();
$morbeus_devtools_check( array( 'error' ) === array_values( array_unique( wp_list_pluck( $morbeus_devtools_up['findings'], 'level' ) ) ), 'level override applies' );

// ---------------------------------------------------------------------------
// Configuration validation.
// ---------------------------------------------------------------------------
$morbeus_devtools_check( is_wp_error( Lint_Config::from_array( array( 'paths' => array( '../other-theme' ) ) ) ), 'paths cannot leave the theme' );
$morbeus_devtools_check( is_wp_error( Lint_Config::from_array( array( 'paths' => array( '/etc' ) ) ) ), 'absolute paths are refused' );
$morbeus_devtools_check( is_wp_error( Lint_Config::from_array( array( 'rules' => array( 'unknown-presets' => 'fatal' ) ) ) ), 'invalid level is refused' );
$morbeus_devtools_check( is_wp_error( Lint_Config::from_array( array( 'rules' => array( 'no-such-rule' => 'off' ) ) ) ), 'unknown rule is refused' );
$morbeus_devtools_check( is_wp_error( Lint_Config::from_array( array( 'path' => array( 'templates' ) ) ) ), 'unknown key (typo) is refused' );
$morbeus_devtools_check( array( 'templates/sub' ) === Lint_Config::from_array( array( 'paths' => array( './templates//sub/' ) ) )->get_paths(), 'paths are normalised' );

// ---------------------------------------------------------------------------
// Scanner and catalog details.
// ---------------------------------------------------------------------------
$morbeus_devtools_scanner = new Markup_Scanner( "a\nb var:preset|color|x-y\nc var( --wp--preset--font-size--x-large )" );
$morbeus_devtools_refs    = $morbeus_devtools_scanner->find_variable_references();
$morbeus_devtools_check( 2 === count( $morbeus_devtools_refs ), 'two variable references' );
$morbeus_devtools_check( 'color' === $morbeus_devtools_refs[0]['type'] && 'x-y' === $morbeus_devtools_refs[0]['slug'] && 2 === $morbeus_devtools_refs[0]['line'], 'var:preset reference with line' );
$morbeus_devtools_check( 'font-size' === $morbeus_devtools_refs[1]['type'] && 'x-large' === $morbeus_devtools_refs[1]['slug'] && 3 === $morbeus_devtools_refs[1]['line'], 'CSS variable reference with hyphenated type and slug' );
$morbeus_devtools_check( '#aabbcc' === Preset_Catalog::normalize_value( ' #ABC ' ), 'short hex is expanded' );
$morbeus_devtools_check( 'font-primary' === Preset_Catalog::normalize_slug( 'fontPrimary' ), 'slugs compare in kebab case' );

// ---------------------------------------------------------------------------
// Values built with PHP, escaped attributes and attributes that cannot be read.
// ---------------------------------------------------------------------------
$morbeus_devtools_dynamic = array(
	'slug' => 'lint-dynamic',
	'dir'  => dirname( __DIR__ ) . '/fixtures/lint-dynamic',
);
$morbeus_devtools_result  = ( new Linter( $morbeus_devtools_dynamic, null, new Lint_Config(), $morbeus_devtools_all ) )->run();
$morbeus_devtools_f       = $morbeus_devtools_result['findings'];
$morbeus_devtools_unused  = wp_list_pluck( $morbeus_devtools_find( $morbeus_devtools_f, 'unused-presets', 'lint-dynamic/theme.json' ), 'message' );
$morbeus_devtools_pattern = 'lint-dynamic/patterns/dynamic.php';

$morbeus_devtools_check( ! preg_grep( '/"brand"/', $morbeus_devtools_unused ), 'var() escaped in block attributes counts as a use' );
$morbeus_devtools_hit = $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', 'lint-dynamic/templates/index.html', '"nowhere"' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_hit ) && 1 === $morbeus_devtools_hit[0]['line'], 'unknown var() escaped in block attributes is an error on its line' );
$morbeus_devtools_check( ! $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', $morbeus_devtools_pattern, 'tone' ), 'a slug completed by PHP is not an unknown preset' );
$morbeus_devtools_check( ! preg_grep( '/"tone-1"/', $morbeus_devtools_unused ), 'a preset that a PHP-built slug may refer to is not unused' );
$morbeus_devtools_check( (bool) preg_grep( '/"tonic"/', $morbeus_devtools_unused ), 'a preset that does not begin like the PHP-built slug is still unused' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', $morbeus_devtools_pattern, '"nope"' ) ), 'a PHP value outside quotes does not hide the block' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', $morbeus_devtools_pattern, '"nada"' ) ), 'PHP that prints whole attributes does not hide the block' );
$morbeus_devtools_check(
	isset( $morbeus_devtools_result['unverified'] ) && array( $morbeus_devtools_pattern . ':8', $morbeus_devtools_pattern . ':9', $morbeus_devtools_pattern . ':17' ) === $morbeus_devtools_result['unverified'],
	'PHP-built slugs and unreadable attributes are listed as not verified: ' . wp_json_encode( isset( $morbeus_devtools_result['unverified'] ) ? $morbeus_devtools_result['unverified'] : null )
);

$morbeus_devtools_hit = $morbeus_devtools_find( $morbeus_devtools_f, 'unused-presets', 'lint-dynamic/theme.json', 'color preset "tonic"' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_hit ) && 14 === $morbeus_devtools_hit[0]['line'], 'an unused preset is reported on its own line, not on a font size with the same slug' );
$morbeus_devtools_check( ! $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', 'lint-dynamic/style.css', '"retired"' ), 'a preset in a CSS comment is not a reference' );
$morbeus_devtools_hit = $morbeus_devtools_find( $morbeus_devtools_f, 'unknown-presets', 'lint-dynamic/style.css', '"lost"' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_hit ) && 9 === $morbeus_devtools_hit[0]['line'], 'CSS after a comment, or after "/*" in a string, is still checked on its line' );

$morbeus_devtools_scanner = new Markup_Scanner( "'var(--wp--preset--color--' . \$slug . ')'\n'var:preset|color|tone-' . \$n\nvar(--wp--preset--color--tone)" );
$morbeus_devtools_refs    = $morbeus_devtools_scanner->find_variable_references();
$morbeus_devtools_check( array( true, true, false ) === array_column( wp_list_sort( $morbeus_devtools_refs, 'line' ), 'dynamic' ), 'slugs built by joining PHP strings are dynamic' );

// A folder that cannot be read. Root can read everything and Windows has no such permission.
if ( function_exists( 'posix_geteuid' ) && 0 !== posix_geteuid() ) {
	$morbeus_devtools_temp = get_temp_dir() . 'morbeus-devtools-' . wp_generate_password( 8, false );
	mkdir( $morbeus_devtools_temp . '/private', 0755, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
	file_put_contents( $morbeus_devtools_temp . '/theme.json', '{"version":3}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	chmod( $morbeus_devtools_temp . '/private', 0000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
	try {
		$morbeus_devtools_result = ( new Linter(
			array(
				'slug' => 'temp',
				'dir'  => $morbeus_devtools_temp,
			),
			null,
			new Lint_Config(),
			$morbeus_devtools_all
		) )->run();
	} catch ( Exception $morbeus_devtools_exception ) {
		$morbeus_devtools_result = array( 'skipped' => array( get_class( $morbeus_devtools_exception ) ) );
	}
	$morbeus_devtools_check( array( 'temp/private' ) === $morbeus_devtools_result['skipped'], 'an unreadable folder is listed as skipped: ' . wp_json_encode( $morbeus_devtools_result['skipped'] ) );
	chmod( $morbeus_devtools_temp . '/private', 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
	rmdir( $morbeus_devtools_temp . '/private' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	wp_delete_file( $morbeus_devtools_temp . '/theme.json' );
	rmdir( $morbeus_devtools_temp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
} else {
	WP_CLI::log( 'Skipped: the unreadable folder test needs a user other than root.' );
}

// ---------------------------------------------------------------------------
// Every format says what was not checked; CSV rows and the summary line stay clean.
// ---------------------------------------------------------------------------
$morbeus_devtools_output = new ReflectionMethod( Lint_Command::class, 'output' );
$morbeus_devtools_output->setAccessible( true );
$morbeus_devtools_logger = WP_CLI::get_logger();
$morbeus_devtools_result = array(
	'findings'      => array(),
	'files_checked' => 1,
	'skipped'       => array( 'temp/templates/big.html' ),
	'unverified'    => array( 'temp/patterns/a.php:3' ),
);
foreach ( array( 'table', 'csv', 'summary', 'json' ) as $morbeus_devtools_format ) {
	$morbeus_devtools_capture = new WP_CLI\Loggers\Execution();
	WP_CLI::set_logger( $morbeus_devtools_capture );
	$morbeus_devtools_capture->ob_start();
	$morbeus_devtools_output->invoke( new Lint_Command(), $morbeus_devtools_result, 'temp', $morbeus_devtools_format );
	$morbeus_devtools_capture->ob_end();
	WP_CLI::set_logger( $morbeus_devtools_logger );

	$morbeus_devtools_where = 'json' === $morbeus_devtools_format ? 'stdout' : 'stderr';
	$morbeus_devtools_other = 'json' === $morbeus_devtools_format ? 'stderr' : 'stdout';
	$morbeus_devtools_check( false !== strpos( $morbeus_devtools_capture->$morbeus_devtools_where, 'big.html' ) && false !== strpos( $morbeus_devtools_capture->$morbeus_devtools_where, 'a.php:3' ), $morbeus_devtools_format . ' names skipped files and places not verified' );
	$morbeus_devtools_check( false === strpos( $morbeus_devtools_capture->$morbeus_devtools_other, 'big.html' ), $morbeus_devtools_format . ' keeps them out of ' . $morbeus_devtools_other );
}

// ---------------------------------------------------------------------------
// Report.
// ---------------------------------------------------------------------------
if ( $morbeus_devtools_state['failures'] ) {
	foreach ( $morbeus_devtools_state['failures'] as $morbeus_devtools_failure ) {
		WP_CLI::log( 'FAIL: ' . $morbeus_devtools_failure );
	}
	WP_CLI::error( sprintf( '%d failed, %d passed.', count( $morbeus_devtools_state['failures'] ), $morbeus_devtools_state['passed'] ) );
}

WP_CLI::success( sprintf( 'All %d assertions passed.', $morbeus_devtools_state['passed'] ) );
