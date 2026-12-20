<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * @package Morbeus_DevTools
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'morbeus_devtools_modules' );
