<?php
/**
 * REST routes for the Auto SEO Audit.
 *
 * @package VSA\SmartSeoSuite\Modules\AutoAudit
 */

namespace VSA\SmartSeoSuite\Modules\AutoAudit;

use VSA\SmartSeoSuite\Core\RestApi;
use VSA\SmartSeoSuite\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class AuditRest
 */
final class AuditRest {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public static function register() {
		$perm = array( RestApi::class, 'can_manage_options' );
		$ns   = RestApi::REST_NAMESPACE;
		register_rest_route(
			$ns,
			'/audit/summary',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'safe_summary' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			$ns,
			'/audit/batch',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'safe_batch' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			$ns,
			'/audit/save',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'safe_save' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			$ns,
			'/audit/issues',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'safe_issues' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			$ns,
			'/audit/fix',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'safe_fix' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			$ns,
			'/audit/score-post',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'safe_score_post' ),
				'permission_callback' => static function ( \WP_REST_Request $request ) {
					return current_user_can( 'edit_post', absint( $request->get_param( 'id' ) ) );
				},
			)
		);
		register_rest_route(
			$ns,
			'/audit/undo',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'safe_undo' ),
				'permission_callback' => $perm,
			)
		);
	}

	/**
	 * Runs a handler while swallowing anything other plugins print, so the answer stays valid JSON.
	 *
	 * @param string $method Handler name.
	 * @param array  $args   Handler arguments.
	 * @return mixed
	 */
	public static function __callStatic( $method, $args ) {
		$target = substr( $method, 5 );
		if ( 0 !== strpos( $method, 'safe_' ) || ! in_array( $target, array( 'summary', 'batch', 'save', 'issues', 'fix', 'undo', 'score_post' ), true ) ) {
			return new \WP_Error( 'vsa_seo_bad_call', 'Unknown handler.', array( 'status' => 500 ) );
		}
		ob_start();
		try {
			$result = call_user_func_array( array( __CLASS__, $target ), $args );
		} finally {
			ob_end_clean();
		}
		return $result;
	}

	/**
	 * Refuses requests while the module is off.
	 *
	 * @return \WP_Error|null
	 */
	private static function guard() {
		if ( ! Settings::is_module_enabled( 'auto_audit' ) ) {
			return new \WP_Error( 'vsa_seo_audit_off', __( 'Switch on the Auto SEO Audit module first.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
		}
		return null;
	}

	/**
	 * Summary counts.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function summary() {
		$err = self::guard();
		return $err ? $err : rest_ensure_response( AuditService::summary() );
	}

	/**
	 * Next batch to score.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function batch( \WP_REST_Request $request ) {
		$err = self::guard();
		if ( $err ) {
			return $err;
		}
		$ids   = array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'ids' ) ) ) );
		$ids   = array_slice( array_values( $ids ), 0, 10 );
		$mode  = 'all' === $request->get_param( 'mode' ) ? 'all' : 'unscored';
		$items = AuditService::batch( $mode, absint( $request->get_param( 'after_id' ) ), (int) ( $request->get_param( 'limit' ) ? $request->get_param( 'limit' ) : 5 ), $ids, (bool) $request->get_param( 'ids_only' ) );
		$last  = $items ? (int) end( $items )['id'] : 0;
		return rest_ensure_response(
			array(
				'items'    => $items,
				'last_id'  => $last,
				'context'  => AuditService::context(),
				'finished' => empty( $items ) && empty( $ids ),
			)
		);
	}

	/**
	 * Saves scores computed in the browser.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save( \WP_REST_Request $request ) {
		$err = self::guard();
		if ( $err ) {
			return $err;
		}
		$rows = $request->get_param( 'items' );
		$out  = array();
		foreach ( is_array( $rows ) ? array_slice( $rows, 0, 20 ) : array() as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				continue;
			}
			$res = AuditService::save_result( absint( $row['id'] ), isset( $row['score'] ) ? (int) $row['score'] : 0, isset( $row['insights'] ) ? (int) $row['insights'] : 0 );
			if ( $res ) {
				$out[] = $res;
			}
		}
		return rest_ensure_response( array( 'saved' => $out ) );
	}

	/**
	 * Stores the score the editor calculated when an unscored post is opened,
	 * without marking the post as changed. Only when "Score Automatically" is on.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function score_post( \WP_REST_Request $request ) {
		$err = self::guard();
		if ( $err ) {
			return $err;
		}
		$cfg = Settings::get_audit();
		if ( empty( $cfg['auto_run'] ) ) {
			return new \WP_Error( 'vsa_seo_auto_off', __( 'Automatic scoring is switched off.', 'vsa-smart-seo-suite' ), array( 'status' => 400 ) );
		}
		$res = AuditService::save_result( absint( $request->get_param( 'id' ) ), (int) $request->get_param( 'score' ), (int) $request->get_param( 'insights' ) );
		return $res ? rest_ensure_response( $res ) : new \WP_Error( 'vsa_seo_forbidden', __( 'You cannot edit this post.', 'vsa-smart-seo-suite' ), array( 'status' => 403 ) );
	}

	/**
	 * Posts with images lacking alt text.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function issues( \WP_REST_Request $request ) {
		$err = self::guard();
		return $err ? $err : rest_ensure_response( AuditService::issues( absint( $request->get_param( 'page' ) ), 20 ) );
	}

	/**
	 * Applies (or previews) fixes. Refused unless the owner switched the matching option on.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function fix( \WP_REST_Request $request ) {
		$err = self::guard();
		if ( $err ) {
			return $err;
		}
		$cfg = Settings::get_audit();
		if ( empty( $cfg['allow_alt_fix'] ) && empty( $cfg['allow_desc_fix'] ) ) {
			return new \WP_Error( 'vsa_seo_fix_off', __( 'Editing is switched off. Tick an "Allow" option in the Auto SEO Audit settings first.', 'vsa-smart-seo-suite' ), array( 'status' => 403 ) );
		}
		$ids     = array_slice( array_values( array_filter( array_map( 'absint', (array) $request->get_param( 'ids' ) ) ) ), 0, 10 );
		$dry_run = (bool) $request->get_param( 'dry_run' );
		$results = array();
		foreach ( $ids as $id ) {
			$res = AuditService::fix_post( $id, $dry_run );
			if ( ! is_wp_error( $res ) ) {
				$results[] = $res;
			}
		}
		return rest_ensure_response(
			array(
				'dry_run' => $dry_run,
				'results' => $results,
			)
		);
	}

	/**
	 * Reverses a fix.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function undo( \WP_REST_Request $request ) {
		$err = self::guard();
		if ( $err ) {
			return $err;
		}
		$res = AuditService::undo_post( absint( $request->get_param( 'id' ) ) );
		return is_wp_error( $res ) ? $res : rest_ensure_response( array( 'undone' => true ) );
	}
}
