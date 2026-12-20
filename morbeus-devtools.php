<?php
/**
 * Plugin Name:       Morbeus DevTools
 * Plugin URI:        https://github.com/MorbeusDesign/morbeus-devtools
 * Description:       Modular, dependency-free developer tools for WordPress block themes (FSE).
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            MorbeusDesign
 * Author URI:        https://www.morbeusdevelopment.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       morbeus-devtools
 * Domain Path:       /languages
 *
 * @package Morbeus_DevTools
 */

defined( 'ABSPATH' ) || exit;

define( 'MORBEUS_DEVTOOLS_VERSION', '0.1.0' );
define( 'MORBEUS_DEVTOOLS_FILE', __FILE__ );
define( 'MORBEUS_DEVTOOLS_DIR', plugin_dir_path( __FILE__ ) );
define( 'MORBEUS_DEVTOOLS_URL', plugin_dir_url( __FILE__ ) );

require_once MORBEUS_DEVTOOLS_DIR . 'includes/class-module.php';
require_once MORBEUS_DEVTOOLS_DIR . 'includes/class-module-registry.php';
require_once MORBEUS_DEVTOOLS_DIR . 'includes/class-options.php';
require_once MORBEUS_DEVTOOLS_DIR . 'includes/class-settings.php';
require_once MORBEUS_DEVTOOLS_DIR . 'includes/class-ui.php';
require_once MORBEUS_DEVTOOLS_DIR . 'includes/class-admin-page.php';
require_once MORBEUS_DEVTOOLS_DIR . 'includes/class-dashboard-widget.php';
require_once MORBEUS_DEVTOOLS_DIR . 'includes/class-plugin.php';

// Core modules shipped with the plugin.
require_once MORBEUS_DEVTOOLS_DIR . 'includes/lint/class-lint-module.php';
require_once MORBEUS_DEVTOOLS_DIR . 'includes/alt-text/class-alt-text-module.php';
require_once MORBEUS_DEVTOOLS_DIR . 'includes/site-status/class-site-status-module.php';
require_once MORBEUS_DEVTOOLS_DIR . 'includes/pre-launch/class-pre-launch-module.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once MORBEUS_DEVTOOLS_DIR . 'includes/class-cli-module-command.php';
}

add_action( 'plugins_loaded', array( \Morbeus_DevTools\Plugin::instance(), 'boot' ) );
