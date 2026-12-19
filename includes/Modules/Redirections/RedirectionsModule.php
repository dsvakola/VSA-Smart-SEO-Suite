<?php
/**
 * Redirection Manager Module (301/302/307/410/451, prefix, regex, auto slug-change).
 *
 * @package VSA\SmartSeoSuite\Modules\Redirections
 */

namespace VSA\SmartSeoSuite\Modules\Redirections;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Database\RedirectRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class RedirectionsModule
 */
final class RedirectionsModule implements ModuleInterface {

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'redirections';
	}

	/**
	 * Returns module display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Redirection Manager', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( '301/302/307/410/451 redirects, prefix and regex rules, CSV import/export, and auto-redirect on slug change.', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns category key.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'technical';
	}

	/**
	 * Enabled by default.
	 *
	 * @return bool
	 */
	public function is_default_enabled() {
		return true;
	}

	/**
	 * Boots frontend redirect matching and automatic slug-change redirects.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 2 );
		add_action( 'post_updated', array( $this, 'maybe_create_slug_redirect' ), 10, 3 );
	}

	/**
	 * Matches incoming request path against active redirect rules.
	 *
	 * @return void
	 */
	public function maybe_redirect() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$request_path = self::get_relative_request_path();
		if ( '' === $request_path ) {
			return;
		}

		$rule = RedirectRepository::find_match( $request_path );
		if ( ! $rule ) {
			return;
		}

		RedirectRepository::record_hit( (int) $rule['id'] );
		$code = (int) $rule['status_code'];

		if ( in_array( $code, array( 410, 451 ), true ) ) {
			$safe_code = absint( $code );
			status_header( $safe_code );
			nocache_headers();
			$msg = 410 === $safe_code
				? __( '410 Gone — This content has been permanently removed.', 'vsa-smart-seo-suite' )
				: __( '451 Unavailable For Legal Reasons.', 'vsa-smart-seo-suite' );
			wp_die( esc_html( $msg ), esc_html( (string) $safe_code ), array( 'response' => $safe_code ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $safe_code is sanitized via absint().
		}

		$dest = (string) $rule['destination_url'];
		if ( '' === $dest ) {
			return;
		}

		// Prevent self-redirect loop.
		$dest_path = wp_parse_url( $dest, PHP_URL_PATH );
		$req_path  = (string) strtok( $request_path, '?' );
		if ( is_string( $dest_path ) && untrailingslashit( $dest_path ) === untrailingslashit( $req_path ) && ! wp_parse_url( $dest, PHP_URL_QUERY ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Intentional admin-configured SEO redirect.
		wp_redirect( esc_url_raw( $dest ), $code );
		exit;
	}

	/**
	 * Automatically creates a 301 redirect when a published post's slug changes.
	 *
	 * @param int      $post_id     Post ID.
	 * @param \WP_Post $post_after  Updated post object.
	 * @param \WP_Post $post_before Previous post object.
	 * @return void
	 */
	public function maybe_create_slug_redirect( $post_id, $post_after, $post_before ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$general = Settings::get_general();
		if ( empty( $general['redirect_auto_post_slug'] ) ) {
			return;
		}

		if ( ! $post_after instanceof \WP_Post || ! $post_before instanceof \WP_Post ) {
			return;
		}
		if ( 'publish' !== $post_before->post_status || 'publish' !== $post_after->post_status ) {
			return;
		}
		if ( $post_before->post_name === $post_after->post_name || '' === $post_before->post_name ) {
			return;
		}

		$pt_obj = get_post_type_object( $post_after->post_type );
		if ( ! $pt_obj || empty( $pt_obj->public ) || 'attachment' === $post_after->post_type ) {
			return;
		}

		$new_url = (string) get_permalink( $post_after );
		// Derive old URL by cloning post_before with its previous post_name.
		$needle  = '/' . $post_after->post_name;
		$last    = strrpos( $new_url, $needle );
		if ( false === $last ) {
			return;
		}
		// Replace only the last occurrence so a slug repeated elsewhere in the URL is untouched.
		$old_url = substr( $new_url, 0, $last ) . '/' . $post_before->post_name . substr( $new_url, $last + strlen( $needle ) );
		if ( $old_url === $new_url ) {
			return;
		}

		$home_path = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$old_path  = (string) wp_parse_url( $old_url, PHP_URL_PATH );
		if ( '' !== $home_path && 0 === strpos( $old_path, $home_path ) ) {
			$old_path = substr( $old_path, strlen( $home_path ) );
		}

		// Drop any rule that already redirects away from the new URL (e.g. a slug reverted to an older value),
		// and replace an existing rule for the old URL, so redirect chains and loops cannot form.
		$new_path = (string) wp_parse_url( $new_url, PHP_URL_PATH );
		if ( '' !== $home_path && 0 === strpos( $new_path, $home_path ) ) {
			$new_path = substr( $new_path, strlen( $home_path ) );
		}
		RedirectRepository::delete_by_source( $new_path );
		RedirectRepository::delete_by_source( $old_path );

		RedirectRepository::create(
			array(
				'source_url'      => $old_path,
				'match_type'      => 'exact',
				'destination_url' => $new_url,
				'status_code'     => 301,
				'status'          => 'active',
			)
		);
	}

	/**
	 * Extracts request path relative to WordPress home_url() subdirectory.
	 *
	 * @return string
	 */
	public static function get_relative_request_path() {
		$raw_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $raw_uri ) {
			return '';
		}

		$parsed_path  = (string) wp_parse_url( $raw_uri, PHP_URL_PATH );
		$parsed_query = (string) wp_parse_url( $raw_uri, PHP_URL_QUERY );
		$home_path    = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );

		if ( '' !== $home_path && 0 === strpos( $parsed_path, $home_path ) ) {
			$parsed_path = substr( $parsed_path, strlen( $home_path ) );
		}

		$rel = '/' . ltrim( $parsed_path, '/' );
		if ( '' !== $parsed_query ) {
			$rel .= '?' . $parsed_query;
		}
		return $rel;
	}
}
