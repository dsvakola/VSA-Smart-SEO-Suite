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
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\SeoAnalyzerModule;
use VSA\SmartSeoSuite\Modules\Sitemap\SitemapModule;
use VSA\SmartSeoSuite\Modules\TitlesMeta\TitlesMetaModule;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
final class Plugin {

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
	 * Runs on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		Installer::install();
		Capabilities::register_defaults();
		Cron::schedule();

		if ( false === get_option( Settings::OPTION_MODULES ) ) {
			update_option( Settings::OPTION_MODULES, Settings::get_default_modules() );
		}
		if ( false === get_option( Settings::OPTION_GENERAL ) ) {
			update_option( Settings::OPTION_GENERAL, Settings::get_default_general() );
		}
		if ( false === get_option( Settings::OPTION_TITLES ) ) {
			update_option( Settings::OPTION_TITLES, Settings::get_default_titles() );
		}
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Cron::unschedule();
	}

	/**
	 * Runs one-time upgrade tasks when the plugin version changes.
	 *
	 * @return void
	 */
	private static function maybe_upgrade() {
		$stored = (string) get_option( 'vsa_seo_version', '' );
		if ( VSA_SEO_VERSION === $stored ) {
			return;
		}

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

		// Remove 404 log entries that are never real broken links (browser/crawler probes).
		global $wpdb;
		foreach ( array( '/.well-known/', '/wp-login', '/xmlrpc.php', '/favicon', '/apple-touch-icon', '/.env', '/.git' ) as $probe ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE url LIKE %s', $wpdb->prefix . 'vsa_seo_404_logs', $wpdb->esc_like( $probe ) . '%' ) );
		}

		// Rebuild rewrite rules and re-index internal links once after an update.
		delete_option( SitemapModule::OPTION_REWRITE_VER );
		delete_option( InstantIndexingModule::OPTION_REWRITE_KEY );
		delete_option( 'vsa_seo_links_reindexed' );
		Settings::get_integrations(); // Triggers the one-time credential storage migration.

		update_option( 'vsa_seo_version', VSA_SEO_VERSION );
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
		Installer::maybe_install();
		self::maybe_upgrade();
		Cron::init();

		$admin_role = get_role( 'administrator' );
		if ( $admin_role && ! $admin_role->has_cap( 'vsa_seo_manage_options' ) ) {
			Capabilities::register_defaults();
		}

		if ( is_admin() ) {
			AdminMenu::init();
			Assets::init();
		}

		add_action( 'rest_api_init', array( RestApi::class, 'register_routes' ) );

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
