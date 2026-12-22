<?php
/**
 * Cleanup tasks when uninstalling 410 for WordPress.
 *
 * @package MCLV_410_Plugin
 */

// Exit if accessed directly or not during uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Drop the plugin's custom table and options for the current site.
 *
 * @return void
 */
function mclv_410_uninstall_site() {
	global $wpdb;

	$table = esc_sql( $wpdb->prefix . '410_links' );

	// Schema change is intentional during uninstall, caching does not apply here.
	$wpdb->query( "DROP TABLE IF EXISTS `$table`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	delete_option( 'mclv_410_options_version' );
	delete_option( 'mclv_410_max_404s' );
	delete_option( 'mclv_410_links_list' );
	delete_transient( 'mclv_410_links' );
	wp_cache_delete( 'mclv_410_links', 'mclv_410' );
}

if ( is_multisite() ) {
	$mclv_410_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $mclv_410_site_ids as $mclv_410_site_id ) {
		switch_to_blog( (int) $mclv_410_site_id );
		mclv_410_uninstall_site();
		restore_current_blog();
	}
} else {
	mclv_410_uninstall_site();
}
