<?php
/**
 * Database schema installer and migrator.
 *
 * @package VSA\SmartSeoSuite\Database
 */

namespace VSA\SmartSeoSuite\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class Installer
 */
final class Installer {

	/**
	 * Option name storing current schema version.
	 */
	public const OPTION_DB_VERSION = 'vsa_seo_db_version';

	/**
	 * Ensures custom tables are installed and up to date.
	 *
	 * @return void
	 */
	public static function init() {
		if ( VSA_SEO_DB_VERSION !== get_option( self::OPTION_DB_VERSION, '' ) ) {
			self::install();
		}
		add_filter( 'wpmu_drop_tables', array( __CLASS__, 'drop_with_site' ), 10, 2 );
	}

	/**
	 * Lets WordPress delete the tables of this plugin when a site of a network is deleted.
	 *
	 * @param array<int|string, string> $tables  Table names.
	 * @param int                       $site_id Site ID.
	 * @return array<int|string, string>
	 */
	public static function drop_with_site( $tables, $site_id ) {
		global $wpdb;
		foreach ( array( 'redirects', '404_logs', 'stats', 'stats_seen', 'links' ) as $name ) {
			$tables[] = $wpdb->get_blog_prefix( $site_id ) . 'vsa_seo_' . $name;
		}
		return $tables;
	}

	/**
	 * Creates or updates custom database tables via dbDelta().
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$table_redirects = $wpdb->prefix . 'vsa_seo_redirects';
		$table_404       = $wpdb->prefix . 'vsa_seo_404_logs';
		$table_links     = $wpdb->prefix . 'vsa_seo_links';

		$sql_redirects = "CREATE TABLE {$table_redirects} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_url varchar(500) NOT NULL,
			match_type varchar(20) NOT NULL DEFAULT 'exact',
			destination_url varchar(500) NOT NULL DEFAULT '',
			status_code smallint(5) unsigned NOT NULL DEFAULT 301,
			status varchar(16) NOT NULL DEFAULT 'active',
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_accessed datetime NULL DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status_match (status, match_type),
			KEY source_idx (source_url(191))
		) {$charset_collate};";

		$sql_404 = "CREATE TABLE {$table_404} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url_hash char(64) NOT NULL,
			url varchar(500) NOT NULL,
			referrer varchar(500) NOT NULL DEFAULT '',
			user_agent varchar(255) NOT NULL DEFAULT '',
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url_hash (url_hash),
			KEY last_seen_idx (last_seen),
			KEY hits_idx (hits)
		) {$charset_collate};";

		$sql_links = "CREATE TABLE {$table_links} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			target_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			target_url varchar(500) NOT NULL,
			link_type varchar(16) NOT NULL DEFAULT 'internal',
			is_nofollow tinyint(1) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY post_id_idx (post_id),
			KEY target_post_idx (target_post_id),
			KEY link_type_idx (link_type)
		) {$charset_collate};";

		$table_stats = $wpdb->prefix . 'vsa_seo_stats';
		$table_seen  = $wpdb->prefix . 'vsa_seo_stats_seen';

		$sql_stats = "CREATE TABLE {$table_stats} (
			day date NOT NULL,
			metric varchar(20) NOT NULL,
			item varchar(191) NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (day,metric,item),
			KEY metric_day (metric,day)
		) {$charset_collate};";

		$sql_seen = "CREATE TABLE {$table_seen} (
			day date NOT NULL,
			vhash char(32) NOT NULL,
			PRIMARY KEY  (day,vhash)
		) {$charset_collate};";

		dbDelta( $sql_redirects );
		dbDelta( $sql_stats );
		dbDelta( $sql_seen );
		dbDelta( $sql_404 );
		dbDelta( $sql_links );

		update_option( self::OPTION_DB_VERSION, VSA_SEO_DB_VERSION );
	}
}
