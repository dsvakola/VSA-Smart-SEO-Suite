<?php
/**
 * Admin Post List SEO Score & Details columns.
 *
 * @package VSA\SmartSeoSuite\Admin
 */

namespace VSA\SmartSeoSuite\Admin;

use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Database\LinkRepository;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Class PostColumns
 */
final class PostColumns {

	/**
	 * Cached batch link counts for current WP_List_Table screen.
	 *
	 * @var array<int, array<string, int>>|null
	 */
	private static $batch_links = null;

	/**
	 * Hooks columns across public post types.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register_columns' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_column_styles' ) );
	}

	/**
	 * Registers column filters for all public post types.
	 *
	 * @return void
	 */
	public static function register_columns() {
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $post_types['attachment'] );

		foreach ( $post_types as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( __CLASS__, 'add_columns' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( __CLASS__, 'render_column' ), 10, 2 );
		}
	}

	/**
	 * Enqueues editor.css on edit.php so score pills render cleanly.
	 *
	 * @param string $hook_suffix Current admin hook.
	 * @return void
	 */
	public static function enqueue_column_styles( $hook_suffix ) {
		if ( 'edit.php' !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style(
			'vsa-seo-editor',
			VSA_SEO_URL . 'assets/css/editor.css',
			array(),
			VSA_SEO_VERSION
		);
	}

	/**
	 * Adds SEO Score and SEO Details columns.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public static function add_columns( array $columns ) {
		$columns['vsa_seo_score']   = __( 'SEO Score', 'vsa-smart-seo-suite' );
		$columns['vsa_seo_details'] = __( 'SEO Focus Keyword', 'vsa-smart-seo-suite' );
		if ( Settings::is_module_enabled( 'link_counter' ) ) {
			$columns['vsa_seo_links'] = __( 'Links (In / Out / Ext)', 'vsa-smart-seo-suite' );
		}
		return $columns;
	}

	/**
	 * Renders SEO column cell contents.
	 *
	 * @param string $column_name Column identifier.
	 * @param int    $post_id     Post ID.
	 * @return void
	 */
	public static function render_column( $column_name, $post_id ) {
		if ( 'vsa_seo_score' === $column_name ) {
			$score = absint( get_post_meta( $post_id, PostMeta::KEY_SCORE, true ) );
			if ( 0 === $score ) {
				echo '<span class="vsa-seo-col-pill is-none" title="' . esc_attr__( 'Not audited yet. Open the Auto SEO Audit tab to score all posts at once.', 'vsa-smart-seo-suite' ) . '">' . esc_html__( 'N/A', 'vsa-smart-seo-suite' ) . '</span>';
				return;
			}
			$class = $score >= 81 ? 'is-good' : ( $score >= 51 ? 'is-ok' : 'is-poor' );
			echo '<span class="vsa-seo-col-pill ' . esc_attr( $class ) . '">' . esc_html( $score . ' / 100' ) . '</span>';
			return;
		}

		if ( 'vsa_seo_details' === $column_name ) {
			$kw_data  = PostMeta::decode_input( get_post_meta( $post_id, PostMeta::KEY_KEYWORDS, true ) );
			$primary  = ! empty( $kw_data['primary'] ) ? (string) $kw_data['primary'] : '';
			$is_pil   = '1' === (string) get_post_meta( $post_id, PostMeta::KEY_PILLAR, true );

			if ( '' !== $primary ) {
				echo '<strong>' . esc_html( $primary ) . '</strong>';
				if ( ! empty( $kw_data['secondary'] ) && is_array( $kw_data['secondary'] ) ) {
					echo '<div class="description">' . esc_html(
						sprintf(
							/* translators: %d: Number of secondary focus keywords. */
							__( '+%d secondary keyword(s)', 'vsa-smart-seo-suite' ),
							count( $kw_data['secondary'] )
						)
					) . '</div>';
				}
			} else {
				echo '<span class="description">' . esc_html__( 'Not set', 'vsa-smart-seo-suite' ) . '</span>';
			}

			if ( $is_pil ) {
				echo '<div><span class="vsa-seo-pillar-tag">' . esc_html__( 'Pillar Content', 'vsa-smart-seo-suite' ) . '</span></div>';
			}
			return;
		}

		if ( 'vsa_seo_links' === $column_name ) {
			if ( null === self::$batch_links ) {
				global $wp_query;
				$ids = array();
				if ( $wp_query instanceof \WP_Query && ! empty( $wp_query->posts ) ) {
					$ids = wp_list_pluck( $wp_query->posts, 'ID' );
				}
				self::$batch_links = LinkRepository::get_counts_batch( ! empty( $ids ) ? $ids : array( $post_id ) );
			}
			$c = isset( self::$batch_links[ $post_id ] ) ? self::$batch_links[ $post_id ] : array(
				'incoming_internal' => 0,
				'outgoing_internal' => 0,
				'outgoing_external' => 0,
			);
			echo esc_html( $c['incoming_internal'] . ' / ' . $c['outgoing_internal'] . ' / ' . $c['outgoing_external'] );
		}
	}
}
