<?php
/**
 * Breadcrumbs module, shortcode, template helper, and Gutenberg block.
 *
 * @package VSA\SmartSeoSuite\Modules\Breadcrumbs
 */

namespace VSA\SmartSeoSuite\Modules\Breadcrumbs;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Class BreadcrumbsModule
 */
final class BreadcrumbsModule implements ModuleInterface {

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'breadcrumbs';
	}

	/**
	 * Boots shortcode, Gutenberg block, and global template helper.
	 *
	 * @return void
	 */
	public function boot() {
		add_shortcode( 'vsa_seo_breadcrumbs', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );

		if ( ! function_exists( 'vsa_seo_breadcrumbs' ) ) {
			require_once __DIR__ . '/template-tags.php';
		}
	}

	/**
	 * Registers Gutenberg Breadcrumbs dynamic block.
	 *
	 * @return void
	 */
	public static function register_block() {
		wp_register_script(
			'vsa-seo-breadcrumbs-block',
			VSA_SEO_URL . 'assets/js/breadcrumbs-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-server-side-render' ),
			VSA_SEO_VERSION,
			true
		);

		register_block_type(
			'vsa-smart-seo-suite/breadcrumbs',
			array(
				'api_version'     => 3,
				'editor_script'   => 'vsa-seo-breadcrumbs-block',
				'render_callback' => array( __CLASS__, 'render_shortcode' ),
			)
		);
	}

	/**
	 * Builds normalized breadcrumb trail for the current WordPress request.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function get_trail() {
		$general    = Settings::get_general();
		$home_label = '' !== trim( (string) $general['breadcrumbs_home_label'] )
			? (string) $general['breadcrumbs_home_label']
			: __( 'Home', 'vsa-smart-seo-suite' );

		$trail = array(
			array(
				'label' => $home_label,
				'url'   => home_url( '/' ),
			),
		);

		if ( is_front_page() ) {
			return $trail;
		}

		if ( is_home() ) {
			$blog_page_id = (int) get_option( 'page_for_posts' );
			$trail[]      = array(
				'label' => $blog_page_id ? self::get_label( $blog_page_id ) : __( 'Blog', 'vsa-smart-seo-suite' ),
				'url'   => '',
			);
			return $trail;
		}

		// The preview in the block editor is a REST request for one post.
		$in_editor = defined( 'REST_REQUEST' ) && REST_REQUEST && get_post();
		if ( $in_editor || is_singular() ) {
			$post = $in_editor ? get_post() : get_queried_object();
			if ( $post instanceof \WP_Post ) {
				if ( 'post' === $post->post_type ) {
					$cats = get_the_category( $post->ID );
					if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
						$primary = $cats[0];
						// Prefer the deepest category (most specific) as the breadcrumb path.
						$best_depth = -1;
						foreach ( $cats as $cat_candidate ) {
							$depth = count( get_ancestors( $cat_candidate->term_id, 'category' ) );
							if ( $depth > $best_depth ) {
								$best_depth = $depth;
								$primary    = $cat_candidate;
							}
						}
						$ancestors = array_reverse( get_ancestors( $primary->term_id, 'category' ) );
						foreach ( $ancestors as $anc_id ) {
							$anc_term = get_term( $anc_id, 'category' );
							if ( $anc_term instanceof \WP_Term ) {
								$link = get_term_link( $anc_term );
								if ( ! is_wp_error( $link ) ) {
									$trail[] = array(
										'label' => $anc_term->name,
										'url'   => (string) $link,
									);
								}
							}
						}
						$cat_link = get_term_link( $primary );
						if ( ! is_wp_error( $cat_link ) ) {
							$trail[] = array(
								'label' => $primary->name,
								'url'   => (string) $cat_link,
							);
						}
					}
				} elseif ( is_post_type_hierarchical( $post->post_type ) ) {
					$ancestors = array_reverse( get_post_ancestors( $post->ID ) );
					foreach ( $ancestors as $anc_id ) {
						$trail[] = array(
							'label' => self::get_label( $anc_id ),
							'url'   => (string) get_permalink( $anc_id ),
						);
					}
				} else {
					// WooCommerce products: use the deepest product category as the path.
					if ( 'product' === $post->post_type && taxonomy_exists( 'product_cat' ) ) {
						$pcats = get_the_terms( $post->ID, 'product_cat' );
						if ( is_array( $pcats ) && ! empty( $pcats ) ) {
							$deepest = $pcats[0];
							$max     = -1;
							foreach ( $pcats as $pc ) {
								$d = count( get_ancestors( $pc->term_id, 'product_cat' ) );
								if ( $d > $max ) {
									$max     = $d;
									$deepest = $pc;
								}
							}
							foreach ( array_reverse( get_ancestors( $deepest->term_id, 'product_cat' ) ) as $anc_id ) {
								$anc_term = get_term( $anc_id, 'product_cat' );
								$anc_link = $anc_term instanceof \WP_Term ? get_term_link( $anc_term ) : '';
								if ( $anc_term instanceof \WP_Term && ! is_wp_error( $anc_link ) ) {
									$trail[] = array(
										'label' => $anc_term->name,
										'url'   => (string) $anc_link,
									);
								}
							}
							$deep_link = get_term_link( $deepest );
							if ( ! is_wp_error( $deep_link ) ) {
								$trail[] = array(
									'label' => $deepest->name,
									'url'   => (string) $deep_link,
								);
							}
						}
					}
					$pt_obj = get_post_type_object( $post->post_type );
					if ( 'product' !== $post->post_type && $pt_obj && ! empty( $pt_obj->has_archive ) ) {
						$archive_link = get_post_type_archive_link( $post->post_type );
						if ( $archive_link ) {
							$trail[] = array(
								'label' => $pt_obj->labels->name,
								'url'   => (string) $archive_link,
							);
						}
					}
				}

				$trail[] = array(
					'label' => self::get_label( $post ),
					'url'   => (string) get_permalink( $post ),
				);
			}
			return $trail;
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$ancestors = array_reverse( get_ancestors( $term->term_id, $term->taxonomy ) );
				foreach ( $ancestors as $anc_id ) {
					$anc = get_term( $anc_id, $term->taxonomy );
					if ( $anc instanceof \WP_Term ) {
						$link = get_term_link( $anc );
						if ( ! is_wp_error( $link ) ) {
							$trail[] = array(
								'label' => $anc->name,
								'url'   => (string) $link,
							);
						}
					}
				}
				$trail[] = array(
					'label' => $term->name,
					'url'   => '',
				);
			}
			return $trail;
		}

		if ( is_post_type_archive() ) {
			$trail[] = array(
				'label' => post_type_archive_title( '', false ),
				'url'   => '',
			);
			return $trail;
		}

		if ( is_author() ) {
			$user    = get_queried_object();
			$trail[] = array(
				'label' => $user instanceof \WP_User ? $user->display_name : __( 'Author', 'vsa-smart-seo-suite' ),
				'url'   => '',
			);
			return $trail;
		}

		if ( is_search() ) {
			$trail[] = array(
				'label' => sprintf(
					/* translators: %s: Search query. */
					__( 'Search: %s', 'vsa-smart-seo-suite' ),
					get_search_query( false )
				),
				'url'   => '',
			);
			return $trail;
		}

		if ( is_date() ) {
			$trail[] = array(
				'label' => wp_strip_all_tags( get_the_archive_title() ),
				'url'   => '',
			);
			return $trail;
		}

		if ( is_404() ) {
			$trail[] = array(
				'label' => __( '404 Not Found', 'vsa-smart-seo-suite' ),
				'url'   => '',
			);
		}

		return $trail;
	}

	/**
	 * Returns the breadcrumb label of a post: its own label if one was typed, or else its title.
	 *
	 * @param int|\WP_Post $post Post object or ID.
	 * @return string
	 */
	private static function get_label( $post ) {
		$post = get_post( $post );
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}
		$custom = trim( (string) get_post_meta( $post->ID, PostMeta::KEY_BREADCRUMB, true ) );
		$label  = '' !== $custom ? $custom : Variables::plain_title( $post );
		return '' !== $label ? $label : sprintf(
			/* translators: %d: post ID. */
			__( 'Untitled (%d)', 'vsa-smart-seo-suite' ),
			$post->ID
		);
	}

	/**
	 * Renders accessible HTML breadcrumb navigation.
	 *
	 * @return string
	 */
	public static function render_shortcode() {
		$general      = Settings::get_general();
		$trail        = self::get_trail();
		$show_current = ! empty( $general['breadcrumbs_show_current'] );

		if ( ! $show_current && count( $trail ) > 1 ) {
			array_pop( $trail );
		}

		if ( empty( $trail ) ) {
			return '';
		}

		$sep    = '' !== trim( (string) $general['breadcrumbs_separator'] ) ? (string) $general['breadcrumbs_separator'] : '›';
		$prefix = trim( (string) $general['breadcrumbs_prefix'] );
		$total  = count( $trail );

		$html = '<nav class="vsa-seo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'vsa-smart-seo-suite' ) . '">';
		if ( '' !== $prefix ) {
			$html .= '<span class="vsa-seo-bc-prefix">' . esc_html( $prefix ) . ' </span>';
		}

		foreach ( $trail as $index => $item ) {
			$is_last = ( $index === $total - 1 );
			if ( $index > 0 ) {
				$html .= ' <span class="vsa-seo-bc-sep" aria-hidden="true">' . esc_html( $sep ) . '</span> ';
			}

			if ( ! $is_last && '' !== $item['url'] ) {
				$html .= '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a>';
			} else {
				$html .= '<span class="vsa-seo-bc-current"' . ( $is_last ? ' aria-current="page"' : '' ) . '>' . esc_html( $item['label'] ) . '</span>';
			}
		}

		$html .= '</nav>';
		return $html;
	}
}
