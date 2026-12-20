<?php
/**
 * Gutenberg Block Editor sidebar and asset integration.
 *
 * @package VSA\SmartSeoSuite\Admin
 */

namespace VSA\SmartSeoSuite\Admin;

use VSA\SmartSeoSuite\Core\RestApi;
use VSA\SmartSeoSuite\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Gutenberg
 */
final class Gutenberg {

	/**
	 * Hooks Block Editor assets.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Enqueues shared analyzer, snippet modal, and buildless React Gutenberg sidebar.
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || empty( $screen->post_type ) ) {
			return;
		}

		$post_type_obj = get_post_type_object( $screen->post_type );
		if ( ! $post_type_obj || empty( $post_type_obj->public ) || 'attachment' === $screen->post_type ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style(
			'vsa-seo-editor',
			VSA_SEO_URL . 'assets/css/editor.css',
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
			'vsa-seo-serp-preview',
			VSA_SEO_URL . 'assets/js/serp-preview.js',
			array( 'vsa-seo-analyzer-core' ),
			VSA_SEO_VERSION,
			true
		);

		wp_enqueue_script(
			'vsa-seo-schema-modal',
			VSA_SEO_URL . 'assets/js/schema-modal.js',
			array(),
			VSA_SEO_VERSION,
			true
		);

		wp_enqueue_script(
			'vsa-seo-gutenberg-sidebar',
			VSA_SEO_URL . 'assets/js/gutenberg-sidebar.js',
			array(
				'wp-plugins',
				'wp-editor',
				'wp-element',
				'wp-components',
				'wp-data',
				'wp-core-data',
				'wp-blocks',
				'vsa-seo-analyzer-core',
				'vsa-seo-serp-preview',
				'vsa-seo-schema-modal',
			),
			VSA_SEO_VERSION,
			true
		);

		$titles_cfg = Settings::get_titles();

		wp_localize_script(
			'vsa-seo-gutenberg-sidebar',
			'vsaSeoEditorData',
			array(
				'siteName'           => get_bloginfo( 'name' ),
				'siteDesc'           => get_bloginfo( 'description' ),
				'siteUrl'            => home_url( '/' ),
				'separator'          => (string) $titles_cfg['separator'],
				'postTitleTemplate'  => (string) $titles_cfg['post_title'],
				'pageTitleTemplate'  => (string) $titles_cfg['page_title'],
				'postDescTemplate'   => (string) $titles_cfg['post_description'],
				'pageDescTemplate'   => (string) $titles_cfg['page_description'],
				'defaultSocialImage' => (string) $titles_cfg['default_social_image'],
				'canEditAdvanced'    => \VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta::can_edit_advanced(),
				'logoUrl'            => esc_url( VSA_SEO_URL . 'assets/images/vsa-logo.png' ),
				'restUrl'            => esc_url_raw( rest_url( RestApi::REST_NAMESPACE . '/' ) ),
				'restNonce'          => wp_create_nonce( 'wp_rest' ),
				'autoScore'          => \VSA\SmartSeoSuite\Core\Settings::is_module_enabled( 'auto_audit' ) && ! empty( \VSA\SmartSeoSuite\Core\Settings::get_audit()['auto_run'] ),
			)
		);
	}
}
