<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * Saved results (transients) are always removed. The settings and the list
 * of enabled modules are removed too, unless "Keep the settings" was chosen
 * in the DevTools settings of that site.
 *
 * @package Morbeus_DevTools
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the data of the current site.
 *
 * @return void
 */
function morbeus_devtools_uninstall_site() {
	delete_transient( 'morbeus_devtools_lint' );
	delete_transient( 'morbeus_devtools_pre_launch' );

	$settings = get_option( 'morbeus_devtools_settings', array() );
	if ( is_array( $settings ) && ! empty( $settings['keep_data'] ) ) {
		return;
	}

	delete_option( 'morbeus_devtools_modules' );
	delete_option( 'morbeus_devtools_settings' );
}

if ( ! is_multisite() ) {
	morbeus_devtools_uninstall_site();
	return;
}

// On a network the options are stored per site, so handle every site.
$morbeus_devtools_site_ids = get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
);

foreach ( $morbeus_devtools_site_ids as $morbeus_devtools_site_id ) {
	switch_to_blog( $morbeus_devtools_site_id );
	morbeus_devtools_uninstall_site();
	restore_current_blog();
}
