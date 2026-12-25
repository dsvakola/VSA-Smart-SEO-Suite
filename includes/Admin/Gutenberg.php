<?php
/**
 * Gutenberg Block Editor sidebar and asset integration.
 *
 * @package VSA\SmartSeoSuite\Admin
 */

namespace VSA\SmartSeoSuite\Admin;

use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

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
	 * Enqueues the sidebar.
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

		$post = get_post();
		if ( ! $post instanceof \WP_Post || ! PostMeta::is_supported( $post->post_type ) ) {
			return;
		}

		EditorAssets::enqueue( 'gutenberg-sidebar', $post );
	}
}
