<?php
/**
 * XML Sitemaps Module (Posts, Pages, CPTs, Taxonomies, Images, News, Video + XSL).
 *
 * @package VSA\SmartSeoSuite\Modules\Sitemap
 */

namespace VSA\SmartSeoSuite\Modules\Sitemap;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Modules\Redirections\RedirectionsModule;

defined( 'ABSPATH' ) || exit;

/**
 * Class SitemapModule
 */
final class SitemapModule implements ModuleInterface {

	/**
	 * Option tracking rewrite rule registration for sitemaps.
	 */
	public const OPTION_REWRITE_VER = 'vsa_seo_sitemap_rewrite_ver';
	public const OPTION_CACHE_VER   = 'vsa_seo_sitemap_cache_ver';

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'sitemap';
	}

	/**
	 * Returns module display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'XML Sitemaps', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'XSL-styled XML sitemaps for posts, pages, custom post types, taxonomies, images, news, and video.', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns category key.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'technical';
	}

	/**
	 * Enabled by default.
	 *
	 * @return bool
	 */
	public function is_default_enabled() {
		return true;
	}

	/**
	 * Boots sitemap rewrite rules, robots.txt integration, and cache invalidation.
	 *
	 * @return void
	 */
	public function boot() {
		add_filter( 'wp_sitemaps_enabled', '__return_false' );
		add_action( 'init', array( __CLASS__, 'register_rewrites' ), 10 );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_request' ), 0 );
		add_filter( 'robots_txt', array( __CLASS__, 'filter_robots_txt' ), 10, 2 );

		// Cache invalidation on content changes.
		add_action( 'save_post', array( __CLASS__, 'clear_cache_on_save' ), 10, 2 );
		add_action( 'delete_post', array( __CLASS__, 'clear_cache' ) );
		add_action( 'created_term', array( __CLASS__, 'clear_cache' ) );
		add_action( 'edited_term', array( __CLASS__, 'clear_cache' ) );
		add_action( 'delete_term', array( __CLASS__, 'clear_cache' ) );
		add_action( 'update_option_' . Settings::OPTION_TITLES, array( __CLASS__, 'clear_cache' ) );
	}

	/**
	 * Registers rewrite rules for sitemap index, sub-sitemaps, and XSL stylesheet.
	 *
	 * @return void
	 */
	public static function register_rewrites() {
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?vsa_seo_sitemap=index', 'top' );
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?vsa_seo_sitemap=index', 'top' );
		add_rewrite_rule( '^vsa-sitemap\.xsl$', 'index.php?vsa_seo_sitemap_xsl=1', 'top' );
		add_rewrite_rule( '^([a-z0-9_-]+)-sitemap([0-9]+)?\.xml$', 'index.php?vsa_seo_sitemap=$matches[1]&vsa_seo_sitemap_page=$matches[2]', 'top' );

		if ( VSA_SEO_VERSION !== get_option( self::OPTION_REWRITE_VER ) ) {
			flush_rewrite_rules( false );
			update_option( self::OPTION_REWRITE_VER, VSA_SEO_VERSION );
		}
	}

	/**
	 * Registers custom query variables.
	 *
	 * @param array<int, string> $vars Existing query vars.
	 * @return array<int, string>
	 */
	public static function register_query_vars( array $vars ) {
		$vars[] = 'vsa_seo_sitemap';
		$vars[] = 'vsa_seo_sitemap_page';
		$vars[] = 'vsa_seo_sitemap_xsl';
		return $vars;
	}

	/**
	 * Appends sitemap index URL to WordPress virtual robots.txt.
	 *
	 * @param string $output Existing robots.txt output.
	 * @param bool   $is_public Whether site is public.
	 * @return string
	 */
	public static function filter_robots_txt( $output, $is_public ) {
		if ( ! $is_public ) {
			return $output;
		}
		$sitemap_line = 'Sitemap: ' . home_url( '/sitemap_index.xml' );
		if ( false === strpos( $output, $sitemap_line ) ) {
			$output = trim( $output ) . "\n\n" . $sitemap_line . "\n";
		}
		return $output;
	}

	/**
	 * Serves XML sitemap or XSL stylesheet when matched.
	 *
	 * @return void
	 */
	public static function handle_request() {
		// Core's wp-sitemap.xml is disabled; send visitors and crawlers to the VSA sitemap index.
		$req = RedirectionsModule::get_relative_request_path();
		if ( '/wp-sitemap.xml' === strtok( $req, '?' ) ) {
			wp_safe_redirect( home_url( '/sitemap_index.xml' ), 301 );
			exit;
		}

		$is_xsl = get_query_var( 'vsa_seo_sitemap_xsl' );
		if ( $is_xsl ) {
			SitemapRenderer::output_xsl();
			exit;
		}

		$type = sanitize_key( (string) get_query_var( 'vsa_seo_sitemap' ) );
		if ( '' === $type ) {
			return;
		}

		$page = max( 1, absint( get_query_var( 'vsa_seo_sitemap_page' ) ) );
		if ( SitemapRenderer::output_xml( $type, $page ) ) {
			exit;
		}

		// Unknown sitemap type: let WordPress render its normal 404 page.
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Clears cached sitemap transients.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		// Bumping a version stamp invalidates every cached sitemap, and works with external object caches.
		update_option( self::OPTION_CACHE_VER, (string) microtime( true ), true );
	}

	/**
	 * Cache invalidation for save_post that ignores revisions and autosaves.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public static function clear_cache_on_save( $post_id, $post = null ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( $post instanceof \WP_Post && 'auto-draft' === $post->post_status ) {
			return;
		}
		self::clear_cache();
	}

	/**
	 * Returns the current cache version stamp.
	 *
	 * @return string
	 */
	public static function cache_version() {
		return (string) get_option( self::OPTION_CACHE_VER, '0' );
	}

	/**
	 * Returns public post types eligible for sitemaps.
	 *
	 * @return array<int, string>
	 */
	public static function get_public_post_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		$titles = Settings::get_titles();
		if ( ! empty( $titles['post_noindex'] ) ) {
			unset( $types['post'] );
		}
		if ( ! empty( $titles['page_noindex'] ) ) {
			unset( $types['page'] );
		}
		return array_values( $types );
	}

	/**
	 * Returns public taxonomies eligible for sitemaps.
	 *
	 * @return array<int, string>
	 */
	public static function get_public_taxonomies() {
		$taxes = get_taxonomies( array( 'public' => true ), 'names' );
		unset( $taxes['post_format'] );

		$titles = Settings::get_titles();
		if ( ! empty( $titles['category_noindex'] ) ) {
			unset( $taxes['category'] );
		}
		if ( ! empty( $titles['tag_noindex'] ) ) {
			unset( $taxes['post_tag'] );
		}
		return array_values( $taxes );
	}
}
