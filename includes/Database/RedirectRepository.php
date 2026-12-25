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
	 * Autoloaded option that tells which rules are active, so that a page view without a matching rule
	 * costs no extra query.
	 */
	public const OPTION_INDEX = 'vsa_seo_redirect_index';

	/**
	 * Maximum number of prefix and regex rules kept in that option; larger sets are read from the table.
	 */
	private const PATTERN_LIMIT = 100;

	/**
	 * Whether rules were changed during this request and the option has to be written again.
	 *
	 * @var bool
	 */
	private static $stale = false;

	/**
	 * Marks the list of active rules as out of date. It is written again once, at the end of the request.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		if ( ! self::$stale ) {
			self::$stale = true;
			add_action( 'shutdown', array( __CLASS__, 'refresh_index' ), 0 );
		}
	}

	/**
	 * Writes the list of active rules again if rules were changed.
	 *
	 * @return void
	 */
	public static function refresh_index() {
		if ( self::$stale ) {
			self::$stale = false;
			update_option( self::OPTION_INDEX, self::build_index(), true );
		}
	}

	/**
	 * Returns the number of active exact rules and the active prefix and regex rules.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_index() {
		self::refresh_index();
		$index = get_option( self::OPTION_INDEX );
		if ( ! is_array( $index ) || ! isset( $index['exact'] ) || ! array_key_exists( 'patterns', $index ) ) {
			$index = self::build_index();
			// add_option() never replaces a newer list that was saved in the meantime.
			add_option( self::OPTION_INDEX, $index, '', true );
		}
		return $index;
	}

	/**
	 * Reads the active rules from the table.
	 *
	 * @return array<string, mixed> { exact: int, patterns: array|null }, null when there are too many patterns.
	 */
	private static function build_index() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exact    = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s AND match_type = %s', self::table(), 'active', 'exact' )
		);
		$patterns = self::load_patterns();
		return array(
			'exact'    => $exact,
			'patterns' => count( $patterns ) > self::PATTERN_LIMIT ? null : $patterns,
		);
	}

	/**
	 * Writes the percent-encoded special characters of a URL as they look, so that an address matches however
	 * it was typed. Spaces and reserved characters stay percent-encoded.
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
	 * Cleans a destination typed by the user. "about-us" and "about.html" mean a page of this site,
	 * "example.com" means another site.
	 *
	 * @param string $dest Destination.
	 * @return string
	 */
	public static function clean_destination( $dest ) {
		$dest = trim( (string) $dest );
		$file = preg_match( '~^[^/?\#:]+\.(?:php|html?|pdf)(?:[?\#]|$)~i', $dest );
		$site = preg_match( '~^[a-z][a-z0-9+.\-]*:|^[^/?\#]*\.~i', $dest );
		if ( '' !== $dest && '/' !== $dest[0] && ( $file || ! $site ) ) {
			$dest = '/' . $dest;
		}
		return esc_url_raw( $dest );
	}

	/**
	 * Returns the query arguments that a visitor brought along, such as campaign parameters. On the home
	 * address, arguments like p=12 or s=word are left out, because they stand for another page.
	 *
	 * @param string $request_path Request path relative to the site home.
	 * @return string
	 */
	private static function extra_query( $request_path ) {
		$parts = explode( '?', (string) $request_path, 2 );
		$query = isset( $parts[1] ) ? $parts[1] : '';
		return '' === trim( $parts[0], '/' ) ? implode( '&', array_diff( explode( '&', $query ), self::page_arguments( $query ) ) ) : $query;
	}

	/**
	 * Lists the arguments of a query string that WordPress uses to choose the page to show.
	 *
	 * @param string $query Query string.
	 * @return array<int, string>
	 */
	private static function page_arguments( $query ) {
		global $wp;
		$names = isset( $wp->public_query_vars ) ? (array) $wp->public_query_vars : array( 'p', 'page_id', 's' );
		$found = array();
		foreach ( explode( '&', $query ) as $pair ) {
			$name = (string) preg_replace( '/\[.*$/', '', urldecode( explode( '=', $pair, 2 )[0] ) );
			if ( in_array( $name, $names, true ) ) {
				$found[] = $pair;
			}
		}
		return $found;
	}

	/**
	 * Returns the full address of a destination. A path means a page of this site, also when WordPress is
	 * installed in a subfolder, and the visitor's own query string is passed on.
	 *
	 * @param string $dest         Destination URL or path.
	 * @param string $request_path Request path relative to the site home, with its query string.
	 * @return string
	 */
	public static function absolute_destination( $dest, $request_path = '' ) {
		$dest = (string) $dest;
		if ( '' === $dest ) {
			return '';
		}
		if ( '/' === $dest[0] && 0 !== strpos( $dest, '//' ) ) {
			$base = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
			if ( '' !== $base && preg_match( '~^' . preg_quote( $base, '~' ) . '(?=[/?\#]|$)~', $dest ) ) {
				$dest = substr( $dest, strlen( $base ) );
			}
			$dest = untrailingslashit( home_url( '/' ) ) . '/' . ltrim( $dest, '/' );
		}

		$extra = self::extra_query( $request_path );
		if ( '' !== $extra && false === strpos( $dest, '?' ) ) {
			$parts = explode( '#', $dest, 2 );
			$dest  = $parts[0] . '?' . $extra . ( isset( $parts[1] ) ? '#' . $parts[1] : '' );
		}
		return $dest;
	}

	/**
	 * Returns the address to which a rule sends a request.
	 *
	 * @param array<string, mixed> $rule         Rule found for the request.
	 * @param string               $request_path Request path relative to the site home, with its query string.
	 * @return string
	 */
	public static function destination_for( array $rule, $request_path ) {
		// A rule made for one query string replaces it; it does not pass it on.
		$has_query = 'exact' === $rule['match_type'] && false !== strpos( (string) $rule['source_url'], '?' );
		return self::absolute_destination( (string) $rule['destination_url'], $has_query ? '' : $request_path );
	}

	/**
	 * Turns a destination into a path relative to the site home.
	 *
	 * @param string $url Destination URL or path.
	 * @return string Path with optional query, or '' when it leads outside this site.
	 */
	private static function local_path( $url ) {
		$parts = wp_parse_url( self::absolute_destination( $url ) );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( '' === (string) $url || ! is_array( $parts ) || ! is_array( $home ) ) {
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
	 * Tells whether a destination is the address already being requested, which must not be redirected again.
	 *
	 * @param string $dest         Full destination, see absolute_destination().
	 * @param string $request_path Request path relative to the site home, with its query string.
	 * @return bool
	 */
	public static function is_same_page( $dest, $request_path ) {
		$local = self::local_path( $dest );
		if ( '' === $local ) {
			return false;
		}
		$to   = explode( '?', $local, 2 );
		$from = explode( '?', (string) $request_path, 2 );
		return untrailingslashit( $to[0] ) === untrailingslashit( $from[0] )
			&& ( isset( $to[1] ) ? $to[1] : '' ) === ( isset( $from[1] ) ? $from[1] : '' );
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
		$follow = static function ( array $rule, $path ) {
			$rule['destination_url'] = (string) preg_replace( '/\$\d+/', 'x', (string) $rule['destination_url'] );
			return self::destination_for( $rule, $path );
		};
		$rule   = array(
			'id'              => $ignore_id > 0 ? $ignore_id : PHP_INT_MAX,
			'source_url'      => $source,
			'match_type'      => $match_type,
			'destination_url' => $dest,
			'status_code'     => 301,
		);
		$exact  = 'exact' === $match_type;
		if ( $exact && self::is_same_page( $follow( $rule, $source ), $source ) ) {
			return true;
		}

		$patterns = array();
		foreach ( self::load_patterns() as $row ) {
			if ( (int) $row['id'] !== (int) $ignore_id ) {
				$patterns[] = $row;
			}
		}
		if ( ! $exact ) {
			$patterns[] = $rule;
			usort(
				$patterns,
				static function ( $a, $b ) {
					return (int) $a['id'] <=> (int) $b['id'];
				}
			);
		}

		$path = $exact ? $source : self::local_path( $follow( $rule, '' ) );
		$seen = array();
		for ( $hop = 0; $hop < 20; $hop++ ) {
			if ( '' === $path ) {
				return false;
			}
			if ( isset( $seen[ $path ] ) ) {
				return true;
			}
			$seen[ $path ] = true;

			$next = self::query_exact( self::candidates( $path ), $ignore_id, $exact ? $rule : null );
			if ( null === $next ) {
				$next = self::match_patterns( $patterns, self::bare_path( $path ) );
			}
			if ( null === $next || in_array( (int) $next['status_code'], array( 410, 451 ), true ) ) {
				return false;
			}
			$target = $follow( $next, $path );
			if ( self::is_same_page( $target, $path ) ) {
				return false;
			}
			$path = self::local_path( $target );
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
	 * Lists the exact sources that match a request, best match first. A rule for the home page does not
	 * match a search or a post preview, which have the same path.
	 *
	 * @param string $url Request path with optional query.
	 * @return array<int, string>
	 */
	private static function candidates( $url ) {
		$parts = explode( '?', $url, 2 );
		$bare  = self::bare_path( $url );
		$slash = '/' === $bare ? '/' : $bare . '/';
		$list  = array();
		if ( isset( $parts[1] ) && '' !== $parts[1] ) {
			$list = array( $bare . '?' . $parts[1], $slash . '?' . $parts[1] );
		}
		if ( '/' !== $bare || ! isset( $parts[1] ) || ! self::page_arguments( $parts[1] ) ) {
			$list = array_merge( $list, array( $bare, $slash ) );
		}
		$out = array();
		foreach ( $list as $item ) {
			$out = array_merge( $out, self::spellings( $item ) );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Finds the active exact rule for the first of the given sources that has one.
	 *
	 * @param array<int, string>        $candidates Possible sources, best match first.
	 * @param int                       $ignore_id  Rule ID to leave out.
	 * @param array<string, mixed>|null $unsaved    Rule that is not stored yet.
	 * @return array<string, mixed>|null
	 */
	private static function query_exact( array $candidates, $ignore_id = 0, $unsaved = null ) {
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $candidates ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Values are spread from one array; one %s per candidate.
		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM %i WHERE status = %s AND match_type = %s AND id <> %d AND source_url IN ($placeholders) ORDER BY id DESC",
			...array_merge( array( self::table(), 'active', 'exact', absint( $ignore_id ) ), $candidates )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = (array) $wpdb->get_results( $sql, ARRAY_A );
		if ( null !== $unsaved ) {
			array_unshift( $rows, $unsaved );
		}
		// The database may take "Page" and "page" for the same, so the spelling is compared here.
		foreach ( $candidates as $candidate ) {
			foreach ( $rows as $row ) {
				if ( $row['source_url'] === $candidate ) {
					return $row;
				}
			}
		}
		return null;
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
		$dest       = isset( $data['destination_url'] ) ? self::clean_destination( $data['destination_url'] ) : '';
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
			? self::clean_destination( $data['destination_url'] )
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
		$request = '/' . ltrim( (string) $request_path, '/' );
		$index   = self::get_index();
		if ( $index['exact'] > 0 ) {
			$exact = self::query_exact( self::candidates( $request ) );
			if ( null !== $exact ) {
				return $exact;
			}
		}
		// Prefix and regex rules are matched against the path only.
		return self::match_patterns(
			is_array( $index['patterns'] ) ? $index['patterns'] : self::load_patterns(),
			self::bare_path( $request )
		);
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
				'SELECT id, source_url, match_type, destination_url, status_code FROM %i WHERE status = %s AND match_type IN (%s, %s) ORDER BY id ASC',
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
						$rule['destination_url'] = self::fill_destination( $rule['destination_url'], array( 1 => ltrim( $suffix, '/' ) ) );
					}
					$found = $rule;
					break;
				}
			} elseif ( 'regex' === $rule['match_type'] && self::is_valid_regex( $rule['source_url'] ) ) {
				$delimited = '#' . str_replace( '#', '\\#', $rule['source_url'] ) . '#i';
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( 1 === @preg_match( $delimited, $no_slash, $matches ) ) {
					if ( '' !== $rule['destination_url'] ) {
						$rule['destination_url'] = self::fill_destination( $rule['destination_url'], $matches );
					}
					$found = $rule;
					break;
				}
			}
		}

		return $found;
	}

	/**
	 * Puts the text captured from the request into a destination. That text comes from the visitor, so it
	 * must not be able to choose another website, for example with "//example.com".
	 *
	 * @param string                    $template Destination with $1, $2 and so on.
	 * @param array<int|string, string> $values   Captured text by group number.
	 * @return string
	 */
	private static function fill_destination( $template, array $values ) {
		$fill = static function ( $text, $in_host = false ) use ( $values ) {
			return (string) preg_replace_callback(
				'/\$(\d+)/',
				static function ( $m ) use ( $values, $in_host ) {
					$value = isset( $values[ (int) $m[1] ] ) ? (string) $values[ (int) $m[1] ] : '';
					return $in_host ? (string) preg_replace( '/[^a-z0-9.\-]/i', '', $value ) : $value;
				},
				$text
			);
		};

		if ( ! preg_match( '~^((?:[a-z][a-z0-9+.\-]*:)?//)([^/?\#]*)(.*)$~is', $template, $m ) || preg_match( '/^(?:\$\d+)+$/', $m[2] ) ) {
			return '/' . ltrim( $fill( isset( $m[2] ) ? $m[2] . $m[3] : $template ), '/\\' );
		}
		if ( preg_match( '/^(.+?)((?:\$\d+)+)$/', $m[2], $tail ) ) {
			// "https://example.com$1" is meant as "https://example.com/$1".
			return $m[1] . $fill( $tail[1], true ) . '/' . ltrim( $fill( $tail[2] . $m[3] ), '/' );
		}
		return $m[1] . $fill( $m[2], true ) . $fill( $m[3] );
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

		if ( ! is_array( $lines ) ) {
			return array(
				'imported' => 0,
				'updated'  => 0,
				'skipped'  => 0,
			);
		}

		$skipped = max( 0, count( $lines ) - 1001 );
		$lines   = array_slice( $lines, 0, 1001 );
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
				$same = self::clean_destination( $row['destination_url'] ) === (string) $existing['destination_url']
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
