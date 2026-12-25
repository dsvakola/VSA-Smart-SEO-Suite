<?php
/**
 * 404 Monitor Module (aggregated logging with static-asset filtering).
 *
 * @package VSA\SmartSeoSuite\Modules\Monitor404
 */

namespace VSA\SmartSeoSuite\Modules\Monitor404;

use VSA\SmartSeoSuite\Core\Cron;
use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Database\Log404Repository;
use VSA\SmartSeoSuite\Modules\Redirections\RedirectionsModule;

defined( 'ABSPATH' ) || exit;

/**
 * Class Monitor404Module
 */
final class Monitor404Module implements ModuleInterface {

	/**
	 * Static file extensions ignored when ignore-assets option is enabled.
	 *
	 * @var array<int, string>
	 */
	private const IGNORED_EXTENSIONS = array(
		'jpg',
		'jpeg',
		'png',
		'gif',
		'webp',
		'svg',
		'ico',
		'css',
		'js',
		'map',
		'woff',
		'woff2',
		'ttf',
		'eot',
	);

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'monitor_404';
	}

	/**
	 * Boots 404 logging hook.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'template_redirect', array( $this, 'maybe_log_404' ), 99 );
	}

	/**
	 * Logs 404 hits in aggregated table.
	 *
	 * @return void
	 */
	public function maybe_log_404() {
		if ( is_admin() || ! is_404() ) {
			return;
		}

		$path = RedirectionsModule::get_relative_request_path();
		if ( '' === $path ) {
			return;
		}

		$general = Settings::get_general();
		if ( ! empty( $general['monitor_404_ignore_assets'] ) ) {
			$url_path = (string) wp_parse_url( $path, PHP_URL_PATH );
			$ext      = strtolower( pathinfo( $url_path, PATHINFO_EXTENSION ) );
			if ( '' !== $ext && in_array( $ext, self::IGNORED_EXTENSIONS, true ) ) {
				return;
			}
		}

		if ( ! empty( $general['monitor_404_ignore_bots'] ) && self::is_probe( (string) strtok( $path, '?' ) ) ) {
			return;
		}

		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		// Log the path only: random query strings would otherwise create unlimited unique rows.
		$log_path = (string) strtok( $path, '?' );
		Log404Repository::record( '' !== $log_path ? $log_path : $path, $ref, $ua );

		// Cheap occasional prune keeps the table within its row cap between daily cron runs.
		if ( 1 === wp_rand( 1, 200 ) ) {
			Cron::prune_404_logs();
		}
	}

	/**
	 * Tells whether an address is one that only bots and browsers ask for by themselves, so it is no broken link.
	 *
	 * @param string $path Path without the query string.
	 * @return bool
	 */
	private static function is_probe( $path ) {
		$path    = strtolower( $path );
		$ignored = apply_filters(
			'vsa_seo_404_ignored_prefixes',
			array( '/.well-known/', '/wp-login', '/xmlrpc.php', '/wp-admin', '/wp-config', '/wp-content/', '/wp-includes/', '/.env', '/.git', '/cgi-bin/', '/favicon', '/apple-touch-icon', '/robots.txt', '/sitemap', '/ads.txt', '/phpmyadmin', '/webshell', '/wp-json' )
		);
		foreach ( (array) $ignored as $prefix ) {
			if ( '' !== $prefix && 0 === strpos( $path, $prefix ) ) {
				return true;
			}
		}
		return (bool) preg_match( '#^/(?:(?:alfa|b374k|c99|eval-stdin|r57|shell|wso)\.php|prize/\d+/?)$#', $path );
	}
}
