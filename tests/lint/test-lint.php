<?php
/**
 * Tests for the Lint module.
 *
 * Run from a WordPress install with the plugin active:
 *
 *     wp eval-file wp-content/plugins/morbeus-devtools/tests/lint/test-lint.php
 *
 * Read-only: it lints the fixture theme in tests/fixtures/lint-fixture in
 * place and touches neither the database nor the installed themes. Exits with
 * code 1 when an assertion fails.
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

$morbeus_devtools_check( $morbeus_devtools_config->is_loaded(), 'config file is loaded' );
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
$morbeus_devtools_check( 5 === $morbeus_devtools_levels['error'], 'five errors in total, got ' . $morbeus_devtools_levels['error'] );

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
// Report.
// ---------------------------------------------------------------------------
if ( $morbeus_devtools_state['failures'] ) {
	foreach ( $morbeus_devtools_state['failures'] as $morbeus_devtools_failure ) {
		WP_CLI::log( 'FAIL: ' . $morbeus_devtools_failure );
	}
	WP_CLI::error( sprintf( '%d failed, %d passed.', count( $morbeus_devtools_state['failures'] ), $morbeus_devtools_state['passed'] ) );
}

WP_CLI::success( sprintf( 'All %d assertions passed.', $morbeus_devtools_state['passed'] ) );
