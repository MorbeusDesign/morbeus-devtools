<?php
/**
 * The Settings view of Tools > Morbeus DevTools.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools;

defined( 'ABSPATH' ) || exit;

/**
 * Lets administrators enable or disable modules, adjust the lint,
 * pre-launch and score settings, clear saved results and choose what
 * happens to the data when the plugin is deleted.
 *
 * Both options are saved through the Settings API (options.php), which
 * checks the nonce and manage_options. Clearing a saved result is an
 * admin-post.php action with its own nonce and capability check.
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
	 * Action of admin-post.php, and of its nonce, that clears a saved result.
	 */
	const CLEAR_ACTION = 'morbeus_devtools_clear_result';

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
		add_action( 'admin_post_' . self::CLEAR_ACTION, array( $this, 'handle_clear' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MORBEUS_DEVTOOLS_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Registers the options with the Settings API.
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

		register_setting(
			self::GROUP,
			Options::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Options::class, 'sanitize' ),
				'default'           => Options::DEFAULTS,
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
		$url = Admin_Page::url( Admin_Page::VIEW_SETTINGS );

		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Settings', 'morbeus-devtools' ) )
		);

		return $links;
	}

	/**
	 * Saved results that can be cleared, from the enabled modules.
	 *
	 * @return array<string, array{label: string, time: int|null, detail: string, clear: callable}>
	 */
	public static function saved_results() {
		/**
		 * Filters the saved results listed in the DevTools settings.
		 *
		 * Modules that cache a result add it here, keyed by an id made of
		 * lowercase letters, digits and hyphens:
		 * - label:  translated name, such as "Lint";
		 * - time:   Unix time of the result, or null when there is none;
		 * - detail: short translated detail, such as the theme name, or "";
		 * - clear:  callable that deletes the result.
		 *
		 * @param array $results Saved results keyed by id.
		 */
		$results = apply_filters( 'morbeus_devtools_saved_results', array() );

		$valid = array();
		foreach ( (array) $results as $id => $result ) {
			if ( ! is_string( $id ) || sanitize_key( $id ) !== $id || ! is_array( $result ) ) {
				continue;
			}
			if ( empty( $result['label'] ) || ! isset( $result['clear'] ) || ! is_callable( $result['clear'] ) ) {
				continue;
			}
			$valid[ $id ] = array(
				'label'  => (string) $result['label'],
				'time'   => isset( $result['time'] ) && is_numeric( $result['time'] ) ? (int) $result['time'] : null,
				'detail' => isset( $result['detail'] ) && is_scalar( $result['detail'] ) ? (string) $result['detail'] : '',
				'clear'  => $result['clear'],
			);
		}
		return $valid;
	}

	/**
	 * Clears a saved result. Hooked to admin_post_{CLEAR_ACTION}.
	 *
	 * @return void
	 */
	public function handle_clear() {
		if ( ! current_user_can( 'manage_options' ) || ! Admin_Page::can_view_diagnostics() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'morbeus-devtools' ), 403 );
		}
		check_admin_referer( self::CLEAR_ACTION );

		$id      = isset( $_POST['result'] ) ? sanitize_key( wp_unslash( $_POST['result'] ) ) : '';
		$cleared = $this->clear( $id );

		wp_safe_redirect( add_query_arg( 'cleared', $cleared ? $id : 'none', Admin_Page::url( Admin_Page::VIEW_SETTINGS ) ) );
		exit;
	}

	/**
	 * Clears one saved result.
	 *
	 * @param string $id Result id.
	 * @return bool Whether the id was known.
	 */
	public function clear( $id ) {
		$results = self::saved_results();
		if ( ! isset( $results[ $id ] ) ) {
			return false;
		}
		call_user_func( $results[ $id ]['clear'] );
		return true;
	}

	/**
	 * Renders the Settings view of the DevTools page.
	 *
	 * @return void
	 */
	public function render_tab() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$enabled  = $this->modules->get_enabled_ids();
		$options  = Options::all();
		$name     = Options::OPTION;
		$results  = Admin_Page::can_view_diagnostics() ? self::saved_results() : array();
		$from_lnt = $this->theme_allow_unused();
		?>
		<div class="morbeus-devtools-settings">
			<?php settings_errors(); ?>
			<?php $this->render_cleared_notice( $results ); ?>

			<form action="options.php" method="post" class="morbeus-devtools-settings__form">
				<?php settings_fields( self::GROUP ); ?>

				<section class="morbeus-devtools-card morbeus-devtools-settings__section" aria-labelledby="morbeus-devtools-settings-modules">
					<h2 id="morbeus-devtools-settings-modules" class="morbeus-devtools-card__title"><?php esc_html_e( 'Modules', 'morbeus-devtools' ); ?></h2>
					<p class="morbeus-devtools-settings__help"><?php esc_html_e( 'Enable only the modules you need. A disabled module loads no code beyond its registration, and its tab disappears.', 'morbeus-devtools' ); ?></p>

					<?php // An empty value makes sure the option is saved even when every box is unchecked. ?>
					<input type="hidden" name="<?php echo esc_attr( Module_Registry::OPTION ); ?>[]" value="" />

					<fieldset class="morbeus-devtools-modules">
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
				</section>

				<div class="morbeus-devtools-settings__grid">
					<section class="morbeus-devtools-card morbeus-devtools-settings__section" aria-labelledby="morbeus-devtools-settings-lint">
						<h2 id="morbeus-devtools-settings-lint" class="morbeus-devtools-card__title"><?php esc_html_e( 'Lint', 'morbeus-devtools' ); ?></h2>
						<div class="morbeus-devtools-field">
							<label for="morbeus-devtools-allow-unused" class="morbeus-devtools-field__label"><?php esc_html_e( 'Presets allowed to stay unused', 'morbeus-devtools' ); ?></label>
							<textarea
								id="morbeus-devtools-allow-unused"
								name="<?php echo esc_attr( $name ); ?>[lint_allow_unused]"
								class="large-text code"
								rows="4"
								spellcheck="false"
								autocapitalize="off"
								aria-describedby="morbeus-devtools-allow-unused-help"
							><?php echo esc_textarea( implode( "\n", $options['lint_allow_unused'] ) ); ?></textarea>
							<p id="morbeus-devtools-allow-unused-help" class="morbeus-devtools-settings__help">
								<?php
								printf(
									/* translators: 1: example slug, 2: example type and slug, 3: rule id, 4: configuration key, 5: file name. */
									esc_html__( 'One per line: a slug such as %1$s, or a type and a slug such as %2$s. The %3$s rule no longer reports them. The %4$s key in the theme\'s %5$s takes precedence.', 'morbeus-devtools' ),
									'<code>warning</code>',
									'<code>color|warning</code>',
									'<code>unused-presets</code>',
									'<code>lint.allowUnused</code>',
									'<code>morbeus-devtools.json</code>'
								);
								?>
							</p>
							<?php if ( null !== $from_lnt ) : ?>
								<p class="morbeus-devtools-notice is-fair">
									<?php
									if ( $from_lnt ) {
										printf(
											/* translators: %s: comma-separated list of preset slugs. */
											esc_html__( 'The active theme sets its own list, so this one is not used for it: %s.', 'morbeus-devtools' ),
											'<code>' . esc_html( implode( ', ', $from_lnt ) ) . '</code>'
										);
									} else {
										esc_html_e( 'The active theme sets its own list, which is empty, so this one is not used for it.', 'morbeus-devtools' );
									}
									?>
								</p>
							<?php endif; ?>
						</div>
					</section>

					<section class="morbeus-devtools-card morbeus-devtools-settings__section" aria-labelledby="morbeus-devtools-settings-pre-launch">
						<h2 id="morbeus-devtools-settings-pre-launch" class="morbeus-devtools-card__title"><?php esc_html_e( 'Pre-launch check', 'morbeus-devtools' ); ?></h2>
						<div class="morbeus-devtools-field">
							<label for="morbeus-devtools-memory-limit" class="morbeus-devtools-field__label">
								<?php
								printf(
									/* translators: %s: PHP setting name. */
									esc_html__( 'Minimum %s', 'morbeus-devtools' ),
									'<code>memory_limit</code>'
								);
								?>
							</label>
							<input
								type="text"
								id="morbeus-devtools-memory-limit"
								name="<?php echo esc_attr( $name ); ?>[memory_limit]"
								value="<?php echo esc_attr( $options['memory_limit'] ); ?>"
								class="small-text code"
								spellcheck="false"
								autocapitalize="off"
								aria-describedby="morbeus-devtools-memory-limit-help"
							/>
							<p id="morbeus-devtools-memory-limit-help" class="morbeus-devtools-settings__help">
								<?php
								printf(
									/* translators: %s: default value, for example 256M. */
									esc_html__( 'A lower PHP memory limit is reported as a warning. A number with K, M or G. Default: %s.', 'morbeus-devtools' ),
									'<code>' . esc_html( Options::DEFAULTS['memory_limit'] ) . '</code>'
								);
								?>
							</p>
						</div>
					</section>

					<section class="morbeus-devtools-card morbeus-devtools-settings__section" aria-labelledby="morbeus-devtools-settings-score">
						<h2 id="morbeus-devtools-settings-score" class="morbeus-devtools-card__title"><?php esc_html_e( 'Score', 'morbeus-devtools' ); ?></h2>
						<p class="morbeus-devtools-settings__help"><?php esc_html_e( 'The site status and lint scores start at 100 and lose points for each finding. 80 or more is good, 50 or more needs attention.', 'morbeus-devtools' ); ?></p>
						<div class="morbeus-devtools-settings__pair">
							<?php
							$this->render_weight_field(
								'weight_major',
								__( 'Points per serious finding', 'morbeus-devtools' ),
								__( 'Site status warnings and lint errors.', 'morbeus-devtools' ),
								$options['weight_major']
							);
							$this->render_weight_field(
								'weight_minor',
								__( 'Points per minor finding', 'morbeus-devtools' ),
								__( 'Site status notes and lint warnings.', 'morbeus-devtools' ),
								$options['weight_minor']
							);
							?>
						</div>
					</section>

					<section class="morbeus-devtools-card morbeus-devtools-settings__section" aria-labelledby="morbeus-devtools-settings-uninstall">
						<h2 id="morbeus-devtools-settings-uninstall" class="morbeus-devtools-card__title"><?php esc_html_e( 'When the plugin is deleted', 'morbeus-devtools' ); ?></h2>
						<fieldset class="morbeus-devtools-choices">
							<legend class="screen-reader-text"><?php esc_html_e( 'When the plugin is deleted', 'morbeus-devtools' ); ?></legend>
							<label class="morbeus-devtools-choice">
								<input type="radio" name="<?php echo esc_attr( $name ); ?>[keep_data]" value="0" <?php checked( ! $options['keep_data'] ); ?> />
								<span>
									<span class="morbeus-devtools-choice__title"><?php esc_html_e( 'Delete all plugin data', 'morbeus-devtools' ); ?></span>
									<span class="morbeus-devtools-choice__help"><?php esc_html_e( 'Settings, enabled modules and saved results. Recommended.', 'morbeus-devtools' ); ?></span>
								</span>
							</label>
							<label class="morbeus-devtools-choice">
								<input type="radio" name="<?php echo esc_attr( $name ); ?>[keep_data]" value="1" <?php checked( $options['keep_data'] ); ?> />
								<span>
									<span class="morbeus-devtools-choice__title"><?php esc_html_e( 'Keep the settings', 'morbeus-devtools' ); ?></span>
									<span class="morbeus-devtools-choice__help"><?php esc_html_e( 'For a reinstall. Saved results are always deleted.', 'morbeus-devtools' ); ?></span>
								</span>
							</label>
						</fieldset>
					</section>
				</div>

				<?php submit_button(); ?>
			</form>

			<?php if ( $results ) : ?>
				<?php $this->render_saved_results( $results ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Prints a "points per finding" field.
	 *
	 * @param string $key   Setting name.
	 * @param string $label Translated label.
	 * @param string $help  Translated help.
	 * @param int    $value Current value.
	 * @return void
	 */
	private function render_weight_field( $key, $label, $help, $value ) {
		$id = 'morbeus-devtools-' . str_replace( '_', '-', $key );
		?>
		<div class="morbeus-devtools-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="morbeus-devtools-field__label"><?php echo esc_html( $label ); ?></label>
			<input
				type="number"
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( Options::OPTION . '[' . $key . ']' ); ?>"
				value="<?php echo esc_attr( (string) $value ); ?>"
				min="0"
				max="<?php echo esc_attr( (string) Options::MAX_WEIGHT ); ?>"
				step="1"
				class="small-text"
				aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>"
			/>
			<p id="<?php echo esc_attr( $id . '-help' ); ?>" class="morbeus-devtools-settings__help">
				<?php
				echo esc_html( $help ) . ' ';
				printf(
					/* translators: %d: default number of points. */
					esc_html__( 'Default: %d.', 'morbeus-devtools' ),
					(int) Options::DEFAULTS[ $key ]
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Prints the saved results with a button that clears each one.
	 *
	 * Every button posts its own small form to admin-post.php. The forms sit
	 * outside the settings form, since forms cannot be nested.
	 *
	 * @param array $results Saved results from saved_results().
	 * @return void
	 */
	private function render_saved_results( array $results ) {
		?>
		<section class="morbeus-devtools-card is-flush morbeus-devtools-settings__results" aria-labelledby="morbeus-devtools-settings-results">
			<div class="morbeus-devtools-card__bar">
				<h2 id="morbeus-devtools-settings-results" class="morbeus-devtools-card__title"><?php esc_html_e( 'Saved results', 'morbeus-devtools' ); ?></h2>
				<p class="morbeus-devtools-settings__help"><?php esc_html_e( 'The dashboard widget and the tabs show the last result until you run the check again. Clear them after a theme switch or a migration.', 'morbeus-devtools' ); ?></p>
			</div>
			<ul class="morbeus-devtools-results">
				<?php foreach ( $results as $id => $result ) : ?>
					<li class="morbeus-devtools-results__row">
						<span class="morbeus-devtools-results__name"><?php echo esc_html( $result['label'] ); ?></span>
						<span class="morbeus-devtools-results__meta">
							<?php
							if ( null === $result['time'] ) {
								esc_html_e( 'No saved result', 'morbeus-devtools' );
							} else {
								$age = sprintf(
									/* translators: %s: time span, for example "5 mins". */
									__( '%s ago', 'morbeus-devtools' ),
									human_time_diff( $result['time'], time() )
								);
								echo esc_html( implode( ' · ', array_filter( array( $age, $result['detail'] ), 'strlen' ) ) );
							}
							?>
						</span>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="morbeus-devtools-results__action">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_ACTION ); ?>" />
							<input type="hidden" name="result" value="<?php echo esc_attr( $id ); ?>" />
							<?php wp_nonce_field( self::CLEAR_ACTION ); ?>
							<button
								type="submit"
								class="button"
								<?php disabled( null === $result['time'] ); ?>
								aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name of a saved result, for example "Lint". */ __( 'Clear the saved result: %s', 'morbeus-devtools' ), $result['label'] ) ); ?>"
							><?php esc_html_e( 'Clear', 'morbeus-devtools' ); ?></button>
						</form>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * Prints the notice after a saved result was cleared.
	 *
	 * @param array $results Saved results from saved_results().
	 * @return void
	 */
	private function render_cleared_notice( array $results ) {
		// Read-only message after the redirect: no nonce needed.
		$cleared = isset( $_GET['cleared'] ) ? sanitize_key( wp_unslash( $_GET['cleared'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $cleared ) {
			return;
		}

		if ( ! isset( $results[ $cleared ] ) ) {
			return;
		}
		/* translators: %s: name of a saved result, for example "Lint". */
		$message = sprintf( __( 'Saved result cleared: %s.', 'morbeus-devtools' ), $results[ $cleared ]['label'] );

		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $message ) );
	}

	/**
	 * The list of presets allowed to stay unused that the active theme sets
	 * in its morbeus-devtools.json, or null when it sets none (or the Lint
	 * module is off). Only slugs are returned, never a path.
	 *
	 * @return string[]|null
	 */
	private function theme_allow_unused() {
		if ( ! $this->modules->is_enabled( 'lint' ) ) {
			return null;
		}
		require_once MORBEUS_DEVTOOLS_DIR . 'includes/lint/class-lint-config.php';

		$config = Modules\Lint\Lint_Config::from_theme_dir( get_stylesheet_directory() );
		if ( is_wp_error( $config ) || ! $config->has_allow_unused_in_file() ) {
			return null;
		}
		return $config->get_allow_unused();
	}
}
