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
