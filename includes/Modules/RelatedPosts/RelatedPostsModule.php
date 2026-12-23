<?php
/**
 * Related Posts module: category / tag based cards below the post content.
 *
 * @package VSA\SmartSeoSuite
 */

namespace VSA\SmartSeoSuite\Modules\RelatedPosts;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Shows related posts as cards, matched by shared categories and/or tags only.
 */
class RelatedPostsModule implements ModuleInterface {

	const OPTION_CACHE_VER = 'vsa_seo_related_cache_ver';

	/**
	 * Module slug.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'related_posts';
	}

	/**
	 * Module display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Related Posts', 'vsa-smart-seo-suite' );
	}

	/**
	 * Module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Attractive related-post cards below your content, matched by shared categories and/or tags.', 'vsa-smart-seo-suite' );
	}

	/**
	 * Category key.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'on_page';
	}

	/**
	 * Off by default so a theme's own related posts keep working until you switch.
	 *
	 * @return bool
	 */
	public function is_default_enabled() {
		return false;
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function boot() {
		add_filter( 'the_content', array( $this, 'append_to_content' ), 30 );
		add_shortcode( 'vsa_seo_related_posts', array( $this, 'shortcode' ) );
		add_action( 'save_post', array( __CLASS__, 'flush_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush_cache' ) );
		add_action( 'set_object_terms', array( __CLASS__, 'flush_cache' ) );
		( new NotFoundPage( $this ) )->boot();
	}

	/**
	 * Invalidates every cached result.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		update_option( self::OPTION_CACHE_VER, time(), false );
	}

	/**
	 * Appends the cards after the main post content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function append_to_content( $content ) {
		if ( is_admin() || ! is_singular() || ! in_the_loop() || ! is_main_query() || is_feed() ) {
			return $content;
		}
		$cfg  = Settings::get_related();
		$post = get_post();
		if ( ! $post || empty( $cfg['auto_insert'] ) || ! in_array( $post->post_type, (array) $cfg['post_types'], true ) ) {
			return $content;
		}
		if ( has_shortcode( $post->post_content, 'vsa_seo_related_posts' ) ) {
			return $content;
		}
		return $content . $this->render( $post->ID, $cfg );
	}

	/**
	 * Shortcode handler: [vsa_seo_related_posts limit="3" match="category"].
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$cfg          = Settings::get_related();
		$atts         = shortcode_atts(
			array(
				'limit' => $cfg['limit'],
				'match' => $cfg['match_by'],
			),
			is_array( $atts ) ? $atts : array(),
			'vsa_seo_related_posts'
		);
		$cfg['limit'] = max( 1, min( 12, absint( $atts['limit'] ) ) );
		if ( in_array( $atts['match'], array( 'category', 'tag', 'both' ), true ) ) {
			$cfg['match_by'] = $atts['match'];
		}
		$post_id = get_the_ID();
		return $post_id ? $this->render( (int) $post_id, $cfg ) : '';
	}

	/**
	 * Finds related posts, best match first.
	 *
	 * @param int                  $post_id Current post.
	 * @param array<string, mixed> $cfg     Related settings.
	 * @return \WP_Post[]
	 */
	public static function find_related( $post_id, array $cfg ) {
		$post_id = absint( $post_id );
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}
		$limit = max( 1, min( 12, absint( $cfg['limit'] ) ) );
		$match = (string) $cfg['match_by'];

		$cat_ids = array();
		$tag_ids = array();
		if ( 'tag' !== $match ) {
			$cat_ids = wp_get_post_terms( $post_id, 'category', array( 'fields' => 'ids' ) );
			$cat_ids = is_wp_error( $cat_ids ) ? array() : array_map( 'intval', $cat_ids );
		}
		if ( 'category' !== $match ) {
			$tag_ids = wp_get_post_terms( $post_id, 'post_tag', array( 'fields' => 'ids' ) );
			$tag_ids = is_wp_error( $tag_ids ) ? array() : array_map( 'intval', $tag_ids );
		}
		// Ignore the default "Uncategorized" bucket: it relates nothing.
		$default_cat = (int) get_option( 'default_category' );
		$cat_ids     = array_values( array_diff( $cat_ids, array( $default_cat ) ) );

		$tax_query = array( 'relation' => 'OR' );
		if ( $cat_ids ) {
			$tax_query[] = array(
				'taxonomy' => 'category',
				'field'    => 'term_id',
				'terms'    => $cat_ids,
			);
		}
		if ( $tag_ids ) {
			$tax_query[] = array(
				'taxonomy' => 'post_tag',
				'field'    => 'term_id',
				'terms'    => $tag_ids,
			);
		}
		if ( count( $tax_query ) < 2 ) {
			return array();
		}

		$candidates = get_posts(
			array(
				'post_type'           => $post->post_type,
				'post_status'         => 'publish',
				'posts_per_page'      => min( 60, $limit * 8 ) + 1,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				'has_password'        => false,
				'tax_query'           => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			)
		);

		$scored = array();
		foreach ( $candidates as $i => $cand ) {
			if ( (int) $cand->ID === (int) $post_id ) {
				continue;
			}
			$score = 0;
			if ( $cat_ids ) {
				$score += 2 * count( array_intersect( $cat_ids, array_map( 'intval', wp_get_post_terms( $cand->ID, 'category', array( 'fields' => 'ids' ) ) ) ) );
			}
			if ( $tag_ids ) {
				$score += 3 * count( array_intersect( $tag_ids, array_map( 'intval', wp_get_post_terms( $cand->ID, 'post_tag', array( 'fields' => 'ids' ) ) ) ) );
			}
			$scored[] = array( $score, -$i, $cand );
		}
		usort(
			$scored,
			static function ( $a, $b ) {
				return array( $b[0], $b[1] ) <=> array( $a[0], $a[1] );
			}
		);

		$out = array();
		foreach ( array_slice( $scored, 0, $limit ) as $row ) {
			$out[] = $row[2];
		}
		return $out;
	}

	/**
	 * Builds the card grid HTML.
	 *
	 * @param int                  $post_id Current post.
	 * @param array<string, mixed> $cfg     Related settings.
	 * @return string
	 */
	public function render( $post_id, array $cfg ) {
		$key  = 'vsa_seo_rel_' . md5( $post_id . '|' . wp_json_encode( $cfg ) . '|' . get_option( self::OPTION_CACHE_VER, '0' ) );
		$html = get_transient( $key );
		if ( false === $html ) {
			$html = $this->build_html( $post_id, $cfg );
			set_transient( $key, $html, HOUR_IN_SECONDS );
		}
		if ( '' !== $html ) {
			wp_enqueue_style( 'vsa-seo-related', VSA_SEO_URL . 'assets/css/related-posts.css', array(), VSA_SEO_VERSION );
		}
		return (string) $html;
	}

	/**
	 * Renders the markup (uncached).
	 *
	 * @param int                  $post_id Current post.
	 * @param array<string, mixed> $cfg     Related settings.
	 * @return string
	 */
	private function build_html( $post_id, array $cfg ) {
		return $this->cards_html( self::find_related( $post_id, $cfg ), $cfg, (string) $cfg['heading'], 'vsa-seo-related' );
	}

	/**
	 * Renders a card grid for the given posts.
	 *
	 * @param \WP_Post[]           $posts   Posts to show.
	 * @param array<string, mixed> $cfg     Related settings.
	 * @param string               $heading Heading text ('' hides it).
	 * @param string               $classes Extra section classes.
	 * @return string
	 */
	public function cards_html( array $posts, array $cfg, $heading, $classes = 'vsa-seo-related' ) {
		if ( empty( $posts ) ) {
			return '';
		}
		$cols  = max( 1, min( 4, absint( $cfg['columns'] ) ) );
		$words = max( 10, min( 120, absint( $cfg['excerpt_words'] ) ) );
		$label = '' !== trim( $heading ) ? $heading : __( 'Related Posts', 'vsa-smart-seo-suite' );

		$html = '<section class="' . esc_attr( $classes ) . '" aria-label="' . esc_attr( $label ) . '">';
		if ( '' !== trim( $heading ) ) {
			$html .= '<h2 class="vsa-seo-related-heading">' . esc_html( $heading ) . '</h2>';
		}
		$html .= '<div class="vsa-seo-related-grid" style="--vsa-rel-cols:' . (int) $cols . '">';

		foreach ( $posts as $p ) {
			$url   = get_permalink( $p );
			$title = get_the_title( $p );
			$raw   = '' !== trim( (string) $p->post_excerpt ) ? $p->post_excerpt : strip_shortcodes( $p->post_content );
			$raw   = '' !== (string) $p->post_password ? '' : $raw; // Never show text of a protected post.
			$text  = wp_trim_words( wp_strip_all_tags( $raw ), $words, '…' );

			$html .= '<article class="vsa-seo-related-card">';
			if ( ! empty( $cfg['show_image'] ) ) {
				$thumb = get_the_post_thumbnail(
					$p,
					'medium_large',
					array(
						'loading' => 'lazy',
						'alt'     => $title,
					)
				);
				if ( $thumb ) {
					$html .= '<a class="vsa-seo-related-thumb" href="' . esc_url( $url ) . '" tabindex="-1" aria-hidden="true">' . $thumb . '</a>';
				}
			}
			$html .= '<div class="vsa-seo-related-body">';
			$html .= '<h4 class="vsa-seo-related-title"><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a></h4>';
			if ( '' !== $text ) {
				$html .= '<p class="vsa-seo-related-excerpt">' . esc_html( $text ) . '</p>';
			}
			$html .= '<a class="vsa-seo-related-btn" href="' . esc_url( $url ) . '">' . esc_html( $cfg['button_label'] ) . '<span class="screen-reader-text"> ' . esc_html( $title ) . '</span></a>';
			$html .= '</div></article>';
		}

		return $html . '</div></section>';
	}
}
