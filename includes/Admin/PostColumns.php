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
		foreach ( PostMeta::get_post_types() as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( __CLASS__, 'add_columns' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( __CLASS__, 'render_column' ), 10, 2 );
			add_filter( "manage_edit-{$post_type}_sortable_columns", array( __CLASS__, 'add_sortable_column' ) );
		}
		add_filter( 'posts_clauses', array( __CLASS__, 'sort_by_score' ), 10, 2 );
	}

	/**
	 * Lets the list be sorted by score with a click on the title of the column.
	 *
	 * @param array<string, mixed> $columns Sortable columns.
	 * @return array<string, mixed>
	 */
	public static function add_sortable_column( array $columns ) {
		$columns['vsa_seo_score'] = 'vsa_seo_score';
		return $columns;
	}

	/**
	 * Sorts the list by score. Posts without a score come last.
	 *
	 * @param array<string, string> $clauses Parts of the SQL query.
	 * @param \WP_Query             $query   Query.
	 * @return array<string, string>
	 */
	public static function sort_by_score( array $clauses, \WP_Query $query ) {
		global $wpdb;
		if ( ! is_admin() || ! $query->is_main_query() || 'vsa_seo_score' !== $query->get( 'orderby' ) ) {
			return $clauses;
		}
		$direction          = 'ASC' === strtoupper( (string) $query->get( 'order' ) ) ? 'ASC' : 'DESC';
		$clauses['join']   .= $wpdb->prepare( ' LEFT JOIN %i AS vsa_seo_score ON vsa_seo_score.post_id = %i.ID AND vsa_seo_score.meta_key = %s', $wpdb->postmeta, $wpdb->posts, PostMeta::KEY_SCORE );
		$clauses['orderby'] = $wpdb->prepare( 'COALESCE( vsa_seo_score.meta_value + 0, 0 ) = 0, vsa_seo_score.meta_value + 0 ' . $direction . ', %i.ID DESC', $wpdb->posts ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- ASC or DESC.
		return $clauses;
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
	 * Adds the columns for the score, the focus keyword and the links.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public static function add_columns( array $columns ) {
		$columns['vsa_seo_score']   = __( 'SEO Score', 'vsa-smart-seo-suite' );
		$columns['vsa_seo_details'] = __( 'Focus Keyword', 'vsa-smart-seo-suite' );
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
				echo '<span class="vsa-seo-col-pill is-none" title="' . esc_attr__( 'No score yet. Open the post in the editor, or score all posts at once with the Auto SEO Audit.', 'vsa-smart-seo-suite' ) . '">' . esc_html__( 'N/A', 'vsa-smart-seo-suite' ) . '</span>';
				return;
			}
			$class = $score >= 81 ? 'is-good' : ( $score >= 51 ? 'is-ok' : 'is-poor' );
			echo '<span class="vsa-seo-col-pill ' . esc_attr( $class ) . '">' . esc_html( $score . ' / 100' ) . '</span>';
			return;
		}

		if ( 'vsa_seo_details' === $column_name ) {
			$kw_data = PostMeta::decode_input( get_post_meta( $post_id, PostMeta::KEY_KEYWORDS, true ) );
			$primary = ! empty( $kw_data['primary'] ) ? (string) $kw_data['primary'] : '';
			$is_pil  = '1' === (string) get_post_meta( $post_id, PostMeta::KEY_PILLAR, true );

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
			$c           = isset( self::$batch_links[ $post_id ] ) ? self::$batch_links[ $post_id ] : array(
				'incoming_internal' => 0,
				'outgoing_internal' => 0,
				'outgoing_external' => 0,
			);
			$explanation = sprintf(
				/* translators: 1: links from other posts, 2: links to other posts, 3: links to other websites. */
				__( 'Links from other posts to this one: %1$d. Links from this post to others: %2$d. Links to other websites: %3$d.', 'vsa-smart-seo-suite' ),
				$c['incoming_internal'],
				$c['outgoing_internal'],
				$c['outgoing_external']
			);
			echo '<span title="' . esc_attr( $explanation ) . '">' . esc_html( $c['incoming_internal'] . ' / ' . $c['outgoing_internal'] . ' / ' . $c['outgoing_external'] ) . '</span>';
		}
	}
}
