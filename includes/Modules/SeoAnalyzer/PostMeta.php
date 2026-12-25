<?php
/**
 * Post meta registration, defaults, and sanitization.
 *
 * @package VSA\SmartSeoSuite\Modules\SeoAnalyzer
 */

namespace VSA\SmartSeoSuite\Modules\SeoAnalyzer;

use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Database\RedirectRepository;
use VSA\SmartSeoSuite\Modules\TitlesMeta\UtilityPages;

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
	 * Meta keys that only users with the "advanced SEO fields" permission may change.
	 */
	private const ADVANCED_KEYS = array( self::KEY_CANONICAL, self::KEY_ROBOTS, self::KEY_ADVANCED_ROBOTS, self::KEY_REDIRECT, self::KEY_SCHEMA );

	/**
	 * Values of the JSON fields while nothing was chosen for the post. They are never stored.
	 */
	private const DEFAULTS = array(
		self::KEY_KEYWORDS        => array(
			'primary'   => '',
			'secondary' => array(),
		),
		self::KEY_ADVANCED_ROBOTS => array(
			'max_snippet_enabled'       => true,
			'max_snippet_val'           => -1,
			'max_video_preview_enabled' => true,
			'max_video_preview_val'     => -1,
			'max_image_preview_enabled' => true,
			'max_image_preview_val'     => 'large',
		),
		self::KEY_SOCIAL          => array(
			'og_title'            => '',
			'og_description'      => '',
			'og_image'            => '',
			'twitter_title'       => '',
			'twitter_description' => '',
			'twitter_image'       => '',
			'twitter_card_type'   => '', // The card type chosen in Titles & Meta.
			'twitter_use_fb'      => true,
		),
		self::KEY_REDIRECT        => array(
			'enabled'         => false,
			'destination_url' => '',
			'status_code'     => 301,
		),
	);

	/**
	 * Returns every meta key that holds an SEO field of a post.
	 *
	 * @return array<int, string>
	 */
	public static function get_keys() {
		return array( self::KEY_TITLE, self::KEY_DESCRIPTION, self::KEY_KEYWORDS, self::KEY_PILLAR, self::KEY_CANONICAL, self::KEY_BREADCRUMB, self::KEY_ROBOTS, self::KEY_ADVANCED_ROBOTS, self::KEY_SOCIAL, self::KEY_REDIRECT, self::KEY_SCHEMA, self::KEY_SCORE, self::KEY_INSIGHTS_SCORE );
	}

	/**
	 * Hooks post meta registration after custom post types are registered.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta_fields' ), 20 );
	}

	/**
	 * Returns the post types that have SEO fields: every public one except media files.
	 *
	 * @return array<int, string>
	 */
	public static function get_post_types() {
		return array_values( array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) ) );
	}

	/**
	 * Whether posts of this type have SEO fields.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function is_supported( $post_type ) {
		return in_array( $post_type, self::get_post_types(), true );
	}

	/**
	 * Registers all SEO post meta fields for REST API / Gutenberg access.
	 *
	 * @return void
	 */
	public static function register_meta_fields() {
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

		foreach ( self::get_post_types() as $post_type ) {
			if ( ! post_type_supports( $post_type, 'custom-fields' ) ) {
				add_post_type_support( $post_type, 'custom-fields' );
			}
			add_filter( 'rest_pre_insert_' . $post_type, array( __CLASS__, 'prepare_rest_meta' ), 10, 2 );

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
	 * Leaves unchanged fields out of a save by the block editor, and removes emptied ones.
	 *
	 * The block editor always sends every field of a post back. WordPress would store a row for each empty field,
	 * and it would refuse the whole post to an author, who may not edit the advanced fields.
	 *
	 * @param \stdClass        $prepared Post about to be saved.
	 * @param \WP_REST_Request $request  Request.
	 * @return \stdClass
	 */
	public static function prepare_rest_meta( $prepared, $request ) {
		$meta = $request->get_param( 'meta' );
		if ( ! is_array( $meta ) ) {
			return $prepared;
		}
		$post_id = isset( $prepared->ID ) ? (int) $prepared->ID : 0;
		$empty   = array( '', '0' ); // A score of 0 means "no score yet".
		foreach ( array_keys( $meta ) as $key ) {
			if ( 0 !== strpos( (string) $key, '_vsa_seo_' ) || ! is_scalar( $meta[ $key ] ) ) {
				continue;
			}
			$sent     = (string) sanitize_meta( $key, $meta[ $key ], 'post', (string) $prepared->post_type );
			$stored   = $post_id ? (string) get_post_meta( $post_id, $key, true ) : '';
			$is_empty = in_array( $sent, $empty, true );
			if ( $sent === $stored || ( $is_empty && in_array( $stored, $empty, true ) ) ) {
				unset( $meta[ $key ] );
			} elseif ( $is_empty ) {
				$meta[ $key ] = null; // WordPress deletes the row.
			}
		}
		$request->set_param( 'meta', $meta );
		return $prepared;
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
	 * Reads a JSON field and fills in the values that were not chosen.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @return array<string, mixed>
	 */
	private static function read( $post_id, $key ) {
		return wp_parse_args( self::decode_input( get_post_meta( $post_id, $key, true ) ), self::DEFAULTS[ $key ] );
	}

	/**
	 * Encodes a JSON field for storage. Default values give an empty string, which is not stored.
	 *
	 * @param string               $key   Meta key.
	 * @param array<string, mixed> $clean Sanitized values, in the order of self::DEFAULTS.
	 * @return string
	 */
	private static function encode( $key, array $clean ) {
		return self::DEFAULTS[ $key ] === $clean ? '' : (string) wp_json_encode( $clean );
	}

	/**
	 * Saves a meta value, slashing it first so JSON survives WordPress' own unslashing. An empty value is
	 * not stored.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Meta value.
	 * @return void
	 */
	public static function store( $post_id, $key, $value ) {
		if ( '' === $value || 0 === $value ) {
			delete_post_meta( $post_id, $key );
			return;
		}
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
		if ( in_array( $meta_key, self::ADVANCED_KEYS, true ) ) {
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
		$primary = isset( $decoded['primary'] ) ? Variables::sanitize_template( (string) $decoded['primary'] ) : '';
		$sec     = array();

		if ( ! empty( $decoded['secondary'] ) && is_array( $decoded['secondary'] ) ) {
			foreach ( $decoded['secondary'] as $kw ) {
				$clean_kw = Variables::sanitize_template( (string) $kw );
				if ( '' !== $clean_kw && $clean_kw !== $primary && ! in_array( $clean_kw, $sec, true ) ) {
					$sec[] = $clean_kw;
				}
			}
		}

		return self::encode(
			self::KEY_KEYWORDS,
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
		if ( ! $decoded ) {
			return ''; // Nothing was chosen, so nothing is stored.
		}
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

		return self::encode( self::KEY_ADVANCED_ROBOTS, $clean );
	}

	/**
	 * Sanitizes JSON social meta overrides (Facebook/OG + X/Twitter).
	 *
	 * @param mixed $value Raw JSON string or array.
	 * @return string
	 */
	public static function sanitize_json_social( $value ) {
		$decoded  = self::decode_input( $value );
		$card_val = isset( $decoded['twitter_card_type'] ) ? sanitize_key( (string) $decoded['twitter_card_type'] ) : '';
		if ( ! in_array( $card_val, array( 'summary', 'summary_large_image' ), true ) ) {
			$card_val = '';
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

		return self::encode( self::KEY_SOCIAL, $clean );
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
			'destination_url' => isset( $decoded['destination_url'] ) ? RedirectRepository::clean_destination( (string) $decoded['destination_url'] ) : '',
			'status_code'     => $code,
		);

		return self::encode( self::KEY_REDIRECT, $clean );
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
				$clean[ $clean_key ] = Variables::sanitize_template( (string) $v, true ); // Keeps %category% and "%20" in addresses.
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
	 * Returns the home page, the blog page and the shop page. They show other content, so "No index" for all
	 * pages is not meant for them.
	 *
	 * @return array<int, int>
	 */
	public static function get_listing_pages() {
		$pages = array();
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$pages = array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) );
		}
		if ( function_exists( 'wc_get_page_id' ) ) {
			$pages[] = (int) wc_get_page_id( 'shop' );
		}
		return array_values(
			array_filter(
				$pages,
				static function ( $id ) {
					return $id > 0;
				}
			)
		);
	}

	/**
	 * Returns the robots settings that apply to a post type while nothing was chosen for the post itself.
	 *
	 * @param string $post_type Post type.
	 * @param int    $post_id   Post ID.
	 * @return array<string, bool>
	 */
	public static function default_robots( $post_type, $post_id = 0 ) {
		$titles  = Settings::get_titles();
		$noindex = in_array( $post_type, array( 'post', 'page' ), true ) && ! empty( $titles[ $post_type . '_noindex' ] );
		if ( $noindex && $post_id ) {
			$noindex = ! in_array( (int) $post_id, self::get_listing_pages(), true );
		}
		return array(
			'index'        => ! $noindex,
			'noindex'      => $noindex,
			'nofollow'     => false,
			'noarchive'    => false,
			'noimageindex' => false,
			'nosnippet'    => false,
		);
	}

	/**
	 * Returns the robots settings of a post: its own, or else those of its post type.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, bool>
	 */
	public static function get_robots( $post_id ) {
		$stored = self::decode_input( get_post_meta( $post_id, self::KEY_ROBOTS, true ) );
		return $stored
			? wp_parse_args( $stored, self::default_robots( '' ) )
			: self::default_robots( (string) get_post_type( $post_id ), $post_id );
	}

	/**
	 * Whether search engines are asked to leave a post out of their results.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_noindex( $post_id ) {
		$robots = self::get_robots( $post_id );
		return ! empty( $robots['noindex'] ) || UtilityPages::is_noindex( $post_id );
	}

	/**
	 * Retrieves all normalized SEO post meta for a given post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>
	 */
	public static function get_all( $post_id ) {
		$post_id = absint( $post_id );

		return array(
			'title'            => (string) get_post_meta( $post_id, self::KEY_TITLE, true ),
			'description'      => (string) get_post_meta( $post_id, self::KEY_DESCRIPTION, true ),
			'focus_keywords'   => self::read( $post_id, self::KEY_KEYWORDS ),
			'pillar_content'   => '1' === (string) get_post_meta( $post_id, self::KEY_PILLAR, true ),
			'canonical'        => (string) get_post_meta( $post_id, self::KEY_CANONICAL, true ),
			'breadcrumb_title' => (string) get_post_meta( $post_id, self::KEY_BREADCRUMB, true ),
			'robots'           => self::get_robots( $post_id ),
			'advanced_robots'  => self::read( $post_id, self::KEY_ADVANCED_ROBOTS ),
			'social'           => self::read( $post_id, self::KEY_SOCIAL ),
			'redirect'         => self::read( $post_id, self::KEY_REDIRECT ),
			'schema'           => self::decode_input( get_post_meta( $post_id, self::KEY_SCHEMA, true ) ),
			'score'            => absint( get_post_meta( $post_id, self::KEY_SCORE, true ) ),
			'insights_score'   => absint( get_post_meta( $post_id, self::KEY_INSIGHTS_SCORE, true ) ),
		);
	}
}
