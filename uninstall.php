<?php
/**
 * Removes everything the plugin stored.
 *
 * @package Linkwise_Bookmarks
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
foreach ( array( 'linkwise_settings', 'linkwise_blog_copia', 'linkwise_blog_clave', 'linkwise_blog' ) as $linkwise_option ) {
	delete_option( $linkwise_option );
}
delete_option( 'widget_linkwise_widget' );
wp_clear_scheduled_hook( 'linkwise_blog_actualizar' );
