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
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'image_seo';
	}

	/**
	 * Returns module display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Image SEO', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Non-destructive dynamic fallback templates for missing image alt and title attributes.', 'vsa-smart-seo-suite' );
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
	 * Boots frontend image attribute fallback filters.
	 *
	 * @return void
	 */
	public function boot() {
		if ( is_admin() ) {
			return;
		}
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

		$post     = is_singular() ? get_queried_object() : null;
		$filename = $attachment instanceof \WP_Post ? $this->clean_filename( get_attached_file( $attachment->ID ) ) : '';
		$ctx      = array(
			'post'     => $post instanceof \WP_Post ? $post : null,
			'filename' => $filename,
		);

		if ( ! empty( $general['image_auto_alt'] ) && empty( $attr['alt'] ) ) {
			$attr['alt'] = Variables::replace( (string) $general['image_alt_template'], $ctx );
		}

		if ( ! empty( $general['image_auto_title'] ) && empty( $attr['title'] ) ) {
			$attr['title'] = Variables::replace( (string) $general['image_title_template'], $ctx );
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

		$post = is_singular() ? get_queried_object() : get_post();
		$tags = new \WP_HTML_Tag_Processor( $content );

		while ( $tags->next_tag( 'img' ) ) {
			$src      = (string) $tags->get_attribute( 'src' );
			$filename = $this->clean_filename( $src );
			$ctx      = array(
				'post'     => $post instanceof \WP_Post ? $post : null,
				'filename' => $filename,
			);

			if ( ! empty( $general['image_auto_alt'] ) ) {
				$cur_alt = $tags->get_attribute( 'alt' );
				if ( null === $cur_alt || '' === trim( (string) $cur_alt ) ) {
					$fallback_alt = Variables::replace( (string) $general['image_alt_template'], $ctx );
					if ( '' !== $fallback_alt ) {
						$tags->set_attribute( 'alt', $fallback_alt );
					}
				}
			}

			if ( ! empty( $general['image_auto_title'] ) ) {
				$cur_title = $tags->get_attribute( 'title' );
				if ( null === $cur_title || '' === trim( (string) $cur_title ) ) {
					$fallback_title = Variables::replace( (string) $general['image_title_template'], $ctx );
					if ( '' !== $fallback_title ) {
						$tags->set_attribute( 'title', $fallback_title );
					}
				}
			}
		}

		return $tags->get_updated_html();
	}

	/**
	 * Extracts a readable label from an image path or URL.
	 *
	 * @param string|false $path File path or URL.
	 * @return string
	 */
	private function clean_filename( $path ) {
		if ( ! $path ) {
			return '';
		}
		$parsed_path = wp_parse_url( (string) $path, PHP_URL_PATH );
		$base        = pathinfo( $parsed_path ? $parsed_path : (string) $path, PATHINFO_FILENAME );
		return trim( str_replace( array( '-', '_' ), ' ', $base ) );
	}
}
