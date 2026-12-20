<?php
/**
 * Main plugin class.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin together: translations, module registration, the
 * DevTools admin page, the dashboard widget and WP-CLI commands.
 */
final class Plugin {

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Module registry.
	 *
	 * @var Module_Registry
	 */
	private $modules;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Returns the single plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Use Plugin::instance().
	 */
	private function __construct() {
		$this->modules = new Module_Registry();
	}

	/**
	 * Returns the module registry.
	 *
	 * @return Module_Registry
	 */
	public function modules() {
		return $this->modules;
	}

	/**
	 * Boots the plugin. Hooked to plugins_loaded.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ) );

		$this->register_modules();
		$this->modules->boot_enabled();

		if ( is_admin() ) {
			$settings = new Settings( $this->modules );
			$settings->register();
			( new Admin_Page( $settings ) )->register();
			( new Dashboard_Widget( $this->modules ) )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'devtools module', new CLI_Module_Command( $this->modules ) );
		}
	}

	/**
	 * Loads translations bundled in the languages/ folder.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'morbeus-devtools', false, dirname( plugin_basename( MORBEUS_DEVTOOLS_FILE ) ) . '/languages' );
	}

	/**
	 * Registers the core modules, then lets other code add its own.
	 *
	 * @return void
	 */
	private function register_modules() {
		$core = array(
			new Modules\Site_Status\Site_Status_Module(),
			new Modules\Lint\Lint_Module(),
			new Modules\Pre_Launch\Pre_Launch_Module(),
			new Modules\Alt_Text\Alt_Text_Module(),
		);

		/**
		 * Filters the list of modules to register.
		 *
		 * Add instances of classes extending \Morbeus_DevTools\Module to
		 * provide extra modules from another plugin or a theme.
		 *
		 * @param Module[] $modules Module instances.
		 */
		$modules = apply_filters( 'morbeus_devtools_modules', $core );

		foreach ( (array) $modules as $module ) {
			if ( $module instanceof Module ) {
				$this->modules->register( $module );
			}
		}
	}
}
