<?php
/**
 * Database repository for internal and external link counts and suggestions.
 *
 * @package VSA\SmartSeoSuite\Database
 */

namespace VSA\SmartSeoSuite\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class LinkRepository
 */
final class LinkRepository {

	/**
	 * Returns links table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'vsa_seo_links';
	}

	/**
	 * Replaces parsed links for a given post.
	 *
	 * @param int                               $post_id Post ID.
	 * @param array<int, array<string, mixed>>  $links   Parsed link records.
	 * @return void
	 */
	public static function replace_post_links( $post_id, array $links ) {
		global $wpdb;

		$post_id = absint( $post_id );
		$table   = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'post_id' => $post_id ), array( '%d' ) );

		$rows = array();
		foreach ( $links as $link ) {
			$rows[] = $wpdb->prepare(
				'(%d, %d, %s, %s, %d)',
				$post_id,
				absint( isset( $link['target_post_id'] ) ? $link['target_post_id'] : 0 ),
				substr( esc_url_raw( (string) $link['target_url'] ), 0, 500 ),
				'external' === $link['link_type'] ? 'external' : 'internal',
				! empty( $link['is_nofollow'] ) ? 1 : 0
			);
		}

		// Insert in chunks with one query per chunk instead of one per link.
		foreach ( array_chunk( $rows, 100 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Rows are individually prepared above.
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (post_id, target_post_id, target_url, link_type, is_nofollow) VALUES ', $table ) . implode( ',', $chunk ) );
		}
	}

	/**
	 * Removes all link rows for a deleted post (outgoing, and incoming references).
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function delete_post_links( $post_id ) {
		global $wpdb;
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table(), array( 'post_id' => $post_id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( self::table(), array( 'target_post_id' => 0 ), array( 'target_post_id' => $post_id ), array( '%d' ), array( '%d' ) );
	}

	/**
	 * Returns outgoing internal, outgoing external, and incoming internal counts for a batch of post IDs.
	 *
	 * @param array<int, int> $post_ids Post IDs.
	 * @return array<int, array<string, int>>
	 */
	public static function get_counts_batch( array $post_ids ) {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $post_ids ) ) );
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = array(
				'outgoing_internal' => 0,
				'outgoing_external' => 0,
				'incoming_internal' => 0,
			);
		}
		if ( empty( $ids ) ) {
			return $out;
		}

		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// Outgoing link counts grouped by post_id and link_type.
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN list safely built from %d placeholders.
		$sql_out = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is strictly %d repeat list.
			"SELECT post_id, link_type, COUNT(*) AS cnt FROM %i WHERE post_id IN ($placeholders) GROUP BY post_id, link_type",
			...array_merge( array( $table ), $ids )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$out_rows = $wpdb->get_results( $sql_out, ARRAY_A );
		if ( is_array( $out_rows ) ) {
			foreach ( $out_rows as $r ) {
				$pid = (int) $r['post_id'];
				if ( isset( $out[ $pid ] ) ) {
					$key                = 'external' === $r['link_type'] ? 'outgoing_external' : 'outgoing_internal';
					$out[ $pid ][ $key ] = (int) $r['cnt'];
				}
			}
		}

		// Incoming internal links grouped by target_post_id.
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN list safely built from %d placeholders.
		$sql_in = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is strictly %d repeat list.
			"SELECT target_post_id, COUNT(*) AS cnt FROM %i WHERE target_post_id IN ($placeholders) AND link_type = %s GROUP BY target_post_id",
			...array_merge( array( $table ), $ids, array( 'internal' ) )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$in_rows = $wpdb->get_results( $sql_in, ARRAY_A );
		if ( is_array( $in_rows ) ) {
			foreach ( $in_rows as $r ) {
				$tid = (int) $r['target_post_id'];
				if ( isset( $out[ $tid ] ) ) {
					$out[ $tid ]['incoming_internal'] = (int) $r['cnt'];
				}
			}
		}

		return $out;
	}

	/**
	 * Returns suggested internal posts to link to based on keyword and shared categories/tags.
	 *
	 * @param int    $post_id Current post ID.
	 * @param string $keyword Optional focus keyword.
	 * @param int    $limit   Max suggestions.
	 * @return array<int, array<string, string>>
	 */
	public static function get_suggestions( $post_id, $keyword = '', $limit = 6 ) {
		global $wpdb;

		$post_id = absint( $post_id );
		$limit   = max( 1, min( 15, absint( $limit ) ) );
		$table   = self::table();

		// Exclude posts already linked internally from this post.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$already_linked = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT target_post_id FROM %i WHERE post_id = %d AND target_post_id > 0',
				$table,
				$post_id
			)
		);
		$exclude = array_merge( array( $post_id ), array_map( 'absint', is_array( $already_linked ) ? $already_linked : array() ) );

		$query_args = array(
			'post_type'      => array( 'post', 'page' ),
			'post_status'    => 'publish',
			'posts_per_page' => min( 50, $limit + count( $exclude ) ),
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);

		$keyword = sanitize_text_field( (string) $keyword );
		if ( '' !== $keyword ) {
			$query_args['s'] = $keyword;
		} else {
			$cats = wp_get_post_categories( $post_id );
			if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
				$query_args['category__in'] = $cats;
			}
		}

		$posts = get_posts( $query_args );

		// Fallback to recent published posts if keyword search yielded none.
		if ( empty( $posts ) && '' !== $keyword ) {
			unset( $query_args['s'] );
			$posts = get_posts( $query_args );
		}

		$suggestions = array();
		foreach ( $posts as $p ) {
			if ( $p instanceof \WP_Post && ! in_array( $p->ID, $exclude, true ) ) {
				$suggestions[] = array(
					'id'    => (string) $p->ID,
					'title' => get_the_title( $p ),
					'url'   => (string) get_permalink( $p ),
					'type'  => $p->post_type,
				);
				if ( count( $suggestions ) >= $limit ) {
					break;
				}
			}
		}

		return $suggestions;
	}
}
