<?php
/**
 * Internal & External Link Counter Module.
 *
 * @package VSA\SmartSeoSuite\Modules\LinkCounter
 */

namespace VSA\SmartSeoSuite\Modules\LinkCounter;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Database\LinkRepository;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Class LinkCounterModule
 */
final class LinkCounterModule implements ModuleInterface {

	/**
	 * Cron hook that scans the links of existing posts.
	 */
	public const HOOK_REINDEX = 'vsa_seo_links_reindex';

	/**
	 * Option that is set once every existing post was scanned.
	 */
	public const OPTION_REINDEXED = 'vsa_seo_links_reindexed';

	/**
	 * Posts scanned per cron run.
	 */
	private const BATCH_SIZE = 25;

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'link_counter';
	}

	/**
	 * Boots post save link indexing.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'save_post', array( $this, 'index_post_links' ), 20, 2 );
		add_action( 'before_delete_post', array( LinkRepository::class, 'delete_post_links' ) );
		add_action( self::HOOK_REINDEX, array( __CLASS__, 'reindex_batch' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule_reindex' ) );
	}

	/**
	 * Starts the one-time background scan, so existing posts get link counts without being saved again.
	 *
	 * @return void
	 */
	public static function schedule_reindex() {
		if ( ! get_option( self::OPTION_REINDEXED ) && ! wp_next_scheduled( self::HOOK_REINDEX ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK_REINDEX );
		}
	}

	/**
	 * Parses and stores outgoing internal and external links whenever a post is saved.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function index_post_links( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( $post instanceof \WP_Post && PostMeta::is_supported( $post->post_type ) ) {
			self::index_post( $post );
		}
	}

	/**
	 * Stores the links of one post.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	private static function index_post( \WP_Post $post ) {
		LinkRepository::replace_post_links( $post->ID, self::extract_links_from_html( (string) $post->post_content, (string) get_permalink( $post ) ) );
	}

	/**
	 * Re-indexes links for one batch of published posts, then reschedules itself until done.
	 *
	 * @return void
	 */
	public static function reindex_batch() {
		$offset = (int) get_option( 'vsa_seo_links_reindex_offset', 0 );
		$posts  = get_posts(
			array(
				'post_type'              => PostMeta::get_post_types(),
				'post_status'            => 'publish',
				'posts_per_page'         => self::BATCH_SIZE,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);

		array_map( array( __CLASS__, 'index_post' ), $posts );

		if ( count( $posts ) < self::BATCH_SIZE ) {
			delete_option( 'vsa_seo_links_reindex_offset' );
			update_option( self::OPTION_REINDEXED, '1', false );
			return;
		}

		update_option( 'vsa_seo_links_reindex_offset', $offset + self::BATCH_SIZE, false );
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK_REINDEX );
	}

	/**
	 * Extracts links (URL, type, attributes) from post HTML.
	 *
	 * @param string $html Post HTML.
	 * @param string $base Address of the post, for links without a domain.
	 * @return array<int, array<string, mixed>>
	 */
	public static function extract_links_from_html( $html, $base ) {
		if ( false === stripos( $html, '<a' ) ) {
			return array();
		}

		$site_host = self::get_host( home_url( '/' ) );
		$tags      = new \WP_HTML_Tag_Processor( $html );
		$links     = array();
		$targets   = array();

		while ( $tags->next_tag( 'a' ) ) {
			$href = trim( (string) $tags->get_attribute( 'href' ) );
			// Skips e-mail addresses, phone numbers, scripts and places on the same page.
			if ( '' === $href || '#' === $href[0] || preg_match( '/^(?!https?:)[a-z][a-z0-9+.\-]*:/i', $href ) ) {
				continue;
			}
			$url  = \WP_Http::make_absolute_url( $href, $base );
			$host = self::get_host( $url );
			if ( '' === $host ) {
				continue;
			}

			$is_internal = $host === $site_host;
			if ( $is_internal && ! isset( $targets[ $url ] ) ) {
				$targets[ $url ] = url_to_postid( $url );
			}

			$links[] = array(
				'target_post_id' => $is_internal ? $targets[ $url ] : 0,
				'target_url'     => $url,
				'link_type'      => $is_internal ? 'internal' : 'external',
				'is_nofollow'    => false !== stripos( (string) $tags->get_attribute( 'rel' ), 'nofollow' ),
			);
		}

		return $links;
	}

	/**
	 * Returns the host of an address without "www.".
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function get_host( $url ) {
		return (string) preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
	}
}
