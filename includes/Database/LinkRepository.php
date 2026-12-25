<?php
/**
 * Database repository for internal and external link counts and suggestions.
 *
 * @package VSA\SmartSeoSuite\Database
 */

namespace VSA\SmartSeoSuite\Database;

use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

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
	 * @param int                              $post_id Post ID.
	 * @param array<int, array<string, mixed>> $links   Parsed link records.
	 * @return void
	 */
	public static function replace_post_links( $post_id, array $links ) {
		global $wpdb;

		$post_id = absint( $post_id );
		$table   = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'post_id' => $post_id ), array( '%d' ) );

		// One query for up to 100 links, instead of one query per link.
		foreach ( array_chunk( $links, 100 ) as $chunk ) {
			$values = array( $table );
			foreach ( $chunk as $link ) {
				array_push(
					$values,
					$post_id,
					absint( $link['target_post_id'] ),
					substr( esc_url_raw( (string) $link['target_url'] ), 0, 500 ),
					'external' === $link['link_type'] ? 'external' : 'internal',
					empty( $link['is_nofollow'] ) ? 0 : 1
				);
			}
			$rows = implode( ', ', array_fill( 0, count( $chunk ), '(%d, %d, %s, %s, %d)' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $rows holds placeholders only.
			$wpdb->query( $wpdb->prepare( "INSERT INTO %i (post_id, target_post_id, target_url, link_type, is_nofollow) VALUES $rows", $values ) );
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
					$key                 = 'external' === $r['link_type'] ? 'outgoing_external' : 'outgoing_internal';
					$out[ $pid ][ $key ] = (int) $r['cnt'];
				}
			}
		}

		// Incoming links from other published posts, grouped by target_post_id.
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN list safely built from %d placeholders.
		$sql_in = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is strictly %d repeat list.
			"SELECT l.target_post_id, COUNT(*) AS cnt FROM %i l INNER JOIN %i p ON p.ID = l.post_id AND p.post_status = 'publish' WHERE l.target_post_id IN ($placeholders) AND l.post_id <> l.target_post_id GROUP BY l.target_post_id",
			...array_merge( array( $table, $wpdb->posts ), $ids )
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
	 * Suggests posts to link to: those that share the keyword, words of the title, a category or a tag.
	 *
	 * @param int    $post_id Current post ID.
	 * @param string $title   Title as it is in the editor; the stored one of a new post is "Auto Draft".
	 * @param string $keyword Focus keyword, or ''.
	 * @param int    $limit   Max suggestions.
	 * @return array<int, array<string, string>>
	 */
	public static function get_suggestions( $post_id, $title, $keyword, $limit ) {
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
		$exclude        = array_merge( array( $post_id ), array_map( 'absint', is_array( $already_linked ) ? $already_linked : array() ) );

		$stop = array( 'the', 'and', 'for', 'with', 'from', 'that', 'this', 'your', 'you', 'are', 'how', 'what', 'why', 'now', 'new', 'tips' );

		// Search terms: the focus keyword first, then significant words of the title.
		$terms = array();
		if ( '' !== $keyword ) {
			$terms[] = $keyword;
		}
		foreach ( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $title ) ) as $word ) {
			if ( '' !== $word && mb_strlen( $word ) > 3 && ! in_array( $word, $stop, true ) ) {
				$terms[] = $word;
			}
		}
		$terms = array_slice( array_values( array_unique( $terms ) ), 0, 5 );

		$base = array(
			'post_type'           => PostMeta::get_post_types(),
			'post_status'         => 'publish',
			'posts_per_page'      => 12 + count( $exclude ),
			'orderby'             => 'modified',
			'order'               => 'DESC',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		);

		$scores = array();
		$posts  = array();
		$add    = static function ( $found, $points ) use ( &$scores, &$posts, $exclude ) {
			foreach ( $found as $p ) {
				if ( $p instanceof \WP_Post && ! in_array( (int) $p->ID, $exclude, true ) ) {
					$posts[ $p->ID ]  = $p;
					$scores[ $p->ID ] = ( $scores[ $p->ID ] ?? 0 ) + $points;
				}
			}
		};

		// 1. Text matches: the keyword (strongest) and each title word.
		foreach ( $terms as $i => $term ) {
			$add( get_posts( array_merge( $base, array( 's' => $term ) ) ), 0 === $i && '' !== $keyword ? 6 : 3 );
		}

		// 2. Shared categories and tags.
		$cats = wp_get_post_categories( $post_id );
		$tags = wp_get_post_tags( $post_id, array( 'fields' => 'ids' ) );
		if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
			$add( get_posts( array_merge( $base, array( 'category__in' => $cats ) ) ), 2 );
		}
		if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) {
			$add( get_posts( array_merge( $base, array( 'tag__in' => $tags ) ) ), 2 );
		}

		// 3. Pillar content is always worth linking to.
		$add(
			get_posts(
				array_merge(
					$base,
					array(
						'meta_key'   => '_vsa_seo_pillar_content', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
						'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					)
				)
			),
			5
		);

		// 4. Landing pages whose title contains one of the terms (e.g. a "Software" hub page).
		foreach ( $posts as $id => $p ) {
			foreach ( $terms as $term ) {
				if ( false !== mb_stripos( $p->post_title, $term ) ) {
					$scores[ $id ] += 4;
				}
			}
			if ( 'page' === $p->post_type ) {
				$scores[ $id ] += 1;
			}
		}

		// Last resort so the list is never empty on a brand-new site.
		if ( empty( $posts ) ) {
			$add( get_posts( $base ), 1 );
		}

		arsort( $scores );
		$suggestions = array();
		foreach ( array_keys( $scores ) as $id ) {
			if ( PostMeta::is_noindex( $id ) ) {
				continue; // A page that is hidden from search engines, such as a "Thank you" page.
			}
			$p             = $posts[ $id ];
			$suggestions[] = array(
				'id'    => (string) $p->ID,
				'title' => Variables::plain_title( $p ),
				'url'   => (string) get_permalink( $p ),
				'type'  => $p->post_type,
			);
			if ( count( $suggestions ) >= $limit ) {
				break;
			}
		}

		return $suggestions;
	}
}
