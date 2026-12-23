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

$vsa_seo_general = get_option( 'vsa_seo_general', array() );

if ( empty( $vsa_seo_general['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// Clear scheduled cron hooks.
wp_clear_scheduled_hook( 'vsa_seo_daily_maintenance' );
wp_clear_scheduled_hook( 'vsa_seo_links_reindex' );

// Remove plugin capabilities from every role.
$vsa_seo_caps = array( 'vsa_seo_manage_options', 'vsa_seo_edit_advanced', 'vsa_seo_manage_redirects', 'vsa_seo_view_analytics', 'vsa_seo_use_ai' );
foreach ( wp_roles()->role_names as $vsa_seo_role_slug => $vsa_seo_role_name ) {
	$vsa_seo_role = get_role( $vsa_seo_role_slug );
	if ( $vsa_seo_role ) {
		foreach ( $vsa_seo_caps as $vsa_seo_cap ) {
			$vsa_seo_role->remove_cap( $vsa_seo_cap );
		}
	}
}

// Remove cached transients.
delete_transient( 'vsa_seo_active_pattern_redirects' );
delete_transient( 'vsa_seo_active_exact_redirects' );
delete_transient( 'vsa_seo_indexnow_key_url' );

// Delete plugin options.
$vsa_seo_options = array(
	'vsa_seo_modules',
	'vsa_seo_general',
	'vsa_seo_titles',
	'vsa_seo_related',
	'vsa_seo_stats_settings',
	'vsa_seo_audit_settings',
	'vsa_seo_stats_salt',
	'vsa_seo_related_cache_ver',
	'vsa_seo_integrations',
	'vsa_seo_indexnow_log',
	'vsa_seo_db_version',
	'vsa_seo_wizard_completed',
	'vsa_seo_secrets',
	'vsa_seo_version',
	'vsa_seo_sitemap_rewrite_ver',
	'vsa_seo_sitemap_cache_ver',
	'vsa_seo_indexnow_rewrite_key',
	'vsa_seo_links_reindexed',
	'vsa_seo_links_reindex_offset',
);

foreach ( $vsa_seo_options as $vsa_seo_option ) {
	delete_option( $vsa_seo_option );
}

// Drop custom tables.
$vsa_seo_tables = array(
	$wpdb->prefix . 'vsa_seo_redirects',
	$wpdb->prefix . 'vsa_seo_404_logs',
	$wpdb->prefix . 'vsa_seo_stats',
	$wpdb->prefix . 'vsa_seo_stats_seen',
	$wpdb->prefix . 'vsa_seo_links',
);

foreach ( $vsa_seo_tables as $vsa_seo_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $vsa_seo_table ) );
}

// Delete plugin post meta keys.
$vsa_seo_meta_keys = array(
	'_vsa_seo_title',
	'_vsa_seo_description',
	'_vsa_seo_focus_keywords',
	'_vsa_seo_pillar_content',
	'_vsa_seo_canonical',
	'_vsa_seo_robots',
	'_vsa_seo_schema',
	'_vsa_seo_social',
	'_vsa_seo_score',
	'_vsa_seo_audit_missing_alt',
	'_vsa_seo_audit_time',
	'_vsa_seo_audit_undo',
	'_vsa_seo_advanced_robots',
	'_vsa_seo_breadcrumb_title',
	'_vsa_seo_insights_score',
	'_vsa_seo_redirect',
);

foreach ( $vsa_seo_meta_keys as $vsa_seo_meta_key ) {
	delete_post_meta_by_key( $vsa_seo_meta_key );
}
