<?php
/**
 * Related Posts module: category / tag based cards below the post content.
 *
 * @package VSA\SmartSeoSuite
 */

namespace VSA\SmartSeoSuite\Modules\RelatedPosts;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;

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
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function boot() {
		add_filter( 'the_content', array( $this, 'append_to_content' ), 30 );
		add_shortcode( 'vsa_seo_related_posts', array( $this, 'shortcode' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status_change' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'on_post_deleted' ), 10, 2 );
		add_action( 'set_object_terms', array( __CLASS__, 'on_terms_set' ), 10, 6 );
		( new NotFoundPage( $this ) )->boot();
	}

	/**
	 * Invalidates every cached result.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		update_option( self::OPTION_CACHE_VER, (string) microtime( true ), true );
	}

	/**
	 * Invalidates the cache once, at the end of the request.
	 *
	 * @return void
	 */
	private static function flush_cache_later() {
		add_action( 'shutdown', array( __CLASS__, 'flush_cache' ) );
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
			self::flush_cache_later();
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
	 * Clears the cache when the categories or tags of a published post change.
	 *
	 * @param int               $object_id  Post ID.
	 * @param array<int|string> $terms      Terms.
	 * @param array<int|string> $tt_ids     New term taxonomy IDs.
	 * @param string            $taxonomy   Taxonomy.
	 * @param bool              $append     Whether terms were added to the old ones.
	 * @param array<int|string> $old_tt_ids Old term taxonomy IDs.
	 * @return void
	 */
	public static function on_terms_set( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
		$changed = array_diff( $tt_ids, $old_tt_ids ) || array_diff( $old_tt_ids, $tt_ids );
		if ( $changed && in_array( $taxonomy, array( 'category', 'post_tag' ), true ) && 'publish' === get_post_status( $object_id ) ) {
			self::flush_cache_later();
		}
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

		// The default category ("Uncategorized") relates nothing.
		$cat_ids = 'tag' === $match ? array() : array_values( array_diff( self::get_term_ids( $post, 'category' ), array( (int) get_option( 'default_category' ) ) ) );
		$tag_ids = 'category' === $match ? array() : self::get_term_ids( $post, 'post_tag' );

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
			$score    = 2 * count( array_intersect( $cat_ids, self::get_term_ids( $cand, 'category' ) ) )
				+ 3 * count( array_intersect( $tag_ids, self::get_term_ids( $cand, 'post_tag' ) ) );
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
	 * Returns the term IDs of a post from WordPress' own cache, which a post query fills for all its posts.
	 *
	 * @param \WP_Post $post     Post.
	 * @param string   $taxonomy Taxonomy.
	 * @return array<int, int>
	 */
	private static function get_term_ids( \WP_Post $post, $taxonomy ) {
		$terms = get_the_terms( $post, $taxonomy );
		return is_array( $terms ) ? wp_list_pluck( $terms, 'term_id' ) : array();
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
			$raw   = '' !== trim( (string) $p->post_excerpt ) ? $p->post_excerpt : $p->post_content;
			$raw   = '' !== (string) $p->post_password ? '' : $raw; // Never show text of a protected post.
			$text  = wp_trim_words( Variables::plain_text( $raw ), $words, '…' );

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
