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
	 * Writes non-English letters of a URL as letters ("/caf%c3%a9" becomes "/café"), so that an address
	 * matches however it was typed. Spaces and reserved characters stay percent-encoded.
	 *
	 * @param string $url URL or path.
	 * @return string
	 */
	public static function readable_url( $url ) {
		$url = (string) preg_replace_callback(
			'/[\x80-\xFF ]/',
			static function ( $m ) {
				return rawurlencode( $m[0] );
			},
			(string) $url
		);
		$url = (string) preg_replace_callback(
			'/%[0-9a-f]{2}/i',
			static function ( $m ) {
				return strtoupper( $m[0] );
			},
			$url
		);
		return (string) preg_replace_callback(
			'/(?:%[89A-F][0-9A-F])+/',
			static function ( $m ) {
				$text = rawurldecode( $m[0] );
				return 1 === preg_match( '//u', $text ) ? $text : $m[0];
			},
			$url
		);
	}

	/**
	 * Returns a path in every spelling in which an existing rule may have been stored.
	 *
	 * @param string $path Readable path.
	 * @return array<int, string>
	 */
	private static function spellings( $path ) {
		$upper = (string) preg_replace_callback(
			'/[\x80-\xFF]/',
			static function ( $m ) {
				return rawurlencode( $m[0] );
			},
			$path
		);
		$lower = (string) preg_replace_callback(
			'/%[0-9A-F]{2}/',
			static function ( $m ) {
				return strtolower( $m[0] );
			},
			$upper
		);
		return array_values( array_unique( array( $path, $upper, $lower ) ) );
	}

	/**
	 * Turns a destination into a path relative to the site home.
	 *
	 * @param string $url Destination URL or path.
	 * @return string Path with optional query, or '' when it leads outside this site.
	 */
	private static function local_path( $url ) {
		$parts = wp_parse_url( (string) $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $parts ) || ! is_array( $home ) ) {
			return '';
		}
		if ( isset( $parts['host'], $home['host'] ) && strtolower( $parts['host'] ) !== strtolower( $home['host'] ) ) {
			return '';
		}
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		$base = untrailingslashit( isset( $home['path'] ) ? $home['path'] : '' );
		if ( '' !== $base ) {
			if ( 0 !== strpos( trailingslashit( $path ), $base . '/' ) ) {
				return '';
			}
			$path = substr( $path, strlen( $base ) );
		}
		$path = self::readable_url( '/' . ltrim( (string) $path, '/' ) );
		return isset( $parts['query'] ) ? $path . '?' . self::readable_url( $parts['query'] ) : $path;
	}

	/**
	 * Tells whether a destination is the page already being requested, which must not be redirected again.
	 *
	 * @param string $dest         Destination URL.
	 * @param string $request_path Request path relative to the site home.
	 * @return bool
	 */
	public static function is_same_page( $dest, $request_path ) {
		$local = self::local_path( $dest );
		return '' !== $local
			&& false === strpos( $local, '?' )
			&& untrailingslashit( $local ) === untrailingslashit( explode( '?', (string) $request_path, 2 )[0] );
	}

	/**
	 * Follows the redirects a visitor would get after this rule is saved and reports an endless chain.
	 *
	 * @param string $source     Normalized source.
	 * @param string $match_type Match type.
	 * @param string $dest       Destination URL.
	 * @param int    $ignore_id  ID of the rule being updated (0 for a new rule).
	 * @return bool True when saving this rule would create a loop.
	 */
	private static function creates_loop( $source, $match_type, $dest, $ignore_id = 0 ) {
		// Captured text is unknown here, so a neutral word stands in for $1, $2 and so on.
		$sample = static function ( $url ) {
			return (string) preg_replace( '/\$\d+/', 'x', $url );
		};
		$path   = self::local_path( $sample( $dest ) );
		if ( '' === $path ) {
			return false;
		}
		if ( 'exact' === $match_type && false === strpos( $source, '?' ) && self::is_same_page( $sample( $dest ), $source ) ) {
			return true;
		}

		$rule     = array(
			'id'              => $ignore_id > 0 ? $ignore_id : PHP_INT_MAX,
			'source_url'      => $source,
			'match_type'      => $match_type,
			'destination_url' => $dest,
			'status_code'     => 301,
		);
		$patterns = array();
		foreach ( self::load_patterns() as $row ) {
			if ( (int) $row['id'] !== (int) $ignore_id ) {
				$patterns[] = $row;
			}
		}
		if ( 'exact' !== $match_type ) {
			$patterns[] = $rule;
			usort(
				$patterns,
				static function ( $a, $b ) {
					return (int) $a['id'] <=> (int) $b['id'];
				}
			);
		}

		$seen = array();
		for ( $hop = 0; $hop < 20; $hop++ ) {
			if ( isset( $seen[ $path ] ) ) {
				return true;
			}
			$seen[ $path ] = true;

			$candidates = self::candidates( $path );
			if ( 'exact' === $match_type && in_array( $source, $candidates, true ) ) {
				$next = $rule;
			} else {
				$next = self::query_exact( $candidates, $ignore_id );
				if ( null === $next ) {
					$next = self::match_patterns( $patterns, self::bare_path( $path ) );
				}
			}
			if ( null === $next || in_array( (int) $next['status_code'], array( 410, 451 ), true ) ) {
				return false;
			}
			$next_dest = $sample( (string) $next['destination_url'] );
			$next_path = self::local_path( $next_dest );
			if ( '' === $next_path || self::is_same_page( $next_dest, $path ) ) {
				return false;
			}
			$path = $next_path;
		}
		return true;
	}

	/**
	 * Returns the path without query string and trailing slash.
	 *
	 * @param string $url Path with optional query.
	 * @return string
	 */
	private static function bare_path( $url ) {
		$path = explode( '?', $url, 2 )[0];
		return strlen( $path ) > 1 ? untrailingslashit( $path ) : '/';
	}

	/**
	 * Lists the exact sources that match a request, best match first.
	 *
	 * @param string $url Request path with optional query.
	 * @return array<int, string>
	 */
	private static function candidates( $url ) {
		$parts = explode( '?', $url, 2 );
		$bare  = self::bare_path( $url );
		$slash = '/' === $bare ? '/' : $bare . '/';
		$list  = array( $bare, $slash );
		if ( isset( $parts[1] ) && '' !== $parts[1] ) {
			array_unshift( $list, $bare . '?' . $parts[1], $slash . '?' . $parts[1] );
		}
		$out = array();
		foreach ( $list as $item ) {
			$out = array_merge( $out, self::spellings( $item ) );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Finds the newest active exact rule for any of the given sources.
	 *
	 * @param array<int, string> $candidates Possible sources.
	 * @param int                $ignore_id  Rule ID to leave out.
	 * @return array<string, mixed>|null
	 */
	private static function query_exact( array $candidates, $ignore_id = 0 ) {
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $candidates ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Values are spread from one array; one %s per candidate.
		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM %i WHERE status = %s AND match_type = %s AND id <> %d AND source_url IN ($placeholders) ORDER BY id DESC LIMIT 1",
			...array_merge( array( self::table(), 'active', 'exact', absint( $ignore_id ) ), $candidates )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $sql, ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Finds a rule that already has this source, so the same rule is never stored twice.
	 *
	 * @param string $source     Normalized source.
	 * @param string $match_type Match type.
	 * @return array<string, mixed>|null
	 */
	public static function find_by_source( $source, $match_type ) {
		global $wpdb;
		$source = self::normalize_source( $source, $match_type );
		foreach ( 'regex' === $match_type ? array( $source ) : self::spellings( $source ) as $spelling ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i WHERE match_type = %s AND source_url = %s ORDER BY id DESC', self::table(), $match_type, $spelling ),
				ARRAY_A
			);
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				if ( $row['source_url'] === $spelling ) { // The database may ignore upper and lower case.
					return $row;
				}
			}
		}
		return null;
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
		foreach ( self::spellings( $source ) as $spelling ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE match_type = %s AND source_url IN (%s, %s)',
					self::table(),
					'exact',
					$spelling,
					trailingslashit( $spelling )
				)
			);
		}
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
			$path  = (string) wp_parse_url( $source, PHP_URL_PATH );
			$query = (string) wp_parse_url( $source, PHP_URL_QUERY );
			$base  = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
			// Rules are relative to the site home, which may be a subfolder.
			if ( '' !== $base && 0 === strpos( trailingslashit( $path ), $base . '/' ) ) {
				$path = '/' . ltrim( substr( $path, strlen( $base ) ), '/' );
			}
			$source = $path . ( '' !== $query ? '?' . $query : '' );
		}

		if ( '' === $source || '/' !== $source[0] ) {
			$source = '/' . ltrim( $source, '/' );
		}

		if ( strlen( $source ) > 1 && false === strpos( $source, '?' ) ) {
			$source = untrailingslashit( $source );
		}

		return mb_substr( self::readable_url( $source ), 0, 500, 'UTF-8' );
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
			return new \WP_Error( 'vsa_seo_invalid_source', __( 'Source URL cannot be empty.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
		}
		if ( 'regex' === $match_type && ! self::is_valid_regex( $source ) ) {
			return new \WP_Error( 'vsa_seo_invalid_regex', __( 'Invalid regular expression pattern.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
		}
		if ( ! in_array( $code, array( 301, 302, 307, 410, 451 ), true ) ) {
			$code = 301;
		}
		if ( in_array( $code, array( 301, 302, 307 ), true ) && '' === $dest ) {
			return new \WP_Error( 'vsa_seo_missing_dest', __( 'Destination URL is required for 3xx redirects.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
		}
		if ( null !== self::find_by_source( $source, $match_type ) ) {
			return new \WP_Error( 'vsa_seo_duplicate', __( 'A rule for this source already exists. Edit that rule instead.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
		}

		if ( 'active' === $status && in_array( $code, array( 301, 302, 307 ), true ) && self::creates_loop( $source, $match_type, $dest ) ) {
			return new \WP_Error( 'vsa_seo_redirect_loop', __( 'This redirect would create a redirect loop.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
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
			return new \WP_Error( 'vsa_seo_invalid_source', __( 'Source URL cannot be empty.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
		}
		if ( 'regex' === $match_type && ! self::is_valid_regex( $source ) ) {
			return new \WP_Error( 'vsa_seo_invalid_regex', __( 'Invalid regular expression pattern.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
		}
		if ( in_array( $code, array( 301, 302, 307 ), true ) && '' === $dest ) {
			return new \WP_Error( 'vsa_seo_missing_dest', __( 'Destination URL is required for 3xx redirects.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
		}
		$twin = self::find_by_source( $source, $match_type );
		if ( null !== $twin && (int) $twin['id'] !== $id && ( $match_type !== $existing['match_type'] || self::normalize_source( $existing['source_url'], $match_type ) !== $source ) ) {
			return new \WP_Error( 'vsa_seo_duplicate', __( 'A rule for this source already exists. Edit that rule instead.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
		}
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			$dest = '';
		} elseif ( 'active' === $status && self::creates_loop( $source, $match_type, $dest, $id ) ) {
			return new \WP_Error( 'vsa_seo_redirect_loop', __( 'This redirect would create a redirect loop.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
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
		$no_slash   = self::bare_path( $raw );
		$candidates = self::candidates( $raw );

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
			$exact = self::query_exact( $candidates );
			if ( null !== $exact ) {
				return $exact;
			}
		}

		// 2. Cached active prefix / regex rules (matched against the path only).
		$patterns = get_transient( self::CACHE_PATTERNS );
		if ( false === $patterns ) {
			$patterns = self::load_patterns();
			set_transient( self::CACHE_PATTERNS, $patterns, HOUR_IN_SECONDS );
		}

		return self::match_patterns( is_array( $patterns ) ? $patterns : array(), $no_slash );
	}

	/**
	 * Loads active prefix and regex rules in the order in which they apply.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function load_patterns() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE status = %s AND match_type IN (%s, %s) ORDER BY id ASC',
				self::table(),
				'active',
				'prefix',
				'regex'
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Finds the first prefix or regex rule that matches a path and fills in its destination.
	 *
	 * @param array<int, array<string, mixed>> $patterns Rules.
	 * @param string                           $no_slash Path without trailing slash.
	 * @return array<string, mixed>|null
	 */
	private static function match_patterns( array $patterns, $no_slash ) {
		$found = null;
		foreach ( $patterns as $rule ) {
			if ( 'prefix' === $rule['match_type'] ) {
				$src = self::readable_url( $rule['source_url'] );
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
	 * @return array<string, int> Counts { imported, updated, skipped }.
	 */
	public static function import_csv( $csv ) {
		$lines    = preg_split( '/\r\n|\r|\n/', trim( (string) $csv ) );
		$imported = 0;
		$updated  = 0;
		$skipped  = 0;

		if ( ! is_array( $lines ) ) {
			return array(
				'imported' => 0,
				'updated'  => 0,
				'skipped'  => 0,
			);
		}

		$lines = array_slice( $lines, 0, 1001 );
		foreach ( $lines as $idx => $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$cols = str_getcsv( $line, ',', '"', '\\' );
			if ( 0 === $idx && isset( $cols[0] ) && 'source_url' === strtolower( trim( $cols[0] ) ) ) {
				continue;
			}
			if ( count( $cols ) < 3 ) {
				++$skipped;
				continue;
			}

			foreach ( $cols as $i => $col ) {
				// Remove the apostrophe that the export puts before =, +, - and @ for spreadsheet safety.
				$cols[ $i ] = (string) preg_replace( "/^'(?=[=+\\-@\t\r])/", '', trim( (string) $col ) );
			}

			$row      = array(
				'source_url'      => $cols[0],
				'match_type'      => in_array( $cols[1], array( 'exact', 'prefix', 'regex' ), true ) ? $cols[1] : 'exact',
				'destination_url' => $cols[2],
				'status_code'     => isset( $cols[3] ) ? (int) $cols[3] : 301,
				'status'          => isset( $cols[4] ) && 'inactive' === $cols[4] ? 'inactive' : 'active',
			);
			$existing = self::find_by_source( $row['source_url'], $row['match_type'] );
			if ( null !== $existing ) {
				$same = esc_url_raw( $row['destination_url'] ) === (string) $existing['destination_url']
					&& (int) $existing['status_code'] === $row['status_code']
					&& $existing['status'] === $row['status'];
				if ( ! $same && true === self::update( (int) $existing['id'], $row ) ) {
					++$updated;
				} else {
					++$skipped;
				}
				continue;
			}

			$res = self::create( $row );
			if ( is_wp_error( $res ) ) {
				++$skipped;
			} else {
				++$imported;
			}
		}

		return array(
			'imported' => $imported,
			'updated'  => $updated,
			'skipped'  => $skipped,
		);
	}
}
