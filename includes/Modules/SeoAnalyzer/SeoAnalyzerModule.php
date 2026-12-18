<?php
/**
 * On-Page SEO & Readability Analyzer Module.
 *
 * @package VSA\SmartSeoSuite\Modules\SeoAnalyzer
 */

namespace VSA\SmartSeoSuite\Modules\SeoAnalyzer;

use VSA\SmartSeoSuite\Admin\Gutenberg;
use VSA\SmartSeoSuite\Admin\Metabox;
use VSA\SmartSeoSuite\Admin\PostColumns;
use VSA\SmartSeoSuite\Core\ModuleInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Class SeoAnalyzerModule
 */
final class SeoAnalyzerModule implements ModuleInterface {

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'seo_analyzer';
	}

	/**
	 * Returns module display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Live SEO & Readability Analyzer', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Real-time 0-100 scoring for Gutenberg and Classic/Elementor with unlimited focus keywords and Pillar Content mode.', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns category key.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'on_page';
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
	 * Boots post meta registration, Gutenberg sidebar, Classic metabox, and admin columns.
	 *
	 * @return void
	 */
	public function boot() {
		PostMeta::init();

		if ( is_admin() ) {
			Gutenberg::init();
			Metabox::init();
			PostColumns::init();
		}
	}
}
