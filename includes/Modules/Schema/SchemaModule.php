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
	 * Whether WooCommerce has put the data of the current product together.
	 *
	 * @var bool
	 */
	private $has_product = false;

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'schema';
	}

	/**
	 * Boots JSON-LD output in wp_head.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'wp_head', array( $this, 'render_schema_graph' ), 5 );
		add_action( 'wp_footer', array( $this, 'generate_product' ), 9 );
		add_filter( 'woocommerce_structured_data_product', array( $this, 'complete_product' ), 99, 2 );
		add_filter( 'woocommerce_structured_data_breadcrumblist', array( $this, 'suppress_duplicate_wc_breadcrumb' ), 99 );
		add_filter( 'woocommerce_structured_data_website', '__return_empty_array', 99 ); // The graph describes the site already.
	}

	/**
	 * Adds the brand, and what was typed in the SEO box, to the data that WooCommerce prints for a product.
	 *
	 * WooCommerce and its add-ons know more about a product than this plugin does: sale prices, shipping, reviews and
	 * article numbers. So their data is completed, not replaced.
	 *
	 * @param mixed $markup  Data that WooCommerce has put together.
	 * @param mixed $product Product; add-ons may leave it out.
	 * @return mixed
	 */
	public function complete_product( $markup, $product = null ) {
		$post = get_queried_object();
		if ( ! is_array( $markup ) || ! $markup || ! is_singular( 'product' ) || ! $post instanceof \WP_Post ) {
			return $markup;
		}
		if ( $product instanceof \WC_Product && $product->get_id() !== $post->ID ) {
			return $markup; // Another product that is shown on the page.
		}
		$this->has_product = true;
		return self::to_plain( SchemaGraph::complete_product( $markup, $post ) );
	}

	/**
	 * Lets WooCommerce put the data of a product together when the theme has not run the hook for it. New versions of
	 * WooCommerce do this themselves.
	 *
	 * @return void
	 */
	public function generate_product() {
		if ( $this->has_product || ! is_singular( 'product' ) || ! function_exists( 'WC' ) ) {
			return;
		}
		$source  = WC()->structured_data;
		$product = wc_get_product( get_queried_object_id() );
		if ( $product && $source && false !== has_action( 'woocommerce_single_product_summary', array( $source, 'generate_product_data' ) ) ) {
			$source->generate_product_data( $product );
		}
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
	 * Decodes all texts: titles in WordPress hold HTML entities (&amp;, &#8217;), but schema needs plain text.
	 *
	 * @param array<string, mixed> $data Schema.
	 * @return array<string, mixed>
	 */
	private static function to_plain( array $data ) {
		array_walk_recursive(
			$data,
			static function ( &$value ) {
				if ( is_string( $value ) && false !== strpos( $value, '&' ) ) {
					$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}
			}
		);
		return $data;
	}

	/**
	 * Outputs the connected JSON-LD @graph script tag.
	 *
	 * @return void
	 */
	public function render_schema_graph() {
		if ( is_404() ) {
			return; // There is nothing on an error page to describe to search engines.
		}
		$payload = SchemaGraph::build();
		if ( empty( $payload['@graph'] ) ) {
			return;
		}

		$json = wp_json_encode( self::to_plain( $payload ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
		if ( ! $json ) {
			return;
		}

		echo '<script type="application/ld+json" class="vsa-seo-schema-graph">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe wp_json_encode JSON-LD payload.
	}
}
