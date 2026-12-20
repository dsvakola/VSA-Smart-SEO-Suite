<?php
/**
 * Classic Editor and Elementor-compatible SEO metabox.
 *
 * @package VSA\SmartSeoSuite\Admin
 */

namespace VSA\SmartSeoSuite\Admin;

use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Core\RestApi;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Class Metabox
 */
final class Metabox {

	/**
	 * Nonce action and field name.
	 */
	private const NONCE_ACTION = 'vsa_seo_save_metabox';
	private const NONCE_NAME   = 'vsa_seo_metabox_nonce';

	/**
	 * Hooks metabox registration, saving, and scripts.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_metabox' ) );
		add_action( 'save_post', array( __CLASS__, 'save_metabox' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_classic_assets' ) );
	}

	/**
	 * Registers metabox on all public post types (for Classic Editor / non-block screens).
	 *
	 * @return void
	 */
	public static function register_metabox() {
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $post_types['attachment'] );

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'vsa_seo_metabox',
				__( 'VSA Smart SEO Suite', 'vsa-smart-seo-suite' ),
				array( __CLASS__, 'render_metabox' ),
				$post_type,
				'normal',
				'high',
				array(
					'__back_compat_meta_box'             => true,
					'__block_editor_compatible_meta_box' => true,
				)
			);
		}
	}

	/**
	 * Enqueues Classic Editor metabox assets only on Classic post screens.
	 *
	 * @param string $hook_suffix Admin hook suffix.
	 * @return void
	 */
	public static function enqueue_classic_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		if ( ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) ) {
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
			'vsa-seo-metabox-classic',
			VSA_SEO_URL . 'assets/js/metabox-classic.js',
			array( 'vsa-seo-analyzer-core', 'vsa-seo-serp-preview', 'vsa-seo-schema-modal' ),
			VSA_SEO_VERSION,
			true
		);

		global $post;
		$post_id    = $post instanceof \WP_Post ? $post->ID : 0;
		$titles_cfg = Settings::get_titles();
		$meta       = $post_id ? PostMeta::get_all( $post_id ) : array();

		wp_localize_script(
			'vsa-seo-metabox-classic',
			'vsaSeoClassicData',
			array(
				'postId'             => $post_id,
				'postType'           => $screen->post_type,
				'restUrl'            => esc_url_raw( rest_url( RestApi::REST_NAMESPACE . '/' ) ),
				'restNonce'          => wp_create_nonce( 'wp_rest' ),
				'autoScore'          => \VSA\SmartSeoSuite\Core\Settings::is_module_enabled( 'auto_audit' ) && ! empty( \VSA\SmartSeoSuite\Core\Settings::get_audit()['auto_run'] ),
				'storedScore'        => $post_id ? absint( get_post_meta( $post_id, PostMeta::KEY_SCORE, true ) ) : 0,
				'siteName'           => get_bloginfo( 'name' ),
				'siteDesc'           => get_bloginfo( 'description' ),
				'siteUrl'            => home_url( '/' ),
				'separator'          => (string) $titles_cfg['separator'],
				'postTitleTemplate'  => (string) $titles_cfg['post_title'],
				'pageTitleTemplate'  => (string) $titles_cfg['page_title'],
				'postDescTemplate'   => (string) $titles_cfg['post_description'],
				'pageDescTemplate'   => (string) $titles_cfg['page_description'],
				'defaultSocialImage' => (string) $titles_cfg['default_social_image'],
				'featuredImage'      => $post_id && has_post_thumbnail( $post_id ) ? (string) get_the_post_thumbnail_url( $post_id, 'full' ) : '',
				'canEditAdvanced'    => PostMeta::can_edit_advanced(),
				'meta'               => $meta,
			)
		);
	}

	/**
	 * Renders Classic Editor metabox container and hidden serialized inputs.
	 *
	 * @param \WP_Post $post Current post object.
	 * @return void
	 */
	public static function render_metabox( \WP_Post $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		$meta = PostMeta::get_all( $post->ID );
		?>
		<div class="vsa-seo-classic-metabox">
			<input type="hidden" name="vsa_seo_meta[title]" id="vsa-seo-input-title" value="<?php echo esc_attr( $meta['title'] ); ?>" />
			<input type="hidden" name="vsa_seo_meta[description]" id="vsa-seo-input-description" value="<?php echo esc_attr( $meta['description'] ); ?>" />
			<input type="hidden" name="vsa_seo_meta[focus_keywords]" id="vsa-seo-input-keywords" value="<?php echo esc_attr( wp_json_encode( $meta['focus_keywords'] ) ); ?>" />
			<input type="hidden" name="vsa_seo_meta[pillar_content]" id="vsa-seo-input-pillar" value="<?php echo $meta['pillar_content'] ? '1' : ''; ?>" />
			<input type="hidden" name="vsa_seo_meta[canonical]" id="vsa-seo-input-canonical" value="<?php echo esc_attr( $meta['canonical'] ); ?>" />
			<input type="hidden" name="vsa_seo_meta[breadcrumb_title]" id="vsa-seo-input-breadcrumb" value="<?php echo esc_attr( $meta['breadcrumb_title'] ); ?>" />
			<input type="hidden" name="vsa_seo_meta[robots]" id="vsa-seo-input-robots" value="<?php echo esc_attr( wp_json_encode( $meta['robots'] ) ); ?>" />
			<input type="hidden" name="vsa_seo_meta[advanced_robots]" id="vsa-seo-input-adv-robots" value="<?php echo esc_attr( wp_json_encode( $meta['advanced_robots'] ) ); ?>" />
			<input type="hidden" name="vsa_seo_meta[social]" id="vsa-seo-input-social" value="<?php echo esc_attr( wp_json_encode( $meta['social'] ) ); ?>" />
			<input type="hidden" name="vsa_seo_meta[redirect]" id="vsa-seo-input-redirect" value="<?php echo esc_attr( wp_json_encode( $meta['redirect'] ) ); ?>" />
			<input type="hidden" name="vsa_seo_meta[schema]" id="vsa-seo-input-schema" value="<?php echo esc_attr( wp_json_encode( $meta['schema'] ) ); ?>" />
			<input type="hidden" name="vsa_seo_meta[score]" id="vsa-seo-input-score" value="<?php echo esc_attr( (string) $meta['score'] ); ?>" />
			<input type="hidden" name="vsa_seo_meta[insights_score]" id="vsa-seo-input-insights" value="<?php echo esc_attr( (string) $meta['insights_score'] ); ?>" />

			<div id="vsa-seo-classic-root"></div>
		</div>
		<?php
	}

	/**
	 * Saves Classic metabox fields safely on post save.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public static function save_metabox( $post_id, \WP_Post $post ) {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || 'attachment' === $post->post_type ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['vsa_seo_meta'] ) || ! is_array( $_POST['vsa_seo_meta'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized field-by-field below via PostMeta sanitizers.
		$raw = wp_unslash( $_POST['vsa_seo_meta'] );

		if ( isset( $raw['title'] ) ) {
			PostMeta::store( $post_id, PostMeta::KEY_TITLE, Variables::sanitize_template( (string) $raw['title'] ) );
		}
		if ( isset( $raw['description'] ) ) {
			PostMeta::store( $post_id, PostMeta::KEY_DESCRIPTION, Variables::sanitize_template( (string) $raw['description'], true ) );
		}
		if ( isset( $raw['focus_keywords'] ) ) {
			PostMeta::store( $post_id, PostMeta::KEY_KEYWORDS, PostMeta::sanitize_json_keywords( (string) $raw['focus_keywords'] ) );
		}
		if ( isset( $raw['pillar_content'] ) ) {
			PostMeta::store( $post_id, PostMeta::KEY_PILLAR, PostMeta::sanitize_bool_flag( $raw['pillar_content'] ) );
		}
		if ( isset( $raw['breadcrumb_title'] ) ) {
			PostMeta::store( $post_id, PostMeta::KEY_BREADCRUMB, Variables::sanitize_template( (string) $raw['breadcrumb_title'] ) );
		}
		if ( isset( $raw['social'] ) ) {
			PostMeta::store( $post_id, PostMeta::KEY_SOCIAL, PostMeta::sanitize_json_social( (string) $raw['social'] ) );
		}
		if ( isset( $raw['score'] ) ) {
			PostMeta::store( $post_id, PostMeta::KEY_SCORE, PostMeta::sanitize_score( $raw['score'] ) );
		}
		if ( isset( $raw['insights_score'] ) ) {
			PostMeta::store( $post_id, PostMeta::KEY_INSIGHTS_SCORE, PostMeta::sanitize_score( $raw['insights_score'] ) );
		}

		if ( PostMeta::can_edit_advanced() ) {
			if ( isset( $raw['canonical'] ) ) {
				PostMeta::store( $post_id, PostMeta::KEY_CANONICAL, esc_url_raw( (string) $raw['canonical'] ) );
			}
			if ( isset( $raw['robots'] ) ) {
				$robots_json = PostMeta::sanitize_json_robots( (string) $raw['robots'] );
				$robots_arr  = PostMeta::decode_input( $robots_json );
				$has_flag    = false;
				foreach ( array( 'noindex', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' ) as $flag ) {
					if ( ! empty( $robots_arr[ $flag ] ) ) {
						$has_flag = true;
					}
				}
				if ( $has_flag ) {
					PostMeta::store( $post_id, PostMeta::KEY_ROBOTS, $robots_json );
				} else {
					// Untouched defaults are not stored so the global Titles & Meta noindex rules still apply.
					delete_post_meta( $post_id, PostMeta::KEY_ROBOTS );
				}
			}
			if ( isset( $raw['advanced_robots'] ) ) {
				PostMeta::store( $post_id, PostMeta::KEY_ADVANCED_ROBOTS, PostMeta::sanitize_json_advanced_robots( (string) $raw['advanced_robots'] ) );
			}
			if ( isset( $raw['redirect'] ) ) {
				PostMeta::store( $post_id, PostMeta::KEY_REDIRECT, PostMeta::sanitize_json_redirect( (string) $raw['redirect'] ) );
			}
			if ( isset( $raw['schema'] ) ) {
				PostMeta::store( $post_id, PostMeta::KEY_SCHEMA, PostMeta::sanitize_json_passthrough( (string) $raw['schema'] ) );
			}
		}
	}
}
