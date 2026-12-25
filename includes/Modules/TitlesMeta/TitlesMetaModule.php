<?php
/**
 * Titles, Meta, Robots, Canonical, Open Graph & Twitter/X Cards Module.
 *
 * @package VSA\SmartSeoSuite\Modules\TitlesMeta
 */

namespace VSA\SmartSeoSuite\Modules\TitlesMeta;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\PostImages;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Database\RedirectRepository;
use VSA\SmartSeoSuite\Modules\Redirections\RedirectionsModule;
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

		// Jetpack adds social tags of its own, except beside the SEO plugins it knows.
		$saved = get_option( Settings::OPTION_TITLES ); // Not get_titles(): it is too early for translated defaults.
		$saved = is_array( $saved ) ? $saved : array();
		if ( $saved['og_enabled'] ?? true ) {
			add_filter( 'jetpack_enable_open_graph', '__return_false', 99 );
		}
		if ( $saved['twitter_enabled'] ?? true ) {
			add_filter( 'jetpack_disable_twitter_cards', '__return_true', 99 );
		}
	}

	/**
	 * Executes per-post redirect if configured on the singular post.
	 *
	 * @return void
	 */
	public function maybe_handle_post_redirect() {
		// The author must still be able to preview the post.
		if ( is_admin() || is_preview() || is_customize_preview() ) {
			return;
		}
		$post = self::get_seo_post();
		if ( ! $post ) {
			return;
		}
		$redirect = PostMeta::decode_input( get_post_meta( $post->ID, PostMeta::KEY_REDIRECT, true ) );
		if ( ! is_array( $redirect ) || empty( $redirect['enabled'] ) || empty( $redirect['destination_url'] ) ) {
			return;
		}

		$request = RedirectionsModule::get_relative_request_path();
		$dest    = RedirectRepository::absolute_destination( esc_url_raw( (string) $redirect['destination_url'] ), $request );
		$code    = isset( $redirect['status_code'] ) ? absint( $redirect['status_code'] ) : 301;
		if ( ! in_array( $code, array( 301, 302, 307 ), true ) ) {
			$code = 301;
		}
		// A post that redirects to itself would never open.
		if ( '' === $dest || RedirectRepository::is_same_page( $dest, $request ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Admin-configured SEO redirect may target external URLs.
		wp_redirect( $dest, $code );
		exit;
	}

	/**
	 * Returns the post or page whose SEO settings apply to the current request: the post itself, the page
	 * chosen to list the blog posts, or the WooCommerce shop page. The last two are archives for WordPress.
	 *
	 * @return \WP_Post|null
	 */
	public static function get_seo_post() {
		if ( is_singular() ) {
			$post = get_queried_object();
			return $post instanceof \WP_Post ? $post : null;
		}
		$page_id = 0;
		if ( is_search() ) {
			return null;
		} elseif ( is_home() && ! is_front_page() ) {
			$page_id = (int) get_option( 'page_for_posts' );
		} elseif ( function_exists( 'is_shop' ) && function_exists( 'wc_get_page_id' ) && is_shop() ) {
			$page_id = (int) wc_get_page_id( 'shop' );
		}
		$page = $page_id > 0 ? get_post( $page_id ) : null;
		return $page instanceof \WP_Post ? $page : null;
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
		// WordPress prints this value as it is, and it can hold what a visitor typed in the search box.
		return '' !== $resolved ? esc_html( $resolved ) : $title;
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

		$post = self::get_seo_post();
		if ( $post ) {
			$meta     = PostMeta::get_all( $post->ID );
			$post_rob = $meta['robots'];
			$adv_rob  = $meta['advanced_robots'];

			if ( PostMeta::is_noindex( $post->ID ) ) {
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
		$canonical   = self::get_canonical_url();

		echo "\n<!-- VSA Smart SEO Suite v" . esc_html( VSA_SEO_VERSION ) . " -->\n";

		if ( '' !== $description ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}

		if ( '' !== $canonical ) {
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
		}

		$post = self::get_seo_post();
		$meta = $post ? PostMeta::get_all( $post->ID ) : null;

		$social   = $meta ? $meta['social'] : array();
		$og_title = ! empty( $social['og_title'] ) ? Variables::replace( $social['og_title'], $post ? array( 'post' => $post ) : array() ) : $title;
		$og_desc  = ! empty( $social['og_description'] ) ? Variables::replace( $social['og_description'], $post ? array( 'post' => $post ) : array() ) : $description;
		$og_image = $this->resolve_social_image( $post, $social );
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
			if ( $post && 'article' === $og_type ) {
				echo '<meta property="article:published_time" content="' . esc_attr( get_the_date( DATE_W3C, $post ) ) . '" />' . "\n";
				echo '<meta property="article:modified_time" content="' . esc_attr( get_the_modified_date( DATE_W3C, $post ) ) . '" />' . "\n";
			}
			if ( '' !== $og_image['url'] ) {
				echo '<meta property="og:image" content="' . esc_url( $og_image['url'] ) . '" />' . "\n";
			}
			if ( $og_image['width'] > 0 && $og_image['height'] > 0 ) {
				// With its size, Facebook shows the picture already when the page is shared for the first time.
				echo '<meta property="og:image:width" content="' . absint( $og_image['width'] ) . '" />' . "\n";
				echo '<meta property="og:image:height" content="' . absint( $og_image['height'] ) . '" />' . "\n";
			}
		}

		if ( ! empty( $titles_cfg['twitter_enabled'] ) ) {
			$use_fb   = ! isset( $social['twitter_use_fb'] ) || ! empty( $social['twitter_use_fb'] );
			$tw_card  = ! empty( $social['twitter_card_type'] ) ? $social['twitter_card_type'] : $titles_cfg['twitter_card_type'];
			$tw_title = ! $use_fb && ! empty( $social['twitter_title'] ) ? Variables::replace( $social['twitter_title'], $post ? array( 'post' => $post ) : array() ) : $og_title;
			$tw_desc  = ! $use_fb && ! empty( $social['twitter_description'] ) ? Variables::replace( $social['twitter_description'], $post ? array( 'post' => $post ) : array() ) : $og_desc;
			$tw_image = ! $use_fb && ! empty( $social['twitter_image'] ) ? $social['twitter_image'] : $og_image['url'];

			echo '<meta name="twitter:card" content="' . esc_attr( $tw_card ) . '" />' . "\n";
			if ( preg_match( '~(?:twitter|x)\.com/@?(\w+)~i', (string) Settings::get_general()['social_twitter'], $account ) ) {
				echo '<meta name="twitter:site" content="' . esc_attr( '@' . $account[1] ) . '" />' . "\n";
			}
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
	 * Returns the title and description templates of a post that has no text of its own.
	 *
	 * @param \WP_Post $post Post.
	 * @return array{title: string, description: string}
	 */
	public static function get_templates( \WP_Post $post ) {
		$cfg    = Settings::get_titles();
		$prefix = 'page' === $post->post_type ? 'page' : 'post';
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID ) {
			$prefix = 'home';
		}
		return array(
			'title'       => (string) $cfg[ $prefix . '_title' ],
			'description' => (string) $cfg[ $prefix . '_description' ],
		);
	}

	/**
	 * Resolves the SEO title for the current request before filters.
	 *
	 * @return string
	 */
	private function resolve_base_title() {
		$cfg  = Settings::get_titles();
		$post = self::get_seo_post();
		if ( $post ) {
			$custom = (string) get_post_meta( $post->ID, PostMeta::KEY_TITLE, true );
			if ( '' !== $custom ) {
				return Variables::replace( $custom, array( 'post' => $post ) );
			}
		}

		if ( is_front_page() || ( is_home() && ! $post ) ) {
			return Variables::replace( (string) $cfg['home_title'] );
		}

		if ( $post ) {
			return Variables::replace( self::get_templates( $post )['title'], array( 'post' => $post ) );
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
		$cfg  = Settings::get_titles();
		$post = self::get_seo_post();
		if ( $post ) {
			$custom = (string) get_post_meta( $post->ID, PostMeta::KEY_DESCRIPTION, true );
			if ( '' !== $custom ) {
				return Variables::replace( $custom, array( 'post' => $post ) );
			}
		}

		if ( is_front_page() || ( is_home() && ! $post ) ) {
			return Variables::replace( (string) $cfg['home_description'] );
		}

		if ( $post ) {
			$text = Variables::replace( self::get_templates( $post )['description'], array( 'post' => $post ) );
			if ( '' === $text && is_home() ) {
				// The posts page usually has no content of its own.
				$text = sprintf(
					/* translators: 1: posts page title, 2: site name. */
					__( '%1$s: the latest articles and updates from %2$s.', 'vsa-smart-seo-suite' ),
					Variables::plain_title( $post ),
					Variables::decode( get_bloginfo( 'name' ) )
				);
			}
			return $text;
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$tpl = is_tag() ? $cfg['tag_description'] : $cfg['category_description'];
				if ( '' !== $tpl ) {
					return Variables::replace( (string) $tpl, array( 'term' => $term ) );
				}
				return Variables::summary( $term->description );
			}
		}

		return '';
	}

	/**
	 * Returns the canonical URL of the current request, or '' where there is none (404 and search pages).
	 *
	 * @return string
	 */
	public static function get_canonical_url() {
		// Page 2 of a list, or of a post split with "Page break" blocks, is a page of its own.
		$number = absint( get_query_var( is_singular() ? 'page' : 'paged' ) );
		$post   = self::get_seo_post();
		$custom = $post ? (string) get_post_meta( $post->ID, PostMeta::KEY_CANONICAL, true ) : '';
		if ( '' !== $custom && ( is_singular() || $number < 2 ) ) {
			return $custom;
		}

		$url = self::resolve_base_canonical();
		return '' !== $url ? self::add_page_number( $url, $number, is_singular() && ! is_front_page() ) : '';
	}

	/**
	 * Adds a page number to an address. The address of the request itself is not used, because it can carry
	 * tracking parameters.
	 *
	 * @param string $url     Address of the first page.
	 * @param int    $number  Page number.
	 * @param bool   $in_post Whether it is a page of a split post ("/post/2/") rather than of a list ("/page/2/").
	 * @return string
	 */
	private static function add_page_number( $url, $number, $in_post ) {
		global $wp_rewrite;
		if ( $number < 2 ) {
			return $url;
		}
		if ( ! $wp_rewrite->using_permalinks() || false !== strpos( $url, '?' ) ) {
			return add_query_arg( $in_post ? 'page' : 'paged', $number, $url );
		}
		$path = $in_post ? (string) $number : $wp_rewrite->pagination_base . '/' . $number;
		return trailingslashit( $url ) . user_trailingslashit( $path, $in_post ? 'single_paged' : 'paged' );
	}

	/**
	 * Resolves the canonical URL of the first page of the current request.
	 *
	 * @return string
	 */
	private static function resolve_base_canonical() {
		if ( is_404() || is_search() ) {
			return '';
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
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
			$types = (array) get_query_var( 'post_type' );
			$link  = get_post_type_archive_link( (string) reset( $types ) );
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
	 * Returns the picture shown with a shared link: the one chosen for the post, else the main picture of the
	 * post, else the default picture, else the site logo.
	 *
	 * @param \WP_Post|null        $post   Current post.
	 * @param array<string, mixed> $social Social settings of the post.
	 * @return array{url: string, width: int, height: int}
	 */
	private function resolve_social_image( $post, array $social ) {
		$chosen = isset( $social['og_image'] ) ? (string) $social['og_image'] : '';
		if ( '' === $chosen && $post ) {
			$image = PostImages::get_main( $post, true );
			if ( '' !== $image['url'] ) {
				return $image;
			}
		}
		return array(
			'url'    => '' !== $chosen ? $chosen : self::get_default_social_image(),
			'width'  => 0,
			'height' => 0,
		);
	}

	/**
	 * Returns the picture that is shared for a page without one: the default picture, or else the logo of the site.
	 *
	 * @return string
	 */
	public static function get_default_social_image() {
		$chosen = (string) Settings::get_titles()['default_social_image'];
		return '' !== $chosen ? $chosen : Settings::get_logo_url();
	}
}
