<?php
/**
 * Optional BYO Google Search Console OAuth & Analytics Module.
 *
 * @package VSA\SmartSeoSuite\Modules\SearchConsole
 */

namespace VSA\SmartSeoSuite\Modules\SearchConsole;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class SearchConsoleModule
 */
final class SearchConsoleModule implements ModuleInterface {

	/**
	 * Transient cache key for GSC report payload.
	 */
	private const CACHE_REPORT = 'vsa_seo_gsc_report';

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'search_console';
	}

	/**
	 * Returns module display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Google Search Console (BYO OAuth)', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Connect your own Google Cloud OAuth Client ID & Secret to display clicks, impressions, CTR, and position.', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns category key.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'integrations';
	}

	/**
	 * Disabled by default (opt-in BYO OAuth).
	 *
	 * @return bool
	 */
	public function is_default_enabled() {
		return false;
	}

	/**
	 * Boots OAuth callback listener in wp-admin.
	 *
	 * @return void
	 */
	public function boot() {
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'handle_oauth_callback' ) );
		}
	}

	/**
	 * Returns Google OAuth redirect URI registered for this site.
	 *
	 * @return string
	 */
	public static function get_redirect_uri() {
		return admin_url( 'admin.php?page=vsa-smart-seo-suite&tab=analytics' );
	}

	/**
	 * Builds Google OAuth 2.0 authorization URL.
	 *
	 * @return string|\WP_Error
	 */
	public static function get_auth_url() {
		$cfg       = Settings::get_integrations();
		$client_id = trim( (string) $cfg['gsc_client_id'] );
		if ( '' === $client_id || '' === trim( (string) $cfg['gsc_client_secret'] ) ) {
			return new \WP_Error(
				'vsa_seo_missing_gsc_creds',
				__( 'Enter your Google OAuth Client ID and Client Secret in Content AI & GSC (BYOK) first.', 'vsa-smart-seo-suite' ),
				array( 'status' => 400 )
			);
		}

		return add_query_arg(
			array(
				'client_id'     => $client_id,
				'redirect_uri'  => self::get_redirect_uri(),
				'response_type' => 'code',
				'scope'         => 'https://www.googleapis.com/auth/webmasters.readonly',
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => wp_create_nonce( 'vsa_seo_gsc_oauth' ),
			),
			'https://accounts.google.com/o/oauth2/v2/auth'
		);
	}

	/**
	 * Handles Google OAuth callback and exchanges authorization code for tokens.
	 *
	 * @return void
	 */
	public static function handle_oauth_callback() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified explicitly below via state parameter.
		if ( ! isset( $_GET['page'], $_GET['tab'], $_GET['code'], $_GET['state'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'vsa-smart-seo-suite' !== sanitize_key( wp_unslash( $_GET['page'] ) ) || 'analytics' !== sanitize_key( wp_unslash( $_GET['tab'] ) ) ) {
			return;
		}
		if ( ! current_user_can( 'vsa_seo_view_analytics' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		if ( ! wp_verify_nonce( $state, 'vsa_seo_gsc_oauth' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		$cfg  = Settings::get_integrations();

		$res = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'code'          => $code,
					'client_id'     => (string) $cfg['gsc_client_id'],
					'client_secret' => (string) $cfg['gsc_client_secret'],
					'redirect_uri'  => self::get_redirect_uri(),
					'grant_type'    => 'authorization_code',
				),
			)
		);

		$status = 'error';
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( ! empty( $body['access_token'] ) ) {
				$status = 'connected';
				$cfg['gsc_access_token']  = sanitize_text_field( (string) $body['access_token'] );
				$cfg['gsc_token_expires'] = time() + absint( isset( $body['expires_in'] ) ? $body['expires_in'] : 3600 ) - 60;
				if ( ! empty( $body['refresh_token'] ) ) {
					$cfg['gsc_refresh_token'] = sanitize_text_field( (string) $body['refresh_token'] );
				}
				Settings::save_integrations( $cfg );
				self::clear_cache();
			}
		}

		wp_safe_redirect( add_query_arg( 'vsa_gsc', $status, self::get_redirect_uri() ) );
		exit;
	}

	/**
	 * Checks whether Google Search Console OAuth token is connected.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$cfg = Settings::get_integrations();
		return '' !== (string) $cfg['gsc_access_token'] || '' !== (string) $cfg['gsc_refresh_token'];
	}

	/**
	 * Clears stored GSC tokens and cached analytics report.
	 *
	 * @return void
	 */
	public static function disconnect() {
		$cfg                      = Settings::get_integrations();
		$cfg['gsc_access_token']  = '';
		$cfg['gsc_refresh_token'] = '';
		$cfg['gsc_token_expires'] = 0;
		Settings::save_integrations( $cfg );
		self::clear_cache();
	}

	/**
	 * Clears every cached report range.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		delete_transient( self::CACHE_REPORT );
		foreach ( array( 7, 28, 90 ) as $d ) {
			delete_transient( self::CACHE_REPORT . '_' . $d );
		}
	}

	/**
	 * Converts Search Analytics rows into a plain list keyed by the first dimension.
	 *
	 * @param array<string, mixed>|\WP_Error $res   API response.
	 * @param string                         $label Key name for the dimension value.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows_to_list( $res, $label ) {
		$out = array();
		if ( is_wp_error( $res ) || empty( $res['rows'] ) || ! is_array( $res['rows'] ) ) {
			return $out;
		}
		foreach ( $res['rows'] as $row ) {
			$out[] = array(
				$label        => isset( $row['keys'][0] ) ? (string) $row['keys'][0] : '',
				'clicks'      => (int) ( isset( $row['clicks'] ) ? $row['clicks'] : 0 ),
				'impressions' => (int) ( isset( $row['impressions'] ) ? $row['impressions'] : 0 ),
				'ctr'         => round( ( (float) ( isset( $row['ctr'] ) ? $row['ctr'] : 0 ) ) * 100, 2 ),
				'position'    => round( (float) ( isset( $row['position'] ) ? $row['position'] : 0 ), 1 ),
			);
		}
		return $out;
	}

	/**
	 * Fetches Search Console statistics for a date range, compared with the previous period (cached 6 hours).
	 *
	 * @param int $days Range length: 7, 28 or 90.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function fetch_report( $days = 28 ) {
		if ( ! Settings::is_module_enabled( 'search_console' ) ) {
			return new \WP_Error(
				'vsa_seo_gsc_disabled',
				__( 'Enable the Google Search Console module first.', 'vsa-smart-seo-suite' ),
				array( 'status' => 403 )
			);
		}

		if ( ! self::is_connected() ) {
			return array(
				'connected'   => false,
				'redirectUri' => self::get_redirect_uri(),
			);
		}

		$days   = in_array( (int) $days, array( 7, 28, 90 ), true ) ? (int) $days : 28;
		$key    = self::CACHE_REPORT . '_' . $days;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$token = self::get_valid_access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$cfg      = Settings::get_integrations();
		$site_url = '' !== trim( (string) $cfg['gsc_site_url'] ) ? trim( (string) $cfg['gsc_site_url'] ) : home_url( '/' );
		$endpoint = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $site_url ) . '/searchAnalytics/query';

		// Search Console data lags by about two days.
		$end        = time() - ( 2 * DAY_IN_SECONDS );
		$start      = $end - ( ( $days - 1 ) * DAY_IN_SECONDS );
		$prev_end   = $start - DAY_IN_SECONDS;
		$prev_start = $prev_end - ( ( $days - 1 ) * DAY_IN_SECONDS );
		$cur        = array(
			'startDate' => gmdate( 'Y-m-d', $start ),
			'endDate'   => gmdate( 'Y-m-d', $end ),
		);
		$prev       = array(
			'startDate' => gmdate( 'Y-m-d', $prev_start ),
			'endDate'   => gmdate( 'Y-m-d', $prev_end ),
		);

		$totals_cur = self::query_gsc( $endpoint, $token, $cur );
		if ( is_wp_error( $totals_cur ) ) {
			return $totals_cur;
		}
		$totals_prev = self::query_gsc( $endpoint, $token, $prev );
		$daily_res   = self::query_gsc( $endpoint, $token, array_merge( $cur, array( 'dimensions' => array( 'date' ), 'rowLimit' => 100 ) ) );
		$query_res   = self::query_gsc( $endpoint, $token, array_merge( $cur, array( 'dimensions' => array( 'query' ), 'rowLimit' => 25 ) ) );
		$page_res    = self::query_gsc( $endpoint, $token, array_merge( $cur, array( 'dimensions' => array( 'page' ), 'rowLimit' => 25 ) ) );
		$device_res  = self::query_gsc( $endpoint, $token, array_merge( $cur, array( 'dimensions' => array( 'device' ), 'rowLimit' => 5 ) ) );
		$country_res = self::query_gsc( $endpoint, $token, array_merge( $cur, array( 'dimensions' => array( 'country' ), 'rowLimit' => 10 ) ) );

		$summarize = static function ( $res ) {
			$row = ( is_array( $res ) && ! empty( $res['rows'][0] ) ) ? $res['rows'][0] : array();
			return array(
				'clicks'      => (int) ( isset( $row['clicks'] ) ? $row['clicks'] : 0 ),
				'impressions' => (int) ( isset( $row['impressions'] ) ? $row['impressions'] : 0 ),
				'ctr'         => round( ( (float) ( isset( $row['ctr'] ) ? $row['ctr'] : 0 ) ) * 100, 2 ),
				'position'    => round( (float) ( isset( $row['position'] ) ? $row['position'] : 0 ), 1 ),
			);
		};

		$report = array(
			'connected'   => true,
			'siteUrl'     => $site_url,
			'redirectUri' => self::get_redirect_uri(),
			'days'        => $days,
			'range'       => array(
				'start' => $cur['startDate'],
				'end'   => $cur['endDate'],
			),
			'summary'     => $summarize( $totals_cur ),
			'previous'    => $summarize( is_wp_error( $totals_prev ) ? array() : $totals_prev ),
			'daily'       => self::rows_to_list( $daily_res, 'date' ),
			'queries'     => self::rows_to_list( $query_res, 'query' ),
			'pages'       => self::rows_to_list( $page_res, 'page' ),
			'devices'     => self::rows_to_list( $device_res, 'device' ),
			'countries'   => self::rows_to_list( $country_res, 'country' ),
		);

		set_transient( $key, $report, 6 * HOUR_IN_SECONDS );
		return $report;
	}

	/**
	 * Refreshes OAuth access token when expired.
	 *
	 * @return string|\WP_Error
	 */
	private static function get_valid_access_token() {
		$cfg = Settings::get_integrations();
		if ( '' !== (string) $cfg['gsc_access_token'] && time() < absint( $cfg['gsc_token_expires'] ) ) {
			return (string) $cfg['gsc_access_token'];
		}

		if ( '' === (string) $cfg['gsc_refresh_token'] ) {
			return new \WP_Error( 'vsa_seo_gsc_expired', __( 'Google Search Console session expired. Please reconnect.', 'vsa-smart-seo-suite' ), array( 'status' => 401 ) );
		}

		$res = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'client_id'     => (string) $cfg['gsc_client_id'],
					'client_secret' => (string) $cfg['gsc_client_secret'],
					'refresh_token' => (string) $cfg['gsc_refresh_token'],
					'grant_type'    => 'refresh_token',
				),
			)
		);

		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return new \WP_Error( 'vsa_seo_gsc_refresh_fail', __( 'Failed to refresh Google OAuth token.', 'vsa-smart-seo-suite' ), array( 'status' => 401 ) );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['access_token'] ) ) {
			return new \WP_Error( 'vsa_seo_gsc_refresh_fail', __( 'Invalid token response from Google.', 'vsa-smart-seo-suite' ), array( 'status' => 401 ) );
		}

		$cfg['gsc_access_token']  = sanitize_text_field( (string) $body['access_token'] );
		$cfg['gsc_token_expires'] = time() + absint( isset( $body['expires_in'] ) ? $body['expires_in'] : 3600 ) - 60;
		Settings::save_integrations( $cfg );

		return $cfg['gsc_access_token'];
	}

	/**
	 * Executes an authenticated GSC Search Analytics POST query.
	 *
	 * @param string               $endpoint GSC API endpoint.
	 * @param string               $token    Bearer token.
	 * @param array<string, mixed> $body     Query payload.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function query_gsc( $endpoint, $token, array $body ) {
		$res = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $token,
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = ! empty( $json['error']['message'] ) ? (string) $json['error']['message'] : __( 'Google Search Console API error.', 'vsa-smart-seo-suite' );
			return new \WP_Error( 'vsa_seo_gsc_api_error', $msg, array( 'status' => $code ) );
		}

		return is_array( $json ) ? $json : array();
	}
}
