<?php
/**
 * Auto SEO Audit module: scores all posts/pages and finds missing image alt text.
 *
 * @package VSA\SmartSeoSuite\Modules\AutoAudit
 */

namespace VSA\SmartSeoSuite\Modules\AutoAudit;

use VSA\SmartSeoSuite\Admin\Assets;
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
		if ( empty( Settings::get_audit()['auto_run'] ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, AuditService::post_types(), true ) ) {
			return;
		}

		Assets::enqueue_script( 'audit-list' );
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
