<?php
/**
 * Uninstall routine for VSA Smart SEO Suite.
 *
 * Only deletes database tables, options, and post meta when the administrator
 * has explicitly enabled "Remove all plugin data on uninstall" in General Settings.
 *
 * @package VSA\SmartSeoSuite
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes the data of the current site, if its administrator asked for that.
 *
 * @return void
 */
function vsa_seo_uninstall_site() {
	global $wpdb;

	$general = get_option( 'vsa_seo_general' );
	if ( empty( $general['delete_data_on_uninstall'] ) ) {
		return;
	}

	foreach ( array( 'vsa_seo_daily_maintenance', 'vsa_seo_links_reindex', 'vsa_seo_indexnow_ping' ) as $hook ) {
		wp_unschedule_hook( $hook );
	}

	foreach ( array_keys( wp_roles()->roles ) as $slug ) {
		foreach ( array( 'vsa_seo_manage_options', 'vsa_seo_edit_advanced', 'vsa_seo_manage_redirects', 'vsa_seo_view_analytics', 'vsa_seo_use_ai' ) as $capability ) {
			get_role( $slug )->remove_cap( $capability );
		}
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- WordPress has no function that finds options and meta keys by their prefix.
	$like    = $wpdb->esc_like( 'vsa_seo_' ) . '%';
	$options = $wpdb->get_col(
		$wpdb->prepare(
			'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
			$wpdb->options,
			$like,
			$wpdb->esc_like( '_transient_' ) . $like,
			$wpdb->esc_like( '_transient_timeout_' ) . $like
		)
	);
	array_map( 'delete_option', $options );

	$meta_keys = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s', $wpdb->postmeta, $wpdb->esc_like( '_vsa_seo_' ) . '%' ) );
	array_map( 'delete_post_meta_by_key', $meta_keys );

	foreach ( array( 'redirects', '404_logs', 'stats', 'stats_seen', 'links' ) as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'vsa_seo_' . $table ) );
	}
	// phpcs:enable
}

if ( is_multisite() ) {
	$vsa_seo_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $vsa_seo_site_ids as $vsa_seo_site_id ) {
		switch_to_blog( $vsa_seo_site_id );
		vsa_seo_uninstall_site();
		restore_current_blog();
	}
} else {
	vsa_seo_uninstall_site();
}
