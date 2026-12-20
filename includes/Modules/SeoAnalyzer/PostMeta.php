<?php
/**
 * Post meta registration, defaults, and sanitization.
 *
 * @package VSA\SmartSeoSuite\Modules\SeoAnalyzer
 */

namespace VSA\SmartSeoSuite\Modules\SeoAnalyzer;

use VSA\SmartSeoSuite\Core\Variables;
defined( 'ABSPATH' ) || exit;

/**
 * Class PostMeta
 */
final class PostMeta {

	/**
	 * Meta keys managed by VSA Smart SEO Suite.
	 */
	public const KEY_TITLE           = '_vsa_seo_title';
	public const KEY_DESCRIPTION     = '_vsa_seo_description';
	public const KEY_KEYWORDS        = '_vsa_seo_focus_keywords';
	public const KEY_PILLAR          = '_vsa_seo_pillar_content';
	public const KEY_CANONICAL       = '_vsa_seo_canonical';
	public const KEY_BREADCRUMB      = '_vsa_seo_breadcrumb_title';
	public const KEY_ROBOTS          = '_vsa_seo_robots';
	public const KEY_ADVANCED_ROBOTS = '_vsa_seo_advanced_robots';
	public const KEY_SOCIAL          = '_vsa_seo_social';
	public const KEY_REDIRECT        = '_vsa_seo_redirect';
	public const KEY_SCHEMA          = '_vsa_seo_schema';
	public const KEY_SCORE           = '_vsa_seo_score';
	public const KEY_INSIGHTS_SCORE  = '_vsa_seo_insights_score';

	/**
	 * Hooks post meta registration after custom post types are registered.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta_fields' ), 20 );
	}

	/**
	 * Registers all SEO post meta fields for REST API / Gutenberg access.
	 *
	 * @return void
	 */
	public static function register_meta_fields() {
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $post_types['attachment'] );

		$string_keys = array(
			self::KEY_TITLE           => array( 'sanitize' => array( Variables::class, 'sanitize_template_line' ) ),
			self::KEY_DESCRIPTION     => array( 'sanitize' => array( Variables::class, 'sanitize_template_area' ) ),
			self::KEY_KEYWORDS        => array( 'sanitize' => array( __CLASS__, 'sanitize_json_keywords' ) ),
			self::KEY_PILLAR          => array( 'sanitize' => array( __CLASS__, 'sanitize_bool_flag' ) ),
			self::KEY_CANONICAL       => array( 'sanitize' => 'esc_url_raw' ),
			self::KEY_BREADCRUMB      => array( 'sanitize' => array( Variables::class, 'sanitize_template_line' ) ),
			self::KEY_ROBOTS          => array( 'sanitize' => array( __CLASS__, 'sanitize_json_robots' ) ),
			self::KEY_ADVANCED_ROBOTS => array( 'sanitize' => array( __CLASS__, 'sanitize_json_advanced_robots' ) ),
			self::KEY_SOCIAL          => array( 'sanitize' => array( __CLASS__, 'sanitize_json_social' ) ),
			self::KEY_REDIRECT        => array( 'sanitize' => array( __CLASS__, 'sanitize_json_redirect' ) ),
			self::KEY_SCHEMA          => array( 'sanitize' => array( __CLASS__, 'sanitize_json_passthrough' ) ),
		);

		foreach ( $post_types as $post_type ) {
			if ( ! post_type_supports( $post_type, 'custom-fields' ) ) {
				add_post_type_support( $post_type, 'custom-fields' );
			}

			foreach ( $string_keys as $meta_key => $cfg ) {
				register_post_meta(
					$post_type,
					$meta_key,
					array(
						'type'              => 'string',
						'single'            => true,
						'default'           => '',
						'show_in_rest'      => true,
						'sanitize_callback' => $cfg['sanitize'],
						'auth_callback'     => array( __CLASS__, 'auth_callback' ),
					)
				);
			}

			foreach ( array( self::KEY_SCORE, self::KEY_INSIGHTS_SCORE ) as $int_key ) {
				register_post_meta(
					$post_type,
					$int_key,
					array(
						'type'              => 'integer',
						'single'            => true,
						'default'           => 0,
						'show_in_rest'      => true,
						'sanitize_callback' => array( __CLASS__, 'sanitize_score' ),
						'auth_callback'     => array( __CLASS__, 'auth_callback' ),
					)
				);
			}
		}
	}

	/**
	 * Whether the current user may edit advanced SEO fields (robots, canonical, schema, redirect).
	 *
	 * @return bool
	 */
	public static function can_edit_advanced() {
		return current_user_can( 'vsa_seo_edit_advanced' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Saves a meta value, slashing it first so JSON survives WordPress' own unslashing.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Meta value.
	 * @return void
	 */
	public static function store( $post_id, $key, $value ) {
		update_post_meta( $post_id, $key, is_string( $value ) ? wp_slash( $value ) : $value );
	}

	/**
	 * Authorization callback for editing post SEO meta.
	 *
	 * @param bool   $allowed   Default allowed state.
	 * @param string $meta_key  Meta key.
	 * @param int    $object_id Post ID.
	 * @return bool
	 */
	public static function auth_callback( $allowed, $meta_key, $object_id ) {
		if ( in_array( $meta_key, array( self::KEY_CANONICAL, self::KEY_ROBOTS, self::KEY_ADVANCED_ROBOTS, self::KEY_REDIRECT, self::KEY_SCHEMA ), true ) ) {
			return current_user_can( 'edit_post', $object_id ) && self::can_edit_advanced();
		}
		return current_user_can( 'edit_post', $object_id );
	}

	/**
	 * Sanitizes 0-100 score integer.
	 *
	 * @param mixed $value Raw score.
	 * @return int
	 */
	public static function sanitize_score( $value ) {
		return max( 0, min( 100, absint( $value ) ) );
	}

	/**
	 * Sanitizes boolean string flag ('1' or '').
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_bool_flag( $value ) {
		return ! empty( $value ) ? '1' : '';
	}

	/**
	 * Sanitizes JSON focus keywords payload.
	 *
	 * @param mixed $value Raw JSON string or array.
	 * @return string
	 */
	public static function sanitize_json_keywords( $value ) {
		$decoded = self::decode_input( $value );
		$primary = isset( $decoded['primary'] ) ? sanitize_text_field( (string) $decoded['primary'] ) : '';
		$sec     = array();

		if ( ! empty( $decoded['secondary'] ) && is_array( $decoded['secondary'] ) ) {
			foreach ( $decoded['secondary'] as $kw ) {
				$clean_kw = sanitize_text_field( (string) $kw );
				if ( '' !== $clean_kw && $clean_kw !== $primary && ! in_array( $clean_kw, $sec, true ) ) {
					$sec[] = $clean_kw;
				}
			}
		}

		return wp_json_encode(
			array(
				'primary'   => $primary,
				'secondary' => $sec,
			)
		);
	}

	/**
	 * Sanitizes JSON robots meta flags.
	 *
	 * @param mixed $value Raw JSON string or array.
	 * @return string
	 */
	public static function sanitize_json_robots( $value ) {
		$decoded = self::decode_input( $value );
		$allowed = array( 'index', 'noindex', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' );
		$clean   = array();

		foreach ( $allowed as $flag ) {
			$clean[ $flag ] = ! empty( $decoded[ $flag ] );
		}

		// Default to index=true when meta is empty/new and noindex is not enabled.
		if ( ! isset( $decoded['index'] ) && empty( $clean['noindex'] ) ) {
			$clean['index'] = true;
		}

		// Ensure index and noindex are mutually exclusive.
		if ( ! empty( $clean['noindex'] ) ) {
			$clean['index'] = false;
		}

		return wp_json_encode( $clean );
	}

	/**
	 * Sanitizes JSON advanced robots meta settings.
	 *
	 * @param mixed $value Raw JSON string or array.
	 * @return string
	 */
	public static function sanitize_json_advanced_robots( $value ) {
		$decoded = self::decode_input( $value );

		$max_img = isset( $decoded['max_image_preview_val'] ) ? sanitize_key( (string) $decoded['max_image_preview_val'] ) : 'large';
		if ( ! in_array( $max_img, array( 'large', 'standard', 'none' ), true ) ) {
			$max_img = 'large';
		}

		$clean = array(
			'max_snippet_enabled'       => isset( $decoded['max_snippet_enabled'] ) ? (bool) $decoded['max_snippet_enabled'] : true,
			'max_snippet_val'           => isset( $decoded['max_snippet_val'] ) ? (int) $decoded['max_snippet_val'] : -1,
			'max_video_preview_enabled' => isset( $decoded['max_video_preview_enabled'] ) ? (bool) $decoded['max_video_preview_enabled'] : true,
			'max_video_preview_val'     => isset( $decoded['max_video_preview_val'] ) ? (int) $decoded['max_video_preview_val'] : -1,
			'max_image_preview_enabled' => isset( $decoded['max_image_preview_enabled'] ) ? (bool) $decoded['max_image_preview_enabled'] : true,
			'max_image_preview_val'     => $max_img,
		);

		return wp_json_encode( $clean );
	}

	/**
	 * Sanitizes JSON social meta overrides (Facebook/OG + X/Twitter).
	 *
	 * @param mixed $value Raw JSON string or array.
	 * @return string
	 */
	public static function sanitize_json_social( $value ) {
		$decoded  = self::decode_input( $value );
		$card_val = isset( $decoded['twitter_card_type'] ) ? sanitize_key( (string) $decoded['twitter_card_type'] ) : 'summary_large_image';
		if ( ! in_array( $card_val, array( 'summary', 'summary_large_image', '' ), true ) ) {
			$card_val = 'summary_large_image';
		}

		$clean = array(
			'og_title'            => isset( $decoded['og_title'] ) ? Variables::sanitize_template( (string) $decoded['og_title'] ) : '',
			'og_description'      => isset( $decoded['og_description'] ) ? Variables::sanitize_template( (string) $decoded['og_description'], true ) : '',
			'og_image'            => isset( $decoded['og_image'] ) ? esc_url_raw( (string) $decoded['og_image'] ) : '',
			'twitter_title'       => isset( $decoded['twitter_title'] ) ? Variables::sanitize_template( (string) $decoded['twitter_title'] ) : '',
			'twitter_description' => isset( $decoded['twitter_description'] ) ? Variables::sanitize_template( (string) $decoded['twitter_description'], true ) : '',
			'twitter_image'       => isset( $decoded['twitter_image'] ) ? esc_url_raw( (string) $decoded['twitter_image'] ) : '',
			'twitter_card_type'   => $card_val,
			'twitter_use_fb'      => isset( $decoded['twitter_use_fb'] ) ? (bool) $decoded['twitter_use_fb'] : true,
		);

		return wp_json_encode( $clean );
	}

	/**
	 * Sanitizes JSON per-post redirect configuration.
	 *
	 * @param mixed $value Raw JSON string or array.
	 * @return string
	 */
	public static function sanitize_json_redirect( $value ) {
		$decoded = self::decode_input( $value );
		$code    = isset( $decoded['status_code'] ) ? absint( $decoded['status_code'] ) : 301;
		if ( ! in_array( $code, array( 301, 302, 307 ), true ) ) {
			$code = 301;
		}

		$clean = array(
			'enabled'         => ! empty( $decoded['enabled'] ),
			'destination_url' => isset( $decoded['destination_url'] ) ? esc_url_raw( (string) $decoded['destination_url'] ) : '',
			'status_code'     => $code,
		);

		return wp_json_encode( $clean );
	}

	/**
	 * Sanitizes arbitrary JSON schema config safely.
	 *
	 * @param mixed $value Raw JSON string or array.
	 * @return string
	 */
	public static function sanitize_json_passthrough( $value ) {
		$decoded = self::decode_input( $value );
		if ( empty( $decoded ) ) {
			return '';
		}
		return wp_json_encode( self::sanitize_recursive( $decoded ) );
	}

	/**
	 * Recursively sanitizes array values.
	 *
	 * @param array<mixed> $data Raw array.
	 * @return array<mixed>
	 */
	private static function sanitize_recursive( array $data ) {
		$clean = array();
		foreach ( $data as $k => $v ) {
			$clean_key = is_int( $k ) ? $k : sanitize_text_field( (string) $k );
			if ( is_array( $v ) ) {
				$clean[ $clean_key ] = self::sanitize_recursive( $v );
			} elseif ( is_bool( $v ) || is_int( $v ) || is_float( $v ) ) {
				$clean[ $clean_key ] = $v;
			} else {
				$clean[ $clean_key ] = sanitize_textarea_field( (string) $v );
			}
		}
		return $clean;
	}

	/**
	 * Decodes JSON string or returns array directly.
	 *
	 * @param mixed $value Raw input.
	 * @return array<string, mixed>
	 */
	public static function decode_input( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && '' !== trim( $value ) ) {
			$decoded = json_decode( $value, true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}
		return array();
	}

	/**
	 * Retrieves all normalized SEO post meta for a given post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>
	 */
	public static function get_all( $post_id ) {
		$post_id = absint( $post_id );

		$keywords = wp_parse_args(
			self::decode_input( get_post_meta( $post_id, self::KEY_KEYWORDS, true ) ),
			array(
				'primary'   => '',
				'secondary' => array(),
			)
		);

		$robots = wp_parse_args(
			self::decode_input( get_post_meta( $post_id, self::KEY_ROBOTS, true ) ),
			array(
				'index'        => true,
				'noindex'      => false,
				'nofollow'     => false,
				'noarchive'    => false,
				'noimageindex' => false,
				'nosnippet'    => false,
			)
		);

		$adv_robots = wp_parse_args(
			self::decode_input( get_post_meta( $post_id, self::KEY_ADVANCED_ROBOTS, true ) ),
			array(
				'max_snippet_enabled'       => true,
				'max_snippet_val'           => -1,
				'max_video_preview_enabled' => true,
				'max_video_preview_val'     => -1,
				'max_image_preview_enabled' => true,
				'max_image_preview_val'     => 'large',
			)
		);

		$social = wp_parse_args(
			self::decode_input( get_post_meta( $post_id, self::KEY_SOCIAL, true ) ),
			array(
				'og_title'            => '',
				'og_description'      => '',
				'og_image'            => '',
				'twitter_title'       => '',
				'twitter_description' => '',
				'twitter_image'       => '',
				'twitter_card_type'   => 'summary_large_image',
				'twitter_use_fb'      => true,
			)
		);

		$redirect = wp_parse_args(
			self::decode_input( get_post_meta( $post_id, self::KEY_REDIRECT, true ) ),
			array(
				'enabled'         => false,
				'destination_url' => '',
				'status_code'     => 301,
			)
		);

		return array(
			'title'            => (string) get_post_meta( $post_id, self::KEY_TITLE, true ),
			'description'      => (string) get_post_meta( $post_id, self::KEY_DESCRIPTION, true ),
			'focus_keywords'   => $keywords,
			'pillar_content'   => '1' === (string) get_post_meta( $post_id, self::KEY_PILLAR, true ),
			'canonical'        => (string) get_post_meta( $post_id, self::KEY_CANONICAL, true ),
			'breadcrumb_title' => (string) get_post_meta( $post_id, self::KEY_BREADCRUMB, true ),
			'robots'           => $robots,
			'advanced_robots'  => $adv_robots,
			'social'           => $social,
			'redirect'         => $redirect,
			'schema'           => self::decode_input( get_post_meta( $post_id, self::KEY_SCHEMA, true ) ),
			'score'            => absint( get_post_meta( $post_id, self::KEY_SCORE, true ) ),
			'insights_score'   => absint( get_post_meta( $post_id, self::KEY_INSIGHTS_SCORE, true ) ),
		);
	}
}
