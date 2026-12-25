<?php
/**
 * Website Statistics: cookie-free, privacy-friendly visitor counter.
 *
 * @package VSA\SmartSeoSuite
 */

namespace VSA\SmartSeoSuite\Modules\Statistics;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Database\StatsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Counts page views with a tiny beacon (works behind page caches), filters bots,
 * and stores only daily aggregates.
 */
final class StatisticsModule implements ModuleInterface {

	/**
	 * Module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'statistics';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'wp_footer', array( $this, 'print_beacon' ), 99 );
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	/**
	 * Public endpoint that receives the beacon.
	 *
	 * @return void
	 */
	public function register_route() {
		register_rest_route(
			'vsa-seo/v1',
			'/stats/hit',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_hit' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Prints the tracking snippet (about 400 bytes, no cookies, no external requests).
	 *
	 * @return void
	 */
	public function print_beacon() {
		if ( is_admin() || is_feed() || is_preview() || is_customize_preview() || is_robots() ) {
			return;
		}
		$cfg = Settings::get_stats();
		if ( ! empty( $cfg['exclude_logged_in'] ) && is_user_logged_in() ) {
			return;
		}
		$endpoint = esc_url_raw( rest_url( 'vsa-seo/v1/stats/hit' ) );
		$is_404   = is_404() ? 1 : 0;
		$dnt      = ! empty( $cfg['respect_dnt'] ) ? 1 : 0;
		// The snippet only sends the page path, referrer and a 404 flag.
		$script = sprintf(
			"(function(){try{if(%d&&(navigator.doNotTrack==='1'||window.doNotTrack==='1'))return;if(navigator.webdriver)return;var u=%s,s=function(){var b=JSON.stringify({p:location.pathname,r:document.referrer,n:%d});if(navigator.sendBeacon){navigator.sendBeacon(u,new Blob([b],{type:'text/plain'}));}else{fetch(u,{method:'POST',body:b,keepalive:true,credentials:'omit'});}};if(document.prerendering){document.addEventListener('prerenderingchange',s,{once:true});}else{s();}}catch(e){}})();",
			$dnt,
			(string) wp_json_encode( $endpoint ),
			$is_404
		);
		wp_print_inline_script_tag( $script, array( 'id' => 'vsa-seo-stats' ) );
	}

	/**
	 * True for crawlers, monitors and headless browsers.
	 *
	 * @param string $ua User agent.
	 * @return bool
	 */
	public static function is_bot( $ua ) {
		if ( '' === $ua || strlen( $ua ) < 20 ) {
			return true;
		}
		return (bool) preg_match( '/bot|crawl|spider|slurp|mediapartners|facebookexternalhit|embedly|preview|headless|phantom|puppeteer|playwright|selenium|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|scrapy|httpclient|semrush|ahrefs|mj12|dotbot|petalbot|bytespider|gptbot|ccbot|claudebot|perplexity|amazonbot|applebot|yandex|baidu|sogou|exabot|seznam|qwant/i', $ua );
	}

	/**
	 * Device class from the user agent.
	 *
	 * @param string $ua User agent.
	 * @return string
	 */
	public static function device( $ua ) {
		if ( preg_match( '/ipad|tablet|kindle|silk|playbook/i', $ua ) || ( stripos( $ua, 'android' ) !== false && stripos( $ua, 'mobile' ) === false ) ) {
			return 'Tablet';
		}
		if ( preg_match( '/mobi|iphone|ipod|android|blackberry|opera mini|iemobile/i', $ua ) ) {
			return 'Mobile';
		}
		return 'Desktop';
	}

	/**
	 * Browser family from the user agent.
	 *
	 * @param string $ua User agent.
	 * @return string
	 */
	public static function browser( $ua ) {
		$map = array(
			'/Edg(e|A|iOS)?\//' => 'Edge',
			'/OPR\/|Opera/'     => 'Opera',
			'/SamsungBrowser/'  => 'Samsung Internet',
			'/UCBrowser/'       => 'UC Browser',
			'/Firefox\/|FxiOS/' => 'Firefox',
			'/Chrome\/|CriOS/'  => 'Chrome',
			'/Safari\//'        => 'Safari',
		);
		foreach ( $map as $re => $name ) {
			if ( preg_match( $re, $ua ) ) {
				return $name;
			}
		}
		return 'Other';
	}

	/**
	 * Operating system from the user agent.
	 *
	 * @param string $ua User agent.
	 * @return string
	 */
	public static function os( $ua ) {
		$map = array(
			'/Windows/i'            => 'Windows',
			'/Android/i'            => 'Android',
			'/iPhone|iPad|iPod/i'   => 'iOS',
			'/Mac OS X|Macintosh/i' => 'macOS',
			'/CrOS/i'               => 'ChromeOS',
			'/Linux/i'              => 'Linux',
		);
		foreach ( $map as $re => $name ) {
			if ( preg_match( $re, $ua ) ) {
				return $name;
			}
		}
		return 'Other';
	}

	/**
	 * Search engine name for a referrer host, or ''.
	 *
	 * @param string $host Host without www.
	 * @return string
	 */
	public static function search_engine( $host ) {
		$engines = array(
			// Not Gmail, Google Docs or Google Classroom.
			'/^((m|images|lens)\.)?google\.(com|[a-z]{2}|com?\.[a-z]{2})$|^com\.google\.android\.googlequicksearchbox$/' => 'Google',
			'/(^|\.)bing\.com$/'          => 'Bing',
			'/(^|\.)search\.yahoo\./'     => 'Yahoo',
			'/(^|\.)duckduckgo\.com$/'    => 'DuckDuckGo',
			'/(^|\.)yandex\./'            => 'Yandex',
			'/(^|\.)baidu\.com$/'         => 'Baidu',
			'/(^|\.)ecosia\.org$/'        => 'Ecosia',
			'/(^|\.)search\.brave\.com$/' => 'Brave Search',
			'/(^|\.)startpage\.com$/'     => 'Startpage',
			'/(^|\.)qwant\.com$/'         => 'Qwant',
			'/(^|\.)naver\.com$/'         => 'Naver',
		);
		foreach ( $engines as $re => $name ) {
			if ( preg_match( $re, $host ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * True when the referrer is a social network.
	 *
	 * @param string $host Host without www.
	 * @return bool
	 */
	public static function is_social( $host ) {
		return (bool) preg_match( '/(^|\.)(facebook\.com|fb\.me|instagram\.com|t\.co|twitter\.com|x\.com|linkedin\.com|lnkd\.in|youtube\.com|youtu\.be|pinterest\.[a-z.]+|reddit\.com|whatsapp\.com|wa\.me|t\.me|telegram\.org|quora\.com|threads\.net|tumblr\.com)$/', $host );
	}

	/**
	 * Receives one page view.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle_hit( \WP_REST_Request $request ) {
		$ok = new \WP_REST_Response( null, 204 );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ), 0, 400 ) : '';
		if ( self::is_bot( $ua ) ) {
			return $ok;
		}
		$data = json_decode( (string) $request->get_body(), true );
		if ( ! is_array( $data ) || empty( $data['p'] ) || ! is_string( $data['p'] ) ) {
			return $ok;
		}

		$path = '/' . ltrim( (string) wp_parse_url( $data['p'], PHP_URL_PATH ), '/' );
		$path = (string) preg_replace( '/[\x00-\x1F\x7F<>"\'\s]/', '', $path );
		$base = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( '' !== $base && 0 === strpos( $path . '/', $base . '/' ) ) {
			$path = '/' . ltrim( substr( $path, strlen( $base ) ), '/' );
		}
		if ( preg_match( '#^/(wp-admin|wp-json|wp-login\.php)#', $path ) ) {
			return $ok;
		}

		$day = StatsRepository::today();
		if ( ! empty( $data['n'] ) ) {
			StatsRepository::bump( $day, array( array( 'total', 'notfound' ), array( '404', $path ) ) );
			return $ok;
		}

		$counters = array( array( 'total', 'views' ), array( 'page', $path ) );

		// Where the visit came from (only for arrivals from outside the site).
		$referrer  = isset( $data['r'] ) && is_string( $data['r'] ) ? $data['r'] : '';
		$ref_host  = strtolower( (string) wp_parse_url( $referrer, PHP_URL_HOST ) );
		$ref_host  = (string) preg_replace( '/^www\./', '', $ref_host );
		$site_host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		if ( $ref_host !== $site_host ) {
			$counters[] = array( 'landing', $path );
			$channel    = 'Direct';
			if ( '' !== $ref_host ) {
				$counters[] = array( 'ref', $ref_host );
				$engine     = self::search_engine( $ref_host );
				$channel    = self::is_social( $ref_host ) ? 'Social media' : 'Other websites';
				if ( '' !== $engine ) {
					$channel    = 'Search engines';
					$counters[] = array( 'engine', $engine );
					$counters[] = array( 'total', 'search' );
				}
			}
			$counters[] = array( 'channel', $channel );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		$ip = (string) apply_filters( 'vsa_seo_stats_client_ip', $ip );
		if ( StatsRepository::mark_seen( $ip, $ua ) ) {
			array_push( $counters, array( 'total', 'visitors' ), array( 'device', self::device( $ua ) ), array( 'browser', self::browser( $ua ) ), array( 'os', self::os( $ua ) ) );
			$country = self::country();
			if ( '' !== $country ) {
				$counters[] = array( 'country', $country );
			}
		}

		StatsRepository::bump( $day, $counters );
		return $ok;
	}

	/**
	 * Country code of the visitor, if the web server or a proxy such as Cloudflare adds one to the request.
	 *
	 * @return string
	 */
	private static function country() {
		foreach ( array( 'HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE', 'GEOIP_COUNTRY_CODE', 'HTTP_X_GEO_COUNTRY' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$country = strtoupper( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
				return preg_match( '/^[A-Z]{2}$/', $country ) && 'XX' !== $country ? $country : '';
			}
		}
		return '';
	}
}
