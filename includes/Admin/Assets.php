<?php
/**
 * Admin CSS and JS asset manager.
 *
 * @package VSA\SmartSeoSuite\Admin
 */

namespace VSA\SmartSeoSuite\Admin;

use VSA\SmartSeoSuite\Core\Capabilities;
use VSA\SmartSeoSuite\Core\ModuleCatalog;
use VSA\SmartSeoSuite\Core\RestApi;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Modules\InstantIndexing\InstantIndexingModule;

defined( 'ABSPATH' ) || exit;

/**
 * Class Assets
 */
final class Assets {

	/**
	 * Hooks asset loading for plugin admin screens.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	/**
	 * Enqueues admin styles and scripts only on VSA Smart SEO Suite pages.
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 */
	public static function enqueue_admin_assets( $hook_suffix ) {
		if ( false === strpos( $hook_suffix, 'vsa-smart-seo-suite' ) ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style(
			'vsa-seo-admin',
			VSA_SEO_URL . 'assets/css/admin.css',
			array(),
			VSA_SEO_VERSION
		);

		wp_enqueue_script(
			'vsa-seo-analyzer-core',
			VSA_SEO_URL . 'assets/js/analyzer-core.js',
			array(),
			VSA_SEO_VERSION,
			true
		);

		wp_enqueue_script(
			'vsa-seo-audit-runner',
			VSA_SEO_URL . 'assets/js/audit-runner.js',
			array( 'vsa-seo-analyzer-core' ),
			VSA_SEO_VERSION,
			true
		);

		wp_enqueue_script(
			'vsa-seo-admin-app',
			VSA_SEO_URL . 'assets/js/admin-app.js',
			array( 'vsa-seo-audit-runner' ),
			VSA_SEO_VERSION,
			true
		);

		$integrations                   = Settings::get_integrations();
		$integrations['gemini_api_key'] = Settings::mask_secret( $integrations['gemini_api_key'] );
		$integrations['openai_api_key'] = Settings::mask_secret( $integrations['openai_api_key'] );

		wp_localize_script(
			'vsa-seo-admin-app',
			'vsaSeoAdminData',
			array(
				'restUrl'      => esc_url_raw( rest_url( RestApi::REST_NAMESPACE . '/' ) ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'logoUrl'      => esc_url( VSA_SEO_URL . 'assets/images/vsa-logo.png' ),
				'catalog'      => array_values( ModuleCatalog::get_definitions() ),
				'modules'      => Settings::get_modules(),
				'general'      => Settings::get_general(),
				'titles'       => Settings::get_titles(),
				'related'      => Settings::get_related(),
				'stats'        => Settings::get_stats(),
				'audit'        => Settings::get_audit(),
				'postTypes'    => array_values( array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) ) ),
				'integrations' => $integrations,
				'variables'    => Variables::get_supported_tags(),
				'capabilities' => Capabilities::get_all_capabilities(),
				'roles'        => Capabilities::get_role_matrix(),
				'homeUrl'      => esc_url_raw( home_url( '/' ) ),
				'sitemapIndex' => esc_url( home_url( '/sitemap_index.xml' ) ),
				'newsSitemap'  => esc_url( home_url( '/news-sitemap.xml' ) ),
				'videoSitemap' => esc_url( home_url( '/video-sitemap.xml' ) ),
				'indexnowKey'  => InstantIndexingModule::get_or_create_key(),
				'indexnowLog'  => InstantIndexingModule::get_log(),
				'wizardDone'   => (bool) get_option( 'vsa_seo_wizard_completed', false ),
				'i18n'         => array(
					'saving'      => __( 'Saving...', 'vsa-smart-seo-suite' ),
					'saveChanges' => __( 'Save Changes', 'vsa-smart-seo-suite' ),
					'saved'       => __( 'Settings saved successfully.', 'vsa-smart-seo-suite' ),
					'error'       => __( 'Could not save settings. Please try again.', 'vsa-smart-seo-suite' ),
					'selectLogo'  => __( 'Select Organization Logo', 'vsa-smart-seo-suite' ),
					'useImage'    => __( 'Use This Image', 'vsa-smart-seo-suite' ),
					'resetRoles'  => __( 'Reset all role capabilities to plugin defaults?', 'vsa-smart-seo-suite' ),
				),
			)
		);
	}
}
