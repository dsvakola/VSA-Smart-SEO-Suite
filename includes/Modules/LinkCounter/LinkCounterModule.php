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

			if ( 0 === strpos( $href, '/' ) ) {
				$abs_url     = home_url( $href );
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
