<?php
/**
 * Codes with which Google, Bing and other services check who owns the site.
 *
 * @package VSA\SmartSeoSuite\Core
 */

namespace VSA\SmartSeoSuite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Verification
 */
final class Verification {

	/**
	 * Name of the meta tag by the name of the setting.
	 */
	private const TAGS = array(
		'google_verification'    => 'google-site-verification',
		'bing_verification'      => 'msvalidate.01',
		'yandex_verification'    => 'yandex-verification',
		'pinterest_verification' => 'p:domain_verify',
	);

	/**
	 * Returns the names of the settings that hold a code.
	 *
	 * @return array<int, string>
	 */
	public static function get_fields() {
		return array_keys( self::TAGS );
	}

	/**
	 * Registers the hook. It does not depend on a module: a site whose tag disappears loses its verification.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'render' ), 1 );
	}

	/**
	 * Prints the tags on the home page, the only page where these services look for them.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! is_front_page() ) {
			return;
		}
		$general = Settings::get_general();
		foreach ( self::TAGS as $field => $name ) {
			if ( '' !== $general[ $field ] ) {
				echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $general[ $field ] ) . '" />' . "\n";
			}
		}
	}

	/**
	 * Returns the code alone, also when the whole meta tag was pasted.
	 *
	 * @param mixed $value Code or meta tag.
	 * @return string
	 */
	public static function clean_code( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/\bcontent\s*=\s*["\']?([^"\'\s>]+)/i', $value, $match ) ) {
			$value = $match[1];
		}
		$value = (string) preg_replace( '/^google-site-verification[=:]\s*/i', '', $value );
		return (string) preg_replace( '/[^A-Za-z0-9_\-=.]/', '', $value );
	}
}
