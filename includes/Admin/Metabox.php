<?php
/**
 * SEO box of the Classic Editor.
 *
 * @package VSA\SmartSeoSuite\Admin
 */

namespace VSA\SmartSeoSuite\Admin;

use VSA\SmartSeoSuite\Core\Variables;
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
		foreach ( PostMeta::get_post_types() as $post_type ) {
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
		$post = get_post();
		if ( ! $post instanceof \WP_Post || ! PostMeta::is_supported( $post->post_type ) ) {
			return;
		}

		EditorAssets::enqueue(
			'metabox-classic',
			$post,
			array(
				'meta'          => PostMeta::get_all( $post->ID ),
				'featuredImage' => (string) get_the_post_thumbnail_url( $post, 'full' ),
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
		// Saving one post can save others too, such as the variations of a product. The form is not about them.
		if ( ! isset( $_POST['post_ID'] ) || absint( $_POST['post_ID'] ) !== (int) $post_id ) {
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
				$robots  = PostMeta::sanitize_json_robots( (string) $raw['robots'] );
				$default = PostMeta::default_robots( $post->post_type, $post_id );
				// The untouched default is not stored, so that the Titles & Meta settings still apply to the post.
				PostMeta::store( $post_id, PostMeta::KEY_ROBOTS, PostMeta::decode_input( $robots ) === $default ? '' : $robots );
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
