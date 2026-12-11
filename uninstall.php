<?php
/**
 * Uninstall.
 *
 * Settings and scheduled events are always removed. Feeds and the log are
 * kept (they share the AutoBlog 4.x tables), unless wp-config.php defines
 * AUTOBLOG_UNINSTALL_DELETE_DATA as true.
 *
 * @package AutoBlog
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'autoblog_tick' );
wp_clear_scheduled_hook( 'autoblog_daily' );
wp_clear_scheduled_hook( 'autoblog_next' );
delete_option( 'autoblog_settings' );
delete_option( 'autoblog_import_lock' );
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'autoblog\\_failed\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_site_transient( 'autoblog_github_release' );

if ( defined( 'AUTOBLOG_UNINSTALL_DELETE_DATA' ) && AUTOBLOG_UNINSTALL_DELETE_DATA ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->base_prefix}autoblog" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->base_prefix}autoblog_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_site_option( 'autoblog_db_version' );
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_autoblog_social', '_autoblog_social_next')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$autoblog_dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'autoblog-social';
	foreach ( (array) glob( $autoblog_dir . '/*.jpg' ) as $autoblog_file ) {
		wp_delete_file( $autoblog_file );
	}
	@rmdir( $autoblog_dir ); // phpcs:ignore
}
