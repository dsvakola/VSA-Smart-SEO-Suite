<?php
/**
 * Image SEO Module (non-destructive runtime alt & title attribute fallback).
 *
 * @package VSA\SmartSeoSuite\Modules\ImageSeo
 */

namespace VSA\SmartSeoSuite\Modules\ImageSeo;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;

defined( 'ABSPATH' ) || exit;

/**
 * Class ImageSeoModule
 */
final class ImageSeoModule implements ModuleInterface {

	/**
	 * Post whose thumbnail is being built.
	 *
	 * @var \WP_Post|null
	 */
	private $thumbnail_post = null;

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'image_seo';
	}

	/**
	 * Boots frontend image attribute fallback filters.
	 *
	 * @return void
	 */
	public function boot() {
		if ( is_admin() ) {
			return;
		}
		add_action( 'begin_fetch_post_thumbnail_html', array( $this, 'start_thumbnail' ) );
		add_action( 'end_fetch_post_thumbnail_html', array( $this, 'end_thumbnail' ) );
		add_filter( 'wp_get_attachment_image_attributes', array( $this, 'filter_attachment_attributes' ), 20, 2 );
		add_filter( 'the_content', array( $this, 'filter_content_images' ), 20 );
	}

	/**
	 * Supplies fallback alt and title attributes on wp_get_attachment_image() calls.
	 *
	 * @param array<string, string> $attr       Image attributes.
	 * @param \WP_Post              $attachment Attachment post.
	 * @return array<string, string>
	 */
	public function filter_attachment_attributes( array $attr, $attachment ) {
		$general = Settings::get_general();
		if ( empty( $general['image_auto_alt'] ) && empty( $general['image_auto_title'] ) ) {
			return $attr;
		}

		$ctx = array(
			'post'     => $this->described_post(),
			'filename' => $attachment instanceof \WP_Post ? Variables::file_label( (string) get_attached_file( $attachment->ID ) ) : '',
		);

		if ( ! empty( $general['image_auto_alt'] ) && empty( $attr['alt'] ) ) {
			$alt = $this->clean_generated( Variables::replace( (string) $general['image_alt_template'], $ctx ) );
			if ( '' !== $alt ) {
				$attr['alt'] = $alt;
			}
		}

		if ( ! empty( $general['image_auto_title'] ) && empty( $attr['title'] ) ) {
			$img_title = $this->clean_generated( Variables::replace( (string) $general['image_title_template'], $ctx ) );
			if ( '' !== $img_title ) {
				$attr['title'] = $img_title;
			}
		}

		return $attr;
	}

	/**
	 * Supplies fallback alt and title attributes on inline content images.
	 *
	 * @param string $content Post content HTML.
	 * @return string
	 */
	public function filter_content_images( $content ) {
		if ( '' === $content || false === strpos( $content, '<img' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $content;
		}

		$general = Settings::get_general();
		if ( empty( $general['image_auto_alt'] ) && empty( $general['image_auto_title'] ) ) {
			return $content;
		}

		$post = get_post();
		$tags = new \WP_HTML_Tag_Processor( $content );

		while ( $tags->next_tag( 'img' ) ) {
			$ctx = array(
				'post'     => $post instanceof \WP_Post ? $post : null,
				'filename' => Variables::file_label( (string) $tags->get_attribute( 'src' ) ),
			);

			if ( ! empty( $general['image_auto_alt'] ) ) {
				$cur_alt = $tags->get_attribute( 'alt' );
				// An explicit alt="" marks a decorative image (WCAG); only add alt text when the attribute is missing.
				$override_empty = (bool) apply_filters( 'vsa_seo_image_alt_override_empty', false );
				if ( null === $cur_alt || ( $override_empty && '' === trim( (string) $cur_alt ) ) ) {
					$fallback_alt = $this->clean_generated( Variables::replace( (string) $general['image_alt_template'], $ctx ) );
					if ( '' !== $fallback_alt ) {
						$tags->set_attribute( 'alt', $fallback_alt );
					}
				}
			}

			if ( ! empty( $general['image_auto_title'] ) ) {
				$cur_title = $tags->get_attribute( 'title' );
				if ( null === $cur_title || '' === trim( (string) $cur_title ) ) {
					$fallback_title = $this->clean_generated( Variables::replace( (string) $general['image_title_template'], $ctx ) );
					if ( '' !== $fallback_title ) {
						$tags->set_attribute( 'title', $fallback_title );
					}
				}
			}
		}

		return $tags->get_updated_html();
	}

	/**
	 * Returns the post that an image outside the text belongs to: its thumbnail, a gallery in the loop, or the page.
	 *
	 * @return \WP_Post|null
	 */
	private function described_post() {
		if ( $this->thumbnail_post instanceof \WP_Post ) {
			return $this->thumbnail_post;
		}
		$post = null;
		if ( in_the_loop() ) {
			$post = get_post();
		} elseif ( is_singular() ) {
			$post = get_queried_object();
		}
		return $post instanceof \WP_Post ? $post : null;
	}

	/**
	 * Remembers whose thumbnail is being built. It describes that post, also in a list on another page.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function start_thumbnail( $post_id ) {
		$this->thumbnail_post = get_post( $post_id );
	}

	/**
	 * Forgets the post of the thumbnail.
	 *
	 * @return void
	 */
	public function end_thumbnail() {
		$this->thumbnail_post = null;
	}

	/**
	 * Trims dangling separators left behind when a template variable is empty.
	 *
	 * @param string $text Generated text.
	 * @return string
	 */
	private function clean_generated( $text ) {
		$text = trim( (string) $text );
		$out  = preg_replace( '/^[\s\-\x{2013}\x{2014}|\x{00B7}\x{2022}\x{203A}\x{00BB}:,]+|[\s\-\x{2013}\x{2014}|\x{00B7}\x{2022}\x{203A}\x{00BB}:,]+$/u', '', $text );
		return null === $out ? $text : trim( $out );
	}
}
