<?php
/**
 * Centralized settings and sanitization manager.
 *
 * @package VSA\SmartSeoSuite\Core
 */

namespace VSA\SmartSeoSuite\Core;

use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Class Settings
 */
final class Settings {

	/**
	 * Option keys.
	 */
	public const OPTION_MODULES      = 'vsa_seo_modules';
	public const OPTION_GENERAL      = 'vsa_seo_general';
	public const OPTION_TITLES       = 'vsa_seo_titles';
	public const OPTION_INTEGRATIONS = 'vsa_seo_integrations';
	public const OPTION_SECRETS      = 'vsa_seo_secrets';

	/**
	 * AI models used when the site owner has not chosen one.
	 */
	public const DEFAULT_GEMINI_MODEL = 'gemini-3.5-flash-lite';
	public const DEFAULT_OPENAI_MODEL = 'gpt-6-luna';

	/**
	 * Former defaults that the providers have switched off or will switch off. A site that saved one of them moves on
	 * to the current default.
	 */
	private const RETIRED_MODELS = array( 'gemini-2.5-flash', 'gpt-4o-mini' );

	/**
	 * Start of the address of a profile, for owners who type only their name ("@name").
	 */
	private const PROFILE_BASES = array(
		'social_facebook'  => 'https://www.facebook.com/',
		'social_twitter'   => 'https://x.com/',
		'social_instagram' => 'https://www.instagram.com/',
		'social_youtube'   => 'https://www.youtube.com/@',
		'social_linkedin'  => 'https://www.linkedin.com/company/',
	);

	/**
	 * Integration keys stored in the separate, non-autoloaded secrets option.
	 *
	 * @return string[]
	 */
	public static function get_secret_keys() {
		return array( 'gemini_api_key', 'openai_api_key' );
	}

	/**
	 * Persists integrations, keeping credentials out of the autoloaded options row.
	 *
	 * @param array<string, mixed> $cfg Full integrations array.
	 * @return void
	 */
	public static function save_integrations( array $cfg ) {
		$secrets = array();
		foreach ( self::get_secret_keys() as $key ) {
			$secrets[ $key ] = isset( $cfg[ $key ] ) ? (string) $cfg[ $key ] : '';
			unset( $cfg[ $key ] );
		}
		update_option( self::OPTION_INTEGRATIONS, $cfg, true );
		update_option( self::OPTION_SECRETS, $secrets, false );
	}

	/**
	 * Returns default module states.
	 *
	 * @return array<string, bool>
	 */
	public static function get_default_modules() {
		return array(
			'titles_meta'      => true,
			'seo_analyzer'     => true,
			'schema'           => true,
			'sitemap'          => true,
			'instant_indexing' => false,
			'redirections'     => true,
			'monitor_404'      => true,
			'breadcrumbs'      => true,
			'related_posts'    => false,
			'statistics'       => false,
			'auto_audit'       => false,
			'image_seo'        => true,
			'link_counter'     => true,
			'content_ai'       => false,
			'role_manager'     => true,
		);
	}

	/**
	 * Returns default General settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_general() {
		return array(
			'site_type'                  => 'organization',
			'organization_name'          => get_bloginfo( 'name' ),
			'organization_logo'          => '',
			'person_name'                => '',
			'social_facebook'            => '',
			'social_twitter'             => '',
			'social_instagram'           => '',
			'social_youtube'             => '',
			'social_linkedin'            => '',
			'social_other'               => '',
			'google_verification'        => '',
			'bing_verification'          => '',
			'yandex_verification'        => '',
			'pinterest_verification'     => '',
			'breadcrumbs_separator'      => '›',
			'breadcrumbs_home_label'     => __( 'Home', 'vsa-smart-seo-suite' ),
			'breadcrumbs_prefix'         => '',
			'breadcrumbs_show_current'   => true,
			'image_auto_alt'             => true,
			'image_alt_template'         => '%title% - %sitename%',
			'image_auto_title'           => false,
			'image_title_template'       => '%title%',
			'sitemap_items_per_page'     => 1000,
			'sitemap_include_images'     => true,
			'redirect_auto_post_slug'    => true,
			'monitor_404_ignore_assets'  => true,
			'monitor_404_ignore_bots'    => true,
			'monitor_404_retention_days' => 30,
			'monitor_404_max_rows'       => 1000,
			'indexnow_key'               => '',
			'indexnow_auto_ping'         => false,
			'delete_data_on_uninstall'   => false,
		);
	}

	/**
	 * Returns default Titles & Meta settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_titles() {
		return array(
			'separator'            => '-',
			'home_title'           => '%sitename% %sep% %sitedesc%',
			'home_description'     => '%sitedesc%',
			'post_title'           => '%title% %sep% %sitename%',
			'post_description'     => '%excerpt%',
			'post_noindex'         => false,
			'page_title'           => '%title% %sep% %sitename%',
			'page_description'     => '%excerpt%',
			'page_noindex'         => false,
			'utility_noindex'      => true,
			'category_title'       => '%category% %sep% %sitename%',
			'category_description' => '',
			'category_noindex'     => false,
			'tag_title'            => '%tag% %sep% %sitename%',
			'tag_description'      => '',
			'tag_noindex'          => true,
			'author_title'         => '%author% %sep% %sitename%',
			'author_noindex'       => true,
			'search_title'         => '%searchphrase% %sep% %sitename%',
			'not_found_title'      => __( 'Page Not Found', 'vsa-smart-seo-suite' ) . ' %sep% %sitename%',
			'og_enabled'           => true,
			'twitter_enabled'      => true,
			'twitter_card_type'    => 'summary_large_image',
			'default_social_image' => '',
		);
	}

	/**
	 * Returns default Integrations settings (strictly opt-in).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_integrations() {
		return array(
			'ai_provider'    => 'gemini',
			'gemini_api_key' => '',
			'gemini_model'   => self::DEFAULT_GEMINI_MODEL,
			'openai_api_key' => '',
			'openai_model'   => self::DEFAULT_OPENAI_MODEL,
		);
	}

	/**
	 * Gets enabled module map merged with defaults.
	 *
	 * @return array<string, bool>
	 */
	public static function get_modules() {
		$saved = get_option( self::OPTION_MODULES, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( array_map( 'boolval', $saved ), self::get_default_modules() );
	}

	/**
	 * Checks whether a specific module is enabled.
	 *
	 * @param string $module_id Module slug.
	 * @return bool
	 */
	public static function is_module_enabled( $module_id ) {
		$modules = self::get_modules();
		return ! empty( $modules[ $module_id ] );
	}

	/**
	 * Default Website Statistics settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_stats() {
		return array(
			'exclude_logged_in' => true,
			'respect_dnt'       => false,
			'retention_days'    => 400,
		);
	}

	/**
	 * Website Statistics settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_stats() {
		$saved = get_option( 'vsa_seo_stats_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::get_default_stats() );
	}

	/**
	 * Saves Website Statistics settings.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function update_stats( array $input ) {
		$cur   = self::get_stats();
		$clean = array(
			'exclude_logged_in' => isset( $input['exclude_logged_in'] ) ? (bool) $input['exclude_logged_in'] : $cur['exclude_logged_in'],
			'respect_dnt'       => isset( $input['respect_dnt'] ) ? (bool) $input['respect_dnt'] : $cur['respect_dnt'],
			'retention_days'    => isset( $input['retention_days'] ) ? max( 30, min( 1825, absint( $input['retention_days'] ) ) ) : $cur['retention_days'],
		);
		update_option( 'vsa_seo_stats_settings', $clean );
		return self::get_stats();
	}

	/**
	 * Default Auto SEO Audit settings. Everything that edits content is OFF until the owner opts in.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_audit() {
		return array(
			'auto_run'       => false,
			'include_drafts' => true,
			'post_types'     => array( 'post', 'page' ),
			'allow_alt_fix'  => false,
			'allow_desc_fix' => false,
		);
	}

	/**
	 * Auto SEO Audit settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_audit() {
		$saved = get_option( 'vsa_seo_audit_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::get_default_audit() );
	}

	/**
	 * Saves Auto SEO Audit settings.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function update_audit( array $input ) {
		$cur   = self::get_audit();
		$types = $cur['post_types'];
		if ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			$types = array_values( array_intersect( array_map( 'sanitize_key', $input['post_types'] ), PostMeta::get_post_types() ) );
		}
		$clean = array(
			'auto_run'       => isset( $input['auto_run'] ) ? (bool) $input['auto_run'] : $cur['auto_run'],
			'include_drafts' => isset( $input['include_drafts'] ) ? (bool) $input['include_drafts'] : $cur['include_drafts'],
			'post_types'     => $types ? $types : self::get_default_audit()['post_types'],
			'allow_alt_fix'  => isset( $input['allow_alt_fix'] ) ? (bool) $input['allow_alt_fix'] : $cur['allow_alt_fix'],
			'allow_desc_fix' => isset( $input['allow_desc_fix'] ) ? (bool) $input['allow_desc_fix'] : $cur['allow_desc_fix'],
		);
		update_option( 'vsa_seo_audit_settings', $clean, false );
		return self::get_audit();
	}

	/**
	 * Default Related Posts settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_related() {
		return array(
			'auto_insert'   => true,
			'match_by'      => 'both',
			'limit'         => 3,
			'columns'       => 3,
			'heading'       => __( 'Related Posts', 'vsa-smart-seo-suite' ),
			'excerpt_words' => 50,
			'button_label'  => __( 'Read More', 'vsa-smart-seo-suite' ),
			'show_image'    => true,
			'post_types'    => array( 'post' ),
			'smart_404'     => false,
			'heading_404'   => __( 'You might be looking for these', 'vsa-smart-seo-suite' ),
			'limit_404'     => 6,
			'search_404'    => true,
		);
	}

	/**
	 * Gets Related Posts settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_related() {
		$saved = get_option( 'vsa_seo_related', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::get_default_related() );
	}

	/**
	 * Validates and saves Related Posts settings.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function update_related( array $input ) {
		$cur   = self::get_related();
		$match = isset( $input['match_by'] ) ? (string) $input['match_by'] : $cur['match_by'];

		$types = $cur['post_types'];
		if ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			$types = array_values( array_intersect( array_map( 'sanitize_key', $input['post_types'] ), PostMeta::get_post_types() ) );
		}

		$clean = array(
			'auto_insert'   => isset( $input['auto_insert'] ) ? (bool) $input['auto_insert'] : $cur['auto_insert'],
			'match_by'      => in_array( $match, array( 'category', 'tag', 'both' ), true ) ? $match : 'both',
			'limit'         => isset( $input['limit'] ) ? max( 1, min( 12, absint( $input['limit'] ) ) ) : $cur['limit'],
			'columns'       => isset( $input['columns'] ) ? max( 1, min( 4, absint( $input['columns'] ) ) ) : $cur['columns'],
			'heading'       => isset( $input['heading'] ) ? sanitize_text_field( (string) $input['heading'] ) : $cur['heading'],
			'excerpt_words' => isset( $input['excerpt_words'] ) ? max( 10, min( 120, absint( $input['excerpt_words'] ) ) ) : $cur['excerpt_words'],
			'button_label'  => isset( $input['button_label'] ) ? sanitize_text_field( (string) $input['button_label'] ) : $cur['button_label'],
			'show_image'    => isset( $input['show_image'] ) ? (bool) $input['show_image'] : $cur['show_image'],
			'post_types'    => $types ? $types : self::get_default_related()['post_types'],
			'smart_404'     => isset( $input['smart_404'] ) ? (bool) $input['smart_404'] : (bool) $cur['smart_404'],
			'heading_404'   => isset( $input['heading_404'] ) ? sanitize_text_field( (string) $input['heading_404'] ) : $cur['heading_404'],
			'limit_404'     => isset( $input['limit_404'] ) ? max( 1, min( 12, absint( $input['limit_404'] ) ) ) : $cur['limit_404'],
			'search_404'    => isset( $input['search_404'] ) ? (bool) $input['search_404'] : (bool) $cur['search_404'],
		);
		if ( '' === $clean['button_label'] ) {
			$clean['button_label'] = __( 'Read More', 'vsa-smart-seo-suite' );
		}
		update_option( 'vsa_seo_related', $clean );
		\VSA\SmartSeoSuite\Modules\RelatedPosts\RelatedPostsModule::flush_cache();
		return self::get_related();
	}

	/**
	 * Gets General settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_general() {
		$saved = get_option( self::OPTION_GENERAL, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$general = wp_parse_args( $saved, self::get_default_general() );
		// WordPress keeps the site name with HTML entities, but this is plain text ("Smith & Sons").
		$general['organization_name'] = Variables::decode( $general['organization_name'] );
		return $general;
	}

	/**
	 * Turns what was typed for a profile into its address: "@name", "name" and "facebook.com/name" are common.
	 *
	 * @param mixed  $value Address or name.
	 * @param string $base  Start of the address for a name; without it, a name is dropped.
	 * @return string
	 */
	private static function clean_profile( $value, $base = '' ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(?:@([\w.-]+)|([\w-]+))$/', $value, $name ) ) {
			$value = '' !== $base ? $base . end( $name ) : '';
		} elseif ( '' !== $value && ! preg_match( '~^[a-z]+:~i', $value ) ) {
			$value = 'https://' . ltrim( $value, '/' );
		}
		return esc_url_raw( $value, array( 'http', 'https' ) );
	}

	/**
	 * Returns the addresses of the owner's profiles on other websites.
	 *
	 * @return array<int, string>
	 */
	public static function get_profiles() {
		$general  = self::get_general();
		$profiles = array();
		foreach ( array_keys( self::PROFILE_BASES ) as $field ) {
			$profiles[] = (string) $general[ $field ];
		}
		return array_values( array_unique( array_filter( array_merge( $profiles, explode( "\n", (string) $general['social_other'] ) ) ) ) );
	}

	/**
	 * Returns the address of the site logo: the one chosen in General Settings, else that of the theme, else the
	 * site icon.
	 *
	 * @return string
	 */
	public static function get_logo_url() {
		$logo = (string) self::get_general()['organization_logo'];
		if ( '' === $logo ) {
			$logo = (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' );
		}
		return '' !== $logo ? $logo : (string) get_site_icon_url();
	}

	/**
	 * Gets Titles & Meta settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_titles() {
		$saved = get_option( self::OPTION_TITLES, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_default_titles() );
	}

	/**
	 * Gets Integrations settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_integrations() {
		$saved = get_option( self::OPTION_INTEGRATIONS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$secrets = get_option( self::OPTION_SECRETS, null );
		if ( ! is_array( $secrets ) ) {
			// One-time migration of credentials stored by earlier versions in the main option.
			$secrets = array();
			foreach ( self::get_secret_keys() as $key ) {
				if ( isset( $saved[ $key ] ) ) {
					$secrets[ $key ] = (string) $saved[ $key ];
				}
			}
			$legacy = $saved;
			update_option( self::OPTION_SECRETS, $secrets, false );
			foreach ( self::get_secret_keys() as $key ) {
				unset( $legacy[ $key ] );
			}
			if ( count( $legacy ) !== count( $saved ) ) {
				update_option( self::OPTION_INTEGRATIONS, $legacy, true );
			}
		}
		$merged = wp_parse_args( array_merge( $saved, $secrets ), self::get_default_integrations() );
		foreach ( array( 'gemini_model', 'openai_model' ) as $field ) {
			$merged[ $field ] = trim( (string) $merged[ $field ] );
			if ( '' === $merged[ $field ] || in_array( $merged[ $field ], self::RETIRED_MODELS, true ) ) {
				$merged[ $field ] = self::get_default_integrations()[ $field ];
			}
		}
		return $merged;
	}

	/**
	 * Updates modules option safely.
	 *
	 * @param array<string, mixed> $input Raw module toggles.
	 * @return array<string, bool>
	 */
	public static function update_modules( array $input ) {
		$current   = self::get_modules();
		$sanitized = array();

		foreach ( $current as $key => $current_val ) {
			$sanitized[ $key ] = isset( $input[ $key ] ) ? (bool) $input[ $key ] : (bool) $current_val;
		}

		update_option( self::OPTION_MODULES, $sanitized );
		return $sanitized;
	}

	/**
	 * Sanitizes and saves General settings.
	 *
	 * @param array<string, mixed> $input Raw settings input.
	 * @return array<string, mixed>
	 */
	public static function update_general( array $input ) {
		$current  = self::get_general();
		$defaults = self::get_default_general();
		$clean    = array();

		$clean['site_type'] = ( isset( $input['site_type'] ) && in_array( $input['site_type'], array( 'organization', 'person' ), true ) )
			? $input['site_type']
			: $current['site_type'];

		$text_fields = array(
			'organization_name',
			'person_name',
			'breadcrumbs_separator',
			'breadcrumbs_home_label',
			'breadcrumbs_prefix',
			'image_alt_template',
			'image_title_template',
			'indexnow_key',
		);

		foreach ( $text_fields as $field ) {
			$clean[ $field ] = isset( $input[ $field ] )
				? Variables::sanitize_template( (string) $input[ $field ] )
				: $current[ $field ];
		}

		$clean['organization_logo'] = isset( $input['organization_logo'] )
			? esc_url_raw( (string) $input['organization_logo'] )
			: $current['organization_logo'];

		foreach ( self::PROFILE_BASES as $field => $base ) {
			$clean[ $field ] = isset( $input[ $field ] ) ? self::clean_profile( $input[ $field ], $base ) : $current[ $field ];
		}
		$clean['social_other'] = isset( $input['social_other'] )
			? implode( "\n", array_filter( array_map( array( __CLASS__, 'clean_profile' ), preg_split( '/\s+/', (string) $input['social_other'] ) ) ) )
			: $current['social_other'];

		foreach ( Verification::get_fields() as $field ) {
			$clean[ $field ] = isset( $input[ $field ] ) ? Verification::clean_code( $input[ $field ] ) : $current[ $field ];
		}

		$bool_fields = array(
			'breadcrumbs_show_current',
			'image_auto_alt',
			'image_auto_title',
			'sitemap_include_images',
			'redirect_auto_post_slug',
			'monitor_404_ignore_assets',
			'monitor_404_ignore_bots',
			'indexnow_auto_ping',
			'delete_data_on_uninstall',
		);

		foreach ( $bool_fields as $field ) {
			$clean[ $field ] = isset( $input[ $field ] ) ? (bool) $input[ $field ] : (bool) $current[ $field ];
		}

		$clean['sitemap_items_per_page'] = isset( $input['sitemap_items_per_page'] )
			? max( 100, min( 5000, absint( $input['sitemap_items_per_page'] ) ) )
			: $current['sitemap_items_per_page'];

		$clean['monitor_404_retention_days'] = isset( $input['monitor_404_retention_days'] )
			? max( 1, min( 365, absint( $input['monitor_404_retention_days'] ) ) )
			: $current['monitor_404_retention_days'];

		$clean['monitor_404_max_rows'] = isset( $input['monitor_404_max_rows'] )
			? max( 100, min( 10000, absint( $input['monitor_404_max_rows'] ) ) )
			: $current['monitor_404_max_rows'];

		update_option( self::OPTION_GENERAL, $clean );
		return $clean;
	}

	/**
	 * Sanitizes and saves Titles & Meta settings.
	 *
	 * @param array<string, mixed> $input Raw titles input.
	 * @return array<string, mixed>
	 */
	public static function update_titles( array $input ) {
		$current = self::get_titles();
		$clean   = array();

		$text_fields = array(
			'separator',
			'home_title',
			'post_title',
			'page_title',
			'category_title',
			'tag_title',
			'author_title',
			'search_title',
			'not_found_title',
		);

		foreach ( $text_fields as $field ) {
			$clean[ $field ] = isset( $input[ $field ] )
				? Variables::sanitize_template( (string) $input[ $field ] )
				: $current[ $field ];
		}

		$textarea_fields = array(
			'home_description',
			'post_description',
			'page_description',
			'category_description',
			'tag_description',
		);

		foreach ( $textarea_fields as $field ) {
			$clean[ $field ] = isset( $input[ $field ] )
				? Variables::sanitize_template( (string) $input[ $field ], true )
				: $current[ $field ];
		}

		$bool_fields = array(
			'post_noindex',
			'page_noindex',
			'utility_noindex',
			'category_noindex',
			'tag_noindex',
			'author_noindex',
			'og_enabled',
			'twitter_enabled',
		);

		foreach ( $bool_fields as $field ) {
			$clean[ $field ] = isset( $input[ $field ] ) ? (bool) $input[ $field ] : (bool) $current[ $field ];
		}

		$clean['twitter_card_type'] = ( isset( $input['twitter_card_type'] ) && in_array( $input['twitter_card_type'], array( 'summary', 'summary_large_image' ), true ) )
			? $input['twitter_card_type']
			: $current['twitter_card_type'];

		$clean['default_social_image'] = isset( $input['default_social_image'] )
			? esc_url_raw( (string) $input['default_social_image'] )
			: $current['default_social_image'];

		update_option( self::OPTION_TITLES, $clean );
		return $clean;
	}

	/**
	 * Sanitizes and saves Integrations settings while preserving masked secrets.
	 *
	 * @param array<string, mixed> $input Raw integrations input.
	 * @return array<string, mixed>
	 */
	public static function update_integrations( array $input ) {
		$current = self::get_integrations();
		$clean   = $current;

		if ( isset( $input['ai_provider'] ) && in_array( $input['ai_provider'], array( 'gemini', 'openai' ), true ) ) {
			$clean['ai_provider'] = $input['ai_provider'];
		}

		$text_fields = array( 'gemini_model', 'openai_model' );
		foreach ( $text_fields as $field ) {
			if ( isset( $input[ $field ] ) ) {
				$clean[ $field ] = sanitize_text_field( (string) $input[ $field ] );
			}
		}

		$secret_fields = array( 'gemini_api_key', 'openai_api_key' );
		foreach ( $secret_fields as $field ) {
			if ( isset( $input[ $field ] ) ) {
				$raw_val = sanitize_text_field( (string) $input[ $field ] );
				// Ignore placeholder mask values so existing secret is preserved.
				if ( '' === $raw_val || false === strpos( $raw_val, '••••' ) ) {
					$clean[ $field ] = $raw_val;
				}
			}
		}

		self::save_integrations( $clean );
		return $clean;
	}

	/**
	 * Masks a secret string for safe UI display.
	 *
	 * @param string $secret Raw secret.
	 * @return string
	 */
	public static function mask_secret( $secret ) {
		$secret = (string) $secret;
		if ( '' === $secret ) {
			return '';
		}
		$len = strlen( $secret );
		if ( $len <= 6 ) {
			return str_repeat( '•', $len );
		}
		return '••••••••' . substr( $secret, -4 );
	}
}
