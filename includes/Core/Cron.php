<?php
/**
 * Scheduled maintenance tasks (404 log auto-pruning).
 *
 * @package VSA\SmartSeoSuite\Core
 */

namespace VSA\SmartSeoSuite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Cron
 */
final class Cron {

	/**
	 * Daily maintenance cron hook.
	 */
	public const HOOK_DAILY = 'vsa_seo_daily_maintenance';

	/**
	 * Registers cron action callback.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK_DAILY, array( __CLASS__, 'run_daily_maintenance' ) );
	}

	/**
	 * Schedules daily event if not already scheduled.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK_DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK_DAILY );
		}
	}

	/**
	 * Unschedules daily maintenance event.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK_DAILY );
	}

	/**
	 * Prunes old and excess 404 log rows so shared-hosting databases remain lean.
	 *
	 * @return void
	 */
	public static function run_daily_maintenance() {
		self::prune_404_logs();
		$stats = Settings::get_stats();
		\VSA\SmartSeoSuite\Database\StatsRepository::prune( (int) $stats['retention_days'] );
	}

	/**
	 * Deletes expired 404 log rows and enforces the maximum row cap.
	 *
	 * @return void
	 */
	public static function prune_404_logs() {
		global $wpdb;

		$general        = Settings::get_general();
		$retention_days = max( 1, absint( $general['monitor_404_retention_days'] ) );
		$max_rows       = max( 100, absint( $general['monitor_404_max_rows'] ) );
		$table_404      = $wpdb->prefix . 'vsa_seo_404_logs';

		// Verify table exists before querying.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_404 ) ) );
		if ( $exists !== $table_404 ) {
			return;
		}

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $retention_days * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE last_seen < %s',
				$table_404,
				$cutoff
			)
		);

		// Enforce maximum row cap by trimming oldest entries.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_404 ) );
		if ( $total > $max_rows ) {
			$excess = $total - $max_rows;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i ORDER BY last_seen ASC LIMIT %d',
					$table_404,
					$excess
				)
			);
		}
	}
}
