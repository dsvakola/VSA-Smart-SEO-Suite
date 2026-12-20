<?php
/**
 * Internal & External Link Counter Module.
 *
 * @package VSA\SmartSeoSuite\Modules\LinkCounter
 */

namespace VSA\SmartSeoSuite\Modules\LinkCounter;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Database\LinkRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class LinkCounterModule
 */
final class LinkCounterModule implements ModuleInterface {

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'link_counter';
	}

	/**
	 * Returns module display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Internal Link Counter & Suggestions', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Tracks incoming and outgoing links per post and recommends relevant internal links inside the editor.', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns category key.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'on_page';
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
	 * Boots post save link indexing.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'save_post', array( $this, 'index_post_links' ), 20, 2 );
		add_action( 'before_delete_post', array( LinkRepository::class, 'delete_post_links' ) );
		add_action( 'vsa_seo_links_reindex', array( __CLASS__, 'reindex_batch' ) );

		// One-time background re-scan so existing content gets link counts without re-saving every post.
		if ( ! get_option( 'vsa_seo_links_reindexed' ) && ! wp_next_scheduled( 'vsa_seo_links_reindex' ) ) {
			wp_schedule_single_event( time() + 60, 'vsa_seo_links_reindex' );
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
		if ( ! $post instanceof \WP_Post || 'attachment' === $post->post_type ) {
			return;
		}
		$pt_obj = get_post_type_object( $post->post_type );
		if ( ! $pt_obj || empty( $pt_obj->public ) ) {
			return;
		}

		$links = self::extract_links_from_html( (string) $post->post_content );
		LinkRepository::replace_post_links( $post_id, $links );
	}

	/**
	 * Extracts structured link entries from HTML content.
	 *
	 * @param string $html Post HTML content.
	 * @return array<int, array<string, mixed>>
	 */
	/**
	 * Re-indexes links for one batch of published posts, then reschedules itself until done.
	 *
	 * @return void
	 */
	public static function reindex_batch() {
		$offset = (int) get_option( 'vsa_seo_links_reindex_offset', 0 );
		$types  = array_values( array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) ) );
		$ids    = get_posts(
			array(
				'post_type'              => $types,
				'post_status'            => 'publish',
				'posts_per_page'         => 50,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post instanceof \WP_Post ) {
				LinkRepository::replace_post_links( $id, self::extract_links_from_html( (string) $post->post_content ) );
			}
		}

		if ( count( $ids ) < 50 ) {
			delete_option( 'vsa_seo_links_reindex_offset' );
			update_option( 'vsa_seo_links_reindexed', '1', false );
			return;
		}

		update_option( 'vsa_seo_links_reindex_offset', $offset + 50, false );
		wp_schedule_single_event( time() + 30, 'vsa_seo_links_reindex' );
	}

	/**
	 * Extracts links (URL, type, attributes) from post HTML.
	 *
	 * @param string $html Post HTML.
	 * @return array<int, array<string, mixed>>
	 */
	public static function extract_links_from_html( $html ) {
		if ( '' === $html || false === stripos( $html, '<a' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return array();
		}

		$site_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$site_host = preg_replace( '/^www\./', '', $site_host );
		$tags      = new \WP_HTML_Tag_Processor( $html );
		$links     = array();

		while ( $tags->next_tag( 'a' ) ) {
			$href = trim( (string) $tags->get_attribute( 'href' ) );
			if ( '' === $href || 0 === strpos( $href, '#' ) || 0 === stripos( $href, 'javascript:' ) || 0 === stripos( $href, 'mailto:' ) || 0 === stripos( $href, 'tel:' ) ) {
				continue;
			}

			$rel      = strtolower( (string) $tags->get_attribute( 'rel' ) );
			$nofollow = false !== strpos( $rel, 'nofollow' );

			if ( 0 === strpos( $href, '//' ) ) {
				// Protocol-relative URL: compare its host with the site host.
				$abs_url     = set_url_scheme( $href, (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) );
				$link_host   = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $abs_url, PHP_URL_HOST ) ) );
				$is_internal = '' !== $link_host && $link_host === $site_host;
			} elseif ( 0 === strpos( $href, '/' ) ) {
				$abs_url     = home_url( $href );
				$is_internal = true;
			} elseif ( ! preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $href ) ) {
				// Relative link without a leading slash (e.g. "contact/"): resolve against the site root.
				$abs_url     = home_url( '/' . ltrim( $href, '/' ) );
				$is_internal = true;
			} else {
				$abs_url     = $href;
				$link_host   = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
				$link_host   = preg_replace( '/^www\./', '', $link_host );
				$is_internal = ( '' !== $link_host && $link_host === $site_host );
			}

			$target_id = $is_internal ? url_to_postid( $abs_url ) : 0;

			$links[] = array(
				'target_post_id' => (int) $target_id,
				'target_url'     => $abs_url,
				'link_type'      => $is_internal ? 'internal' : 'external',
				'is_nofollow'    => $nofollow,
			);
		}

		return $links;
	}
}
