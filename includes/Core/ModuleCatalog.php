<?php
/**
 * Central catalog of VSA Smart SEO Suite modules.
 *
 * @package VSA\SmartSeoSuite\Core
 */

namespace VSA\SmartSeoSuite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class ModuleCatalog
 */
final class ModuleCatalog {

	/**
	 * Returns the names and descriptions of the modules for the dashboard.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_definitions() {
		return array(
			'titles_meta'      => array(
				'id'          => 'titles_meta',
				'name'        => __( 'Titles, Descriptions & Social Sharing', 'vsa-smart-seo-suite' ),
				'description' => __( 'Gives every page a title and a description for Google, and the text and picture that appear when a link is shared on Facebook, WhatsApp or X.', 'vsa-smart-seo-suite' ),
				'category'    => 'on_page',
			),
			'seo_analyzer'     => array(
				'id'          => 'seo_analyzer',
				'name'        => __( 'SEO Score in the Editor', 'vsa-smart-seo-suite' ),
				'description' => __( 'Scores each post from 0 to 100 while you write and tells you what to improve.', 'vsa-smart-seo-suite' ),
				'category'    => 'on_page',
			),
			'schema'           => array(
				'id'          => 'schema',
				'name'        => __( 'Rich Results (Schema)', 'vsa-smart-seo-suite' ),
				'description' => __( 'Tells search engines what a page is: an article, a product, a course, a video, a local business and more. Google can then show extra details, such as the price of a product.', 'vsa-smart-seo-suite' ),
				'category'    => 'technical',
			),
			'breadcrumbs'      => array(
				'id'          => 'breadcrumbs',
				'name'        => __( 'Breadcrumbs', 'vsa-smart-seo-suite' ),
				'description' => __( 'Shows visitors the way to a page, such as "Home › Recipes › Bread". Add it with the Breadcrumbs block or the shortcode [vsa_seo_breadcrumbs].', 'vsa-smart-seo-suite' ),
				'category'    => 'technical',
			),
			'sitemap'          => array(
				'id'          => 'sitemap',
				'name'        => __( 'XML Sitemaps', 'vsa-smart-seo-suite' ),
				'description' => __( 'A list of all your pages that helps search engines to find them. It is always up to date.', 'vsa-smart-seo-suite' ),
				'category'    => 'technical',
			),
			'instant_indexing' => array(
				'id'          => 'instant_indexing',
				'name'        => __( 'Instant Indexing (IndexNow)', 'vsa-smart-seo-suite' ),
				'description' => __( 'Tells Bing, Yandex and other search engines about new and changed pages. Google does not take part in IndexNow.', 'vsa-smart-seo-suite' ),
				'category'    => 'integrations',
			),
			'auto_audit'       => array(
				'id'          => 'auto_audit',
				'name'        => __( 'Auto SEO Audit', 'vsa-smart-seo-suite' ),
				'description' => __( 'Scores all your posts and pages in one go and finds images without alt text. Nothing on your site is changed unless you allow it.', 'vsa-smart-seo-suite' ),
				'category'    => 'tools',
			),
			'statistics'       => array(
				'id'          => 'statistics',
				'name'        => __( 'Website Statistics', 'vsa-smart-seo-suite' ),
				'description' => __( 'Counts your visitors on your own server: page views, popular pages and where visitors come from. No cookies and no personal data.', 'vsa-smart-seo-suite' ),
				'category'    => 'tools',
			),
			'related_posts'    => array(
				'id'          => 'related_posts',
				'name'        => __( 'Related Posts', 'vsa-smart-seo-suite' ),
				'description' => __( 'Shows cards with similar posts below each post, so that visitors read on. Similar posts share a category or a tag.', 'vsa-smart-seo-suite' ),
				'category'    => 'on_page',
			),
			'image_seo'        => array(
				'id'          => 'image_seo',
				'name'        => __( 'Image SEO', 'vsa-smart-seo-suite' ),
				'description' => __( 'Gives images without alt text one that is made from the title of the page. Your posts and your media library stay as they are.', 'vsa-smart-seo-suite' ),
				'category'    => 'on_page',
			),
			'link_counter'     => array(
				'id'          => 'link_counter',
				'name'        => __( 'Internal Links', 'vsa-smart-seo-suite' ),
				'description' => __( 'Counts the links to and from each post, and suggests posts to link to while you write.', 'vsa-smart-seo-suite' ),
				'category'    => 'on_page',
			),
			'redirections'     => array(
				'id'          => 'redirections',
				'name'        => __( 'Redirections', 'vsa-smart-seo-suite' ),
				'description' => __( 'Sends visitors from an old address to a new one. When you change the address of a post, the redirect is made for you.', 'vsa-smart-seo-suite' ),
				'category'    => 'technical',
			),
			'monitor_404'      => array(
				'id'          => 'monitor_404',
				'name'        => __( '404 Monitor', 'vsa-smart-seo-suite' ),
				'description' => __( 'Lists the missing pages that visitors tried to open, so that you can send them to the right place with one click.', 'vsa-smart-seo-suite' ),
				'category'    => 'technical',
			),
			'content_ai'       => array(
				'id'          => 'content_ai',
				'name'        => __( 'Content AI', 'vsa-smart-seo-suite' ),
				'description' => __( 'Suggests titles, descriptions, questions and outlines with Google Gemini or OpenAI. Optional: you need an API key of your own.', 'vsa-smart-seo-suite' ),
				'category'    => 'integrations',
			),
			'role_manager'     => array(
				'id'          => 'role_manager',
				'name'        => __( 'Role Manager', 'vsa-smart-seo-suite' ),
				'description' => __( 'Decides which users may change the SEO settings, manage redirects or use Content AI.', 'vsa-smart-seo-suite' ),
				'category'    => 'tools',
			),
		);
	}
}
