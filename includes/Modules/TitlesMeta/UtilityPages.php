<?php
/**
 * Detects pages that have no value in search results (cart, checkout, account, thank-you).
 *
 * @package VSA\SmartSeoSuite\Modules\TitlesMeta
 */

namespace VSA\SmartSeoSuite\Modules\TitlesMeta;

use VSA\SmartSeoSuite\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class UtilityPages
 */
final class UtilityPages {

	/**
	 * Whether a page must be kept out of search results and sitemaps.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_noindex( $post_id ) {
		$titles = Settings::get_titles();
		return ! empty( $titles['utility_noindex'] ) && self::is_utility_page( $post_id );
	}

	/**
	 * Whether a page is a cart, checkout, account or thank-you page.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_utility_page( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'page' !== $post->post_type ) {
			return false;
		}

		$is_utility = 1 === preg_match( '/^(thanks|thank-you|thankyou)(-|$)/', $post->post_name );

		if ( ! $is_utility && function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
				if ( (int) wc_get_page_id( $page ) === (int) $post->ID ) {
					$is_utility = true;
					break;
				}
			}
		}

		/**
		 * Filters whether a page counts as a utility page.
		 *
		 * @param bool     $is_utility Detected result.
		 * @param \WP_Post $post       Page.
		 */
		return (bool) apply_filters( 'vsa_seo_is_utility_page', $is_utility, $post );
	}
}
