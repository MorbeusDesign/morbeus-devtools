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
 * pre-launch and score settings, clear saved results, choose what
 * happens to the data when the plugin is deleted, and start over.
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
	 * Action of admin-post.php, and of its nonce, for "Start over".
	 */
	const RESET_ACTION = 'morbeus_devtools_reset';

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
		add_action( 'admin_post_' . self::RESET_ACTION, array( $this, 'handle_reset' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MORBEUS_DEVTOOLS_FILE ), array( $this, 'action_links' ) );

		// Added here, not by the modules, so that the result of a module that
		// was disabled later can still be cleared.
		foreach ( array( Modules\Lint\Lint_Module::class, Modules\Pre_Launch\Pre_Launch_Module::class ) as $module ) {
			add_filter( 'morbeus_devtools_saved_results', array( $module, 'add_saved_result' ), 5 );
		}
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
	 * Saved results that can be cleared.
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
			<?php $this->render_reset_state(); ?>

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
					<?php $this->render_lint_section( $options, $from_lnt ); ?>
					<?php $this->render_pre_launch_section( $options ); ?>
					<?php $this->render_score_section( $options ); ?>

					<section class="morbeus-devtools-card morbeus-devtools-settings__section" aria-labelledby="morbeus-devtools-settings-uninstall">
						<h2 id="morbeus-devtools-settings-uninstall" class="morbeus-devtools-card__title"><?php esc_html_e( 'When the plugin is deleted', 'morbeus-devtools' ); ?></h2>
						<p class="morbeus-devtools-settings__lead"><?php esc_html_e( 'What happens to the plugin data when you delete the plugin from the Plugins screen. Deactivating it keeps everything.', 'morbeus-devtools' ); ?></p>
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

			<?php $this->render_saved_results( $results ); ?>

			<?php $this->render_reset_card(); ?>
		</div>
		<?php
	}

	/**
	 * Prints the Lint card: presets found unused by the last analysis, as
	 * checkboxes, then the list of presets kept on purpose.
	 *
	 * @param array         $options  Settings.
	 * @param string[]|null $from_lnt List set by the theme's file, or null.
	 * @return void
	 */
	private function render_lint_section( array $options, $from_lnt ) {
		$name        = Options::OPTION;
		$suggestions = $this->lint_suggestions( $options['lint_allow_unused'] );
		?>
		<section class="morbeus-devtools-card morbeus-devtools-settings__section" aria-labelledby="morbeus-devtools-settings-lint">
			<h2 id="morbeus-devtools-settings-lint" class="morbeus-devtools-card__title"><?php esc_html_e( 'Lint', 'morbeus-devtools' ); ?></h2>
			<p class="morbeus-devtools-settings__lead"><?php esc_html_e( 'The lint reports presets of theme.json that no template, part or pattern uses. Keep the ones you need on purpose, for example status colours used only by a plugin, and they are no longer reported.', 'morbeus-devtools' ); ?></p>

			<?php if ( null !== $from_lnt ) : ?>
				<p class="morbeus-devtools-notice is-fair">
					<?php
					if ( $from_lnt ) {
						printf(
							/* translators: 1: file name, 2: comma-separated list of preset slugs. */
							esc_html__( 'The active theme keeps its own list in %1$s, so the list below is not used for it: %2$s.', 'morbeus-devtools' ),
							'<code>morbeus-devtools.json</code>',
							'<code>' . esc_html( implode( ', ', $from_lnt ) ) . '</code>'
						);
					} else {
						printf(
							/* translators: %s: file name. */
							esc_html__( 'The active theme keeps its own, empty list in %s, so the list below is not used for it.', 'morbeus-devtools' ),
							'<code>morbeus-devtools.json</code>'
						);
					}
					?>
				</p>
			<?php endif; ?>

			<?php if ( null === $suggestions ) : ?>
				<p class="morbeus-devtools-settings__hint">
					<span class="dashicons dashicons-lightbulb" aria-hidden="true"></span>
					<span>
						<?php
						printf(
							/* translators: %s: link to the Lint tab. */
							esc_html__( 'Run an analysis in the %s tab: the presets it finds unused will be listed here, ready to tick.', 'morbeus-devtools' ),
							'<a href="' . esc_url( Admin_Page::url( 'lint' ) ) . '">' . esc_html__( 'Lint', 'morbeus-devtools' ) . '</a>'
						);
						?>
					</span>
				</p>
			<?php elseif ( $suggestions['presets'] ) : ?>
				<fieldset class="morbeus-devtools-field">
					<legend class="morbeus-devtools-field__label">
						<?php esc_html_e( 'Unused in the last analysis', 'morbeus-devtools' ); ?>
						<span class="morbeus-devtools-field__meta"><?php echo esc_html( $suggestions['meta'] ); ?></span>
					</legend>
					<ul class="morbeus-devtools-picks">
						<?php foreach ( $suggestions['presets'] as $index => $entry ) : ?>
							<?php
							list( $type, $slug ) = explode( '|', $entry, 2 );
							$field_id            = 'morbeus-devtools-keep-' . $index;
							?>
							<li>
								<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>[lint_allow_unused_pick][]" value="<?php echo esc_attr( $entry ); ?>" />
								<label for="<?php echo esc_attr( $field_id ); ?>" class="morbeus-devtools-pick">
									<span class="morbeus-devtools-pick__slug"><?php echo esc_html( $slug ); ?></span>
									<span class="morbeus-devtools-pick__type"><?php echo esc_html( $type ); ?></span>
								</label>
							</li>
						<?php endforeach; ?>
					</ul>
					<p class="morbeus-devtools-settings__help"><?php esc_html_e( 'Tick the presets to keep, then save.', 'morbeus-devtools' ); ?></p>
				</fieldset>
			<?php else : ?>
				<p class="morbeus-devtools-settings__hint is-good">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
					<span><?php esc_html_e( 'The last analysis found no unused presets.', 'morbeus-devtools' ); ?></span>
				</p>
			<?php endif; ?>

			<div class="morbeus-devtools-field">
				<label for="morbeus-devtools-allow-unused" class="morbeus-devtools-field__label"><?php esc_html_e( 'Presets you keep', 'morbeus-devtools' ); ?></label>
				<textarea
					id="morbeus-devtools-allow-unused"
					name="<?php echo esc_attr( $name ); ?>[lint_allow_unused]"
					class="large-text code"
					rows="3"
					spellcheck="false"
					autocapitalize="off"
					placeholder="<?php echo esc_attr( "warning\ncolor|error" ); ?>"
					aria-describedby="morbeus-devtools-allow-unused-help"
				><?php echo esc_textarea( implode( "\n", $options['lint_allow_unused'] ) ); ?></textarea>
				<p id="morbeus-devtools-allow-unused-help" class="morbeus-devtools-settings__help">
					<?php
					printf(
						/* translators: 1: example slug, 2: example type and slug. */
						esc_html__( 'One per line. %1$s keeps that slug in every preset type, %2$s only the colour. Delete a line to have it reported again.', 'morbeus-devtools' ),
						'<code>warning</code>',
						'<code>color|warning</code>'
					);
					?>
				</p>
			</div>

			<?php if ( null === $from_lnt ) : ?>
				<p class="morbeus-devtools-settings__note">
					<?php
					printf(
						/* translators: 1: configuration key, 2: file name. */
						esc_html__( 'A theme can carry its own list: %1$s in its %2$s replaces this one.', 'morbeus-devtools' ),
						'<code>lint.allowUnused</code>',
						'<code>morbeus-devtools.json</code>'
					);
					?>
				</p>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Prints the Pre-launch check card.
	 *
	 * @param array $options Settings.
	 * @return void
	 */
	private function render_pre_launch_section( array $options ) {
		?>
		<section class="morbeus-devtools-card morbeus-devtools-settings__section" aria-labelledby="morbeus-devtools-settings-pre-launch">
			<h2 id="morbeus-devtools-settings-pre-launch" class="morbeus-devtools-card__title"><?php esc_html_e( 'Pre-launch check', 'morbeus-devtools' ); ?></h2>
			<div class="morbeus-devtools-field">
				<label for="morbeus-devtools-memory-limit" class="morbeus-devtools-field__label"><?php esc_html_e( 'Minimum PHP memory', 'morbeus-devtools' ); ?></label>
				<p id="morbeus-devtools-memory-limit-lead" class="morbeus-devtools-settings__lead">
					<?php
					printf(
						/* translators: %s: PHP setting name. */
						esc_html__( 'The check warns when the server gives PHP less memory than this (the %s setting). Raise it for shops and large sites, lower it for a small site on a modest server.', 'morbeus-devtools' ),
						'<code>memory_limit</code>'
					);
					?>
				</p>
				<div class="morbeus-devtools-inline">
					<input
						type="text"
						id="morbeus-devtools-memory-limit"
						name="<?php echo esc_attr( Options::OPTION ); ?>[memory_limit]"
						value="<?php echo esc_attr( $options['memory_limit'] ); ?>"
						class="small-text code"
						spellcheck="false"
						autocapitalize="off"
						inputmode="text"
						aria-describedby="morbeus-devtools-memory-limit-lead morbeus-devtools-memory-limit-help"
					/>
					<span class="morbeus-devtools-settings__help">
						<?php
						printf(
							/* translators: %s: default value, for example 256M. */
							esc_html__( 'Default: %s', 'morbeus-devtools' ),
							'<code>' . esc_html( Options::DEFAULTS['memory_limit'] ) . '</code>'
						);
						?>
					</span>
				</div>
				<p id="morbeus-devtools-memory-limit-help" class="morbeus-devtools-settings__help">
					<?php
					printf(
						/* translators: 1: 128M, 2: 256M, 3: 512M. */
						esc_html__( 'A number with M or G. For example: %1$s small site, %2$s most sites, %3$s shops and page builders.', 'morbeus-devtools' ),
						'<code>128M</code>',
						'<code>256M</code>',
						'<code>512M</code>'
					);
					?>
				</p>
			</div>
		</section>
		<?php
	}

	/**
	 * Prints the Score card: points per serious and minor finding, with a
	 * worked example that uses the saved values.
	 *
	 * @param array $options Settings.
	 * @return void
	 */
	private function render_score_section( array $options ) {
		$major   = (int) $options['weight_major'];
		$minor   = (int) $options['weight_minor'];
		$example = max( 0, 100 - $major - 2 * $minor );
		?>
		<section class="morbeus-devtools-card morbeus-devtools-settings__section" aria-labelledby="morbeus-devtools-settings-score">
			<h2 id="morbeus-devtools-settings-score" class="morbeus-devtools-card__title"><?php esc_html_e( 'Score', 'morbeus-devtools' ); ?></h2>
			<p class="morbeus-devtools-settings__lead"><?php esc_html_e( 'Site status and Lint start at 100 points, and every finding takes some off. The result sets the colour: 80 or more is Good, from 50 Needs attention, below 50 Critical.', 'morbeus-devtools' ); ?></p>

			<div class="morbeus-devtools-weights">
				<?php
				$this->render_weight_row(
					'weight_major',
					__( 'Serious finding', 'morbeus-devtools' ),
					__( 'A site status warning or a lint error', 'morbeus-devtools' ),
					$major
				);
				$this->render_weight_row(
					'weight_minor',
					__( 'Minor finding', 'morbeus-devtools' ),
					__( 'A site status note or a lint warning', 'morbeus-devtools' ),
					$minor
				);
				?>
			</div>

			<p class="morbeus-devtools-example is-<?php echo esc_attr( UI::rate( $example ) ); ?>">
				<?php
				printf(
					/* translators: 1: points per serious finding, 2: points per minor finding, 3: resulting score, 4: rating such as "Needs attention". */
					esc_html__( 'Example: 1 serious and 2 minor findings give 100 − %1$d − %2$d − %2$d = %3$d, %4$s.', 'morbeus-devtools' ),
					(int) $major,
					(int) $minor,
					(int) $example,
					'<strong>' . esc_html( UI::rating_label( UI::rate( $example ) ) ) . '</strong>'
				);
				?>
			</p>
		</section>
		<?php
	}

	/**
	 * Prints one "points per finding" row: what the finding is on the left,
	 * the points on the right.
	 *
	 * @param string $key   Setting name.
	 * @param string $label Translated label.
	 * @param string $help  Translated description.
	 * @param int    $value Current value.
	 * @return void
	 */
	private function render_weight_row( $key, $label, $help, $value ) {
		$id = 'morbeus-devtools-' . str_replace( '_', '-', $key );
		?>
		<div class="morbeus-devtools-weight">
			<div class="morbeus-devtools-weight__text">
				<label for="<?php echo esc_attr( $id ); ?>" class="morbeus-devtools-field__label"><?php echo esc_html( $label ); ?></label>
				<span id="<?php echo esc_attr( $id . '-help' ); ?>" class="morbeus-devtools-settings__help">
					<?php
					echo esc_html( $help ) . ' · ';
					printf(
						/* translators: %d: default number of points. */
						esc_html__( 'default %d', 'morbeus-devtools' ),
						(int) Options::DEFAULTS[ $key ]
					);
					?>
				</span>
			</div>
			<div class="morbeus-devtools-weight__input">
				<span aria-hidden="true">−</span>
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
				<span><?php echo esc_html_x( 'points', 'taken off the score', 'morbeus-devtools' ); ?></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Presets the last lint analysis of the active theme found unused and
	 * that are not kept yet, or null when there is no analysis (or the Lint
	 * module is off).
	 *
	 * @param string[] $kept Presets kept in the settings.
	 * @return array{presets: string[], meta: string}|null Presets as "type|slug".
	 */
	private function lint_suggestions( array $kept ) {
		if ( ! $this->modules->is_enabled( 'lint' ) || ! Admin_Page::can_view_diagnostics() ) {
			return null;
		}
		require_once MORBEUS_DEVTOOLS_DIR . 'includes/lint/class-lint-config.php';
		require_once MORBEUS_DEVTOOLS_DIR . 'includes/lint/class-preset-catalog.php';
		require_once MORBEUS_DEVTOOLS_DIR . 'includes/lint/class-lint-runner.php';

		$cached = Modules\Lint\Lint_Runner::get_cached();
		if ( null === $cached || ! isset( $cached['unused'] ) || ! is_array( $cached['unused'] ) ) {
			return null;
		}

		$config  = Modules\Lint\Lint_Config::from_array( array( 'allowUnused' => $kept ) );
		$presets = array();
		foreach ( $cached['unused'] as $entry ) {
			$entry = is_string( $entry ) ? Options::preset_entry( $entry ) : null;
			if ( null === $entry || false === strpos( $entry, '|' ) ) {
				continue;
			}
			list( $type, $slug ) = explode( '|', $entry, 2 );
			if ( is_wp_error( $config ) || ! $config->allows_unused( $type, $slug ) ) {
				$presets[] = $entry;
			}
		}

		$cached = Modules\Lint\Lint_Runner::present( $cached );
		return array(
			'presets' => array_values( array_unique( $presets ) ),
			'meta'    => implode( ' · ', array_filter( array( (string) $cached['theme_name'], (string) $cached['age'] ), 'strlen' ) ),
		);
	}

	/**
	 * Parts of the plugin that "Start over" can reset, filtered for the
	 * current user and in a fixed order.
	 *
	 * @param mixed $raw Requested parts.
	 * @return string[] Some of "settings", "results", "modules".
	 */
	public static function reset_parts( $raw ) {
		$raw     = is_array( $raw ) ? array_map( 'strval', array_filter( $raw, 'is_scalar' ) ) : array();
		$allowed = array( 'settings', 'results', 'modules' );
		if ( ! Admin_Page::can_view_diagnostics() ) {
			$allowed = array( 'settings', 'modules' );
		}
		return array_values( array_intersect( $allowed, $raw ) );
	}

	/**
	 * What a reset would change, for the confirmation step.
	 *
	 * @param string[] $parts Parts from reset_parts().
	 * @return array<int, array{label: string, from: string, to: string}>
	 */
	public function reset_plan( array $parts ) {
		$rows = array();

		if ( in_array( 'settings', $parts, true ) ) {
			$current = Options::all();
			$labels  = array(
				'lint_allow_unused' => __( 'Presets you keep', 'morbeus-devtools' ),
				'memory_limit'      => __( 'Minimum PHP memory', 'morbeus-devtools' ),
				'weight_major'      => __( 'Points per serious finding', 'morbeus-devtools' ),
				'weight_minor'      => __( 'Points per minor finding', 'morbeus-devtools' ),
				'keep_data'         => __( 'When the plugin is deleted', 'morbeus-devtools' ),
			);
			foreach ( $labels as $key => $label ) {
				if ( Options::DEFAULTS[ $key ] === $current[ $key ] ) {
					continue;
				}
				$rows[] = array(
					'label' => $label,
					'from'  => self::setting_text( $key, $current[ $key ] ),
					'to'    => self::setting_text( $key, Options::DEFAULTS[ $key ] ),
				);
			}
		}

		if ( in_array( 'results', $parts, true ) ) {
			foreach ( self::saved_results() as $result ) {
				if ( null === $result['time'] ) {
					continue;
				}
				$rows[] = array(
					/* translators: %s: name of a saved result, for example "Lint". */
					'label' => sprintf( __( 'Saved result: %s', 'morbeus-devtools' ), $result['label'] ),
					/* translators: %s: time span, for example "5 mins". */
					'from'  => sprintf( __( '%s ago', 'morbeus-devtools' ), human_time_diff( $result['time'], time() ) ),
					'to'    => __( 'Deleted', 'morbeus-devtools' ),
				);
			}
		}

		if ( in_array( 'modules', $parts, true ) ) {
			$modules = $this->modules->all();
			foreach ( $this->modules->get_enabled_ids() as $id ) {
				if ( ! isset( $modules[ $id ] ) ) {
					continue;
				}
				$rows[] = array(
					/* translators: %s: module name. */
					'label' => sprintf( __( 'Module: %s', 'morbeus-devtools' ), $modules[ $id ]->get_name() ),
					'from'  => _x( 'On', 'module state', 'morbeus-devtools' ),
					'to'    => _x( 'Off', 'module state', 'morbeus-devtools' ),
				);
			}
		}

		return $rows;
	}

	/**
	 * A setting value as short text for the confirmation step.
	 *
	 * @param string $key   Setting name.
	 * @param mixed  $value Value.
	 * @return string
	 */
	private static function setting_text( $key, $value ) {
		switch ( $key ) {
			case 'lint_allow_unused':
				return $value ? implode( ', ', (array) $value ) : __( 'none', 'morbeus-devtools' );
			case 'keep_data':
				return $value ? __( 'Keep the settings', 'morbeus-devtools' ) : __( 'Delete all plugin data', 'morbeus-devtools' );
			default:
				return (string) $value;
		}
	}

	/**
	 * Resets the given parts.
	 *
	 * @param string[] $parts Parts from reset_parts().
	 * @return void
	 */
	public function reset( array $parts ) {
		if ( in_array( 'settings', $parts, true ) ) {
			delete_option( Options::OPTION );
		}
		if ( in_array( 'results', $parts, true ) ) {
			foreach ( self::saved_results() as $result ) {
				call_user_func( $result['clear'] );
			}
		}
		if ( in_array( 'modules', $parts, true ) ) {
			update_option( Module_Registry::OPTION, array() );
		}
	}

	/**
	 * Handles "Start over". Hooked to admin_post_{RESET_ACTION}.
	 *
	 * The first post only redirects to the confirmation step, which lists
	 * every change; nothing changes until "Reset now" is posted from there.
	 *
	 * @return void
	 */
	public function handle_reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'morbeus-devtools' ), 403 );
		}
		check_admin_referer( self::RESET_ACTION );

		$parts = self::reset_parts( isset( $_POST['parts'] ) ? wp_unslash( (array) $_POST['parts'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Whitelisted in reset_parts().
		$apply = isset( $_POST['step'] ) && 'apply' === sanitize_key( wp_unslash( $_POST['step'] ) );
		$url   = Admin_Page::url( Admin_Page::VIEW_SETTINGS );

		if ( ! $parts ) {
			$url = add_query_arg( 'reset', 'none', $url );
		} elseif ( $apply ) {
			$this->reset( $parts );
			$url = add_query_arg( 'reset', 'done', $url );
		} else {
			$url = add_query_arg( 'reset', implode( ',', $parts ), $url ) . '#morbeus-devtools-reset-confirm';
		}

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Prints the result of a reset, or its confirmation step.
	 *
	 * @return void
	 */
	private function render_reset_state() {
		// Read-only state after a redirect: the change itself needs the nonce.
		$state = isset( $_GET['reset'] ) ? sanitize_text_field( wp_unslash( $_GET['reset'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $state ) {
			return;
		}
		if ( 'done' === $state ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__( 'Reset done. The plugin is back to a clean state.', 'morbeus-devtools' ) );
			return;
		}
		if ( 'none' === $state ) {
			printf( '<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html__( 'Choose at least one thing to reset.', 'morbeus-devtools' ) );
			return;
		}

		$parts = self::reset_parts( explode( ',', $state ) );
		if ( ! $parts ) {
			return;
		}
		$plan = $this->reset_plan( $parts );
		?>
		<section id="morbeus-devtools-reset-confirm" class="morbeus-devtools-card morbeus-devtools-confirm" aria-labelledby="morbeus-devtools-reset-confirm-title" tabindex="-1">
			<h2 id="morbeus-devtools-reset-confirm-title" class="morbeus-devtools-card__title"><?php esc_html_e( 'Confirm the reset', 'morbeus-devtools' ); ?></h2>
			<?php if ( ! $plan ) : ?>
				<p class="morbeus-devtools-settings__lead"><?php esc_html_e( 'Nothing to change: everything you chose is already in its initial state.', 'morbeus-devtools' ); ?></p>
				<p class="morbeus-devtools-confirm__actions">
					<a class="button" href="<?php echo esc_url( Admin_Page::url( Admin_Page::VIEW_SETTINGS ) ); ?>"><?php esc_html_e( 'Back', 'morbeus-devtools' ); ?></a>
				</p>
			<?php else : ?>
				<p class="morbeus-devtools-settings__lead"><?php esc_html_e( 'These changes will be made. Nothing has changed yet.', 'morbeus-devtools' ); ?></p>
				<table class="morbeus-devtools-table morbeus-devtools-confirm__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'What', 'morbeus-devtools' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Now', 'morbeus-devtools' ); ?></th>
							<th scope="col"><?php esc_html_e( 'After the reset', 'morbeus-devtools' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $plan as $row ) : ?>
							<tr>
								<td class="is-nowrap"><?php echo esc_html( $row['label'] ); ?></td>
								<td><?php echo esc_html( $row['from'] ); ?></td>
								<td><?php echo esc_html( $row['to'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="morbeus-devtools-confirm__actions">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::RESET_ACTION ); ?>" />
					<input type="hidden" name="step" value="apply" />
					<?php foreach ( $parts as $part ) : ?>
						<input type="hidden" name="parts[]" value="<?php echo esc_attr( $part ); ?>" />
					<?php endforeach; ?>
					<?php wp_nonce_field( self::RESET_ACTION ); ?>
					<button type="submit" class="button button-primary morbeus-devtools-button-danger"><?php esc_html_e( 'Reset now', 'morbeus-devtools' ); ?></button>
					<a class="button" href="<?php echo esc_url( Admin_Page::url( Admin_Page::VIEW_SETTINGS ) ); ?>"><?php esc_html_e( 'Cancel', 'morbeus-devtools' ); ?></a>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Prints the "Start over" card.
	 *
	 * @return void
	 */
	private function render_reset_card() {
		$choices = array(
			'settings' => array(
				__( 'Restore the default settings', 'morbeus-devtools' ),
				__( 'Presets you keep, minimum PHP memory, points and the uninstall choice.', 'morbeus-devtools' ),
				true,
			),
			'results'  => array(
				__( 'Clear all saved results', 'morbeus-devtools' ),
				__( 'The tabs and the dashboard widget start again from “not run yet”.', 'morbeus-devtools' ),
				true,
			),
			'modules'  => array(
				__( 'Turn off all modules', 'morbeus-devtools' ),
				__( 'As right after installing the plugin.', 'morbeus-devtools' ),
				false,
			),
		);
		$allowed = self::reset_parts( array_keys( $choices ) );
		?>
		<section class="morbeus-devtools-card morbeus-devtools-settings__section morbeus-devtools-settings__reset" aria-labelledby="morbeus-devtools-settings-reset">
			<h2 id="morbeus-devtools-settings-reset" class="morbeus-devtools-card__title"><?php esc_html_e( 'Start over', 'morbeus-devtools' ); ?></h2>
			<p class="morbeus-devtools-settings__lead"><?php esc_html_e( 'Puts the plugin back to a clean state, for example before testing again. Theme files are never touched, and you see every change before it happens.', 'morbeus-devtools' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::RESET_ACTION ); ?>" />
				<input type="hidden" name="step" value="preview" />
				<?php wp_nonce_field( self::RESET_ACTION ); ?>
				<fieldset class="morbeus-devtools-choices">
					<legend class="screen-reader-text"><?php esc_html_e( 'What to reset', 'morbeus-devtools' ); ?></legend>
					<?php foreach ( $choices as $id => $choice ) : ?>
						<?php
						if ( ! in_array( $id, $allowed, true ) ) {
							continue;
						}
						?>
						<label class="morbeus-devtools-choice">
							<input type="checkbox" name="parts[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $choice[2] ); ?> />
							<span>
								<span class="morbeus-devtools-choice__title"><?php echo esc_html( $choice[0] ); ?></span>
								<span class="morbeus-devtools-choice__help"><?php echo esc_html( $choice[1] ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<p class="morbeus-devtools-confirm__actions">
					<button type="submit" class="button"><?php esc_html_e( 'Review the reset…', 'morbeus-devtools' ); ?></button>
				</p>
			</form>
		</section>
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
		// A disabled module has a row only while there is something to clear.
		$modules = $this->modules->all();
		foreach ( $results as $id => $result ) {
			if ( null === $result['time'] && isset( $modules[ $id ] ) && ! $this->modules->is_enabled( $id ) ) {
				unset( $results[ $id ] );
			}
		}
		if ( ! $results ) {
			return;
		}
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
