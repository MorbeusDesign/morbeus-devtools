<?php
/**
 * WP-CLI command: wp devtools module.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools;

defined( 'ABSPATH' ) || exit;

/**
 * Lists, enables and disables Morbeus DevTools modules.
 */
class CLI_Module_Command {

	/**
	 * Module registry.
	 *
	 * @var Module_Registry
	 */
	private $modules;

	/**
	 * Constructor.
	 *
	 * @param Module_Registry $modules Module registry.
	 */
	public function __construct( Module_Registry $modules ) {
		$this->modules = $modules;
	}

	/**
	 * Lists the available modules and their status.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp devtools module list
	 *     wp devtools module list --format=json
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function list_( $args, $assoc_args ) {
		$items = array();

		foreach ( $this->modules->all() as $id => $module ) {
			$items[] = array(
				'id'          => $id,
				'name'        => $module->get_name(),
				'status'      => $this->modules->is_enabled( $id ) ? 'enabled' : 'disabled',
				'contexts'    => implode( ',', (array) $module->get_contexts() ),
				'description' => $module->get_description(),
			);
		}

		\WP_CLI\Utils\format_items(
			\WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' ),
			$items,
			array( 'id', 'name', 'status', 'contexts', 'description' )
		);
	}

	/**
	 * Enables one or more modules.
	 *
	 * Shows the change and asks for confirmation before saving.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more module ids.
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
	 *
	 * ## EXAMPLES
	 *
	 *     wp devtools module enable lint
	 *     wp devtools module enable lint site-status --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function enable( $args, $assoc_args ) {
		$this->change( $args, $assoc_args, true );
	}

	/**
	 * Disables one or more modules.
	 *
	 * Shows the change and asks for confirmation before saving.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more module ids.
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
	 *
	 * ## EXAMPLES
	 *
	 *     wp devtools module disable alt-text
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function disable( $args, $assoc_args ) {
		$this->change( $args, $assoc_args, false );
	}

	/**
	 * Applies an enable/disable change after a dry-run summary.
	 *
	 * @param string[] $ids        Requested module ids.
	 * @param array    $assoc_args Associative arguments.
	 * @param bool     $enable     True to enable, false to disable.
	 * @return void
	 */
	private function change( array $ids, array $assoc_args, $enable ) {
		$unknown = array_diff( $ids, array_keys( $this->modules->all() ) );
		if ( $unknown ) {
			// Exit code 2: invalid usage, consistent with the planned lint command.
			\WP_CLI::error( sprintf( 'Unknown module(s): %s', implode( ', ', $unknown ) ), 2 );
		}

		$current = $this->modules->get_enabled_ids();
		$next    = $enable
			? array_values( array_unique( array_merge( $current, $ids ) ) )
			: array_values( array_diff( $current, $ids ) );

		$changed = $enable ? array_diff( $next, $current ) : array_diff( $current, $next );
		if ( ! $changed ) {
			\WP_CLI::success( 'Nothing to change.' );
			return;
		}

		\WP_CLI::log( sprintf( '%s: %s', $enable ? 'Will enable' : 'Will disable', implode( ', ', $changed ) ) );
		if ( ! $this->confirm( 'Save this change', $assoc_args ) ) {
			// Exit code 1: nothing was saved, so scripts must not read it as success.
			\WP_CLI::warning( 'Aborted: nothing was saved.' );
			\WP_CLI::halt( 1 );
		}

		$this->modules->save_enabled_ids( $next );
		\WP_CLI::success( sprintf( '%s: %s', $enable ? 'Enabled' : 'Disabled', implode( ', ', $changed ) ) );
	}

	/**
	 * Asks a yes/no question, unless --yes was passed.
	 *
	 * Unlike WP_CLI::confirm(), which exits with code 0 on "no", this returns
	 * false so the caller can exit with an error code.
	 *
	 * @param string $question   Question, without the trailing question mark.
	 * @param array  $assoc_args Associative arguments.
	 * @return bool True if the user answered yes.
	 */
	private function confirm( $question, array $assoc_args ) {
		if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'yes', false ) ) {
			return true;
		}

		try {
			// An empty answer defaults to "n".
			$answer = strtolower( trim( \cli\prompt( $question . '? [y/n]', 'n', ' ' ) ) );
		} catch ( \Exception $e ) {
			// End of input (Ctrl+D or a closed pipe) counts as "no".
			$answer = 'n';
		}

		return in_array( $answer, array( 'y', 'yes' ), true );
	}
}
