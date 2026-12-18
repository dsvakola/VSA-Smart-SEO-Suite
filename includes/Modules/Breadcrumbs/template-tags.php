<?php
/**
 * Global template helper for VSA Smart SEO Suite breadcrumbs.
 *
 * @package VSA\SmartSeoSuite\Modules\Breadcrumbs
 */

defined( 'ABSPATH' ) || exit;

/**
 * Displays or returns VSA Smart SEO Suite breadcrumbs.
 *
 * @param bool $display Whether to echo output (true) or return HTML string (false).
 * @return string|void
 */
function vsa_seo_breadcrumbs( $display = true ) {
	$html = \VSA\SmartSeoSuite\Modules\Breadcrumbs\BreadcrumbsModule::render_shortcode();
	if ( ! $display ) {
		return $html;
	}
	echo wp_kses_post( $html );
}
