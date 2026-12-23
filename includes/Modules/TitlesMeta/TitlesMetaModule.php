<?php
/**
 * Titles, Meta, Robots, Canonical, Open Graph & Twitter/X Cards Module.
 *
 * @package VSA\SmartSeoSuite\Modules\TitlesMeta
 */

namespace VSA\SmartSeoSuite\Modules\TitlesMeta;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Class TitlesMetaModule
 */
final class TitlesMetaModule implements ModuleInterface {

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'titles_meta';
	}

	/**
	 * Returns module display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Titles, Meta & Social Cards', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Global title/meta templates, canonical URLs, robots directives, Open Graph, and Twitter/X Cards.', 'vsa-smart-seo-suite' );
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
	 * Boots frontend head and robots hooks.
	 *
	 * @return void
	 */
	public function boot() {
		add_filter( 'pre_get_document_title', array( $this, 'filter_document_title' ), 20 );
		add_filter( 'wp_robots', array( $this, 'filter_wp_robots' ), 20 );
		add_action( 'template_redirect', array( $this, 'maybe_handle_post_redirect' ), 1 );
		add_action( 'wp', array( $this, 'manage_core_canonical' ) );
		add_action( 'wp_head', array( $this, 'render_head_tags' ), 1 );
	}

	/**
	 * Executes per-post redirect if configured on the singular post.
	 *
	 * @return void
	 */
	public function maybe_handle_post_redirect() {
		if ( is_admin() || ! is_singular() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return;
		}
		$meta = PostMeta::get_all( $post_id );
		if ( empty( $meta['redirect']['enabled'] ) || empty( $meta['redirect']['destination_url'] ) ) {
			return;
		}

		$dest = esc_url_raw( $meta['redirect']['destination_url'] );
		$code = absint( $meta['redirect']['status_code'] );
		if ( ! in_array( $code, array( 301, 302, 307 ), true ) ) {
			$code = 301;
		}
		if ( '' !== $dest ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Admin-configured SEO redirect may target external URLs.
			wp_redirect( $dest, $code );
			exit;
		}
	}

	/**
	 * Suppresses WordPress core canonical link so we output a single clean canonical tag.
	 *
	 * @return void
	 */
	public function manage_core_canonical() {
		if ( is_singular() ) {
			remove_action( 'wp_head', 'rel_canonical' );
		}
	}

	/**
	 * Computes SEO title for the current request.
	 *
	 * @param string $title Default title.
	 * @return string
	 */
	public function filter_document_title( $title ) {
		$resolved = $this->resolve_title();
		return '' !== $resolved ? $resolved : $title;
	}

	/**
	 * Filters WordPress core wp_robots directive array with per-post and global rules.
	 *
	 * @param array<string, mixed> $robots Existing robots directives.
	 * @return array<string, mixed>
	 */
	public function filter_wp_robots( array $robots ) {
		// Respect Settings > Reading > "Discourage search engines from indexing this site".
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			return $robots;
		}

		$titles_cfg = Settings::get_titles();

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$meta     = PostMeta::get_all( $post->ID );
				$post_rob = $meta['robots'];
				// A per-post robots choice exists only once it has been stored (see Metabox::save_metabox).
				$has_post_choice = '' !== (string) get_post_meta( $post->ID, PostMeta::KEY_ROBOTS, true );
				$adv_rob         = $meta['advanced_robots'];

				$default_noindex = ( 'post' === $post->post_type && ! empty( $titles_cfg['post_noindex'] ) )
					|| ( 'page' === $post->post_type && ! empty( $titles_cfg['page_noindex'] ) );

				if ( ! empty( $post_rob['noindex'] ) || ( $default_noindex && ! $has_post_choice ) || UtilityPages::is_noindex( $post->ID ) ) {
					$robots['noindex'] = true;
					unset( $robots['index'] );
				} else {
					$robots['index'] = true;
					unset( $robots['noindex'] );
				}

				if ( ! empty( $post_rob['nofollow'] ) ) {
					$robots['nofollow'] = true;
					unset( $robots['follow'] );
				} else {
					$robots['follow'] = true;
					unset( $robots['nofollow'] );
				}

				foreach ( array( 'noarchive', 'noimageindex', 'nosnippet' ) as $directive ) {
					if ( ! empty( $post_rob[ $directive ] ) ) {
						$robots[ $directive ] = true;
					}
				}

				if ( ! empty( $adv_rob['max_snippet_enabled'] ) ) {
					// Core prints "name:value" only for strings; an integer would print the bare name.
					$robots['max-snippet'] = (string) (int) $adv_rob['max_snippet_val'];
				}
				if ( ! empty( $adv_rob['max_video_preview_enabled'] ) ) {
					$robots['max-video-preview'] = (string) (int) $adv_rob['max_video_preview_val'];
				}
				if ( ! empty( $adv_rob['max_image_preview_enabled'] ) ) {
					$robots['max-image-preview'] = $adv_rob['max_image_preview_val'];
				} else {
					unset( $robots['max-image-preview'] );
				}
			}
			return $robots;
		}

		if ( is_category() && ! empty( $titles_cfg['category_noindex'] ) ) {
			$robots['noindex'] = true;
		} elseif ( is_tag() && ! empty( $titles_cfg['tag_noindex'] ) ) {
			$robots['noindex'] = true;
		} elseif ( is_author() && ! empty( $titles_cfg['author_noindex'] ) ) {
			$robots['noindex'] = true;
		} elseif ( is_tax() && ! is_category() && ! is_tag() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term && 'post_format' === $term->taxonomy ) {
				$robots['noindex'] = true;
			}
		} elseif ( is_search() ) {
			$robots['noindex'] = true;
		}

		return $robots;
	}

	/**
	 * Renders meta description, canonical link, Open Graph, and Twitter/X tags.
	 *
	 * @return void
	 */
	public function render_head_tags() {
		$titles_cfg  = Settings::get_titles();
		$title       = $this->resolve_title();
		$description = $this->resolve_description();
		$canonical   = $this->resolve_canonical();

		echo "\n<!-- VSA Smart SEO Suite v" . esc_html( VSA_SEO_VERSION ) . " -->\n";

		if ( '' !== $description ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}

		if ( '' !== $canonical ) {
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
		}

		$post = is_singular() ? get_queried_object() : null;
		$meta = ( $post instanceof \WP_Post ) ? PostMeta::get_all( $post->ID ) : null;

		$social   = $meta ? $meta['social'] : array();
		$og_title = ! empty( $social['og_title'] ) ? Variables::replace( $social['og_title'], $post ? array( 'post' => $post ) : array() ) : $title;
		$og_desc  = ! empty( $social['og_description'] ) ? Variables::replace( $social['og_description'], $post ? array( 'post' => $post ) : array() ) : $description;
		$og_image = $this->resolve_social_image( $post, $social, 'og' );
		$og_type  = is_singular() && ! is_front_page() ? 'article' : 'website';

		if ( ! empty( $titles_cfg['og_enabled'] ) ) {
			echo '<meta property="og:locale" content="' . esc_attr( get_locale() ) . '" />' . "\n";
			echo '<meta property="og:type" content="' . esc_attr( $og_type ) . '" />' . "\n";
			if ( '' !== $og_title ) {
				echo '<meta property="og:title" content="' . esc_attr( $og_title ) . '" />' . "\n";
			}
			if ( '' !== $og_desc ) {
				echo '<meta property="og:description" content="' . esc_attr( $og_desc ) . '" />' . "\n";
			}
			if ( '' !== $canonical ) {
				echo '<meta property="og:url" content="' . esc_url( $canonical ) . '" />' . "\n";
			}
			echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";
			if ( $post instanceof \WP_Post && 'article' === $og_type ) {
				echo '<meta property="article:published_time" content="' . esc_attr( get_the_date( DATE_W3C, $post ) ) . '" />' . "\n";
				echo '<meta property="article:modified_time" content="' . esc_attr( get_the_modified_date( DATE_W3C, $post ) ) . '" />' . "\n";
			}
			if ( '' !== $og_image ) {
				echo '<meta property="og:image" content="' . esc_url( $og_image ) . '" />' . "\n";
			}
		}

		if ( ! empty( $titles_cfg['twitter_enabled'] ) ) {
			$use_fb   = ! isset( $social['twitter_use_fb'] ) || ! empty( $social['twitter_use_fb'] );
			$tw_card  = ! empty( $social['twitter_card_type'] ) ? $social['twitter_card_type'] : $titles_cfg['twitter_card_type'];
			$tw_title = ! $use_fb && ! empty( $social['twitter_title'] ) ? Variables::replace( $social['twitter_title'], $post ? array( 'post' => $post ) : array() ) : $og_title;
			$tw_desc  = ! $use_fb && ! empty( $social['twitter_description'] ) ? Variables::replace( $social['twitter_description'], $post ? array( 'post' => $post ) : array() ) : $og_desc;
			$tw_image = ! $use_fb && ! empty( $social['twitter_image'] ) ? $social['twitter_image'] : $og_image;

			echo '<meta name="twitter:card" content="' . esc_attr( $tw_card ) . '" />' . "\n";
			if ( '' !== $tw_title ) {
				echo '<meta name="twitter:title" content="' . esc_attr( $tw_title ) . '" />' . "\n";
			}
			if ( '' !== $tw_desc ) {
				echo '<meta name="twitter:description" content="' . esc_attr( $tw_desc ) . '" />' . "\n";
			}
			if ( '' !== $tw_image ) {
				echo '<meta name="twitter:image" content="' . esc_url( $tw_image ) . '" />' . "\n";
			}
		}

		echo "<!-- / VSA Smart SEO Suite -->\n";
	}

	/**
	 * Resolves dynamic title for the current request.
	 *
	 * @return string
	 */
	private function resolve_title() {
		$title = $this->resolve_base_title();
		$paged = max( 1, absint( get_query_var( 'paged' ) ), absint( get_query_var( 'page' ) ) );
		if ( '' !== $title && $paged > 1 ) {
			/* translators: %d: Current page number. */
			$label = sprintf( __( 'Page %d', 'vsa-smart-seo-suite' ), $paged );
			if ( false === strpos( $title, $label ) ) {
				$cfg   = Settings::get_titles();
				$title = $title . ' ' . trim( (string) $cfg['separator'] ) . ' ' . $label;
			}
		}
		return $title;
	}

	/**
	 * Resolves the SEO title for the current request before filters.
	 *
	 * @return string
	 */
	private function resolve_base_title() {
		$cfg          = Settings::get_titles();
		$blog_page_id = ( is_home() && ! is_front_page() ) ? (int) get_option( 'page_for_posts' ) : 0;
		if ( $blog_page_id ) {
			$custom = (string) get_post_meta( $blog_page_id, PostMeta::KEY_TITLE, true );
			$blog   = get_post( $blog_page_id );
			if ( $blog instanceof \WP_Post ) {
				return Variables::replace( '' !== $custom ? $custom : (string) $cfg['page_title'], array( 'post' => $blog ) );
			}
		}

		if ( is_front_page() || is_home() ) {
			if ( is_front_page() && is_singular() ) {
				$post = get_queried_object();
				if ( $post instanceof \WP_Post ) {
					$custom = (string) get_post_meta( $post->ID, PostMeta::KEY_TITLE, true );
					if ( '' !== $custom ) {
						return Variables::replace( $custom, array( 'post' => $post ) );
					}
				}
			}
			return Variables::replace( (string) $cfg['home_title'] );
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$custom = (string) get_post_meta( $post->ID, PostMeta::KEY_TITLE, true );
				if ( '' !== $custom ) {
					return Variables::replace( $custom, array( 'post' => $post ) );
				}
				$tpl = 'page' === $post->post_type ? $cfg['page_title'] : $cfg['post_title'];
				return Variables::replace( (string) $tpl, array( 'post' => $post ) );
			}
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$tpl = is_tag() ? $cfg['tag_title'] : $cfg['category_title'];
				return Variables::replace( (string) $tpl, array( 'term' => $term ) );
			}
		}

		if ( is_author() ) {
			$user = get_queried_object();
			if ( $user instanceof \WP_User ) {
				return Variables::replace( (string) $cfg['author_title'], array( 'user' => $user ) );
			}
		}

		if ( is_search() ) {
			return Variables::replace( (string) $cfg['search_title'] );
		}

		if ( is_404() ) {
			return Variables::replace( (string) $cfg['not_found_title'] );
		}

		return '';
	}

	/**
	 * Resolves dynamic meta description for the current request.
	 *
	 * @return string
	 */
	private function resolve_description() {
		$cfg          = Settings::get_titles();
		$blog_page_id = ( is_home() && ! is_front_page() ) ? (int) get_option( 'page_for_posts' ) : 0;
		if ( $blog_page_id ) {
			$custom = (string) get_post_meta( $blog_page_id, PostMeta::KEY_DESCRIPTION, true );
			$blog   = get_post( $blog_page_id );
			if ( $blog instanceof \WP_Post ) {
				$text = trim( Variables::replace( '' !== $custom ? $custom : (string) $cfg['page_description'], array( 'post' => $blog ) ) );
				if ( '' !== $text ) {
					return $text;
				}
				// The posts page usually has no content of its own.
				return sprintf(
					/* translators: 1: posts page title, 2: site name. */
					__( '%1$s: the latest articles and updates from %2$s.', 'vsa-smart-seo-suite' ),
					wp_strip_all_tags( get_the_title( $blog ) ),
					get_bloginfo( 'name' )
				);
			}
		}

		if ( is_front_page() || is_home() ) {
			if ( is_front_page() && is_singular() ) {
				$post = get_queried_object();
				if ( $post instanceof \WP_Post ) {
					$custom = (string) get_post_meta( $post->ID, PostMeta::KEY_DESCRIPTION, true );
					if ( '' !== $custom ) {
						return Variables::replace( $custom, array( 'post' => $post ) );
					}
				}
			}
			return Variables::replace( (string) $cfg['home_description'] );
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$custom = (string) get_post_meta( $post->ID, PostMeta::KEY_DESCRIPTION, true );
				if ( '' !== $custom ) {
					return Variables::replace( $custom, array( 'post' => $post ) );
				}
				$tpl = 'page' === $post->post_type ? $cfg['page_description'] : $cfg['post_description'];
				return Variables::replace( (string) $tpl, array( 'post' => $post ) );
			}
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$tpl = is_tag() ? $cfg['tag_description'] : $cfg['category_description'];
				if ( '' !== $tpl ) {
					return Variables::replace( (string) $tpl, array( 'term' => $term ) );
				}
				return wp_strip_all_tags( $term->description );
			}
		}

		return '';
	}

	/**
	 * Resolves canonical URL for current request.
	 *
	 * @return string
	 */
	private function resolve_canonical() {
		$url   = $this->resolve_base_canonical();
		$paged = max( 1, absint( get_query_var( 'paged' ) ) );
		if ( '' !== $url && $paged > 1 && ! is_singular() ) {
			$url = get_pagenum_link( $paged );
		}
		return $url;
	}

	/**
	 * Resolves the canonical URL for the current request before filters.
	 *
	 * @return string
	 */
	private function resolve_base_canonical() {
		if ( is_404() || is_search() ) {
			return '';
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$custom = (string) get_post_meta( $post->ID, PostMeta::KEY_CANONICAL, true );
				if ( '' !== $custom ) {
					return $custom;
				}
				return (string) get_permalink( $post );
			}
		}

		if ( is_front_page() ) {
			return home_url( '/' );
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$link = get_term_link( $term );
				return is_wp_error( $link ) ? '' : (string) $link;
			}
		}

		if ( is_author() ) {
			return get_author_posts_url( get_queried_object_id() );
		}

		if ( is_home() ) {
			$blog_page_id = (int) get_option( 'page_for_posts' );
			return $blog_page_id ? (string) get_permalink( $blog_page_id ) : home_url( '/' );
		}

		if ( is_post_type_archive() ) {
			$link = get_post_type_archive_link( (string) get_query_var( 'post_type' ) );
			return $link ? (string) $link : '';
		}

		if ( is_day() ) {
			return (string) get_day_link( (int) get_query_var( 'year' ), (int) get_query_var( 'monthnum' ), (int) get_query_var( 'day' ) );
		}
		if ( is_month() ) {
			return (string) get_month_link( (int) get_query_var( 'year' ), (int) get_query_var( 'monthnum' ) );
		}
		if ( is_year() ) {
			return (string) get_year_link( (int) get_query_var( 'year' ) );
		}

		return '';
	}

	/**
	 * Resolves social preview image URL (custom OG -> featured image -> default social image).
	 *
	 * @param \WP_Post|null        $post   Current post.
	 * @param array<string, mixed> $social Social meta array.
	 * @param string               $net    Network ('og' or 'twitter').
	 * @return string
	 */
	private function resolve_social_image( $post, array $social, $net ) {
		if ( 'og' === $net && ! empty( $social['og_image'] ) ) {
			return (string) $social['og_image'];
		}
		if ( $post instanceof \WP_Post && has_post_thumbnail( $post ) ) {
			$img = get_the_post_thumbnail_url( $post, 'full' );
			if ( $img ) {
				return (string) $img;
			}
		}
		$titles_cfg = Settings::get_titles();
		return ! empty( $titles_cfg['default_social_image'] ) ? (string) $titles_cfg['default_social_image'] : '';
	}
}
