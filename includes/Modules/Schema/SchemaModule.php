<?php
/**
 * JSON-LD Schema Graph Module.
 *
 * @package VSA\SmartSeoSuite\Modules\Schema
 */

namespace VSA\SmartSeoSuite\Modules\Schema;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Modules\Breadcrumbs\BreadcrumbsModule;

defined( 'ABSPATH' ) || exit;

/**
 * Class SchemaModule
 */
final class SchemaModule implements ModuleInterface {

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'schema';
	}

	/**
	 * Returns module display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Rich JSON-LD Schema Graph', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Article, Course, Product (WooCommerce), FAQ, HowTo, Dataset, Event, LocalBusiness, Video, and Custom JSON-LD with unlimited schemas per post.', 'vsa-smart-seo-suite' );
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
	 * Boots JSON-LD output in wp_head.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'wp_head', array( $this, 'render_schema_graph' ), 5 );
		add_filter( 'woocommerce_structured_data_product', array( $this, 'suppress_duplicate_wc_product' ), 99 );
		add_filter( 'woocommerce_structured_data_breadcrumblist', array( $this, 'suppress_duplicate_wc_breadcrumb' ), 99 );
	}

	/**
	 * Prevents duplicate WooCommerce Product schema when VSA Smart SEO outputs Product JSON-LD.
	 *
	 * @param array<string, mixed> $markup Existing WC schema markup.
	 * @return array<string, mixed>
	 */
	public function suppress_duplicate_wc_product( $markup ) {
		if ( is_singular( 'product' ) ) {
			return array();
		}
		return $markup;
	}

	/**
	 * Prevents duplicate WooCommerce BreadcrumbList schema when the graph already holds one.
	 *
	 * @param array<string, mixed> $markup Existing WC schema markup.
	 * @return array<string, mixed>
	 */
	public function suppress_duplicate_wc_breadcrumb( $markup ) {
		if ( ! is_front_page() && count( BreadcrumbsModule::get_trail() ) > 1 ) {
			return array();
		}
		return $markup;
	}

	/**
	 * Outputs the connected JSON-LD @graph script tag.
	 *
	 * @return void
	 */
	public function render_schema_graph() {
		$payload = SchemaGraph::build();
		if ( empty( $payload['@graph'] ) ) {
			return;
		}

		// WordPress titles carry HTML entities (&amp;, &#8217;); JSON-LD needs plain text.
		array_walk_recursive(
			$payload,
			static function ( &$value ) {
				if ( is_string( $value ) && false !== strpos( $value, '&' ) ) {
					$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}
			}
		);

		$json = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
		if ( ! $json ) {
			return;
		}

		echo '<script type="application/ld+json" class="vsa-seo-schema-graph">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe wp_json_encode JSON-LD payload.
	}
}
