<?php
/**
 * REST API endpoints for VSA Smart SEO Suite.
 *
 * @package VSA\SmartSeoSuite\Core
 */

namespace VSA\SmartSeoSuite\Core;

use VSA\SmartSeoSuite\Database\LinkRepository;
use VSA\SmartSeoSuite\Database\Log404Repository;
use VSA\SmartSeoSuite\Database\RedirectRepository;
use VSA\SmartSeoSuite\Modules\ContentAi\ContentAiModule;
use VSA\SmartSeoSuite\Modules\Importer\ImporterModule;
use VSA\SmartSeoSuite\Modules\InstantIndexing\InstantIndexingModule;
use VSA\SmartSeoSuite\Modules\SearchConsole\SearchConsoleModule;
use VSA\SmartSeoSuite\Modules\Sitemap\SitemapModule;

defined( 'ABSPATH' ) || exit;

/**
 * Class RestApi
 */
final class RestApi {

	/**
	 * REST namespace.
	 */
	public const NAMESPACE = 'vsa-seo/v1';

	/**
	 * Registers plugin REST routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_settings' ),
					'permission_callback' => array( __CLASS__, 'can_manage_options' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'save_settings' ),
					'permission_callback' => array( __CLASS__, 'can_manage_options' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/roles',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_roles' ),
					'permission_callback' => array( __CLASS__, 'can_manage_options' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'save_roles' ),
					'permission_callback' => array( __CLASS__, 'can_manage_options' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/sitemap/flush',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'flush_sitemap' ),
				'permission_callback' => array( __CLASS__, 'can_manage_options' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/indexnow/submit',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'submit_indexnow' ),
				'permission_callback' => array( __CLASS__, 'can_manage_options' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/indexnow/regenerate',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'regenerate_indexnow_key' ),
				'permission_callback' => array( __CLASS__, 'can_manage_options' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/redirects',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_redirects' ),
					'permission_callback' => array( __CLASS__, 'can_manage_redirects' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'save_redirect' ),
					'permission_callback' => array( __CLASS__, 'can_manage_redirects' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/redirects/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'delete_redirect' ),
				'permission_callback' => array( __CLASS__, 'can_manage_redirects' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/redirects/csv',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'export_redirects_csv' ),
					'permission_callback' => array( __CLASS__, 'can_manage_redirects' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'import_redirects_csv' ),
					'permission_callback' => array( __CLASS__, 'can_manage_redirects' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/404-logs',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_404_logs' ),
					'permission_callback' => array( __CLASS__, 'can_manage_redirects' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_404_logs' ),
					'permission_callback' => array( __CLASS__, 'can_manage_redirects' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/links/suggestions',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_link_suggestions' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/wizard/complete',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'complete_wizard' ),
				'permission_callback' => array( __CLASS__, 'can_manage_options' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/import/detect',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'detect_import' ),
				'permission_callback' => array( __CLASS__, 'can_manage_options' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/import/batch',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'run_import_batch' ),
				'permission_callback' => array( __CLASS__, 'can_manage_options' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/ai/suggest',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'ai_suggest' ),
				'permission_callback' => array( __CLASS__, 'can_use_ai' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/ai/test',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'ai_test' ),
				'permission_callback' => array( __CLASS__, 'can_manage_options' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/gsc/auth-url',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'gsc_auth_url' ),
				'permission_callback' => array( __CLASS__, 'can_view_analytics' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/gsc/report',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'gsc_report' ),
				'permission_callback' => array( __CLASS__, 'can_view_analytics' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/gsc/disconnect',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'gsc_disconnect' ),
				'permission_callback' => array( __CLASS__, 'can_view_analytics' ),
			)
		);
	}

	/**
	 * Permission callback for BYOK Content AI endpoint.
	 *
	 * @return bool
	 */
	public static function can_use_ai() {
		return current_user_can( 'edit_posts' ) && ( current_user_can( 'vsa_seo_use_ai' ) || current_user_can( 'manage_options' ) );
	}

	/**
	 * Permission callback for Search Console endpoints.
	 *
	 * @return bool
	 */
	public static function can_view_analytics() {
		return current_user_can( 'vsa_seo_view_analytics' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Permission callback for Redirects & 404 Monitor endpoints.
	 *
	 * @return bool
	 */
	public static function can_manage_redirects() {
		return current_user_can( 'vsa_seo_manage_redirects' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Permission callback for admin settings endpoints.
	 *
	 * @return bool
	 */
	public static function can_manage_options() {
		return current_user_can( 'vsa_seo_manage_options' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Returns current plugin settings (with masked secrets).
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_settings() {
		$integrations = Settings::get_integrations();
		$integrations['gemini_api_key']    = Settings::mask_secret( $integrations['gemini_api_key'] );
		$integrations['openai_api_key']    = Settings::mask_secret( $integrations['openai_api_key'] );
		$integrations['gsc_client_secret'] = Settings::mask_secret( $integrations['gsc_client_secret'] );
		unset( $integrations['gsc_access_token'], $integrations['gsc_refresh_token'] );

		return rest_ensure_response(
			array(
				'modules'      => Settings::get_modules(),
				'general'      => Settings::get_general(),
				'titles'       => Settings::get_titles(),
				'related'      => Settings::get_related(),
				'integrations' => $integrations,
			)
		);
	}

	/**
	 * Saves a settings section ('modules', 'general', 'titles', 'integrations').
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save_settings( \WP_REST_Request $request ) {
		$section = sanitize_key( (string) $request->get_param( 'section' ) );
		$data    = $request->get_param( 'data' );

		if ( ! is_array( $data ) ) {
			return new \WP_Error(
				'vsa_seo_invalid_payload',
				__( 'Invalid settings payload.', 'vsa-smart-seo-suite' ),
				array( 'status' => 400 )
			);
		}

		switch ( $section ) {
			case 'modules':
				$saved = Settings::update_modules( $data );
				// Make sure rewrite rules (sitemaps, IndexNow key file) are rebuilt on the next request.
				delete_option( SitemapModule::OPTION_REWRITE_VER );
				delete_option( InstantIndexingModule::OPTION_REWRITE_KEY );
				break;
			case 'general':
				$saved = Settings::update_general( $data );
				break;
			case 'titles':
				$saved = Settings::update_titles( $data );
				break;
			case 'related':
				$saved = Settings::update_related( $data );
				break;
			case 'integrations':
				$saved = Settings::update_integrations( $data );
				$saved['gemini_api_key']    = Settings::mask_secret( $saved['gemini_api_key'] );
				$saved['openai_api_key']    = Settings::mask_secret( $saved['openai_api_key'] );
				$saved['gsc_client_secret'] = Settings::mask_secret( $saved['gsc_client_secret'] );
				unset( $saved['gsc_access_token'], $saved['gsc_refresh_token'] );
				break;
			default:
				return new \WP_Error(
					'vsa_seo_unknown_section',
					__( 'Unknown settings section.', 'vsa-smart-seo-suite' ),
					array( 'status' => 400 )
				);
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'section' => $section,
				'data'    => $saved,
				'message' => __( 'Settings saved successfully.', 'vsa-smart-seo-suite' ),
			)
		);
	}

	/**
	 * Returns WordPress role capability matrix.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_roles() {
		return rest_ensure_response(
			array(
				'capabilities' => Capabilities::get_all_capabilities(),
				'roles'        => Capabilities::get_role_matrix(),
			)
		);
	}

	/**
	 * Updates or resets WordPress role capabilities.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save_roles( \WP_REST_Request $request ) {
		if ( ! Settings::is_module_enabled( 'role_manager' ) ) {
			return new \WP_Error(
				'vsa_seo_module_disabled',
				__( 'Role Manager module is currently disabled.', 'vsa-smart-seo-suite' ),
				array( 'status' => 403 )
			);
		}

		$action = sanitize_key( (string) $request->get_param( 'action' ) );

		if ( 'reset' === $action ) {
			Capabilities::remove_all();
			Capabilities::register_defaults();
			return rest_ensure_response(
				array(
					'success' => true,
					'roles'   => Capabilities::get_role_matrix(),
					'message' => __( 'Role capabilities reset to defaults.', 'vsa-smart-seo-suite' ),
				)
			);
		}

		$matrix = $request->get_param( 'roles' );
		if ( ! is_array( $matrix ) ) {
			return new \WP_Error(
				'vsa_seo_invalid_roles',
				__( 'Invalid role capability matrix.', 'vsa-smart-seo-suite' ),
				array( 'status' => 400 )
			);
		}

		$updated = Capabilities::update_role_matrix( $matrix );

		return rest_ensure_response(
			array(
				'success' => true,
				'roles'   => $updated,
				'message' => __( 'Role capabilities updated successfully.', 'vsa-smart-seo-suite' ),
			)
		);
	}

	/**
	 * Clears sitemap transients and flushes WordPress rewrite rules.
	 *
	 * @return \WP_REST_Response
	 */
	public static function flush_sitemap() {
		SitemapModule::clear_cache();
		flush_rewrite_rules( false );
		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Sitemap cache cleared and rewrite rules flushed.', 'vsa-smart-seo-suite' ),
			)
		);
	}

	/**
	 * Submits manual URLs to IndexNow and returns updated log.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function submit_indexnow( \WP_REST_Request $request ) {
		if ( ! Settings::is_module_enabled( 'instant_indexing' ) ) {
			return new \WP_Error(
				'vsa_seo_module_disabled',
				__( 'Enable the Instant Indexing (IndexNow) module first.', 'vsa-smart-seo-suite' ),
				array( 'status' => 403 )
			);
		}

		$raw_urls = $request->get_param( 'urls' );
		if ( is_string( $raw_urls ) ) {
			$raw_urls = preg_split( '/\r\n|\r|\n/', $raw_urls );
		}
		if ( ! is_array( $raw_urls ) ) {
			$raw_urls = array();
		}

		$result        = InstantIndexingModule::submit_urls( $raw_urls );
		$result['log'] = InstantIndexingModule::get_log();
		return rest_ensure_response( $result );
	}

	/**
	 * Regenerates the IndexNow verification key.
	 *
	 * @return \WP_REST_Response
	 */
	public static function regenerate_indexnow_key() {
		$key = InstantIndexingModule::regenerate_key();
		return rest_ensure_response(
			array(
				'success'     => true,
				'key'         => $key,
				'keyLocation' => home_url( '/' . $key . '.txt' ),
				'message'     => __( 'IndexNow key regenerated.', 'vsa-smart-seo-suite' ),
			)
		);
	}

	/**
	 * Lists paginated redirect rules.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response
	 */
	public static function list_redirects( \WP_REST_Request $request ) {
		return rest_ensure_response(
			RedirectRepository::get_list(
				array(
					'page'     => absint( $request->get_param( 'page' ) ),
					'per_page' => absint( $request->get_param( 'per_page' ) ) ?: 25,
					'search'   => (string) $request->get_param( 'search' ),
				)
			)
		);
	}

	/**
	 * Creates or updates a redirect rule.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save_redirect( \WP_REST_Request $request ) {
		$id   = absint( $request->get_param( 'id' ) );
		$data = array(
			'source_url'      => (string) $request->get_param( 'source_url' ),
			'match_type'      => (string) $request->get_param( 'match_type' ),
			'destination_url' => (string) $request->get_param( 'destination_url' ),
			'status_code'     => absint( $request->get_param( 'status_code' ) ),
			'status'          => (string) $request->get_param( 'status' ),
		);

		if ( $id > 0 ) {
			$res = RedirectRepository::update( $id, $data );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return rest_ensure_response(
				array(
					'success' => true,
					'id'      => $id,
					'message' => __( 'Redirect updated.', 'vsa-smart-seo-suite' ),
				)
			);
		}

		$new_id = RedirectRepository::create( $data );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		$log_404_id = absint( $request->get_param( 'log_404_id' ) );
		if ( $log_404_id > 0 ) {
			Log404Repository::delete( $log_404_id );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'id'      => $new_id,
				'message' => __( 'Redirect created successfully.', 'vsa-smart-seo-suite' ),
			)
		);
	}

	/**
	 * Deletes a redirect rule.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response
	 */
	public static function delete_redirect( \WP_REST_Request $request ) {
		$id = absint( $request->get_param( 'id' ) );
		RedirectRepository::delete( $id );
		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Redirect deleted.', 'vsa-smart-seo-suite' ),
			)
		);
	}

	/**
	 * Exports redirect rules as CSV text.
	 *
	 * @return \WP_REST_Response
	 */
	public static function export_redirects_csv() {
		return rest_ensure_response(
			array(
				'csv' => RedirectRepository::export_csv(),
			)
		);
	}

	/**
	 * Imports redirect rules from CSV payload.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response
	 */
	public static function import_redirects_csv( \WP_REST_Request $request ) {
		$csv    = (string) $request->get_param( 'csv' );
		$result = RedirectRepository::import_csv( $csv );
		return rest_ensure_response(
			array(
				'success'  => true,
				'imported' => $result['imported'],
				'skipped'  => $result['skipped'],
				'message'  => sprintf(
					/* translators: 1: Imported count, 2: Skipped count. */
					__( 'Imported %1$d redirect(s) (%2$d skipped).', 'vsa-smart-seo-suite' ),
					$result['imported'],
					$result['skipped']
				),
			)
		);
	}

	/**
	 * Lists aggregated 404 logs.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response
	 */
	public static function list_404_logs( \WP_REST_Request $request ) {
		return rest_ensure_response(
			Log404Repository::get_list(
				array(
					'page'     => absint( $request->get_param( 'page' ) ),
					'per_page' => absint( $request->get_param( 'per_page' ) ) ?: 25,
					'search'   => (string) $request->get_param( 'search' ),
					'orderby'  => (string) $request->get_param( 'orderby' ),
				)
			)
		);
	}

	/**
	 * Deletes one 404 entry or clears all 404 logs.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response
	 */
	public static function delete_404_logs( \WP_REST_Request $request ) {
		$id = absint( $request->get_param( 'id' ) );
		if ( $id > 0 ) {
			Log404Repository::delete( $id );
			return rest_ensure_response(
				array(
					'success' => true,
					'message' => __( '404 log entry deleted.', 'vsa-smart-seo-suite' ),
				)
			);
		}
		Log404Repository::clear_all();
		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'All 404 logs cleared.', 'vsa-smart-seo-suite' ),
			)
		);
	}

	/**
	 * Returns suggested internal posts for the current post and focus keyword.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response
	 */
	public static function get_link_suggestions( \WP_REST_Request $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$keyword = sanitize_text_field( (string) $request->get_param( 'keyword' ) );
		return rest_ensure_response(
			array(
				'items' => LinkRepository::get_suggestions( $post_id, $keyword, 6 ),
			)
		);
	}

	/**
	 * Marks setup wizard completed.
	 *
	 * @return \WP_REST_Response
	 */
	public static function complete_wizard() {
		update_option( 'vsa_seo_wizard_completed', true );
		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Setup Wizard completed! VSA Smart SEO Suite is ready.', 'vsa-smart-seo-suite' ),
			)
		);
	}

	/**
	 * Detects Rank Math and Yoast SEO source data.
	 *
	 * @return \WP_REST_Response
	 */
	public static function detect_import() {
		return rest_ensure_response( ImporterModule::detect_sources() );
	}

	/**
	 * Runs a single import batch.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response
	 */
	public static function run_import_batch( \WP_REST_Request $request ) {
		$source     = sanitize_key( (string) $request->get_param( 'source' ) );
		$step       = sanitize_key( (string) $request->get_param( 'step' ) );
		$offset     = absint( $request->get_param( 'offset' ) );
		$batch_size = absint( $request->get_param( 'batch_size' ) ) ?: 50;

		return rest_ensure_response( ImporterModule::run_batch( $source, $step, $offset, $batch_size ) );
	}

	/**
	 * Generates Content AI suggestions via server-side BYOK proxy.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function ai_suggest( \WP_REST_Request $request ) {
		// Per-user hourly throttle protects the site owner's API budget.
		$limit = (int) apply_filters( 'vsa_seo_ai_hourly_limit', 30 );
		if ( $limit > 0 && ! current_user_can( 'manage_options' ) ) {
			$throttle_key = 'vsa_seo_ai_rl_' . get_current_user_id();
			$used         = (int) get_transient( $throttle_key );
			if ( $used >= $limit ) {
				return new \WP_Error(
					'vsa_seo_ai_rate_limited',
					__( 'Hourly Content AI limit reached. Please try again later.', 'vsa-smart-seo-suite' ),
					array( 'status' => 429 )
				);
			}
			set_transient( $throttle_key, $used + 1, HOUR_IN_SECONDS );
		}

		$task    = sanitize_key( (string) $request->get_param( 'task' ) );
		$title   = sanitize_text_field( (string) $request->get_param( 'title' ) );
		$keyword = sanitize_text_field( (string) $request->get_param( 'keyword' ) );
		$snippet = sanitize_textarea_field( (string) $request->get_param( 'snippet' ) );

		$res = ContentAiModule::generate_suggestion( $task, $title, $keyword, $snippet );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res );
	}

	/**
	 * Verifies configured BYOK AI provider credentials with a lightweight prompt.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function ai_test() {
		$res = ContentAiModule::generate_suggestion( 'titles', 'VSA Smart SEO Test', 'WordPress SEO', 'Quick API key verification test.' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response(
			array(
				'success'  => true,
				'provider' => $res['provider'],
				'message'  => sprintf(
					/* translators: %s: AI provider name. */
					__( 'Connection verified with %s API!', 'vsa-smart-seo-suite' ),
					strtoupper( (string) $res['provider'] )
				),
			)
		);
	}

	/**
	 * Returns Google Search Console OAuth authorization URL.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function gsc_auth_url() {
		$url = SearchConsoleModule::get_auth_url();
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		return rest_ensure_response( array( 'url' => $url ) );
	}

	/**
	 * Returns Search Console report metrics and top queries.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function gsc_report( \WP_REST_Request $request ) {
		if ( $request->get_param( 'refresh' ) ) {
			SearchConsoleModule::clear_cache();
		}
		$report = SearchConsoleModule::fetch_report( absint( $request->get_param( 'days' ) ) );
		if ( is_wp_error( $report ) ) {
			return $report;
		}
		return rest_ensure_response( $report );
	}

	/**
	 * Disconnects Google Search Console OAuth tokens.
	 *
	 * @return \WP_REST_Response
	 */
	public static function gsc_disconnect() {
		SearchConsoleModule::disconnect();
		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Google Search Console disconnected.', 'vsa-smart-seo-suite' ),
			)
		);
	}
}
