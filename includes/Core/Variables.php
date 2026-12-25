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
			'%title%'        => __( 'Title of the post, page or list', 'vsa-smart-seo-suite' ),
			'%sep%'          => __( 'Sign between the title and the site name', 'vsa-smart-seo-suite' ),
			'%sitename%'     => __( 'Name of the site, from Settings > General', 'vsa-smart-seo-suite' ),
			'%sitedesc%'     => __( 'Tagline of the site, from Settings > General', 'vsa-smart-seo-suite' ),
			'%excerpt%'      => __( 'Excerpt, or the beginning of the text', 'vsa-smart-seo-suite' ),
			'%category%'     => __( 'Name of the category', 'vsa-smart-seo-suite' ),
			'%tag%'          => __( 'Name of the tag', 'vsa-smart-seo-suite' ),
			'%author%'       => __( 'Name of the author', 'vsa-smart-seo-suite' ),
			'%date%'         => __( 'Date of publication', 'vsa-smart-seo-suite' ),
			'%modified%'     => __( 'Date of the last change', 'vsa-smart-seo-suite' ),
			'%page%'         => __( 'Page number, from the second page on', 'vsa-smart-seo-suite' ),
			'%searchphrase%' => __( 'Words that the visitor has searched for', 'vsa-smart-seo-suite' ),
			'%currentyear%'  => __( 'Current year', 'vsa-smart-seo-suite' ),
			'%filename%'     => __( 'Name of the image file', 'vsa-smart-seo-suite' ),
		);
	}

	/**
	 * Stands for "%sep%" until empty variables are known, so that no separator is left dangling.
	 */
	private const SEP_MARK = "\x1F";

	/**
	 * Replaces dynamic placeholders in a template string.
	 *
	 * The result is plain text without HTML entities: every caller must escape it for its own output.
	 *
	 * @param string               $template Template with %tag% placeholders.
	 * @param array<string, mixed> $context  Optional context ('post', 'term', 'user', 'filename').
	 * @return string
	 */
	public static function replace( $template, array $context = array() ) {
		$template = (string) $template;
		if ( '' === $template ) {
			return '';
		}

		$has_subject = false;
		foreach ( array( 'post', 'term', 'user' ) as $key ) {
			$has_subject = $has_subject || ! empty( $context[ $key ] );
		}
		if ( ! $has_subject && is_singular() ) {
			$queried = get_queried_object();
			if ( $queried instanceof \WP_Post ) {
				$context['post'] = $queried;
			}
		}

		// Only the variables that the template uses are looked up: most of them cost database queries.
		$values = array();
		if ( preg_match_all( '/%[a-z]+%/', $template, $found ) ) {
			foreach ( array_unique( $found[0] ) as $tag ) {
				$value = self::value( $tag, $context );
				if ( null !== $value ) {
					$values[ $tag ] = '%sep%' === $tag ? self::SEP_MARK : self::decode( $value );
				}
			}
		}

		$output = strtr( self::decode( $template ), $values );
		$output = self::collapse_spaces( $output );

		// An empty variable must not leave a separator at an end, or two in a row.
		$output = preg_replace( '/' . self::SEP_MARK . '(?: ?' . self::SEP_MARK . ')+/', self::SEP_MARK, $output );
		$output = trim( (string) $output, ' ' . self::SEP_MARK );
		if ( isset( $values['%sep%'] ) ) {
			$output = str_replace( self::SEP_MARK, self::decode( Settings::get_titles()['separator'] ), $output );
		}
		return trim( $output );
	}

	/**
	 * Returns the value of one variable, or null when the text is not a variable.
	 *
	 * @param string               $tag     Variable, e.g. "%title%".
	 * @param array<string, mixed> $context Context ('post', 'term', 'user', 'filename').
	 * @return string|null
	 */
	private static function value( $tag, array $context ) {
		$post = isset( $context['post'] ) && $context['post'] instanceof \WP_Post ? $context['post'] : null;
		$term = isset( $context['term'] ) && $context['term'] instanceof \WP_Term ? $context['term'] : null;
		$user = isset( $context['user'] ) && $context['user'] instanceof \WP_User ? $context['user'] : null;

		switch ( $tag ) {
			case '%sep%':
				return '-';
			case '%sitename%':
				return (string) get_bloginfo( 'name' );
			case '%sitedesc%':
				return (string) get_bloginfo( 'description' );
			case '%title%':
				if ( $post ) {
					return self::plain_title( $post );
				}
				return $term ? $term->name : ( $user ? $user->display_name : '' );
			case '%excerpt%':
				if ( $post ) {
					return self::build_excerpt( $post );
				}
				return $term ? self::summary( $term->description ) : '';
			case '%category%':
				if ( $post ) {
					return self::first_term( $post, 'category' );
				}
				// Categories and custom taxonomies (e.g. a "series") all fill %category%.
				return $term && 'post_tag' !== $term->taxonomy ? $term->name : '';
			case '%tag%':
				if ( $post ) {
					return self::first_term( $post, 'post_tag' );
				}
				return $term && 'post_tag' === $term->taxonomy ? $term->name : '';
			case '%author%':
				$author = $post ? get_userdata( (int) $post->post_author ) : $user;
				return $author instanceof \WP_User ? $author->display_name : '';
			case '%date%':
				return $post ? (string) get_the_date( '', $post ) : '';
			case '%modified%':
				return $post ? (string) get_the_modified_date( '', $post ) : '';
			case '%page%':
				$paged = max( 1, absint( get_query_var( 'paged' ) ), absint( get_query_var( 'page' ) ) );
				/* translators: %d: Current page number. */
				return $paged > 1 ? sprintf( __( 'Page %d', 'vsa-smart-seo-suite' ), $paged ) : '';
			case '%searchphrase%':
				return is_search() ? get_search_query( false ) : '';
			case '%currentyear%':
				return (string) wp_date( 'Y' );
			case '%filename%':
				return isset( $context['filename'] ) ? (string) $context['filename'] : '';
		}
		return null;
	}

	/**
	 * Name of the first category or tag of a post. Post types with their own taxonomy (e.g. WooCommerce
	 * products) use their first category-like or tag-like taxonomy.
	 *
	 * @param \WP_Post $post     Post.
	 * @param string   $taxonomy "category" or "post_tag".
	 * @return string
	 */
	private static function first_term( \WP_Post $post, $taxonomy ) {
		if ( ! is_object_in_taxonomy( $post->post_type, $taxonomy ) ) {
			$want_tree = 'category' === $taxonomy;
			$taxonomy  = '';
			foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $name => $object ) {
				if ( $object->public && $object->show_ui && $want_tree === (bool) $object->hierarchical ) {
					$taxonomy = $name;
					break;
				}
			}
			if ( '' === $taxonomy ) {
				return '';
			}
		}
		$terms = get_the_terms( $post, $taxonomy );
		return is_array( $terms ) && $terms ? reset( $terms )->name : '';
	}

	/**
	 * Post title as plain text, without the "Protected:" / "Private:" prefixes WordPress adds for display.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function plain_title( \WP_Post $post ) {
		$plain = static function () {
			return '%s';
		};
		add_filter( 'protected_title_format', $plain, 99 );
		add_filter( 'private_title_format', $plain, 99 );
		$title = get_the_title( $post );
		remove_filter( 'protected_title_format', $plain, 99 );
		remove_filter( 'private_title_format', $plain, 99 );
		return self::decode( wp_strip_all_tags( $title ) );
	}

	/**
	 * Turns the path or address of an image into readable words: "my-photo_one-1024x576.jpg" is "my photo one".
	 *
	 * @param string $path Path or address.
	 * @return string
	 */
	public static function file_label( $path ) {
		$parsed = (string) wp_parse_url( (string) $path, PHP_URL_PATH );
		$name   = rawurldecode( pathinfo( '' !== $parsed ? $parsed : (string) $path, PATHINFO_FILENAME ) );
		// WordPress adds the size to a resized image, "-scaled" or "-rotated" to a large photo and a number to an edited one.
		$name = (string) preg_replace( '/(?:-\d+x\d+|-scaled|-rotated|-e\d{10,})+$/', '', $name );
		return trim( (string) preg_replace( '/[\s_-]+/', ' ', $name ) );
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
		if ( ! isset( $cache[ $cache_key ] ) ) {
			// Text of a password-protected post must never reach meta tags, social cards or schema.
			$cache[ $cache_key ] = '' !== (string) $post->post_password
				? ''
				: self::summary( '' !== trim( (string) $post->post_excerpt ) ? $post->post_excerpt : $post->post_content );
		}
		return $cache[ $cache_key ];
	}

	/**
	 * Turns HTML into a plain-text summary of at most 160 characters.
	 *
	 * @param string $html HTML or text.
	 * @return string
	 */
	public static function summary( $html ) {
		return self::shorten( self::plain_text( $html ) );
	}

	/**
	 * Turns HTML into plain text, without shortcodes and the addresses of embedded videos.
	 *
	 * @param string $html HTML or text.
	 * @return string
	 */
	public static function plain_text( $html ) {
		$text = strip_shortcodes( (string) $html );
		// An address on a line of its own becomes an embedded video or post.
		$text = (string) preg_replace( '~^\s*(?:<p>)?\s*https?://\S+\s*$~mi', '', $text );
		// A paragraph, list item or line break ends a word: "<li>One</li><li>Two</li>" is "One Two".
		$text = (string) preg_replace( '#<(?:/(?:p|div|li|h[1-6]|td|th|tr|blockquote|pre|figcaption|dt|dd)|br|hr)\b#i', ' $0', $text );
		return self::decode( wp_strip_all_tags( $text ) );
	}

	/**
	 * Shortens a text at the end of a word.
	 *
	 * @param string $text  Plain text.
	 * @param int    $limit Maximum number of characters.
	 * @return string
	 */
	public static function shorten( $text, $limit = 160 ) {
		$text = trim( self::collapse_spaces( $text ) );
		if ( mb_strlen( $text ) <= $limit ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $limit - 3 );
		if ( ' ' !== mb_substr( $text, $limit - 3, 1 ) ) {
			// One very long word is cut where it is.
			$words = (string) preg_replace( '/ [^ ]*$/', '', $cut );
			$cut   = mb_strlen( $words ) >= $limit / 2 ? $words : $cut;
		}
		return rtrim( $cut, ' ,;:-' ) . '...';
	}

	/**
	 * Turns HTML entities into the characters they stand for.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function decode( $text ) {
		$text = (string) $text;
		return false === strpos( $text, '&' ) ? $text : html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Replaces every run of white space, including non-breaking spaces, with one space.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function collapse_spaces( $text ) {
		$clean = preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $text );
		// Broken characters make the pattern above fail; the text itself must not get lost.
		return null === $clean ? (string) preg_replace( '/\s+/', ' ', (string) $text ) : $clean;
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
