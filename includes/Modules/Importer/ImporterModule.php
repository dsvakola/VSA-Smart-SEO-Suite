<?php
/**
 * Batched One-Click Importer for Rank Math SEO and Yoast SEO.
 *
 * @package VSA\SmartSeoSuite\Modules\Importer
 */

namespace VSA\SmartSeoSuite\Modules\Importer;

use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Database\RedirectRepository;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;
use VSA\SmartSeoSuite\Modules\Sitemap\SitemapModule;

defined( 'ABSPATH' ) || exit;

/**
 * Class ImporterModule
 */
final class ImporterModule {

	/**
	 * Redirects imported per request.
	 */
	private const REDIRECT_BATCH = 200;

	/**
	 * Variables of Rank Math and Yoast SEO that have another name here.
	 */
	private const VARIABLES = array(
		'org_name'             => '%sitename%',
		'excerpt_only'         => '%excerpt%',
		'wc_shortdesc'         => '%excerpt%',
		'term_description'     => '%excerpt%',
		'category_description' => '%excerpt%',
		'tag_description'      => '%excerpt%',
		'term'                 => '%title%',
		'term_title'           => '%title%',
		'primary_category'     => '%category%',
		'categories'           => '%category%',
		'tags'                 => '%tag%',
		'name'                 => '%author%',
		'post_author'          => '%author%',
		'pagenumber'           => '%page%',
		'search_query'         => '%searchphrase%',
	);

	/**
	 * Codes that Yoast SEO stores for its title separators.
	 */
	private const YOAST_SEPARATORS = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smstar' => '⋆',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '<',
		'sc-gt'     => '>',
	);

	/**
	 * Detects available SEO data from Rank Math and Yoast SEO.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function detect_sources() {
		global $wpdb;

		$cached = get_transient( 'vsa_seo_import_detect' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		// Detect Rank Math posts count.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rm_posts = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(DISTINCT post_id) FROM %i WHERE meta_key LIKE %s',
				$wpdb->postmeta,
				$wpdb->esc_like( 'rank_math_' ) . '%'
			)
		);

		$rm_redirects_table = $wpdb->prefix . 'rank_math_redirections';
		$rm_redirects       = 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rm_redirects_table ) ) === $rm_redirects_table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rm_redirects = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $rm_redirects_table ) );
		}

		// Detect Yoast SEO posts count.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$yoast_posts = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(DISTINCT post_id) FROM %i WHERE meta_key LIKE %s',
				$wpdb->postmeta,
				$wpdb->esc_like( '_yoast_wpseo_' ) . '%'
			)
		);

		$result = array(
			'rank_math' => array(
				'available' => $rm_posts > 0 || $rm_redirects > 0 || false !== get_option( 'rank-math-options-titles' ),
				'posts'     => $rm_posts,
				'redirects' => $rm_redirects,
			),
			'yoast'     => array(
				'available' => $yoast_posts > 0 || false !== get_option( 'wpseo_titles' ),
				'posts'     => $yoast_posts,
				'redirects' => 0,
			),
		);
		set_transient( 'vsa_seo_import_detect', $result, 10 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * Imports a batch of posts (or redirects / global settings) from Rank Math or Yoast. What was already
	 * filled in here is kept, so the import can be run again at any time.
	 *
	 * @param string $source     'rank_math' or 'yoast'.
	 * @param string $step       'settings', 'posts', or 'redirects'.
	 * @param int    $offset     Batch offset.
	 * @param int    $batch_size Batch size (default 50).
	 * @return array<string, mixed>
	 */
	public static function run_batch( $source, $step, $offset = 0, $batch_size = 50 ) {
		$source     = 'yoast' === $source ? 'yoast' : 'rank_math';
		$offset     = max( 0, absint( $offset ) );
		$batch_size = max( 10, min( 100, absint( $batch_size ) ) );

		if ( 'settings' === $step ) {
			$ok = 'rank_math' === $source ? self::import_rank_math_settings() : self::import_yoast_settings();
			return array(
				'done'     => true,
				'imported' => $ok ? 1 : 0,
			);
		}

		if ( 'redirects' === $step ) {
			return self::import_rank_math_redirects( 'rank_math' === $source, $offset );
		}

		global $wpdb;
		$prefix = 'rank_math' === $source ? 'rank_math_' : '_yoast_wpseo_';
		$like   = $wpdb->esc_like( $prefix ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(DISTINCT post_id) FROM %i WHERE meta_key LIKE %s',
				$wpdb->postmeta,
				$like
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT post_id FROM %i WHERE meta_key LIKE %s ORDER BY post_id ASC LIMIT %d OFFSET %d',
				$wpdb->postmeta,
				$like,
				$batch_size,
				$offset
			)
		);

		foreach ( $post_ids as $post_id ) {
			$fields = 'rank_math' === $source ? self::read_rank_math_post( (int) $post_id ) : self::read_yoast_post( (int) $post_id );
			foreach ( $fields as $key => $value ) {
				if ( '' === (string) get_post_meta( (int) $post_id, $key, true ) ) {
					PostMeta::store( (int) $post_id, $key, $value );
				}
			}
		}
		SitemapModule::clear_cache_later(); // Some posts may be "No index" now.

		$next_offset = $offset + count( $post_ids );
		return array(
			'done'        => $next_offset >= $total || empty( $post_ids ),
			'imported'    => count( $post_ids ),
			'total'       => $total,
			'next_offset' => $next_offset,
		);
	}

	/**
	 * Reads the Rank Math fields of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, string> Sanitized values by meta key of this plugin.
	 */
	private static function read_rank_math_post( $post_id ) {
		$get = static function ( $name ) use ( $post_id ) {
			return get_post_meta( $post_id, 'rank_math_' . $name, true );
		};

		$keywords    = array_values( array_filter( array_map( 'trim', explode( ',', (string) $get( 'focus_keyword' ) ) ) ) );
		$values      = array( 'focuskw' => $keywords ? $keywords[0] : '' );
		$title       = self::convert_variables( (string) $get( 'title' ), 'rank_math', $values );
		$description = self::convert_variables( (string) $get( 'description' ), 'rank_math', $values );

		$values['seo_title']       = $title ? $title : '%title%';
		$values['seo_description'] = $description ? $description : '%excerpt%';

		$social = array();
		foreach ( array(
			'og'      => 'facebook',
			'twitter' => 'twitter',
		) as $ours => $theirs ) {
			$social[ $ours . '_title' ]       = self::convert_variables( (string) $get( $theirs . '_title' ), 'rank_math', $values );
			$social[ $ours . '_description' ] = self::convert_variables( (string) $get( $theirs . '_description' ), 'rank_math', $values );
			$social[ $ours . '_image' ]       = (string) $get( $theirs . '_image' );
		}
		$social['twitter_card_type'] = str_replace( 'summary_card', 'summary', (string) $get( 'twitter_card_type' ) );
		$social['twitter_use_fb']    = 'off' !== $get( 'twitter_use_facebook' );

		$robots   = $get( 'robots' );
		$advanced = $get( 'advanced_robots' );
		if ( is_array( $advanced ) && $advanced ) {
			$advanced = array(
				'max_snippet_enabled'       => isset( $advanced['max-snippet'] ),
				'max_snippet_val'           => $advanced['max-snippet'] ?? -1,
				'max_video_preview_enabled' => isset( $advanced['max-video-preview'] ),
				'max_video_preview_val'     => $advanced['max-video-preview'] ?? -1,
				'max_image_preview_enabled' => isset( $advanced['max-image-preview'] ),
				'max_image_preview_val'     => $advanced['max-image-preview'] ?? 'large',
			);
		}

		return array(
			PostMeta::KEY_TITLE           => Variables::sanitize_template( $title ),
			PostMeta::KEY_DESCRIPTION     => Variables::sanitize_template( $description, true ),
			PostMeta::KEY_KEYWORDS        => self::encode_keywords( $keywords ),
			PostMeta::KEY_PILLAR          => in_array( (string) $get( 'pillar_content' ), array( 'on', '1' ), true ) ? '1' : '',
			PostMeta::KEY_CANONICAL       => esc_url_raw( (string) $get( 'canonical_url' ) ),
			PostMeta::KEY_BREADCRUMB      => Variables::sanitize_template( self::convert_variables( (string) $get( 'breadcrumb_title' ), 'rank_math', $values ) ),
			PostMeta::KEY_ROBOTS          => PostMeta::sanitize_json_robots( is_array( $robots ) ? array_fill_keys( array_map( 'strval', $robots ), true ) : array() ),
			PostMeta::KEY_ADVANCED_ROBOTS => PostMeta::sanitize_json_advanced_robots( $advanced ),
			PostMeta::KEY_SOCIAL          => PostMeta::sanitize_json_social( $social ),
		);
	}

	/**
	 * Reads the Yoast SEO fields of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, string> Sanitized values by meta key of this plugin.
	 */
	private static function read_yoast_post( $post_id ) {
		$get = static function ( $name ) use ( $post_id ) {
			return (string) get_post_meta( $post_id, '_yoast_wpseo_' . $name, true );
		};

		$keywords = array_filter( array( $get( 'focuskw' ) ) );
		$more     = json_decode( $get( 'focuskeywords' ), true );
		foreach ( is_array( $more ) ? $more : array() as $entry ) {
			$keywords[] = isset( $entry['keyword'] ) ? (string) $entry['keyword'] : '';
		}
		$values = array( 'focuskw' => $get( 'focuskw' ) );
		$text   = static function ( $name ) use ( $get, $values ) {
			return self::convert_variables( $get( $name ), 'yoast', $values );
		};

		$robots = array();
		if ( '' !== $get( 'meta-robots-noindex' ) && '0' !== $get( 'meta-robots-noindex' ) ) {
			$robots[ '1' === $get( 'meta-robots-noindex' ) ? 'noindex' : 'index' ] = true; // "2" means: index, whatever its post type says.
		}
		if ( '1' === $get( 'meta-robots-nofollow' ) ) {
			$robots['nofollow'] = true;
		}
		$robots += array_fill_keys( array_intersect( array( 'noimageindex', 'noarchive', 'nosnippet' ), explode( ',', $get( 'meta-robots-adv' ) ) ), true );

		$social = array(
			'og_title'            => $text( 'opengraph-title' ),
			'og_description'      => $text( 'opengraph-description' ),
			'og_image'            => $get( 'opengraph-image' ),
			'twitter_title'       => $text( 'twitter-title' ),
			'twitter_description' => $text( 'twitter-description' ),
			'twitter_image'       => $get( 'twitter-image' ),
		);
		// Without texts for X, X shows those for Facebook.
		$social['twitter_use_fb'] = '' === $social['twitter_title'] . $social['twitter_description'] . $social['twitter_image'];

		return array(
			PostMeta::KEY_TITLE       => Variables::sanitize_template( $text( 'title' ) ),
			PostMeta::KEY_DESCRIPTION => Variables::sanitize_template( $text( 'metadesc' ), true ),
			PostMeta::KEY_KEYWORDS    => self::encode_keywords( array_values( array_filter( $keywords ) ) ),
			PostMeta::KEY_PILLAR      => '1' === $get( 'is_cornerstone' ) ? '1' : '',
			PostMeta::KEY_CANONICAL   => esc_url_raw( $get( 'canonical' ) ),
			PostMeta::KEY_BREADCRUMB  => Variables::sanitize_template( $text( 'bctitle' ) ),
			PostMeta::KEY_ROBOTS      => PostMeta::sanitize_json_robots( $robots ),
			PostMeta::KEY_SOCIAL      => PostMeta::sanitize_json_social( $social ),
		);
	}

	/**
	 * Encodes a list of keywords; the first one is the focus keyword.
	 *
	 * @param array<int, string> $keywords Keywords.
	 * @return string
	 */
	private static function encode_keywords( array $keywords ) {
		return PostMeta::sanitize_json_keywords(
			array(
				'primary'   => (string) array_shift( $keywords ),
				'secondary' => $keywords,
			)
		);
	}

	/**
	 * Imports the site-wide settings of Rank Math.
	 *
	 * @return bool
	 */
	private static function import_rank_math_settings() {
		$theirs = get_option( 'rank-math-options-titles', array() );
		if ( ! is_array( $theirs ) || empty( $theirs ) ) {
			return false;
		}
		$ours = array();
		foreach ( array(
			'homepage_title'           => 'home_title',
			'homepage_description'     => 'home_description',
			'pt_post_title'            => 'post_title',
			'pt_post_description'      => 'post_description',
			'pt_page_title'            => 'page_title',
			'pt_page_description'      => 'page_description',
			'tax_category_title'       => 'category_title',
			'tax_category_description' => 'category_description',
			'tax_post_tag_title'       => 'tag_title',
			'tax_post_tag_description' => 'tag_description',
			'author_archive_title'     => 'author_title',
			'search_title'             => 'search_title',
			'404_title'                => 'not_found_title',
		) as $src => $dest ) {
			$ours[ $dest ] = self::convert_variables( (string) ( $theirs[ $src ] ?? '' ), 'rank_math' );
		}
		$ours['separator'] = Variables::decode( (string) ( $theirs['title_separator'] ?? '' ) );
		foreach ( array(
			'pt_post'      => 'post_noindex',
			'pt_page'      => 'page_noindex',
			'tax_category' => 'category_noindex',
			'tax_post_tag' => 'tag_noindex',
			'author'       => 'author_noindex',
		) as $src => $dest ) {
			if ( isset( $theirs[ $src . '_custom_robots' ] ) ) {
				$robots        = 'on' === $theirs[ $src . '_custom_robots' ] ? ( $theirs[ $src . '_robots' ] ?? array() ) : ( $theirs['robots_global'] ?? array() );
				$ours[ $dest ] = in_array( 'noindex', (array) $robots, true );
			}
		}
		$ours['default_social_image'] = (string) ( $theirs['open_graph_image'] ?? '' );
		self::save_titles( $ours );

		$codes     = (array) get_option( 'rank-math-options-general', array() );
		$is_person = 'person' === ( $theirs['knowledgegraph_type'] ?? '' );
		self::save_general(
			array(
				'site_type'              => $is_person ? 'person' : 'organization',
				'organization_name'      => $is_person ? '' : (string) ( $theirs['knowledgegraph_name'] ?? '' ),
				'person_name'            => $is_person ? (string) ( $theirs['knowledgegraph_name'] ?? '' ) : '',
				'organization_logo'      => (string) ( $theirs['knowledgegraph_logo'] ?? '' ),
				'google_verification'    => (string) ( $codes['google_verify'] ?? '' ),
				'bing_verification'      => (string) ( $codes['bing_verify'] ?? '' ),
				'yandex_verification'    => (string) ( $codes['yandex_verify'] ?? '' ),
				'pinterest_verification' => (string) ( $codes['pinterest_verify'] ?? '' ),
			),
			array(
				(string) ( $theirs['social_url_facebook'] ?? '' ),
				self::x_address( $theirs['twitter_author_names'] ?? '' ),
				(string) ( $theirs['social_additional_profiles'] ?? '' ),
			)
		);
		return true;
	}

	/**
	 * Imports the site-wide settings of Yoast SEO.
	 *
	 * @return bool
	 */
	private static function import_yoast_settings() {
		$theirs = get_option( 'wpseo_titles', array() );
		if ( ! is_array( $theirs ) || empty( $theirs ) ) {
			return false;
		}
		$ours = array();
		foreach ( array(
			'title-home-wpseo'      => 'home_title',
			'metadesc-home-wpseo'   => 'home_description',
			'title-post'            => 'post_title',
			'metadesc-post'         => 'post_description',
			'title-page'            => 'page_title',
			'metadesc-page'         => 'page_description',
			'title-tax-category'    => 'category_title',
			'metadesc-tax-category' => 'category_description',
			'title-tax-post_tag'    => 'tag_title',
			'metadesc-tax-post_tag' => 'tag_description',
			'title-author-wpseo'    => 'author_title',
			'title-search-wpseo'    => 'search_title',
			'title-404-wpseo'       => 'not_found_title',
		) as $src => $dest ) {
			$ours[ $dest ] = self::convert_variables( (string) ( $theirs[ $src ] ?? '' ), 'yoast' );
		}
		$ours['separator'] = self::YOAST_SEPARATORS[ (string) ( $theirs['separator'] ?? '' ) ] ?? '';
		foreach ( array(
			'noindex-post'         => 'post_noindex',
			'noindex-page'         => 'page_noindex',
			'noindex-tax-category' => 'category_noindex',
			'noindex-tax-post_tag' => 'tag_noindex',
			'noindex-author-wpseo' => 'author_noindex',
		) as $src => $dest ) {
			if ( isset( $theirs[ $src ] ) ) {
				$ours[ $dest ] = (bool) $theirs[ $src ];
			}
		}
		$social = (array) get_option( 'wpseo_social', array() );

		$ours['default_social_image'] = (string) ( $social['og_default_image'] ?? '' );
		self::save_titles( $ours );

		$codes     = (array) get_option( 'wpseo', array() );
		$is_person = 'person' === ( $theirs['company_or_person'] ?? '' );
		$person    = $is_person ? get_userdata( (int) ( $theirs['company_or_person_user_id'] ?? 0 ) ) : false;
		self::save_general(
			array(
				'site_type'              => $is_person ? 'person' : 'organization',
				'organization_name'      => (string) ( $theirs['company_name'] ?? '' ),
				'person_name'            => $person ? $person->display_name : '',
				'organization_logo'      => (string) ( $theirs['company_logo'] ?? '' ),
				'google_verification'    => (string) ( $codes['googleverify'] ?? '' ),
				'bing_verification'      => (string) ( $codes['msverify'] ?? '' ),
				'yandex_verification'    => (string) ( $codes['yandexverify'] ?? '' ),
				'pinterest_verification' => (string) ( $social['pinterestverify'] ?? '' ),
			),
			array_merge(
				array(
					(string) ( $social['facebook_site'] ?? '' ),
					self::x_address( $social['twitter_site'] ?? '' ),
				),
				(array) ( $social['other_social_urls'] ?? array() )
			)
		);
		return true;
	}

	/**
	 * Returns the address of an account on X, which both plugins store by its name.
	 *
	 * @param mixed $name Name of the account.
	 * @return string
	 */
	private static function x_address( $name ) {
		$name = ltrim( trim( (string) $name ), '@' );
		return '' === $name || false !== strpos( $name, '/' ) ? $name : 'https://x.com/' . $name;
	}

	/**
	 * Saves imported General settings, except those that were already changed here.
	 *
	 * @param array<string, string> $imported Imported settings; empty texts are skipped.
	 * @param array<int, mixed>     $profiles Addresses of profiles on other websites, one or more in each text.
	 * @return void
	 */
	private static function save_general( array $imported, array $profiles ) {
		$fields = array(
			'social_facebook'  => '~facebook\.com/~i',
			'social_twitter'   => '~(?://|\.)(?:twitter|x)\.com/~i',
			'social_instagram' => '~instagram\.com/~i',
			'social_youtube'   => '~youtube\.com/~i',
			'social_linkedin'  => '~linkedin\.com/~i',
		);
		$others = array();
		foreach ( preg_split( '/\s+/', implode( "\n", array_map( 'strval', $profiles ) ) ) as $address ) {
			$target = '';
			foreach ( $fields as $field => $pattern ) {
				if ( empty( $imported[ $field ] ) && preg_match( $pattern, $address ) ) {
					$target = $field;
				}
			}
			if ( '' !== $target ) {
				$imported[ $target ] = $address;
			} elseif ( '' !== $address ) {
				$others[] = $address;
			}
		}
		$imported['social_other'] = implode( "\n", $others );

		$current  = Settings::get_general();
		$defaults = Settings::get_default_general();

		$defaults['organization_name'] = Variables::decode( $defaults['organization_name'] );
		foreach ( $imported as $key => $value ) {
			if ( '' !== $value && ( '' === $current[ $key ] || $current[ $key ] === $defaults[ $key ] ) ) {
				$current[ $key ] = $value;
			}
		}
		Settings::update_general( $current );
	}

	/**
	 * Saves imported Titles & Meta settings, except those that were already changed here.
	 *
	 * @param array<string, string|bool> $imported Imported settings; empty texts are skipped.
	 * @return void
	 */
	private static function save_titles( array $imported ) {
		$current  = Settings::get_titles();
		$defaults = Settings::get_default_titles();
		foreach ( $imported as $key => $value ) {
			if ( '' !== $value && $current[ $key ] === $defaults[ $key ] ) {
				$current[ $key ] = $value;
			}
		}
		Settings::update_titles( $current );
	}

	/**
	 * Imports one batch of Rank Math redirections.
	 *
	 * @param bool $wanted Whether Rank Math is the source. Yoast SEO has no free redirects.
	 * @param int  $offset Batch offset.
	 * @return array<string, mixed>
	 */
	private static function import_rank_math_redirects( $wanted, $offset ) {
		global $wpdb;
		$result = array(
			'done'     => true,
			'imported' => 0,
		);
		$table  = $wpdb->prefix . 'rank_math_redirections';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( ! $wanted || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return $result;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT sources, url_to, header_code, status FROM %i ORDER BY id ASC LIMIT %d OFFSET %d', $table, self::REDIRECT_BATCH, $offset ),
			ARRAY_A
		);
		foreach ( $rows as $row ) {
			$sources = maybe_unserialize( $row['sources'] );
			if ( is_string( $sources ) ) {
				$sources = json_decode( $sources, true );
			}
			foreach ( is_array( $sources ) ? $sources : array() as $source ) {
				if ( empty( $source['pattern'] ) ) {
					continue;
				}
				$comparison = isset( $source['comparison'] ) ? (string) $source['comparison'] : 'exact';
				$pattern    = (string) $source['pattern'];
				$match_type = 'regex' === $comparison ? 'regex' : ( 'start' === $comparison ? 'prefix' : 'exact' );
				if ( 'contains' === $comparison || 'end' === $comparison ) {
					$match_type = 'regex';
					$pattern    = str_replace( '\\#', '#', preg_quote( $pattern, '#' ) ) . ( 'end' === $comparison ? '$' : '' );
				}
				$created = RedirectRepository::create(
					array(
						'source_url'      => $pattern,
						'match_type'      => $match_type,
						'destination_url' => (string) $row['url_to'],
						'status_code'     => absint( $row['header_code'] ) > 0 ? absint( $row['header_code'] ) : 301,
						'status'          => 'active' === $row['status'] ? 'active' : 'inactive',
					)
				);
				if ( ! is_wp_error( $created ) ) {
					++$result['imported'];
				}
			}
		}

		$result['done']        = count( $rows ) < self::REDIRECT_BATCH;
		$result['next_offset'] = $offset + count( $rows );
		return $result;
	}

	/**
	 * Writes the variables of another plugin in the way of this one. Those that this plugin does not have are
	 * left out, because search engines would show them as plain text.
	 *
	 * @param string                $text   Text with "%%variable%%" (Yoast SEO) or "%variable%" (Rank Math).
	 * @param string                $source 'rank_math' or 'yoast'.
	 * @param array<string, string> $values Variables with a fixed value for this post.
	 * @return string
	 */
	private static function convert_variables( $text, $source, array $values = array() ) {
		$tags    = array_keys( Variables::get_supported_tags() );
		$values += self::VARIABLES + array_combine( str_replace( '%', '', $tags ), $tags );
		$pattern = 'yoast' === $source ? '/%%([\w-]+)%%/' : '/%([a-z_]+)(?:\([^()%]*\))?%/';
		$text    = (string) preg_replace_callback(
			$pattern,
			static function ( $found ) use ( $values ) {
				return $values[ $found[1] ] ?? '';
			},
			$text
		);
		return trim( (string) preg_replace( '/ {2,}/', ' ', $text ) );
	}
}
