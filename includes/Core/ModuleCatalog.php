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
	 * Returns module metadata definitions used by the Modules Dashboard.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_definitions() {
		return array(
			'titles_meta'      => array(
				'id'          => 'titles_meta',
				'name'        => __( 'Titles, Meta & Social Cards', 'vsa-smart-seo-suite' ),
				'description' => __( 'Global title/meta templates, canonical URLs, robots directives, Open Graph, and Twitter/X Cards.', 'vsa-smart-seo-suite' ),
				'category'    => 'on_page',
				'ready'       => true,
				'phase'       => 2,
			),
			'seo_analyzer'     => array(
				'id'          => 'seo_analyzer',
				'name'        => __( 'Live SEO & Readability Analyzer', 'vsa-smart-seo-suite' ),
				'description' => __( 'Real-time 0-100 scoring for Gutenberg and Classic/Elementor with unlimited focus keywords and Pillar Content mode.', 'vsa-smart-seo-suite' ),
				'category'    => 'on_page',
				'ready'       => true,
				'phase'       => 2,
			),
			'schema'           => array(
				'id'          => 'schema',
				'name'        => __( 'Rich JSON-LD Schema Graph', 'vsa-smart-seo-suite' ),
				'description' => __( 'Article, BlogPosting, Course, WooCommerce Product, FAQPage, HowTo, LocalBusiness, Organization, and VideoObject.', 'vsa-smart-seo-suite' ),
				'category'    => 'technical',
				'ready'       => true,
				'phase'       => 3,
			),
			'breadcrumbs'      => array(
				'id'          => 'breadcrumbs',
				'name'        => __( 'Breadcrumbs & Shortcode', 'vsa-smart-seo-suite' ),
				'description' => __( 'Accessible [vsa_seo_breadcrumbs] shortcode, template function, Gutenberg block, and synced BreadcrumbList schema.', 'vsa-smart-seo-suite' ),
				'category'    => 'technical',
				'ready'       => true,
				'phase'       => 3,
			),
			'statistics'       => array(
				'id'          => 'statistics',
				'name'        => __( 'Website Statistics', 'vsa-smart-seo-suite' ),
				'description' => __( 'Cookie-free visitor statistics: page views, visitors, top pages, referrers, search engines, devices and 404 trends. No personal data stored.', 'vsa-smart-seo-suite' ),
				'category'    => 'tools',
				'ready'       => true,
				'phase'       => 4,
			),
			'auto_audit'       => array(
				'id'          => 'auto_audit',
				'name'        => __( 'Auto SEO Audit', 'vsa-smart-seo-suite' ),
				'description' => __( 'Scores every post and page in one go and finds images without alt text. Optional, opt-in fixes for alt text and meta descriptions, with undo. Nothing is changed unless you allow it.', 'vsa-smart-seo-suite' ),
				'category'    => 'tools',
				'ready'       => true,
				'phase'       => 4,
			),
			'related_posts'    => array(
				'id'          => 'related_posts',
				'name'        => __( 'Related Posts', 'vsa-smart-seo-suite' ),
				'description' => __( 'Cards with image, title, short excerpt and Read More below each post, matched by shared categories and/or tags. Shortcode: [vsa_seo_related_posts].', 'vsa-smart-seo-suite' ),
				'category'    => 'on_page',
				'ready'       => true,
				'phase'       => 4,
			),
			'sitemap'          => array(
				'id'          => 'sitemap',
				'name'        => __( 'XML Sitemaps', 'vsa-smart-seo-suite' ),
				'description' => __( 'XSL-styled XML sitemaps for posts, pages, custom post types, taxonomies, images, news, and video.', 'vsa-smart-seo-suite' ),
				'category'    => 'technical',
				'ready'       => true,
				'phase'       => 4,
			),
			'instant_indexing' => array(
				'id'          => 'instant_indexing',
				'name'        => __( 'Instant Indexing (IndexNow)', 'vsa-smart-seo-suite' ),
				'description' => __( 'Opt-in automatic and manual URL submission to IndexNow with zero-config verification key routing.', 'vsa-smart-seo-suite' ),
				'category'    => 'integrations',
				'ready'       => true,
				'phase'       => 4,
			),
			'image_seo'        => array(
				'id'          => 'image_seo',
				'name'        => __( 'Image SEO', 'vsa-smart-seo-suite' ),
				'description' => __( 'Non-destructive dynamic fallback templates for missing image alt and title attributes.', 'vsa-smart-seo-suite' ),
				'category'    => 'on_page',
				'ready'       => true,
				'phase'       => 4,
			),
			'redirections'     => array(
				'id'          => 'redirections',
				'name'        => __( 'Redirection Manager', 'vsa-smart-seo-suite' ),
				'description' => __( '301/302/307/410/451 redirects, prefix and regex rules, CSV import/export, and auto-redirect on slug change.', 'vsa-smart-seo-suite' ),
				'category'    => 'technical',
				'ready'       => true,
				'phase'       => 5,
			),
			'monitor_404'      => array(
				'id'          => 'monitor_404',
				'name'        => __( '404 Monitor (Auto-Pruned)', 'vsa-smart-seo-suite' ),
				'description' => __( 'Lightweight aggregated 404 logger with one-click redirect creation and daily cron pruning for shared hosting.', 'vsa-smart-seo-suite' ),
				'category'    => 'technical',
				'ready'       => true,
				'phase'       => 5,
			),
			'link_counter'     => array(
				'id'          => 'link_counter',
				'name'        => __( 'Internal Link Counter & Suggestions', 'vsa-smart-seo-suite' ),
				'description' => __( 'Tracks incoming and outgoing links per post and recommends relevant internal links inside the editor.', 'vsa-smart-seo-suite' ),
				'category'    => 'on_page',
				'ready'       => true,
				'phase'       => 5,
			),
			'content_ai'       => array(
				'id'          => 'content_ai',
				'name'        => __( 'Content AI (Optional BYOK)', 'vsa-smart-seo-suite' ),
				'description' => __( 'Bring your own Google Gemini or OpenAI API key for AI SEO titles, meta descriptions, FAQs, and outlines.', 'vsa-smart-seo-suite' ),
				'category'    => 'integrations',
				'ready'       => true,
				'phase'       => 6,
			),
			'role_manager'     => array(
				'id'          => 'role_manager',
				'name'        => __( 'Role & Capability Manager', 'vsa-smart-seo-suite' ),
				'description' => __( 'Control exactly which WordPress user roles can manage SEO settings, redirects, advanced meta, and AI tools.', 'vsa-smart-seo-suite' ),
				'category'    => 'tools',
				'ready'       => true,
				'phase'       => 1,
			),
		);
	}
}
