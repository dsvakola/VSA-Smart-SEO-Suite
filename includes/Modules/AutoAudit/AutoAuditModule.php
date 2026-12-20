<?php
/**
 * Auto SEO Audit module: scores all posts/pages and finds missing image alt text.
 *
 * @package VSA\SmartSeoSuite\Modules\AutoAudit
 */

namespace VSA\SmartSeoSuite\Modules\AutoAudit;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\RestApi;
use VSA\SmartSeoSuite\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class AutoAuditModule
 */
final class AutoAuditModule implements ModuleInterface {

	/**
	 * Module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'auto_audit';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Auto SEO Audit', 'vsa-smart-seo-suite' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Scores every post and page and finds images without alt text. Optional, opt-in fixes with undo.', 'vsa-smart-seo-suite' );
	}

	/**
	 * Category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'tools';
	}

	/**
	 * Off until the site owner switches it on.
	 *
	 * @return bool
	 */
	public function is_default_enabled() {
		return false;
	}

	/**
	 * Hooks the optional score-on-view helper for the Posts and Pages lists.
	 *
	 * @return void
	 */
	public function boot() {
		if ( is_admin() ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_list_helper' ) );
		}
	}

	/**
	 * When "auto run" is on, fills N/A scores on the list screen the user is looking at.
	 *
	 * @param string $hook_suffix Admin hook.
	 * @return void
	 */
	public function enqueue_list_helper( $hook_suffix ) {
		if ( 'edit.php' !== $hook_suffix || ! RestApi::can_manage_options() ) {
			return;
		}
		$cfg = Settings::get_audit();
		if ( empty( $cfg['auto_run'] ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, (array) $cfg['post_types'], true ) ) {
			return;
		}

		wp_enqueue_script( 'vsa-seo-analyzer-core', VSA_SEO_URL . 'assets/js/analyzer-core.js', array(), VSA_SEO_VERSION, true );
		wp_enqueue_script( 'vsa-seo-audit-runner', VSA_SEO_URL . 'assets/js/audit-runner.js', array( 'vsa-seo-analyzer-core' ), VSA_SEO_VERSION, true );
		wp_enqueue_script( 'vsa-seo-audit-list', VSA_SEO_URL . 'assets/js/audit-list.js', array( 'vsa-seo-audit-runner' ), VSA_SEO_VERSION, true );
		wp_localize_script(
			'vsa-seo-audit-list',
			'vsaSeoAuditList',
			array(
				'restUrl' => esc_url_raw( rest_url( RestApi::REST_NAMESPACE . '/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
			)
		);
	}
}
