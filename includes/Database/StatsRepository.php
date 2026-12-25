<?php
/**
 * Storage for the built-in website statistics (aggregated, cookie-free).
 *
 * @package VSA\SmartSeoSuite\Database
 */

namespace VSA\SmartSeoSuite\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Daily aggregated counters. Nothing personal is stored: unique visitors are counted
 * with a daily-rotating salted hash that is deleted after two days.
 */
final class StatsRepository {

	const OPTION_SALT = 'vsa_seo_stats_salt';

	/**
	 * Different pages, referrers and so on that are kept for one day.
	 */
	const MAX_ITEMS_PER_DAY = 2000;

	/**
	 * Counter table.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'vsa_seo_stats';
	}

	/**
	 * Daily unique-visitor hash table.
	 *
	 * @return string
	 */
	public static function seen_table() {
		global $wpdb;
		return $wpdb->prefix . 'vsa_seo_stats_seen';
	}

	/**
	 * Today's date in the site's time zone.
	 *
	 * @return string
	 */
	public static function today() {
		return current_time( 'Y-m-d' );
	}

	/**
	 * Adds 1 to several counters with a single query.
	 *
	 * @param string                        $day      Y-m-d.
	 * @param array<int, array<int, mixed>> $counters Pairs of metric and item.
	 * @return void
	 */
	public static function bump( $day, array $counters ) {
		global $wpdb;
		sort( $counters ); // Every request locks the rows in the same order, so two visits at once cannot block each other.
		$values = array( self::table() );
		foreach ( $counters as $counter ) {
			array_push( $values, $day, $counter[0], mb_substr( (string) $counter[1], 0, 191 ) );
		}
		$rows = implode( ', ', array_fill( 0, count( $counters ), '(%s, %s, %s, 1)' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $rows holds placeholders only.
		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (day, metric, item, hits) VALUES $rows ON DUPLICATE KEY UPDATE hits = hits + 1", $values ) );
	}

	/**
	 * Daily salt for visitor hashing (rotated every day, never kept).
	 *
	 * @return string
	 */
	private static function salt() {
		$today = self::today();
		$salt  = get_option( self::OPTION_SALT );
		if ( ! is_array( $salt ) || ( $salt['day'] ?? '' ) !== $today || empty( $salt['salt'] ) ) {
			$salt = array(
				'day'  => $today,
				'salt' => wp_generate_password( 32, true, true ),
			);
			update_option( self::OPTION_SALT, $salt, true );
		}
		return (string) $salt['salt'];
	}

	/**
	 * Records that a visitor was seen today; true when this is their first visit today.
	 *
	 * @param string $ip IP address.
	 * @param string $ua User agent.
	 * @return bool
	 */
	public static function mark_seen( $ip, $ua ) {
		global $wpdb;
		$hash = md5( self::salt() . '|' . $ip . '|' . $ua );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (day, vhash) VALUES (%s, %s)', self::seen_table(), self::today(), $hash ) );
		return 1 === (int) $wpdb->rows_affected;
	}

	/**
	 * Deletes old data.
	 *
	 * @param int $retention_days Days of statistics to keep.
	 * @return void
	 */
	public static function prune( $retention_days ) {
		global $wpdb;
		$keep   = max( 30, absint( $retention_days ) );
		$cutoff = gmdate( 'Y-m-d', strtotime( self::today() ) - $keep * DAY_IN_SECONDS );
		$seen   = gmdate( 'Y-m-d', strtotime( self::today() ) - DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), $cutoff ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::seen_table(), $seen ) );

		// Made-up addresses must not be able to fill the database: only the longest lists of yesterday are cut.
		foreach ( array( 'page', 'landing', 'ref', '404' ) as $metric ) {
			$excess = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE day = %s AND metric = %s', self::table(), $seen, $metric ) ) - self::MAX_ITEMS_PER_DAY;
			if ( $excess > 0 ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day = %s AND metric = %s ORDER BY hits ASC LIMIT %d', self::table(), $seen, $metric, $excess ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Sum of one total item between two dates.
	 *
	 * @param string $item  Item under metric "total".
	 * @param string $from  Start date.
	 * @param string $to    End date.
	 * @return int
	 */
	private static function total( $item, $from, $to ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(hits),0) FROM %i WHERE metric = 'total' AND item = %s AND day BETWEEN %s AND %s", self::table(), $item, $from, $to ) );
	}

	/**
	 * Top items of a metric between two dates.
	 *
	 * @param string $metric Metric.
	 * @param string $from   Start date.
	 * @param string $to     End date.
	 * @param int    $limit  Rows.
	 * @return array<int, array{item:string,hits:int}>
	 */
	public static function top( $metric, $from, $to, $limit = 20 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT item, SUM(hits) AS hits FROM %i WHERE metric = %s AND day BETWEEN %s AND %s GROUP BY item ORDER BY hits DESC LIMIT %d', self::table(), $metric, $from, $to, $limit ), ARRAY_A );
		return array_map(
			static function ( $r ) {
				return array(
					'item' => (string) $r['item'],
					'hits' => (int) $r['hits'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Full report for the last N days (including today) and the previous N days.
	 *
	 * @param int $days Range length.
	 * @return array<string, mixed>
	 */
	public static function report( $days ) {
		global $wpdb;
		$days  = max( 1, min( 730, absint( $days ) ) );
		$today = strtotime( self::today() );
		$to    = gmdate( 'Y-m-d', $today );
		$from  = gmdate( 'Y-m-d', $today - ( $days - 1 ) * DAY_IN_SECONDS );
		$pto   = gmdate( 'Y-m-d', $today - $days * DAY_IN_SECONDS );
		$pfrom = gmdate( 'Y-m-d', $today - ( 2 * $days - 1 ) * DAY_IN_SECONDS );

		$summary = array();
		$prev    = array();
		foreach ( array( 'views', 'visitors', 'search', 'notfound' ) as $k ) {
			$summary[ $k ] = self::total( $k, $from, $to );
			$prev[ $k ]    = self::total( $k, $pfrom, $pto );
		}

		// Daily series with every day present.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT day, item, SUM(hits) AS hits FROM %i WHERE metric = 'total' AND day BETWEEN %s AND %s GROUP BY day, item", self::table(), $from, $to ), ARRAY_A );
		$daily = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d           = gmdate( 'Y-m-d', $today - $i * DAY_IN_SECONDS );
			$daily[ $d ] = array(
				'date'     => $d,
				'views'    => 0,
				'visitors' => 0,
				'search'   => 0,
				'notfound' => 0,
			);
		}
		foreach ( (array) $rows as $r ) {
			if ( isset( $daily[ $r['day'] ] ) && isset( $daily[ $r['day'] ][ $r['item'] ] ) ) {
				$daily[ $r['day'] ][ $r['item'] ] = (int) $r['hits'];
			}
		}

		$pages = self::top( 'page', $from, $to, 25 );
		foreach ( $pages as &$p ) {
			$post_id    = url_to_postid( home_url( $p['item'] ) );
			$p['title'] = $post_id ? html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ) : '';
			if ( '/' === $p['item'] || '' === $p['item'] ) {
				$p['title'] = __( 'Home page', 'vsa-smart-seo-suite' );
			}
		}
		unset( $p );

		return array(
			'days'      => $days,
			'range'     => array(
				'start' => $from,
				'end'   => $to,
			),
			'today'     => array(
				'views'    => self::total( 'views', $to, $to ),
				'visitors' => self::total( 'visitors', $to, $to ),
			),
			'summary'   => $summary,
			'previous'  => $prev,
			'daily'     => array_values( $daily ),
			'pages'     => $pages,
			'landing'   => self::top( 'landing', $from, $to, 15 ),
			'referrers' => self::top( 'ref', $from, $to, 20 ),
			'engines'   => self::top( 'engine', $from, $to, 10 ),
			'channels'  => self::top( 'channel', $from, $to, 6 ),
			'devices'   => self::top( 'device', $from, $to, 5 ),
			'browsers'  => self::top( 'browser', $from, $to, 10 ),
			'os'        => self::top( 'os', $from, $to, 10 ),
			'countries' => self::top( 'country', $from, $to, 15 ),
			'notfound'  => self::top( '404', $from, $to, 20 ),
		);
	}
}
