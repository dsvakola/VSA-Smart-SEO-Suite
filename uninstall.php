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

// Delete plugin options.
$vsa_seo_options = array(
	'vsa_seo_modules',
	'vsa_seo_general',
	'vsa_seo_titles',
	'vsa_seo_integrations',
	'vsa_seo_indexnow_log',
	'vsa_seo_db_version',
	'vsa_seo_wizard_completed',
);

foreach ( $vsa_seo_options as $vsa_seo_option ) {
	delete_option( $vsa_seo_option );
}

// Drop custom tables.
$vsa_seo_tables = array(
	$wpdb->prefix . 'vsa_seo_redirects',
	$wpdb->prefix . 'vsa_seo_404_logs',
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
);

foreach ( $vsa_seo_meta_keys as $vsa_seo_meta_key ) {
	delete_post_meta_by_key( $vsa_seo_meta_key );
}
