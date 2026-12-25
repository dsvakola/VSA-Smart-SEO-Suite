<?php
/**
 * Instant Indexing (IndexNow) Module.
 *
 * @package VSA\SmartSeoSuite\Modules\InstantIndexing
 */

namespace VSA\SmartSeoSuite\Modules\InstantIndexing;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Class InstantIndexingModule
 */
final class InstantIndexingModule implements ModuleInterface {

	/**
	 * Option key for capped submission log (max 50 entries).
	 */
	public const OPTION_LOG = 'vsa_seo_indexnow_log';

	/**
	 * Option storing the key whose rewrite rule has been flushed.
	 */
	public const OPTION_REWRITE_KEY = 'vsa_seo_indexnow_rewrite_key';

	/**
	 * Transient holding the key address that was checked to work.
	 */
	public const TRANSIENT_KEY_URL = 'vsa_seo_indexnow_key_url';

	/**
	 * Cron hook used to ping IndexNow without blocking the editor request.
	 */
	public const HOOK_PING = 'vsa_seo_indexnow_ping';

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'instant_indexing';
	}

	/**
	 * Boots key verification route and optional publish auto-ping.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'init', array( __CLASS__, 'register_rewrites' ), 10 );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_key_file' ), 0 );
		add_action( 'transition_post_status', array( __CLASS__, 'maybe_ping_on_publish' ), 10, 3 );
		add_action( self::HOOK_PING, array( __CLASS__, 'run_scheduled_ping' ) );
	}

	/**
	 * Ensures an IndexNow key exists and returns it.
	 *
	 * @return string
	 */
	public static function get_or_create_key() {
		$general = Settings::get_general();
		$key     = preg_replace( '/[^a-zA-Z0-9]/', '', (string) $general['indexnow_key'] );

		if ( strlen( $key ) < 16 ) {
			$key = strtolower( wp_generate_password( 32, false, false ) );
			Settings::update_general( array_merge( $general, array( 'indexnow_key' => $key ) ) );
		}

		return $key;
	}

	/**
	 * Generates a fresh IndexNow verification key.
	 *
	 * @return string
	 */
	public static function regenerate_key() {
		$general = Settings::get_general();
		$key     = strtolower( wp_generate_password( 32, false, false ) );
		Settings::update_general( array_merge( $general, array( 'indexnow_key' => $key ) ) );
		return $key; // register_rewrites() adds the rule for the new key on the next request.
	}

	/**
	 * Registers rewrite rule for dynamic IndexNow key verification.
	 *
	 * @return void
	 */
	public static function register_rewrites() {
		$key = self::get_or_create_key();
		add_rewrite_rule( '^' . preg_quote( $key, '/' ) . '\.txt$', 'index.php?vsa_seo_indexnow_key=' . $key, 'top' );

		if ( get_option( self::OPTION_REWRITE_KEY ) !== $key ) {
			flush_rewrite_rules( false );
			update_option( self::OPTION_REWRITE_KEY, $key );
		}
	}

	/**
	 * Registers query var for IndexNow key verification.
	 *
	 * @param array<int, string> $vars Existing query vars.
	 * @return array<int, string>
	 */
	public static function register_query_vars( array $vars ) {
		$vars[] = 'vsa_seo_indexnow_key';
		return $vars;
	}

	/**
	 * Serves `{key}.txt` verification response dynamically.
	 *
	 * @return void
	 */
	public static function maybe_serve_key_file() {
		$requested = sanitize_text_field( (string) get_query_var( 'vsa_seo_indexnow_key' ) );
		if ( '' === $requested ) {
			return;
		}
		$key = self::get_or_create_key();
		if ( hash_equals( $key, $requested ) ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=UTF-8' );
			echo esc_html( $key );
			exit;
		}
	}

	/**
	 * Key address that needs no .txt rewrite. It sits at the site root, so it covers every URL of the site.
	 *
	 * @param string $key IndexNow key.
	 * @return string
	 */
	public static function get_fallback_key_url( $key ) {
		return add_query_arg( 'vsa_seo_indexnow_key', $key, home_url( '/' ) );
	}

	/**
	 * Returns a key address that really answers with the key.
	 *
	 * Some hosts answer missing .txt files themselves, so WordPress never sees the request for {key}.txt.
	 *
	 * @param string $key IndexNow key.
	 * @return string
	 */
	public static function get_key_location( $key ) {
		$txt_url = home_url( '/' . $key . '.txt' );
		$cached  = get_transient( self::TRANSIENT_KEY_URL );
		if ( is_array( $cached ) && isset( $cached['key'], $cached['url'] ) && $cached['key'] === $key ) {
			return (string) $cached['url'];
		}

		$response = wp_remote_get( $txt_url, array( 'timeout' => 10 ) );
		$works    = ! is_wp_error( $response )
			&& 200 === (int) wp_remote_retrieve_response_code( $response )
			&& trim( wp_remote_retrieve_body( $response ) ) === $key;
		$url      = $works ? $txt_url : self::get_fallback_key_url( $key );

		set_transient(
			self::TRANSIENT_KEY_URL,
			array(
				'key' => $key,
				'url' => $url,
			),
			DAY_IN_SECONDS
		);
		return $url;
	}

	/**
	 * Auto-submits post URL on publish/update when opt-in auto-ping is enabled.
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Old post status.
	 * @param \WP_Post $post       Post object.
	 * @return void
	 */
	public static function maybe_ping_on_publish( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || ! $post instanceof \WP_Post ) {
			return;
		}
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}

		$general = Settings::get_general();
		if ( empty( $general['indexnow_auto_ping'] ) ) {
			return;
		}

		$pt_obj = get_post_type_object( $post->post_type );
		if ( ! $pt_obj || empty( $pt_obj->public ) || 'attachment' === $post->post_type ) {
			return;
		}

		$url = get_permalink( $post );
		if ( $url && self::may_submit( $post ) ) {
			// Deferred so publishing never waits on a remote HTTP call; identical events are de-duplicated by WordPress.
			wp_schedule_single_event( time() + 10, self::HOOK_PING, array( $url ) );
		}
	}

	/**
	 * Whether a post is meant to be found by search engines.
	 *
	 * @param \WP_Post $post Post object.
	 * @return bool
	 */
	private static function may_submit( \WP_Post $post ) {
		return 'publish' === $post->post_status && '' === (string) $post->post_password && ! PostMeta::is_noindex( $post->ID );
	}

	/**
	 * Cron callback: submits one URL to IndexNow.
	 *
	 * @param string $url URL to submit.
	 * @return void
	 */
	public static function run_scheduled_ping( $url ) {
		if ( ! Settings::is_module_enabled( 'instant_indexing' ) || ! is_string( $url ) || '' === $url ) {
			return;
		}
		// The SEO fields of a new post are saved after its status changed, so "No Index" is known only now.
		$post = get_post( url_to_postid( $url ) );
		if ( ! $post instanceof \WP_Post || self::may_submit( $post ) ) {
			self::submit_urls( array( $url ) );
		}
	}

	/**
	 * Says in words what the answer of IndexNow means.
	 *
	 * @param int $code HTTP status code.
	 * @return string
	 */
	private static function explain_status( $code ) {
		switch ( $code ) {
			case 200:
				return __( 'Received by IndexNow.', 'vsa-smart-seo-suite' );
			case 202:
				return __( 'Received by IndexNow. It will check the key of your site next.', 'vsa-smart-seo-suite' );
			case 403:
				return __( 'IndexNow could not find the key of your site. Open its address under "About the key": the page must show the key and nothing else.', 'vsa-smart-seo-suite' );
			case 429:
				return __( 'IndexNow has received too many addresses. Please try again later.', 'vsa-smart-seo-suite' );
		}
		/* translators: %d: HTTP status code. */
		return sprintf( __( 'IndexNow did not accept this (error %d).', 'vsa-smart-seo-suite' ), $code );
	}

	/**
	 * Submits up to 50 URLs to IndexNow API and logs the response.
	 *
	 * @param array<int, string> $urls List of URLs to submit.
	 * @return array<string, mixed>
	 */
	public static function submit_urls( array $urls ) {
		$clean_urls = array();
		foreach ( $urls as $u ) {
			$esc      = esc_url_raw( trim( (string) $u ) );
			$own_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
			if ( '' !== $esc && 0 === strpos( $esc, 'http' ) && strtolower( (string) wp_parse_url( $esc, PHP_URL_HOST ) ) === $own_host ) {
				$clean_urls[] = $esc;
			}
		}
		$clean_urls = array_values( array_unique( array_slice( $clean_urls, 0, 50 ) ) );

		if ( empty( $clean_urls ) ) {
			return array(
				'success' => false,
				'status'  => 400,
				'message' => __( 'Please enter at least one address of this website.', 'vsa-smart-seo-suite' ),
			);
		}

		$key  = self::get_or_create_key();
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );

		$response = wp_remote_post(
			'https://api.indexnow.org/indexnow',
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type' => 'application/json; charset=utf-8',
				),
				'body'    => wp_json_encode(
					array(
						'host'        => (string) $host,
						'key'         => $key,
						'keyLocation' => self::get_key_location( $key ),
						'urlList'     => $clean_urls,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$code    = 0;
			$message = $response->get_error_message();
			$ok      = false;
		} else {
			$code    = (int) wp_remote_retrieve_response_code( $response );
			$ok      = $code >= 200 && $code < 300;
			$message = self::explain_status( $code );
		}

		self::append_log(
			array(
				'time'    => gmdate( 'Y-m-d H:i:s' ),
				'count'   => count( $clean_urls ),
				'first'   => $clean_urls[0],
				'status'  => $code,
				'success' => $ok,
				'message' => $message,
			)
		);

		return array(
			'success' => $ok,
			'status'  => $code,
			'message' => $message,
			'count'   => count( $clean_urls ),
		);
	}

	/**
	 * Returns recent IndexNow submission log (newest first).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_log() {
		$log = get_option( self::OPTION_LOG, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Prepends an entry to the capped 50-item ring buffer log.
	 *
	 * @param array<string, mixed> $entry Log entry.
	 * @return void
	 */
	private static function append_log( array $entry ) {
		$log = self::get_log();
		array_unshift( $log, $entry );
		$log = array_slice( $log, 0, 50 );
		update_option( self::OPTION_LOG, $log, false );
	}
}
