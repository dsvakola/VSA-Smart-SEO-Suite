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
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;
use VSA\SmartSeoSuite\Modules\Sitemap\SitemapModule;

defined( 'ABSPATH' ) || exit;

/**
 * Class Assets
 */
final class Assets {

	/**
	 * Scripts in assets/js for the admin area, each with the scripts that it needs.
	 */
	private const SCRIPTS = array(
		'common'            => array(),
		'analyzer-core'     => array(),
		'audit-runner'      => array( 'vsa-seo-common', 'vsa-seo-analyzer-core' ),
		'audit-list'        => array( 'vsa-seo-audit-runner' ),
		'admin-app'         => array( 'vsa-seo-audit-runner' ),
		'editor-common'     => array( 'vsa-seo-common', 'vsa-seo-analyzer-core' ),
		'serp-preview'      => array( 'vsa-seo-editor-common' ),
		'schema-modal'      => array( 'vsa-seo-common' ),
		'editor-panel'      => array( 'wp-element', 'vsa-seo-serp-preview', 'vsa-seo-schema-modal' ),
		'metabox-classic'   => array( 'vsa-seo-editor-panel' ),
		'gutenberg-sidebar' => array( 'vsa-seo-editor-panel', 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-data', 'wp-core-data' ),
	);

	/**
	 * Hooks asset loading for plugin admin screens.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	/**
	 * Enqueues a script of this plugin together with the scripts that it needs.
	 *
	 * @param string $name File name in assets/js without ".js".
	 * @return void
	 */
	public static function enqueue_script( $name ) {
		foreach ( self::SCRIPTS as $script => $deps ) {
			wp_register_script( 'vsa-seo-' . $script, VSA_SEO_URL . 'assets/js/' . $script . '.js', $deps, VSA_SEO_VERSION, true );
		}
		wp_enqueue_script( 'vsa-seo-' . $name );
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

		self::enqueue_script( 'admin-app' );

		// Someone who may only see the statistics or manage redirects gets no keys, logs or permissions of others.
		$restricted = array();
		if ( RestApi::can_manage_options() ) {
			$integrations                   = Settings::get_integrations();
			$integrations['gemini_api_key'] = Settings::mask_secret( $integrations['gemini_api_key'] );
			$integrations['openai_api_key'] = Settings::mask_secret( $integrations['openai_api_key'] );

			$restricted = array(
				'integrations' => $integrations,
				'capabilities' => Capabilities::get_all_capabilities(),
				'roles'        => Capabilities::get_role_matrix(),
				'indexnowKey'  => InstantIndexingModule::get_or_create_key(),
				'indexnowLog'  => InstantIndexingModule::get_log(),
			);
		}

		wp_localize_script(
			'vsa-seo-admin-app',
			'vsaSeoAdminData',
			$restricted + array(
				'restUrl'      => esc_url_raw( rest_url( RestApi::REST_NAMESPACE . '/' ) ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'canManage'    => RestApi::can_manage_options(),
				'logoUrl'      => esc_url( VSA_SEO_URL . 'assets/images/vsa-logo.png' ),
				'catalog'      => array_values( ModuleCatalog::get_definitions() ),
				'modules'      => Settings::get_modules(),
				'general'      => Settings::get_general(),
				'titles'       => Settings::get_titles(),
				'related'      => Settings::get_related(),
				'stats'        => Settings::get_stats(),
				'audit'        => Settings::get_audit(),
				'postTypes'    => self::get_post_type_names(),
				'variables'    => Variables::get_supported_tags(),
				'examples'     => self::get_examples(),
				'homeUrl'      => esc_url_raw( home_url( '/' ) ),
				'sitemapIndex' => esc_url_raw( SitemapModule::get_url() ),
				'newsSitemap'  => esc_url_raw( SitemapModule::get_url( 'news' ) ),
				'videoSitemap' => esc_url_raw( SitemapModule::get_url( 'video' ) ),
				'wizardDone'   => (bool) get_option( 'vsa_seo_wizard_completed', false ),
				'frontPage'    => self::get_front_page(),
				'listUrl'      => esc_url_raw( admin_url( 'edit.php' ) ),
				'pluginsUrl'   => current_user_can( 'activate_plugins' ) ? esc_url_raw( admin_url( 'plugins.php' ) ) : '',
				'i18n'         => array(
					'saving'      => __( 'Saving...', 'vsa-smart-seo-suite' ),
					'saveChanges' => __( 'Save Changes', 'vsa-smart-seo-suite' ),
					'saved'       => __( 'Your changes are saved.', 'vsa-smart-seo-suite' ),
					'selectImage' => __( 'Select an Image', 'vsa-smart-seo-suite' ),
					'useImage'    => __( 'Use This Image', 'vsa-smart-seo-suite' ),
					'resetRoles'  => __( 'Give all roles the rights back that they had after the installation?', 'vsa-smart-seo-suite' ),
				),
			)
		);
	}

	/**
	 * Returns the values of the variables on real pages of the site, for the examples below the title templates.
	 *
	 * @return array<string, array<string, string>> Values by variable, by kind of page.
	 */
	private static function get_examples() {
		$front    = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
		$contexts = array(
			'home'      => array( 'post' => $front ),
			'post'      => array( 'post' => self::get_latest( 'post' ) ),
			'page'      => array( 'post' => self::get_latest( 'page' ) ),
			'category'  => array( 'term' => self::get_largest_term( 'category' ) ),
			'tag'       => array( 'term' => self::get_largest_term( 'post_tag' ) ),
			'author'    => array( 'user' => wp_get_current_user() ),
			'search'    => array(),
			'not_found' => array(),
		);
		$examples = array();
		foreach ( $contexts as $kind => $context ) {
			$context = array_filter( $context );
			foreach ( array_keys( Variables::get_supported_tags() ) as $tag ) {
				if ( '%sep%' !== $tag ) {
					$examples[ $kind ][ $tag ] = Variables::replace( $tag, $context );
				}
			}
		}

		// A new site may have no post or tag yet.
		foreach ( array(
			'post'     => __( 'Title of the post', 'vsa-smart-seo-suite' ),
			'page'     => __( 'Title of the page', 'vsa-smart-seo-suite' ),
			'category' => __( 'Name of the category', 'vsa-smart-seo-suite' ),
			'tag'      => __( 'Name of the tag', 'vsa-smart-seo-suite' ),
		) as $kind => $label ) {
			if ( '' === $examples[ $kind ]['%title%'] ) {
				$examples[ $kind ]['%title%'] = $label;
				if ( isset( $examples[ $kind ][ '%' . $kind . '%' ] ) ) {
					$examples[ $kind ][ '%' . $kind . '%' ] = $label;
				}
			}
		}
		$examples['search']['%searchphrase%'] = __( 'words of the visitor', 'vsa-smart-seo-suite' );
		return $examples;
	}

	/**
	 * Returns the page that is the home page, with the SEO texts of its own that it has.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function get_front_page() {
		$page = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
		if ( ! $page instanceof \WP_Post ) {
			return null;
		}
		return array(
			'title'          => Variables::plain_title( $page ),
			'editUrl'        => (string) get_edit_post_link( $page, 'raw' ),
			'hasTitle'       => '' !== (string) get_post_meta( $page->ID, PostMeta::KEY_TITLE, true ),
			'hasDescription' => '' !== (string) get_post_meta( $page->ID, PostMeta::KEY_DESCRIPTION, true ),
		);
	}

	/**
	 * Returns the latest published post of a type.
	 *
	 * @param string $post_type Post type.
	 * @return \WP_Post|null
	 */
	private static function get_latest( $post_type ) {
		$posts = get_posts(
			array(
				'post_type'    => $post_type,
				'numberposts'  => 1,
				'has_password' => false,
			)
		);
		return $posts ? $posts[0] : null;
	}

	/**
	 * Returns the category or tag with the most posts.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return \WP_Term|null
	 */
	private static function get_largest_term( $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy' => $taxonomy,
				'orderby'  => 'count',
				'order'    => 'DESC',
				'number'   => 1,
			)
		);
		return is_array( $terms ) && $terms && $terms[0] instanceof \WP_Term ? $terms[0] : null;
	}

	/**
	 * Returns the names of the post types that have SEO fields.
	 *
	 * @return array<string, string> Name such as "Posts" by post type.
	 */
	private static function get_post_type_names() {
		$names = array();
		foreach ( PostMeta::get_post_types() as $post_type ) {
			$object              = get_post_type_object( $post_type );
			$names[ $post_type ] = $object ? $object->labels->name : $post_type;
		}
		return $names;
	}
}
