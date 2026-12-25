<?php
/**
 * Smart 404 page: suggests posts that match the words of the missing link.
 *
 * @package VSA\SmartSeoSuite
 */

namespace VSA\SmartSeoSuite\Modules\RelatedPosts;

use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;
use VSA\SmartSeoSuite\Modules\Statistics\StatisticsModule;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a search box and post cards to the theme's own 404 page.
 */
class NotFoundPage {

	const BLOCK = 'vsa-seo/not-found-suggestions';

	/**
	 * Card renderer.
	 *
	 * @var RelatedPostsModule
	 */
	private $cards;

	/**
	 * Set once the suggestions are printed, so they never show twice.
	 *
	 * @var bool
	 */
	private $done = false;

	/**
	 * True once the theme has printed its own search box on this page.
	 *
	 * @var bool
	 */
	private $theme_has_search = false;

	/**
	 * Constructor.
	 *
	 * @param RelatedPostsModule $cards Card renderer.
	 */
	public function __construct( RelatedPostsModule $cards ) {
		$this->cards = $cards;
	}

	/**
	 * Registers hooks when the feature is switched on.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'init', array( $this, 'init' ), 5 );
	}

	/**
	 * Hooks in when the feature is on (settings are read at init, after translations load).
	 *
	 * @return void
	 */
	public function init() {
		$cfg = Settings::get_related();
		if ( empty( $cfg['smart_404'] ) ) {
			return;
		}
		$this->register_block();
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'template_include', array( $this, 'prepare_block_template' ), 99 );
		add_action( 'get_footer', array( $this, 'print_classic' ), 1 );
		add_filter( 'get_search_form', array( $this, 'note_search' ) );
		add_filter( 'render_block_core/search', array( $this, 'note_search' ) );
	}

	/**
	 * Server-rendered block used to place the suggestions in block themes.
	 *
	 * @return void
	 */
	public function register_block() {
		if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( self::BLOCK ) ) {
			register_block_type(
				self::BLOCK,
				array(
					'render_callback' => array( $this, 'render' ),
				)
			);
		}
	}

	/**
	 * Loads the card styles on 404 pages.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( is_404() && ! $this->is_asset_request() ) {
			wp_enqueue_style( 'vsa-seo-related', VSA_SEO_URL . 'assets/css/related-posts.css', array(), VSA_SEO_VERSION );
		}
	}

	/**
	 * Block themes: inserts the suggestions block before the footer of the 404 template.
	 *
	 * @param string $template Template file.
	 * @return string
	 */
	public function prepare_block_template( $template ) {
		global $_wp_current_template_content;
		if ( ! is_404() || ! wp_is_block_theme() || ! is_string( $_wp_current_template_content ) || '' === $_wp_current_template_content ) {
			return $template;
		}
		$block = '<!-- wp:' . self::BLOCK . ' /-->';
		if ( preg_match( '/<!--\s*wp:template-part\s+\{[^}]*"slug"\s*:\s*"footer"/', $_wp_current_template_content, $m, PREG_OFFSET_CAPTURE ) ) {
			$pos                          = (int) $m[0][1];
			$_wp_current_template_content = substr( $_wp_current_template_content, 0, $pos ) . $block . substr( $_wp_current_template_content, $pos ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		} else {
			$_wp_current_template_content .= $block; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		return $template;
	}

	/**
	 * Classic themes: prints the suggestions after the theme's 404 content, before the footer.
	 *
	 * @return void
	 */
	public function print_classic() {
		if ( ! is_404() || wp_is_block_theme() ) {
			return;
		}
		echo $this->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in render().
	}

	/**
	 * Notes that the theme already shows a search box, so a second one is not added.
	 *
	 * @param string $html Search form markup.
	 * @return string
	 */
	public function note_search( $html ) {
		if ( ! $this->done ) {
			$this->theme_has_search = true;
		}
		return $html;
	}

	/**
	 * Builds the search box and the cards.
	 *
	 * @return string
	 */
	public function render() {
		if ( $this->done || ! is_404() || $this->is_asset_request() ) {
			return '';
		}
		$this->done = true;

		$cfg   = Settings::get_related();
		$limit = max( 1, min( 12, absint( $cfg['limit_404'] ) ) );
		$posts = $this->find_posts( $this->request_terms(), (array) $cfg['post_types'], $limit );

		$html = '';
		if ( ! empty( $cfg['search_404'] ) && ! $this->theme_has_search ) {
			$block = array(
				'label'      => __( 'Search', 'vsa-smart-seo-suite' ),
				'showLabel'  => false,
				'buttonText' => __( 'Search', 'vsa-smart-seo-suite' ),
			);
			$form  = wp_is_block_theme()
				? do_blocks( '<!-- wp:search ' . wp_json_encode( $block ) . ' /-->' )
				: get_search_form( array( 'echo' => false ) );
			$html .= '<div class="vsa-seo-404-search">' . $form . '</div>';
		}
		$html .= $this->cards->cards_html( $posts, $cfg, (string) $cfg['heading_404'], 'vsa-seo-related vsa-seo-404-related' );

		return '' === $html ? '' : '<div class="vsa-seo-404">' . $html . '</div>';
	}

	/**
	 * True when the missing URL is a file such as an image or script, not a page.
	 *
	 * @return bool
	 */
	private function is_asset_request() {
		$path = $this->request_path();
		return (bool) preg_match( '/\.(jpe?g|png|gif|webp|avif|svg|ico|bmp|css|js|map|json|xml|txt|woff2?|ttf|eot|otf|mp4|mp3|pdf|zip|gz|env|ini|log|bak|sql)$/i', $path );
	}

	/**
	 * Path of the current request, without the query string.
	 *
	 * @return string
	 */
	private function request_path() {
		global $wp;
		$path = ( $wp instanceof \WP && is_string( $wp->request ) ) ? $wp->request : '';
		return trim( rawurldecode( $path ), '/' );
	}

	/**
	 * Meaningful words from the missing URL. Crawlers and requests for scripts get none, because searching the
	 * posts for each of their addresses would only slow the site down.
	 *
	 * @return string[]
	 */
	private function request_terms() {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$path  = $this->request_path();
		if ( StatisticsModule::is_bot( $agent ) || preg_match( '/\.(php\d?|phtml|aspx?|jsp|cgi)$/i', $path ) ) {
			return array();
		}
		$path = mb_strtolower( (string) preg_replace( '/\.html?$/i', '', $path ) );
		$bits = preg_split( '/[\s\-_\/\.\+,~%]+/u', $path );
		$stop = array( 'the', 'and', 'for', 'with', 'from', 'that', 'this', 'are', 'was', 'were', 'you', 'your', 'our', 'how', 'what', 'why', 'when', 'where', 'who', 'into', 'about', 'page', 'post', 'posts', 'category', 'tag', 'author', 'amp', 'feed', 'index', 'html', 'www', 'http', 'https', 'wp', 'content', 'uploads', 'admin', 'blog' );

		$terms = array();
		foreach ( (array) $bits as $bit ) {
			$bit = trim( (string) $bit );
			if ( mb_strlen( $bit ) < 3 || is_numeric( $bit ) || in_array( $bit, $stop, true ) ) {
				continue;
			}
			$terms[ $bit ] = true;
			if ( count( $terms ) >= 6 ) {
				break;
			}
		}
		return array_keys( $terms );
	}

	/**
	 * Finds posts that match the words best, then fills up with the latest posts.
	 *
	 * @param string[] $terms Words from the URL.
	 * @param string[] $types Post types to show.
	 * @param int      $limit Number of cards.
	 * @return \WP_Post[]
	 */
	private function find_posts( array $terms, array $types, $limit ) {
		$types = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );
		if ( empty( $types ) ) {
			$types = array( 'post' );
		}
		$key = 'vsa_seo_404_' . md5( wp_json_encode( array( $terms, $types, $limit ) ) . '|' . get_option( RelatedPostsModule::OPTION_CACHE_VER, '0' ) );
		$ids = get_transient( $key );
		if ( ! is_array( $ids ) ) {
			$ids = self::query_posts( $terms, $types, $limit * 2 );
			set_transient( $key, $ids, 12 * HOUR_IN_SECONDS );
		}

		$posts = array();
		foreach ( $ids as $id ) {
			$p = get_post( (int) $id );
			if ( $p instanceof \WP_Post && 'publish' === $p->post_status && '' === (string) $p->post_password && ! PostMeta::is_noindex( $p->ID ) ) {
				$posts[] = $p;
			}
		}
		return array_slice( $posts, 0, $limit );
	}

	/**
	 * Returns published posts with a single query: the best matches first, then the latest posts. A word in the
	 * title counts three times as much as one in the text.
	 *
	 * @param string[] $terms Words.
	 * @param string[] $types Post types.
	 * @param int      $limit Maximum number of posts.
	 * @return array<int, int>
	 */
	private static function query_posts( array $terms, array $types, $limit ) {
		global $wpdb;

		$terms  = $terms ? $terms : array( '' ); // Without words all posts match alike, so the latest come first.
		$in     = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$score  = implode( ' + ', array_fill( 0, count( $terms ), '(post_title LIKE %s) * 3 + (post_content LIKE %s)' ) );
		$values = array_merge( array( $wpdb->posts ), $types );
		foreach ( $terms as $term ) {
			$like = '%' . $wpdb->esc_like( $term ) . '%';
			array_push( $values, $like, $like );
		}
		$values[] = $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in and $score hold placeholders only, one for each entry of $values; find_posts() caches the result.
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_type IN ($in) AND post_status = 'publish' AND post_password = '' ORDER BY $score DESC, post_date DESC LIMIT %d", $values ) ) );
	}
}
