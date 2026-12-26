<?php
/**
 * Database repository for aggregated 404 logs.
 *
 * @package VSA\SmartSeoSuite\Database
 */

namespace VSA\SmartSeoSuite\Database;

use VSA\SmartSeoSuite\Core\Variables;

defined( 'ABSPATH' ) || exit;

/**
 * Class Log404Repository
 */
final class Log404Repository {

	/**
	 * Returns 404 logs table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'vsa_seo_404_logs';
	}

	/**
	 * Records or increments an aggregated 404 hit by URL hash.
	 *
	 * @param string $url        Requested relative URL.
	 * @param string $referrer   HTTP referer header.
	 * @param string $user_agent HTTP user agent.
	 * @return void
	 */
	public static function record( $url, $referrer = '', $user_agent = '' ) {
		global $wpdb;

		$clean_url = mb_substr( Variables::sanitize_template( (string) $url ), 0, 500, 'UTF-8' );
		if ( '' === $clean_url ) {
			return;
		}

		$hash = hash( 'sha256', $clean_url );
		$ref  = substr( esc_url_raw( (string) $referrer ), 0, 500 );
		$ua   = substr( sanitize_text_field( (string) $user_agent ), 0, 255 );
		$now  = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (url_hash, url, referrer, user_agent, hits, first_seen, last_seen)
				VALUES (%s, %s, %s, %s, 1, %s, %s)
				ON DUPLICATE KEY UPDATE
					hits = hits + 1,
					last_seen = VALUES(last_seen),
					referrer = IF(VALUES(referrer) != %s, VALUES(referrer), referrer)',
				self::table(),
				$hash,
				$clean_url,
				$ref,
				$ua,
				$now,
				$now,
				''
			)
		);
	}

	/**
	 * Lists aggregated 404 log entries.
	 *
	 * @param array<string, mixed> $args Query parameters.
	 * @return array<string, mixed>
	 */
	public static function get_list( array $args = array() ) {
		global $wpdb;

		$table    = self::table();
		$page     = max( 1, absint( isset( $args['page'] ) ? $args['page'] : 1 ) );
		$per_page = max( 1, min( 100, absint( isset( $args['per_page'] ) ? $args['per_page'] : 25 ) ) );
		$search   = isset( $args['search'] ) ? sanitize_text_field( (string) $args['search'] ) : '';
		$order_by = isset( $args['orderby'] ) && 'hits' === $args['orderby'] ? 'hits' : 'last_seen';
		$offset   = ( $page - 1 ) * $per_page;

		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE url LIKE %s OR referrer LIKE %s',
					$table,
					$like,
					$like
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE url LIKE %s OR referrer LIKE %s ORDER BY %i DESC LIMIT %d OFFSET %d',
					$table,
					$like,
					$like,
					$order_by,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i ORDER BY %i DESC LIMIT %d OFFSET %d',
					$table,
					$order_by,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		}

		return array(
			'items' => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'page'  => $page,
			'pages' => max( 1, (int) ceil( $total / $per_page ) ),
		);
	}

	/**
	 * Deletes one or more entries.
	 *
	 * @param array<int, int> $ids Row IDs.
	 * @return int Number of deleted entries.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return 0;
		}
		$in = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The list holds placeholders only, one for each ID.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ($in)", array_merge( array( self::table() ), $ids ) ) );
	}

	/**
	 * Clears all rows from the 404 log table.
	 *
	 * @return void
	 */
	public static function clear_all() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::table() ) );
	}
}
