<?php
/**
 * Data for the analyzer that runs in the browser (assets/js/analyzer-core.js).
 *
 * @package VSA\SmartSeoSuite\Modules\SeoAnalyzer
 */

namespace VSA\SmartSeoSuite\Modules\SeoAnalyzer;

use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Modules\TitlesMeta\TitlesMetaModule;

defined( 'ABSPATH' ) || exit;

/**
 * Class AnalyzerData
 *
 * The editors and the Auto SEO Audit take their data from here, so that a post gets the same score everywhere.
 */
final class AnalyzerData {

	/**
	 * Values that are the same for every post.
	 *
	 * @return array<string, string>
	 */
	public static function for_site() {
		return array(
			'siteUrl'   => home_url( '/' ),
			'siteName'  => Variables::decode( get_bloginfo( 'name' ) ),
			'siteDesc'  => Variables::decode( get_bloginfo( 'description' ) ),
			'separator' => Variables::decode( Settings::get_titles()['separator'] ),
		);
	}

	/**
	 * Values of one post that only the server knows.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	public static function for_post( \WP_Post $post ) {
		$templates = TitlesMetaModule::get_templates( $post );
		$variables = array();
		foreach ( array( '%category%', '%tag%', '%author%', '%date%', '%modified%' ) as $tag ) {
			$variables[ $tag ] = Variables::replace( $tag, array( 'post' => $post ) );
		}
		return array(
			'titleTemplate' => $templates['title'],
			'descTemplate'  => $templates['description'],
			'variables'     => $variables,
		);
	}
}
