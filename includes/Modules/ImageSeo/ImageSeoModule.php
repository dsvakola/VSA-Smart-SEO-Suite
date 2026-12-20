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
	 * Extracts a readable label from an image path or URL.
	 *
	 * @param string|false $path File path or URL.
	 * @return string
	 */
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

	/**
	 * Turns a file path into readable words.
	 *
	 * @param string|false $path File path.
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
