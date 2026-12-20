<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * @package Morbeus_DevTools
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! is_multisite() ) {
	delete_option( 'morbeus_devtools_modules' );
	delete_transient( 'morbeus_devtools_lint' );
	delete_transient( 'morbeus_devtools_pre_launch' );
	return;
}

// On a network the option is stored per site, so remove it from every site.
$morbeus_devtools_site_ids = get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
);

foreach ( $morbeus_devtools_site_ids as $morbeus_devtools_site_id ) {
	switch_to_blog( $morbeus_devtools_site_id );
	delete_option( 'morbeus_devtools_modules' );
	delete_transient( 'morbeus_devtools_lint' );
	delete_transient( 'morbeus_devtools_pre_launch' );
	restore_current_blog();
}
