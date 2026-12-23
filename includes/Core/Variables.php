<?php
/**
 * Dynamic SEO variable replacement engine.
 *
 * @package VSA\SmartSeoSuite\Core
 */

namespace VSA\SmartSeoSuite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Variables
 */
final class Variables {

	/**
	 * Returns supported variable reference list for UI tooltips.
	 *
	 * @return array<string, string>
	 */
	public static function get_supported_tags() {
		return array(
			'%title%'        => __( 'Current post, page, or archive title', 'vsa-smart-seo-suite' ),
			'%sep%'          => __( 'Configured title separator', 'vsa-smart-seo-suite' ),
			'%sitename%'     => __( 'Site title from WordPress General Settings', 'vsa-smart-seo-suite' ),
			'%sitedesc%'     => __( 'Site tagline from WordPress General Settings', 'vsa-smart-seo-suite' ),
			'%excerpt%'      => __( 'Post excerpt or auto-trimmed summary', 'vsa-smart-seo-suite' ),
			'%category%'     => __( 'Primary or current category name', 'vsa-smart-seo-suite' ),
			'%tag%'          => __( 'Current tag name', 'vsa-smart-seo-suite' ),
			'%author%'       => __( 'Post or archive author display name', 'vsa-smart-seo-suite' ),
			'%date%'         => __( 'Published date', 'vsa-smart-seo-suite' ),
			'%modified%'     => __( 'Last modified date', 'vsa-smart-seo-suite' ),
			'%page%'         => __( 'Pagination label when on page 2 or higher', 'vsa-smart-seo-suite' ),
			'%searchphrase%' => __( 'Current search query', 'vsa-smart-seo-suite' ),
			'%currentyear%'  => __( 'Current 4-digit year', 'vsa-smart-seo-suite' ),
			'%filename%'     => __( 'Attachment filename without extension', 'vsa-smart-seo-suite' ),
		);
	}

	/**
	 * Replaces dynamic placeholders in a template string.
	 *
	 * @param string               $template Template with %tag% placeholders.
	 * @param array<string, mixed> $context  Optional context ('post', 'term', 'user', 'filename').
	 * @return string
	 */
	public static function replace( $template, array $context = array() ) {
		$template = (string) $template;
		if ( '' === $template || false === strpos( $template, '%' ) ) {
			return $template;
		}

		$titles_cfg = Settings::get_titles();
		$post       = isset( $context['post'] ) && $context['post'] instanceof \WP_Post ? $context['post'] : null;
		$term       = isset( $context['term'] ) && $context['term'] instanceof \WP_Term ? $context['term'] : null;
		$user       = isset( $context['user'] ) && $context['user'] instanceof \WP_User ? $context['user'] : null;

		$title_val    = '';
		$excerpt_val  = '';
		$category_val = '';
		$tag_val      = '';
		$author_val   = '';
		$date_val     = '';
		$modified_val = '';

		if ( $post ) {
			$title_val    = self::plain_title( $post );
			$excerpt_val  = self::build_excerpt( $post );
			$date_val     = get_the_date( '', $post );
			$modified_val = get_the_modified_date( '', $post );

			$cats = get_the_category( $post->ID );
			if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
				$category_val = $cats[0]->name;
			}

			$tags = get_the_tags( $post->ID );
			if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) {
				$tag_val = $tags[0]->name;
			}

			$post_author = get_userdata( (int) $post->post_author );
			if ( $post_author instanceof \WP_User ) {
				$author_val = $post_author->display_name;
			}
		} elseif ( $term ) {
			$title_val = $term->name;
			if ( 'post_tag' === $term->taxonomy ) {
				$tag_val = $term->name;
			} else {
				// Categories and custom taxonomies (e.g. a "series") all fill %category%.
				$category_val = $term->name;
			}
			$excerpt_val = wp_strip_all_tags( $term->description );
		} elseif ( $user ) {
			$title_val  = $user->display_name;
			$author_val = $user->display_name;
		} elseif ( is_singular() ) {
			$queried = get_queried_object();
			if ( $queried instanceof \WP_Post ) {
				return self::replace( $template, array_merge( $context, array( 'post' => $queried ) ) );
			}
		}

		$paged    = max( 1, absint( get_query_var( 'paged' ) ), absint( get_query_var( 'page' ) ) );
		$page_str = $paged > 1
			? sprintf(
				/* translators: %d: Current page number. */
				__( 'Page %d', 'vsa-smart-seo-suite' ),
				$paged
			)
			: '';

		$replacements = array(
			'%title%'        => $title_val,
			'%sep%'          => (string) $titles_cfg['separator'],
			'%sitename%'     => get_bloginfo( 'name' ),
			'%sitedesc%'     => get_bloginfo( 'description' ),
			'%excerpt%'      => $excerpt_val,
			'%category%'     => $category_val,
			'%tag%'          => $tag_val,
			'%author%'       => $author_val,
			'%date%'         => $date_val,
			'%modified%'     => $modified_val,
			'%page%'         => $page_str,
			'%searchphrase%' => is_search() ? get_search_query( false ) : '',
			'%currentyear%'  => gmdate( 'Y' ),
			'%filename%'     => isset( $context['filename'] ) ? (string) $context['filename'] : '',
		);

		$output = strtr( $template, $replacements );
		// Collapse extra whitespace and dangling separators cleanly.
		$output = preg_replace( '/\s+/', ' ', (string) $output );
		return trim( (string) $output );
	}

	/**
	 * Extracts a clean 160-character summary from a post.
	 *
	 * @param \WP_Post $post Post object.
	 * @return string
	 */
	/**
	 * Post title without the "Protected:" / "Private:" prefixes WordPress adds for display.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function plain_title( \WP_Post $post ) {
		$plain = static function () {
			return '%s';
		};
		add_filter( 'protected_title_format', $plain, 99 );
		add_filter( 'private_title_format', $plain, 99 );
		$title = get_the_title( $post );
		remove_filter( 'protected_title_format', $plain, 99 );
		remove_filter( 'private_title_format', $plain, 99 );
		return $title;
	}

	/**
	 * Cached excerpt for a post.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function build_excerpt( \WP_Post $post ) {
		static $cache = array();
		$cache_key    = $post->ID . '|' . $post->post_modified_gmt;
		if ( isset( $cache[ $cache_key ] ) ) {
			return $cache[ $cache_key ];
		}
		$cache[ $cache_key ] = self::compute_excerpt( $post );
		return $cache[ $cache_key ];
	}

	/**
	 * Builds an excerpt from the post excerpt or content.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function compute_excerpt( \WP_Post $post ) {
		// Text of a password-protected post must never reach meta tags, social cards or schema.
		if ( '' !== (string) $post->post_password ) {
			return '';
		}

		$raw = '' !== trim( (string) $post->post_excerpt )
			? $post->post_excerpt
			: wp_strip_all_tags( strip_shortcodes( $post->post_content ) );

		$raw = trim( preg_replace( '/\s+/', ' ', (string) $raw ) );
		if ( function_exists( 'mb_substr' ) && mb_strlen( $raw ) > 160 ) {
			return mb_substr( $raw, 0, 157 ) . '...';
		}
		if ( strlen( $raw ) > 160 ) {
			return substr( $raw, 0, 157 ) . '...';
		}
		return $raw;
	}

	/**
	 * Sanitizes a title/description template without damaging %variables%.
	 *
	 * WordPress strips "%ca", "%da" and similar from text because it reads them as
	 * percent-encoded octets, which turns "%category%" into "tegory%".
	 *
	 * @param mixed $value    Raw value.
	 * @param bool  $multiline Keep line breaks (textarea).
	 * @return string
	 */
	public static function sanitize_template( $value, $multiline = false ) {
		$marker = "\x1AVSAPCT\x1A";
		$value  = str_replace( '%', $marker, (string) $value );
		$value  = $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
		return str_replace( $marker, '%', $value );
	}

	/**
	 * Single-line variant, usable as a sanitize callback.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_template_line( $value ) {
		return self::sanitize_template( $value, false );
	}

	/**
	 * Multi-line variant, usable as a sanitize callback.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_template_area( $value ) {
		return self::sanitize_template( $value, true );
	}
}
