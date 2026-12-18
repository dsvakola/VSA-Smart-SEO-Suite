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

		delete_transient( self::CACHE_PATTERNS );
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

		$fields  = array( 'updated_at' => gmdate( 'Y-m-d H:i:s' ) );
		$formats = array( '%s' );

		if ( isset( $data['match_type'] ) && in_array( $data['match_type'], array( 'exact', 'prefix', 'regex' ), true ) ) {
			$fields['match_type'] = $data['match_type'];
			$formats[]            = '%s';
		}
		if ( isset( $data['source_url'] ) ) {
			$mt                   = isset( $fields['match_type'] ) ? $fields['match_type'] : 'exact';
			$fields['source_url'] = self::normalize_source( $data['source_url'], $mt );
			$formats[]            = '%s';
		}
		if ( isset( $data['destination_url'] ) ) {
			$fields['destination_url'] = esc_url_raw( trim( (string) $data['destination_url'] ) );
			$formats[]                 = '%s';
		}
		if ( isset( $data['status_code'] ) && in_array( absint( $data['status_code'] ), array( 301, 302, 307, 410, 451 ), true ) ) {
			$fields['status_code'] = absint( $data['status_code'] );
			$formats[]             = '%d';
		}
		if ( isset( $data['status'] ) && in_array( $data['status'], array( 'active', 'inactive' ), true ) ) {
			$fields['status'] = $data['status'];
			$formats[]        = '%s';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			self::table(),
			$fields,
			array( 'id' => $id ),
			$formats,
			array( '%d' )
		);

		delete_transient( self::CACHE_PATTERNS );
		return false !== $updated;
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
		delete_transient( self::CACHE_PATTERNS );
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
		$clean_path = '/' . ltrim( (string) $request_path, '/' );
		$no_slash   = strlen( $clean_path ) > 1 ? untrailingslashit( $clean_path ) : '/';
		$with_slash = '/' === $no_slash ? '/' : $no_slash . '/';

		// 1. Fast indexed exact lookup.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exact = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE status = %s AND match_type = %s AND source_url IN (%s, %s) ORDER BY id DESC LIMIT 1',
				$table,
				'active',
				'exact',
				$no_slash,
				$with_slash
			),
			ARRAY_A
		);

		if ( is_array( $exact ) ) {
			return $exact;
		}

		// 2. Cached active prefix / regex rules.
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

		foreach ( $patterns as $rule ) {
			if ( 'prefix' === $rule['match_type'] ) {
				if ( 0 === strpos( $no_slash, $rule['source_url'] ) ) {
					$suffix = substr( $no_slash, strlen( $rule['source_url'] ) );
					if ( '' !== $rule['destination_url'] && false !== strpos( $rule['destination_url'], '$1' ) ) {
						$rule['destination_url'] = str_replace( '$1', ltrim( $suffix, '/' ), $rule['destination_url'] );
					}
					return $rule;
				}
			} elseif ( 'regex' === $rule['match_type'] && self::is_valid_regex( $rule['source_url'] ) ) {
				$delimited = '#' . str_replace( '#', '\\#', $rule['source_url'] ) . '#i';
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( 1 === @preg_match( $delimited, $no_slash, $matches ) ) {
					if ( '' !== $rule['destination_url'] ) {
						$dest = $rule['destination_url'];
						foreach ( $matches as $idx => $val ) {
							if ( $idx > 0 ) {
								$dest = str_replace( '$' . $idx, $val, $dest );
							}
						}
						$rule['destination_url'] = $dest;
					}
					return $rule;
				}
			}
		}

		return null;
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
