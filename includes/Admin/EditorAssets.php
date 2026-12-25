<?php
/**
 * Scripts, styles and data that the block editor sidebar and the classic editor box share.
 *
 * @package VSA\SmartSeoSuite\Admin
 */

namespace VSA\SmartSeoSuite\Admin;

use VSA\SmartSeoSuite\Core\RestApi;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\AnalyzerData;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;
use VSA\SmartSeoSuite\Modules\TitlesMeta\TitlesMetaModule;
use VSA\SmartSeoSuite\Modules\TitlesMeta\UtilityPages;

defined( 'ABSPATH' ) || exit;

/**
 * Class EditorAssets
 */
final class EditorAssets {

	/**
	 * Enqueues everything that an editor needs.
	 *
	 * @param string               $name  File name of the script of the editor, without ".js".
	 * @param \WP_Post             $post  Post being edited.
	 * @param array<string, mixed> $extra Further data for this editor.
	 * @return void
	 */
	public static function enqueue( $name, \WP_Post $post, array $extra = array() ) {
		wp_enqueue_media();
		wp_enqueue_style( 'vsa-seo-editor', VSA_SEO_URL . 'assets/css/editor.css', array(), VSA_SEO_VERSION );
		Assets::enqueue_script( $name );
		wp_localize_script( 'vsa-seo-editor-common', 'vsaSeoEditorData', self::get_data( $post ) + $extra );
	}

	/**
	 * Returns the data that both editors need.
	 *
	 * @param \WP_Post $post Post being edited.
	 * @return array<string, mixed>
	 */
	private static function get_data( \WP_Post $post ) {
		return array_merge(
			AnalyzerData::for_site(),
			AnalyzerData::for_post( $post ),
			array(
				'postId'             => $post->ID,
				'postType'           => $post->post_type,
				'urlPattern'         => self::url_pattern( $post ),
				'defaultSocialImage' => TitlesMetaModule::get_default_social_image(),
				'cardType'           => Settings::get_titles()['twitter_card_type'],
				'notes'              => self::get_notes( $post ),
				'canEditAdvanced'    => PostMeta::can_edit_advanced(),
				'canUseAi'           => Settings::is_module_enabled( 'content_ai' ) && RestApi::can_use_ai(),
				'aiService'          => 'openai' === Settings::get_integrations()['ai_provider'] ? 'OpenAI' : 'Google Gemini',
				'canSuggestLinks'    => Settings::is_module_enabled( 'link_counter' ),
				'hasSchema'          => Settings::is_module_enabled( 'schema' ),
				'defaultRobots'      => PostMeta::default_robots( $post->post_type, $post->ID ),
				'autoScore'          => Settings::is_module_enabled( 'auto_audit' ) && ! empty( Settings::get_audit()['auto_run'] ),
				'restUrl'            => esc_url_raw( rest_url( RestApi::REST_NAMESPACE . '/' ) ),
				'nonce'              => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Says what keeps a post out of the search results although nothing is wrong with the post itself.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<int, string>
	 */
	private static function get_notes( \WP_Post $post ) {
		$notes = array();
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			$notes[] = __( 'The whole site is hidden from search engines. An administrator can change this under Settings > Reading.', 'vsa-smart-seo-suite' );
		}
		if ( ! Settings::is_module_enabled( 'titles_meta' ) ) {
			$notes[] = __( 'The title, the description and the search settings below are not used at the moment, because "Titles, Descriptions & Social Sharing" is switched off on the VSA Smart SEO dashboard.', 'vsa-smart-seo-suite' );
		} elseif ( UtilityPages::is_noindex( $post->ID ) ) {
			$notes[] = __( 'This page is kept out of the search results because it is a cart, checkout, account or thank-you page.', 'vsa-smart-seo-suite' );
		}
		return $notes;
	}

	/**
	 * Returns the address of a post with "%slug%" in place of its slug, for the search preview.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function url_pattern( \WP_Post $post ) {
		if ( ! function_exists( 'get_sample_permalink' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		$sample = get_sample_permalink( $post );
		return str_replace( array( '%postname%', '%pagename%' ), '%slug%', (string) $sample[0] );
	}
}
