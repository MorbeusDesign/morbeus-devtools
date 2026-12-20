<?php
/**
 * Module settings: the "Modules" tab of Tools > Morbeus DevTools.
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
	 * Admin page slug (kept for backwards compatibility, see Admin_Page::PAGE).
	 */
	const PAGE = Admin_Page::PAGE;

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
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MORBEUS_DEVTOOLS_FILE ), array( $this, 'action_links' ) );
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
		$url = Admin_Page::url( Admin_Page::TAB_MODULES );

		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Settings', 'morbeus-devtools' ) )
		);

		return $links;
	}

	/**
	 * Renders the "Modules" tab of the DevTools page.
	 *
	 * @return void
	 */
	public function render_tab() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$enabled = $this->modules->get_enabled_ids();
		?>
		<div class="morbeus-devtools-modules">
			<?php settings_errors(); ?>
			<p class="morbeus-devtools-modules__intro"><?php esc_html_e( 'Enable only the modules you need. A disabled module loads no code beyond its registration.', 'morbeus-devtools' ); ?></p>

			<form action="options.php" method="post">
				<?php settings_fields( self::GROUP ); ?>
				<?php // An empty value makes sure the option is saved even when every box is unchecked. ?>
				<input type="hidden" name="<?php echo esc_attr( Module_Registry::OPTION ); ?>[]" value="" />

				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Modules', 'morbeus-devtools' ); ?></legend>
					<ul class="morbeus-devtools-modules__grid">
						<?php foreach ( $this->modules->all() as $id => $module ) : ?>
							<?php
							$field_id = 'morbeus-devtools-module-' . $id;
							$is_on    = in_array( $id, $enabled, true );
							?>
							<li class="morbeus-devtools-module<?php echo $is_on ? ' is-on' : ''; ?>">
								<input
									type="checkbox"
									id="<?php echo esc_attr( $field_id ); ?>"
									name="<?php echo esc_attr( Module_Registry::OPTION ); ?>[]"
									value="<?php echo esc_attr( $id ); ?>"
									aria-describedby="<?php echo esc_attr( $field_id . '-description' ); ?>"
									<?php checked( $is_on ); ?>
								/>
								<label for="<?php echo esc_attr( $field_id ); ?>" class="morbeus-devtools-module__name"><?php echo esc_html( $module->get_name() ); ?></label>
								<span class="morbeus-devtools-pill <?php echo $is_on ? 'is-on' : 'is-off'; ?>">
									<?php echo $is_on ? esc_html_x( 'On', 'module state', 'morbeus-devtools' ) : esc_html_x( 'Off', 'module state', 'morbeus-devtools' ); ?>
								</span>
								<p id="<?php echo esc_attr( $field_id . '-description' ); ?>" class="morbeus-devtools-module__description"><?php echo esc_html( $module->get_description() ); ?></p>
							</li>
						<?php endforeach; ?>
					</ul>
				</fieldset>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
