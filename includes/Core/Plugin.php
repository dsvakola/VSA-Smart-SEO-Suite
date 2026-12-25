<?php
/**
 * Main plugin orchestrator.
 *
 * @package VSA\SmartSeoSuite\Core
 */

namespace VSA\SmartSeoSuite\Core;

use VSA\SmartSeoSuite\Admin\AdminMenu;
use VSA\SmartSeoSuite\Admin\Assets;
use VSA\SmartSeoSuite\Database\Installer;
use VSA\SmartSeoSuite\Modules\Breadcrumbs\BreadcrumbsModule;
use VSA\SmartSeoSuite\Modules\ContentAi\ContentAiModule;
use VSA\SmartSeoSuite\Modules\ImageSeo\ImageSeoModule;
use VSA\SmartSeoSuite\Modules\InstantIndexing\InstantIndexingModule;
use VSA\SmartSeoSuite\Modules\LinkCounter\LinkCounterModule;
use VSA\SmartSeoSuite\Modules\Monitor404\Monitor404Module;
use VSA\SmartSeoSuite\Modules\Redirections\RedirectionsModule;
use VSA\SmartSeoSuite\Modules\RelatedPosts\RelatedPostsModule;
use VSA\SmartSeoSuite\Modules\Schema\SchemaModule;
use VSA\SmartSeoSuite\Modules\AutoAudit\AutoAuditModule;
use VSA\SmartSeoSuite\Modules\Statistics\StatisticsModule;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\SeoAnalyzerModule;
use VSA\SmartSeoSuite\Modules\Sitemap\SitemapModule;
use VSA\SmartSeoSuite\Modules\TitlesMeta\TitlesMetaModule;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Option that exists while a request runs the upgrade tasks. Its value is the start time.
	 */
	private const OPTION_UPGRADE_LOCK = 'vsa_seo_upgrade_lock';

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Registered module instances keyed by module ID.
	 *
	 * @var array<string, ModuleInterface>
	 */
	private $modules = array();

	/**
	 * Returns singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton pattern.
	 */
	private function __construct() {}

	/**
	 * Runs on plugin activation. The other sites of a network are set up by boot(), when they are first visited.
	 *
	 * @return void
	 */
	public static function activate() {
		Installer::install();
		Capabilities::maybe_register_defaults();
		Cron::schedule();
		self::reset_rewrite_rules();

		if ( ! get_option( 'vsa_seo_version' ) ) {
			add_option( AdminMenu::OPTION_WELCOME, '1', '', false );
		}

		// add_option() keeps settings that already exist.
		add_option( Settings::OPTION_MODULES, Settings::get_default_modules() );
		add_option( Settings::OPTION_GENERAL, Settings::get_default_general() );
		add_option( Settings::OPTION_TITLES, Settings::get_default_titles() );
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * @param bool $network_wide Whether the plugin is switched off for every site of a network.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ) {
		if ( ! $network_wide || ! is_multisite() ) {
			Cron::unschedule();
			self::reset_rewrite_rules();
			return;
		}
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			self::deactivate();
			restore_current_blog();
		}
	}

	/**
	 * Makes WordPress rebuild its rewrite rules on the next request, with or without those of this plugin.
	 *
	 * @return void
	 */
	public static function reset_rewrite_rules() {
		delete_option( SitemapModule::OPTION_REWRITE_VER );
		delete_option( InstantIndexingModule::OPTION_REWRITE_KEY );
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Runs one-time upgrade tasks when the plugin version changes.
	 *
	 * @return void
	 */
	private static function maybe_upgrade() {
		if ( VSA_SEO_VERSION === get_option( 'vsa_seo_version' ) || ! self::lock_upgrade() ) {
			return;
		}

		wp_cache_delete( 'alloptions', 'options' ); // Another request may have finished the work in the meantime.
		$stored = (string) get_option( 'vsa_seo_version', '' );
		if ( VSA_SEO_VERSION !== $stored ) {
			self::upgrade( $stored );
			update_option( 'vsa_seo_version', VSA_SEO_VERSION );
		}
		delete_option( self::OPTION_UPGRADE_LOCK );
	}

	/**
	 * Lets only one request run the upgrade: on a slow server, more visitors come before it is finished.
	 *
	 * @return bool Whether it is this request.
	 */
	private static function lock_upgrade() {
		global $wpdb;

		$now = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %d, 'no')", $wpdb->options, self::OPTION_UPGRADE_LOCK, $now ) ) ) {
			return true;
		}
		// A request that died never opens its lock, so another one may try again after five minutes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %d WHERE option_name = %s AND option_value < %d', $wpdb->options, $now, self::OPTION_UPGRADE_LOCK, $now - 5 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Brings the data of an earlier version up to date.
	 *
	 * @param string $stored Earlier version, or an empty string for a new installation.
	 * @return void
	 */
	private static function upgrade( $stored ) {
		global $wpdb;

		if ( '' !== $stored && version_compare( $stored, '1.1.0', '<' ) ) {
			// Authors no longer get Content AI access by default (it spends the site owner's API key).
			$author = get_role( 'author' );
			if ( $author && $author->has_cap( 'vsa_seo_use_ai' ) ) {
				$author->remove_cap( 'vsa_seo_use_ai' );
			}
		}

		if ( '' !== $stored && version_compare( $stored, '1.2.0', '<' ) ) {
			self::repair_stripped_variables();
		}

		if ( '' !== $stored && version_compare( $stored, '1.3.2', '<' ) ) {
			self::remove_search_console_data();
		}

		if ( '' !== $stored && version_compare( $stored, '1.7.0', '<' ) ) {
			update_option( 'vsa_seo_wizard_completed', true ); // A site that is already set up needs no welcome.
			self::remove_empty_post_fields();
			if ( trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' ) ) {
				delete_option( LinkCounterModule::OPTION_REINDEXED ); // Links such as /about/ were stored with a wrong address.
			}
		}

		if ( version_compare( $stored, '1.7.0', '<' ) ) {
			// These settings are read on every page, so WordPress shall load them together with its own.
			foreach ( array( 'vsa_seo_related', 'vsa_seo_stats_settings' ) as $option ) {
				add_option( $option, array() );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $wpdb->options, array( 'autoload' => 'yes' ), array( 'option_name' => $option ) );
			}
			wp_cache_delete( 'alloptions', 'options' );
		}

		if ( version_compare( $stored, '1.7.1', '<' ) ) {
			// Addresses that only bots and browsers ask for are no longer listed.
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					'DELETE FROM %i WHERE url REGEXP %s',
					$wpdb->prefix . 'vsa_seo_404_logs',
					'^/([.]well-known/|[.]env|[.]git|apple-touch-icon|favicon|webshell|wp-config|wp-login|xmlrpc[.]php|(alfa|b374k|c99|eval-stdin|r57|shell|wso)[.]php$|prize/[0-9]+/?$)'
				)
			);
		}

		self::reset_rewrite_rules();
		Settings::get_integrations(); // Triggers the one-time credential storage migration.
	}

	/**
	 * Deletes the empty fields that earlier versions stored with every post, so that a post follows the settings
	 * of its post type again.
	 *
	 * @return void
	 */
	private static function remove_empty_post_fields() {
		global $wpdb;

		$empty  = array(
			'',
			'0', // No score yet.
			'{"primary":"","secondary":[]}',
			'{"og_title":"","og_description":"","og_image":"","twitter_title":"","twitter_description":"","twitter_image":"","twitter_card_type":"summary_large_image","twitter_use_fb":true}',
			'{"max_snippet_enabled":true,"max_snippet_val":-1,"max_video_preview_enabled":true,"max_video_preview_val":-1,"max_image_preview_enabled":true,"max_image_preview_val":"large"}',
			'{"enabled":false,"destination_url":"","status_code":301}',
		);
		$titles = get_option( Settings::OPTION_TITLES ); // Not get_titles(): it is too early for translated defaults.
		if ( empty( $titles['post_noindex'] ) && empty( $titles['page_noindex'] ) ) {
			// With "No index" for a whole post type, this value may be a deliberate exception.
			$empty[] = '{"index":true,"noindex":false,"nofollow":false,"noarchive":false,"noimageindex":false,"nosnippet":false}';
		}
		$keys   = PostMeta::get_keys();
		$in_key = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		$in_val = implode( ', ', array_fill( 0, count( $empty ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Both lists hold placeholders only, one for each entry of the array.
		if ( $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE meta_key IN ($in_key) AND meta_value IN ($in_val)", array_merge( array( $wpdb->postmeta ), $keys, $empty ) ) ) ) {
			wp_cache_flush();
		}
		delete_transient( 'vsa_seo_active_pattern_redirects' );
		delete_transient( 'vsa_seo_active_exact_redirects' );
	}

	/**
	 * Deletes everything left behind by the removed Search Console feature.
	 *
	 * @return void
	 */
	private static function remove_search_console_data() {
		foreach ( array( 'vsa_seo_integrations', 'vsa_seo_secrets' ) as $option ) {
			$data = get_option( $option );
			if ( is_array( $data ) ) {
				foreach ( array_keys( $data ) as $key ) {
					if ( 0 === strpos( (string) $key, 'gsc_' ) ) {
						unset( $data[ $key ] );
					}
				}
				update_option( $option, $data );
			}
		}
		$modules = get_option( 'vsa_seo_modules' );
		if ( is_array( $modules ) && isset( $modules['search_console'] ) ) {
			unset( $modules['search_console'] );
			update_option( 'vsa_seo_modules', $modules );
		}
		foreach ( array( '', '_7', '_28', '_90' ) as $suffix ) {
			delete_transient( 'vsa_seo_gsc_report' . $suffix );
		}
	}

	/**
	 * Restores %category% / %date% variables that older versions saved as "tegory%" / "te%".
	 *
	 * @return void
	 */
	private static function repair_stripped_variables() {
		$fix    = static function ( $value ) {
			if ( ! is_string( $value ) ) {
				return $value;
			}
			$value = preg_replace( '/(?<![%\w])tegory%/u', '%category%', $value );
			return preg_replace( '/(?<![%\w])te%/u', '%date%', (string) $value );
		};
		$titles = get_option( 'vsa_seo_titles' );
		if ( is_array( $titles ) ) {
			update_option( 'vsa_seo_titles', array_map( $fix, $titles ) );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_vsa_seo_title','_vsa_seo_description') AND meta_value LIKE '%tegory%'" );
		foreach ( (array) $rows as $row ) {
			$new = $fix( $row->meta_value );
			if ( $new !== $row->meta_value ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One-time update by primary key.
				$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $new ), array( 'meta_id' => $row->meta_id ) );
			}
		}
	}

	/**
	 * Boots core services, admin UI, REST API, and enabled modules.
	 *
	 * @return void
	 */
	public function boot() {
		Installer::init();
		self::maybe_upgrade();
		Cron::init();
		Capabilities::maybe_register_defaults();

		if ( is_admin() ) {
			AdminMenu::init();
			Assets::init();
		}

		add_action( 'rest_api_init', array( RestApi::class, 'register_routes' ) );

		Verification::init();

		$this->register_module( new TitlesMetaModule() );
		$this->register_module( new SeoAnalyzerModule() );
		$this->register_module( new SchemaModule() );
		$this->register_module( new BreadcrumbsModule() );
		$this->register_module( new RelatedPostsModule() );
		$this->register_module( new StatisticsModule() );
		$this->register_module( new AutoAuditModule() );
		$this->register_module( new SitemapModule() );
		$this->register_module( new InstantIndexingModule() );
		$this->register_module( new ImageSeoModule() );
		$this->register_module( new RedirectionsModule() );
		$this->register_module( new Monitor404Module() );
		$this->register_module( new LinkCounterModule() );
		$this->register_module( new ContentAiModule() );

		$this->boot_modules();
	}

	/**
	 * Instantiates and boots enabled modules.
	 *
	 * @return void
	 */
	private function boot_modules() {
		$enabled = Settings::get_modules();

		foreach ( $this->modules as $module_id => $module ) {
			if ( ! empty( $enabled[ $module_id ] ) ) {
				$module->boot();
			}
		}
	}

	/**
	 * Registers a concrete module implementation.
	 *
	 * @param ModuleInterface $module Module instance.
	 * @return void
	 */
	public function register_module( ModuleInterface $module ) {
		$this->modules[ $module->get_id() ] = $module;
	}
}
