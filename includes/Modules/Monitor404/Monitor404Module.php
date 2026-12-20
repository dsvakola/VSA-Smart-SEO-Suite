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
	 * Returns module display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( '404 Monitor (Auto-Pruned)', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Lightweight aggregated 404 logger with one-click redirect creation and daily cron pruning for shared hosting.', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns category key.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'technical';
	}

	/**
	 * Enabled by default.
	 *
	 * @return bool
	 */
	public function is_default_enabled() {
		return true;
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

		// Skip requests that are never real broken links (browser/crawler probes), unless a developer opts back in.
		$probe_path = strtolower( (string) strtok( $path, '?' ) );
		$ignored    = apply_filters(
			'vsa_seo_404_ignored_prefixes',
			array( '/.well-known/', '/wp-login', '/xmlrpc.php', '/wp-admin', '/wp-content/', '/wp-includes/', '/.env', '/.git', '/cgi-bin/', '/favicon', '/apple-touch-icon', '/robots.txt', '/sitemap', '/ads.txt', '/phpmyadmin', '/wp-json' )
		);
		foreach ( (array) $ignored as $prefix ) {
			if ( '' !== $prefix && 0 === strpos( $probe_path, $prefix ) ) {
				return;
			}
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
}
