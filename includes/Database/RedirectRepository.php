<?php
/**
 * Database repository for Redirections.
 *
 * @package VSA\SmartSeoSuite\Database
 */

namespace VSA\SmartSeoSuite\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class RedirectRepository
 */
final class RedirectRepository {

	/**
	 * Transient cache key for active prefix/regex rules.
	 */
	private const CACHE_PATTERNS = 'vsa_seo_active_pattern_redirects';

	/**
	 * Transient cache key for active exact rules (small sites only).
	 */
	private const CACHE_EXACT = 'vsa_seo_active_exact_redirects';

	/**
	 * Maximum exact rules kept in the in-memory cache; larger sets use indexed queries.
	 */
	private const EXACT_CACHE_LIMIT = 1000;

	/**
	 * Clears all redirect lookup caches.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		delete_transient( self::CACHE_PATTERNS );
		delete_transient( self::CACHE_EXACT );
	}

	/**
	 * Extracts the path (no query string) from a source/destination URL.
	 *
	 * @param string $url URL or path.
	 * @return string
	 */
	private static function path_of( $url ) {
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		if ( '' === $path ) {
			return '';
		}
		return strlen( $path ) > 1 ? untrailingslashit( $path ) : $path;
	}

	/**
	 * Detects direct self-redirects and A to B to A loops between exact rules.
	 *
	 * @param string $source     Normalized source.
	 * @param string $match_type Match type.
	 * @param string $dest       Destination URL.
	 * @param int    $ignore_id  Rule ID to ignore (when updating).
	 * @return bool True when saving this rule would create a loop.
	 */
	private static function creates_loop( $source, $match_type, $dest, $ignore_id = 0 ) {
		if ( 'exact' !== $match_type || '' === $dest ) {
			return false;
		}
		$dest_path = self::path_of( $dest );
		$src_path  = self::path_of( $source );
		if ( '' === $dest_path || '' === $src_path ) {
			return false;
		}
		// Only same-site destinations can loop.
		$dest_host = wp_parse_url( $dest, PHP_URL_HOST );
		$home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( $dest_host && $home_host && strtolower( $dest_host ) !== strtolower( $home_host ) ) {
			return false;
		}
		if ( $dest_path === $src_path && false === strpos( $source, '?' ) ) {
			return true;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$back = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT destination_url FROM %i WHERE status = %s AND match_type = %s AND source_url IN (%s, %s) AND id <> %d LIMIT 1',
				self::table(),
				'active',
				'exact',
				$dest_path,
				$dest_path . '/',
				absint( $ignore_id )
			),
			ARRAY_A
		);
		return is_array( $back ) && self::path_of( $back['destination_url'] ) === $src_path;
	}

	/**
	 * Deletes exact rules with the given source path.
	 *
	 * @param string $source Source path.
	 * @return void
	 */
	public static function delete_by_source( $source ) {
		global $wpdb;
		$source = self::normalize_source( $source, 'exact' );
		if ( '' === $source ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE match_type = %s AND source_url IN (%s, %s)',
				self::table(),
				'exact',
				$source,
				trailingslashit( $source )
			)
		);
		self::clear_cache();
	}

	/**
	 * Returns redirects table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'vsa_seo_redirects';
	}

	/**
	 * Normalizes a source path/pattern safely.
	 *
	 * @param string $source     Raw source URL or pattern.
	 * @param string $match_type Match type ('exact', 'prefix', 'regex').
	 * @return string
	 */
	public static function normalize_source( $source, $match_type = 'exact' ) {
		$source = trim( (string) $source );
		if ( '' === $source ) {
			return '';
		}
		if ( 'regex' === $match_type ) {
			return substr( $source, 0, 250 );
		}

		// Strip scheme/host if user pasted a full local URL.
		if ( 0 === strpos( $source, 'http://' ) || 0 === strpos( $source, 'https://' ) ) {
			$path   = (string) wp_parse_url( $source, PHP_URL_PATH );
			$query  = (string) wp_parse_url( $source, PHP_URL_QUERY );
			$source = $path . ( '' !== $query ? '?' . $query : '' );
		}

		if ( '' === $source || '/' !== $source[0] ) {
			$source = '/' . ltrim( $source, '/' );
		}

		if ( strlen( $source ) > 1 && false === strpos( $source, '?' ) ) {
			$source = untrailingslashit( $source );
		}

		return substr( $source, 0, 500 );
	}

	/**
	 * Validates a regex pattern for safety (no ReDoS-prone invalid syntax).
	 *
	 * @param string $pattern Regex pattern without delimiters.
	 * @return bool
	 */
	public static function is_valid_regex( $pattern ) {
		if ( '' === $pattern || strlen( $pattern ) > 250 ) {
			return false;
		}
		$delimited = '#' . str_replace( '#', '\\#', $pattern ) . '#i';
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Validating user-entered regex safely.
		return false !== @preg_match( $delimited, '' );
	}

	/**
	 * Lists redirects with pagination and search.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<string, mixed>
	 */
	public static function get_list( array $args = array() ) {
		global $wpdb;

		$table    = self::table();
		$page     = max( 1, absint( isset( $args['page'] ) ? $args['page'] : 1 ) );
		$per_page = max( 1, min( 100, absint( isset( $args['per_page'] ) ? $args['per_page'] : 25 ) ) );
		$search   = isset( $args['search'] ) ? sanitize_text_field( (string) $args['search'] ) : '';
		$offset   = ( $page - 1 ) * $per_page;

		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE source_url LIKE %s OR destination_url LIKE %s',
					$table,
					$like,
					$like
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE source_url LIKE %s OR destination_url LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d',
					$table,
					$like,
					$like,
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
					'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d',
					$table,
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
	 * Creates a new redirect rule.
	 *
	 * @param array<string, mixed> $data Redirect fields.
	 * @return int|\WP_Error Insert ID or error.
	 */
	public static function create( array $data ) {
		global $wpdb;

		$match_type = isset( $data['match_type'] ) && in_array( $data['match_type'], array( 'exact', 'prefix', 'regex' ), true )
			? $data['match_type']
			: 'exact';
		$source     = self::normalize_source( isset( $data['source_url'] ) ? $data['source_url'] : '', $match_type );
		$code       = isset( $data['status_code'] ) ? absint( $data['status_code'] ) : 301;
		$dest       = isset( $data['destination_url'] ) ? esc_url_raw( trim( (string) $data['destination_url'] ) ) : '';
		$status     = isset( $data['status'] ) && 'inactive' === $data['status'] ? 'inactive' : 'active';

		if ( '' === $source ) {
			return new \WP_Error( 'vsa_seo_invalid_source', __( 'Source URL cannot be empty.', 'vsa-smart-seo-suite' ) );
		}
		if ( 'regex' === $match_type && ! self::is_valid_regex( $source ) ) {
			return new \WP_Error( 'vsa_seo_invalid_regex', __( 'Invalid regular expression pattern.', 'vsa-smart-seo-suite' ) );
		}
		if ( ! in_array( $code, array( 301, 302, 307, 410, 451 ), true ) ) {
			$code = 301;
		}
		if ( in_array( $code, array( 301, 302, 307 ), true ) && '' === $dest ) {
			return new \WP_Error( 'vsa_seo_missing_dest', __( 'Destination URL is required for 3xx redirects.', 'vsa-smart-seo-suite' ) );
		}

		if ( in_array( $code, array( 301, 302, 307 ), true ) && self::creates_loop( $source, $match_type, $dest ) ) {
			return new \WP_Error( 'vsa_seo_redirect_loop', __( 'This redirect would create a redirect loop.', 'vsa-smart-seo-suite' ) );
		}

		$now = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			self::table(),
			array(
				'source_url'      => $source,
				'match_type'      => $match_type,
				'destination_url' => in_array( $code, array( 410, 451 ), true ) ? '' : $dest,
				'status_code'     => $code,
				'status'          => $status,
				'hits'            => 0,
				'created_at'      => $now,
				'updated_at'      => $now,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new \WP_Error( 'vsa_seo_db_error', __( 'Could not save redirect rule.', 'vsa-smart-seo-suite' ) );
		}

		self::clear_cache();
		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates an existing redirect rule.
	 *
	 * @param int                  $id   Redirect ID.
	 * @param array<string, mixed> $data Fields to update.
	 * @return bool|\WP_Error
	 */
	public static function update( $id, array $data ) {
		global $wpdb;

		$id = absint( $id );
		if ( ! $id ) {
			return new \WP_Error( 'vsa_seo_invalid_id', __( 'Invalid redirect ID.', 'vsa-smart-seo-suite' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		if ( ! is_array( $existing ) ) {
			return new \WP_Error( 'vsa_seo_invalid_id', __( 'Redirect not found.', 'vsa-smart-seo-suite' ) );
		}

		$match_type = isset( $data['match_type'] ) && in_array( $data['match_type'], array( 'exact', 'prefix', 'regex' ), true )
			? $data['match_type']
			: $existing['match_type'];
		$source     = isset( $data['source_url'] )
			? self::normalize_source( $data['source_url'], $match_type )
			: self::normalize_source( $existing['source_url'], $match_type );
		$dest       = isset( $data['destination_url'] )
			? esc_url_raw( trim( (string) $data['destination_url'] ) )
			: (string) $existing['destination_url'];
		$code       = isset( $data['status_code'] ) && in_array( absint( $data['status_code'] ), array( 301, 302, 307, 410, 451 ), true )
			? absint( $data['status_code'] )
			: (int) $existing['status_code'];
		$status     = isset( $data['status'] ) && in_array( $data['status'], array( 'active', 'inactive' ), true )
			? $data['status']
			: $existing['status'];

		if ( '' === $source ) {
			return new \WP_Error( 'vsa_seo_invalid_source', __( 'Source URL cannot be empty.', 'vsa-smart-seo-suite' ) );
		}
		if ( 'regex' === $match_type && ! self::is_valid_regex( $source ) ) {
			return new \WP_Error( 'vsa_seo_invalid_regex', __( 'Invalid regular expression pattern.', 'vsa-smart-seo-suite' ) );
		}
		if ( in_array( $code, array( 301, 302, 307 ), true ) && '' === $dest ) {
			return new \WP_Error( 'vsa_seo_missing_dest', __( 'Destination URL is required for 3xx redirects.', 'vsa-smart-seo-suite' ) );
		}
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			$dest = '';
		} elseif ( 'active' === $status && self::creates_loop( $source, $match_type, $dest, $id ) ) {
			return new \WP_Error( 'vsa_seo_redirect_loop', __( 'This redirect would create a redirect loop.', 'vsa-smart-seo-suite' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			self::table(),
			array(
				'source_url'      => $source,
				'match_type'      => $match_type,
				'destination_url' => $dest,
				'status_code'     => $code,
				'status'          => $status,
				'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);

		self::clear_cache();
		if ( false === $updated ) {
			return new \WP_Error( 'vsa_seo_db_error', __( 'Could not save redirect rule.', 'vsa-smart-seo-suite' ) );
		}
		return true;
	}

	/**
	 * Deletes a redirect rule by ID.
	 *
	 * @param int $id Redirect ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$id = absint( $id );
		if ( ! $id ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
		self::clear_cache();
		return false !== $deleted;
	}

	/**
	 * Finds the best active redirect match for a request path.
	 *
	 * @param string $request_path Normalized request path (with optional query string).
	 * @return array<string, mixed>|null
	 */
	public static function find_match( $request_path ) {
		global $wpdb;

		$table      = self::table();
		$raw        = '/' . ltrim( (string) $request_path, '/' );
		$parts      = explode( '?', $raw, 2 );
		$path       = '' === $parts[0] ? '/' : $parts[0];
		$query      = isset( $parts[1] ) ? $parts[1] : '';
		$no_slash   = strlen( $path ) > 1 ? untrailingslashit( $path ) : '/';
		$with_slash = '/' === $no_slash ? '/' : $no_slash . '/';

		// Candidate exact sources: path variants, plus path?query variants when a query string is present.
		$candidates = array( $no_slash, $with_slash );
		if ( '' !== $query ) {
			array_unshift( $candidates, $no_slash . '?' . $query, $with_slash . '?' . $query );
		}

		// 1. Exact lookup: in-memory cache for small rule sets, indexed query otherwise.
		$exact_map = get_transient( self::CACHE_EXACT );
		if ( false === $exact_map ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$count = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s AND match_type = %s', $table, 'active', 'exact' )
			);
			if ( $count <= self::EXACT_CACHE_LIMIT ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows      = $wpdb->get_results(
					$wpdb->prepare( 'SELECT * FROM %i WHERE status = %s AND match_type = %s ORDER BY id ASC', $table, 'active', 'exact' ),
					ARRAY_A
				);
				$exact_map = array();
				foreach ( is_array( $rows ) ? $rows : array() as $row ) {
					$exact_map[ $row['source_url'] ] = $row; // Later (newer) rules win.
				}
			} else {
				$exact_map = 'query';
			}
			set_transient( self::CACHE_EXACT, $exact_map, HOUR_IN_SECONDS );
		}

		if ( is_array( $exact_map ) ) {
			foreach ( $candidates as $cand ) {
				if ( isset( $exact_map[ $cand ] ) ) {
					return $exact_map[ $cand ];
				}
			}
		} else {
			$placeholders = implode( ',', array_fill( 0, count( $candidates ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$sql = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM %i WHERE status = %s AND match_type = %s AND source_url IN ($placeholders) ORDER BY id DESC LIMIT 1",
				...array_merge( array( $table, 'active', 'exact' ), $candidates )
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$exact = $wpdb->get_row( $sql, ARRAY_A );
			if ( is_array( $exact ) ) {
				return $exact;
			}
		}

		// 2. Cached active prefix / regex rules (matched against the path only).
		$patterns = get_transient( self::CACHE_PATTERNS );
		if ( false === $patterns ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$patterns = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE status = %s AND match_type IN (%s, %s) ORDER BY id ASC',
					$table,
					'active',
					'prefix',
					'regex'
				),
				ARRAY_A
			);
			$patterns = is_array( $patterns ) ? $patterns : array();
			set_transient( self::CACHE_PATTERNS, $patterns, HOUR_IN_SECONDS );
		}

		if ( empty( $patterns ) ) {
			return null;
		}

		// Bound regex backtracking so a pathological admin-entered pattern cannot stall the site.
		$old_limit = ini_get( 'pcre.backtrack_limit' );
		// phpcs:ignore WordPress.PHP.IniSet.Risky -- Temporary, restored below.
		ini_set( 'pcre.backtrack_limit', '100000' );

		$found = null;
		foreach ( $patterns as $rule ) {
			if ( 'prefix' === $rule['match_type'] ) {
				$src = $rule['source_url'];
				if ( '/' === $src || $no_slash === $src || 0 === strpos( $no_slash, rtrim( $src, '/' ) . '/' ) ) {
					$suffix = substr( $no_slash, strlen( rtrim( $src, '/' ) ) );
					if ( '' !== $rule['destination_url'] && false !== strpos( $rule['destination_url'], '$1' ) ) {
						$rule['destination_url'] = str_replace( '$1', ltrim( $suffix, '/' ), $rule['destination_url'] );
					}
					$found = $rule;
					break;
				}
			} elseif ( 'regex' === $rule['match_type'] && self::is_valid_regex( $rule['source_url'] ) ) {
				$delimited = '#' . str_replace( '#', '\\#', $rule['source_url'] ) . '#i';
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( 1 === @preg_match( $delimited, $no_slash, $matches ) ) {
					if ( '' !== $rule['destination_url'] ) {
						$dest = $rule['destination_url'];
						// Replace higher group numbers first so $10 is not clobbered by $1.
						krsort( $matches );
						foreach ( $matches as $idx => $val ) {
							if ( is_int( $idx ) && $idx > 0 ) {
								$dest = str_replace( '$' . $idx, $val, $dest );
							}
						}
						$rule['destination_url'] = $dest;
					}
					$found = $rule;
					break;
				}
			}
		}

		ini_set( 'pcre.backtrack_limit', (string) $old_limit ); // phpcs:ignore WordPress.PHP.IniSet.Risky

		return $found;
	}

	/**
	 * Increments hit count and updates last_accessed timestamp.
	 *
	 * @param int $id Redirect ID.
	 * @return void
	 */
	public static function record_hit( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET hits = hits + 1, last_accessed = %s WHERE id = %d',
				self::table(),
				gmdate( 'Y-m-d H:i:s' ),
				absint( $id )
			)
		);
	}

	/**
	 * Exports all redirect rules as a safe CSV string.
	 *
	 * @return string
	 */
	public static function export_csv() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT source_url, match_type, destination_url, status_code, status FROM %i ORDER BY id ASC', self::table() ),
			ARRAY_A
		);

		$lines   = array( 'source_url,match_type,destination_url,status_code,status' );
		$escapes = array( '=', '+', '-', '@', "\t", "\r" );

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$cols = array();
				foreach ( array( 'source_url', 'match_type', 'destination_url', 'status_code', 'status' ) as $key ) {
					$val = (string) ( isset( $row[ $key ] ) ? $row[ $key ] : '' );
					// Guard against CSV formula injection while preserving leading '/' paths.
					if ( '' !== $val && in_array( $val[0], $escapes, true ) ) {
						$val = "'" . $val;
					}
					$cols[] = '"' . str_replace( '"', '""', $val ) . '"';
				}
				$lines[] = implode( ',', $cols );
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Imports redirects from CSV content (capped at 1000 rows per upload).
	 *
	 * @param string $csv Raw CSV text.
	 * @return array<string, int> Counts { imported, skipped }.
	 */
	public static function import_csv( $csv ) {
		$lines    = preg_split( '/\r\n|\r|\n/', trim( (string) $csv ) );
		$imported = 0;
		$skipped  = 0;

		if ( ! is_array( $lines ) ) {
			return array(
				'imported' => 0,
				'skipped'  => 0,
			);
		}

		$lines = array_slice( $lines, 0, 1001 );
		foreach ( $lines as $idx => $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$cols = str_getcsv( $line );
			if ( 0 === $idx && isset( $cols[0] ) && 'source_url' === strtolower( trim( $cols[0] ) ) ) {
				continue;
			}
			if ( count( $cols ) < 3 ) {
				++$skipped;
				continue;
			}

			$res = self::create(
				array(
					'source_url'      => $cols[0],
					'match_type'      => isset( $cols[1] ) ? $cols[1] : 'exact',
					'destination_url' => isset( $cols[2] ) ? $cols[2] : '',
					'status_code'     => isset( $cols[3] ) ? (int) $cols[3] : 301,
					'status'          => isset( $cols[4] ) ? $cols[4] : 'active',
				)
			);

			if ( is_wp_error( $res ) ) {
				++$skipped;
			} else {
				++$imported;
			}
		}

		return array(
			'imported' => $imported,
			'skipped'  => $skipped,
		);
	}
}
