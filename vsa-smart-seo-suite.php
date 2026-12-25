<?php
/**
 * Plugin Name:       VSA Smart SEO Suite
 * Plugin URI:        https://github.com/dsvakola/VSA-Smart-SEO-Suite
 * Description:       Helps people find your website: titles and descriptions for Google, sitemaps, rich results, social previews, an SEO score while you write, redirects, visitor statistics and more. All features are free.
 * Version:           1.7.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Prof. Dattaraj S. Vidyasagar, Prof. Yash D. Vidyasagar
 * Author URI:        https://vsa.edu.in/software/
 * License:           GPLv3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       vsa-smart-seo-suite
 *
 * @package VSA\SmartSeoSuite
 */

defined( 'ABSPATH' ) || exit;

define( 'VSA_SEO_VERSION', '1.7.0' );
define( 'VSA_SEO_DB_VERSION', '1.1.0' );
define( 'VSA_SEO_MIN_PHP', '7.4' );
define( 'VSA_SEO_MIN_WP', '6.2' );
define( 'VSA_SEO_FILE', __FILE__ );
define( 'VSA_SEO_PATH', plugin_dir_path( __FILE__ ) );
define( 'VSA_SEO_URL', plugin_dir_url( __FILE__ ) );
define( 'VSA_SEO_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Checks minimum PHP and WordPress version requirements before booting.
 *
 * @return bool True if environment meets minimum requirements.
 */
function vsa_seo_check_requirements() {
	if ( version_compare( PHP_VERSION, VSA_SEO_MIN_PHP, '<' ) ) {
		add_action( 'admin_notices', 'vsa_seo_php_notice' );
		return false;
	}

	if ( version_compare( get_bloginfo( 'version' ), VSA_SEO_MIN_WP, '<' ) ) {
		add_action( 'admin_notices', 'vsa_seo_wp_notice' );
		return false;
	}

	return true;
}

/**
 * Displays admin notice when PHP version is below minimum requirement.
 *
 * @return void
 */
function vsa_seo_php_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html(
		sprintf(
			/* translators: 1: Required PHP version, 2: Current PHP version. */
			__( 'VSA Smart SEO Suite requires PHP %1$s or higher. You are currently running PHP %2$s.', 'vsa-smart-seo-suite' ),
			VSA_SEO_MIN_PHP,
			PHP_VERSION
		)
	);
	echo '</p></div>';
}

/**
 * Displays admin notice when WordPress version is below minimum requirement.
 *
 * @return void
 */
function vsa_seo_wp_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html(
		sprintf(
			/* translators: %s: Required WordPress version. */
			__( 'VSA Smart SEO Suite requires WordPress %s or higher.', 'vsa-smart-seo-suite' ),
			VSA_SEO_MIN_WP
		)
	);
	echo '</p></div>';
}

if ( ! vsa_seo_check_requirements() ) {
	return;
}

require_once VSA_SEO_PATH . 'includes/Core/Autoloader.php';
\VSA\SmartSeoSuite\Core\Autoloader::register();

register_activation_hook( VSA_SEO_FILE, array( \VSA\SmartSeoSuite\Core\Plugin::class, 'activate' ) );
register_deactivation_hook( VSA_SEO_FILE, array( \VSA\SmartSeoSuite\Core\Plugin::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\VSA\SmartSeoSuite\Core\Plugin::instance()->boot();
	}
);
