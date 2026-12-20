<?php
/**
 * Settings screen: Tools > Morbeus DevTools.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools;

defined( 'ABSPATH' ) || exit;

/**
 * Lets administrators enable or disable modules.
 */
class Settings {

	/**
	 * Admin page slug.
	 */
	const PAGE = 'morbeus-devtools';

	/**
	 * Settings API group.
	 */
	const GROUP = 'morbeus_devtools';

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
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MORBEUS_DEVTOOLS_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Adds the page under the Tools menu.
	 *
	 * @return void
	 */
	public function add_page() {
		add_management_page(
			__( 'Morbeus DevTools', 'morbeus-devtools' ),
			__( 'Morbeus DevTools', 'morbeus-devtools' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Registers the option with the Settings API.
	 *
	 * The Settings API handles the nonce and the manage_options check when the
	 * form is submitted to options.php.
	 *
	 * @return void
	 */
	public function register_setting() {
		register_setting(
			self::GROUP,
			Module_Registry::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this->modules, 'sanitize_ids' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Adds a "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$url = admin_url( 'tools.php?page=' . self::PAGE );

		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Settings', 'morbeus-devtools' ) )
		);

		return $links;
	}

	/**
	 * Renders the settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$enabled = $this->modules->get_enabled_ids();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php settings_errors(); ?>
			<p><?php esc_html_e( 'Enable only the modules you need. A disabled module loads no code beyond its registration.', 'morbeus-devtools' ); ?></p>

			<form action="options.php" method="post">
				<?php settings_fields( self::GROUP ); ?>
				<?php // An empty value makes sure the option is saved even when every box is unchecked. ?>
				<input type="hidden" name="<?php echo esc_attr( Module_Registry::OPTION ); ?>[]" value="" />

				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Modules', 'morbeus-devtools' ); ?></legend>
					<table class="widefat striped">
						<thead>
							<tr>
								<th scope="col" class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Enabled', 'morbeus-devtools' ); ?></span></th>
								<th scope="col"><?php esc_html_e( 'Module', 'morbeus-devtools' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Description', 'morbeus-devtools' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $this->modules->all() as $id => $module ) : ?>
								<?php $field_id = 'morbeus-devtools-module-' . $id; ?>
								<tr>
									<th scope="row" class="check-column">
										<input
											type="checkbox"
											id="<?php echo esc_attr( $field_id ); ?>"
											name="<?php echo esc_attr( Module_Registry::OPTION ); ?>[]"
											value="<?php echo esc_attr( $id ); ?>"
											<?php checked( in_array( $id, $enabled, true ) ); ?>
										/>
									</th>
									<td><label for="<?php echo esc_attr( $field_id ); ?>"><strong><?php echo esc_html( $module->get_name() ); ?></strong></label></td>
									<td><?php echo esc_html( $module->get_description() ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</fieldset>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
