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
	 * Sitemaps that are not about one post type or taxonomy.
	 */
	private const SPECIAL = array( 'index', 'image', 'news', 'video' );

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'sitemap';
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
		add_action( 'transition_post_status', array( __CLASS__, 'on_status_change' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'on_post_deleted' ), 10, 2 );
		foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_term_change' ), 10, 3 );
		}
		foreach ( array( Settings::OPTION_TITLES, Settings::OPTION_GENERAL, 'home', 'show_on_front', 'page_on_front', 'page_for_posts' ) as $option ) {
			add_action( 'update_option_' . $option, array( __CLASS__, 'clear_cache_later' ) );
		}
		add_action( 'permalink_structure_changed', array( __CLASS__, 'clear_cache_later' ) );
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
		$sitemap_line = 'Sitemap: ' . self::get_url();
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
			wp_safe_redirect( self::get_url(), 301 );
			exit;
		}

		$is_xsl = get_query_var( 'vsa_seo_sitemap_xsl' );
		if ( $is_xsl ) {
			SitemapRenderer::output_xsl();
			exit;
		}

		$slug = sanitize_key( (string) get_query_var( 'vsa_seo_sitemap' ) );
		if ( '' === $slug ) {
			return;
		}

		$page = max( 1, absint( get_query_var( 'vsa_seo_sitemap_page' ) ) );
		if ( SitemapRenderer::output_xml( $slug, $page ) ) {
			exit;
		}

		// There is no such sitemap: let WordPress render its normal 404 page.
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Returns the address of a sitemap, also for a site with plain permalinks.
	 *
	 * @param string $slug Slug of the sitemap, e.g. "index" or "post".
	 * @param int    $page Page number.
	 * @return string
	 */
	public static function get_url( $slug = 'index', $page = 1 ) {
		global $wp_rewrite;
		if ( $wp_rewrite->using_permalinks() ) {
			return home_url( 'index' === $slug ? '/sitemap_index.xml' : '/' . $slug . '-sitemap' . ( $page > 1 ? (string) $page : '' ) . '.xml' );
		}
		return home_url( '/?vsa_seo_sitemap=' . $slug . ( $page > 1 ? '&vsa_seo_sitemap_page=' . $page : '' ) );
	}

	/**
	 * Invalidates every cached sitemap.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		// Bumping a version stamp works with external object caches too.
		update_option( self::OPTION_CACHE_VER, (string) microtime( true ), true );
	}

	/**
	 * Invalidates the cache once, at the end of the request: a bulk edit changes many posts, and the SEO
	 * fields of a post are saved after the post itself.
	 *
	 * @return void
	 */
	public static function clear_cache_later() {
		add_action( 'shutdown', array( __CLASS__, 'clear_cache' ) );
	}

	/**
	 * Clears the cache when a post that visitors can see is published, changed or taken offline.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 * @return void
	 */
	public static function on_status_change( $new_status, $old_status, $post ) {
		if ( ( 'publish' === $new_status || 'publish' === $old_status ) && is_post_type_viewable( $post->post_type ) ) {
			self::clear_cache_later();
		}
	}

	/**
	 * Clears the cache when a published post is deleted without going through the trash.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public static function on_post_deleted( $post_id, $post ) {
		self::on_status_change( 'deleted', $post->post_status, $post );
	}

	/**
	 * Clears the cache when a term of a public taxonomy changes.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public static function on_term_change( $term_id, $tt_id, $taxonomy ) {
		if ( is_taxonomy_viewable( $taxonomy ) ) {
			self::clear_cache_later();
		}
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
	 * Returns the post types listed in sitemaps: those that WordPress would list in its own sitemaps, so that
	 * plugins can leave out their internal ones.
	 *
	 * @return array<int, string>
	 */
	public static function get_public_post_types() {
		return array_keys( ( new \WP_Sitemaps_Posts() )->get_object_subtypes() );
	}

	/**
	 * Returns the taxonomies listed in sitemaps.
	 *
	 * @return array<int, string>
	 */
	private static function get_public_taxonomies() {
		$titles = Settings::get_titles();
		$hidden = array( 'post_format' );
		if ( ! empty( $titles['category_noindex'] ) ) {
			$hidden[] = 'category';
		}
		if ( ! empty( $titles['tag_noindex'] ) ) {
			$hidden[] = 'post_tag';
		}
		return array_diff( array_keys( ( new \WP_Sitemaps_Taxonomies() )->get_object_subtypes() ), $hidden );
	}

	/**
	 * Returns the sitemaps of post types and taxonomies by their slug, which is the first part of the file
	 * name. A post type named "video" must not take the place of the video sitemap.
	 *
	 * @return array<string, array{0: string, 1: string}> Kind ("post_type" or "taxonomy") and name.
	 */
	public static function get_sources() {
		$sources = array();
		foreach ( self::get_public_post_types() as $name ) {
			$sources[ in_array( $name, self::SPECIAL, true ) ? $name . '-posts' : $name ] = array( 'post_type', $name );
		}
		foreach ( self::get_public_taxonomies() as $name ) {
			$is_taken = isset( $sources[ $name ] ) || in_array( $name, self::SPECIAL, true );

			$sources[ $is_taken ? $name . '-terms' : $name ] = array( 'taxonomy', $name );
		}
		return $sources;
	}
}
