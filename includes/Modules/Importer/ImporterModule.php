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

defined( 'ABSPATH' ) || exit;

/**
 * Class ImporterModule
 */
final class ImporterModule {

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
	 * Imports a batch of posts (or redirects / global settings) from Rank Math or Yoast.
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
			$count = 'rank_math' === $source ? self::import_rank_math_redirects() : 0;
			return array(
				'done'     => true,
				'imported' => $count,
			);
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

		$imported = 0;
		if ( is_array( $post_ids ) ) {
			foreach ( $post_ids as $pid ) {
				$pid = absint( $pid );
				if ( ! $pid ) {
					continue;
				}
				if ( 'rank_math' === $source ) {
					self::import_rank_math_post( $pid );
				} else {
					self::import_yoast_post( $pid );
				}
				++$imported;
			}
		}

		$next_offset = $offset + count( is_array( $post_ids ) ? $post_ids : array() );
		return array(
			'done'        => $next_offset >= $total || empty( $post_ids ),
			'imported'    => $imported,
			'total'       => $total,
			'next_offset' => $next_offset,
		);
	}

	/**
	 * Imports Rank Math post meta for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private static function import_rank_math_post( $post_id ) {
		$title = (string) get_post_meta( $post_id, 'rank_math_title', true );
		if ( '' !== $title ) {
			PostMeta::store( $post_id, PostMeta::KEY_TITLE, Variables::sanitize_template( $title ) );
		}

		$desc = (string) get_post_meta( $post_id, 'rank_math_description', true );
		if ( '' !== $desc ) {
			PostMeta::store( $post_id, PostMeta::KEY_DESCRIPTION, Variables::sanitize_template( $desc, true ) );
		}

		$kw_raw = (string) get_post_meta( $post_id, 'rank_math_focus_keyword', true );
		if ( '' !== $kw_raw ) {
			$parts   = array_values( array_filter( array_map( 'trim', explode( ',', $kw_raw ) ) ) );
			$primary = isset( $parts[0] ) ? $parts[0] : '';
			$sec     = count( $parts ) > 1 ? array_slice( $parts, 1 ) : array();
			PostMeta::store(
				$post_id,
				PostMeta::KEY_KEYWORDS,
				PostMeta::sanitize_json_keywords(
					array(
						'primary'   => $primary,
						'secondary' => $sec,
					)
				)
			);
		}

		$pillar = get_post_meta( $post_id, 'rank_math_pillar_content', true );
		if ( 'on' === $pillar || '1' === (string) $pillar ) {
			PostMeta::store( $post_id, PostMeta::KEY_PILLAR, '1' );
		}

		$canonical = (string) get_post_meta( $post_id, 'rank_math_canonical_url', true );
		if ( '' !== $canonical ) {
			PostMeta::store( $post_id, PostMeta::KEY_CANONICAL, esc_url_raw( $canonical ) );
		}

		$robots_raw = get_post_meta( $post_id, 'rank_math_robots', true );
		if ( is_array( $robots_raw ) && ! empty( $robots_raw ) ) {
			$rob = array();
			foreach ( $robots_raw as $flag ) {
				$rob[ sanitize_key( (string) $flag ) ] = true;
			}
			PostMeta::store( $post_id, PostMeta::KEY_ROBOTS, PostMeta::sanitize_json_robots( $rob ) );
		}

		$adv_raw = get_post_meta( $post_id, 'rank_math_advanced_robots', true );
		if ( is_array( $adv_raw ) && ! empty( $adv_raw ) ) {
			$adv = array(
				'max_snippet_enabled'       => isset( $adv_raw['max-snippet'] ),
				'max_snippet_val'           => isset( $adv_raw['max-snippet'] ) ? (int) $adv_raw['max-snippet'] : -1,
				'max_video_preview_enabled' => isset( $adv_raw['max-video-preview'] ),
				'max_video_preview_val'     => isset( $adv_raw['max-video-preview'] ) ? (int) $adv_raw['max-video-preview'] : -1,
				'max_image_preview_enabled' => isset( $adv_raw['max-image-preview'] ),
				'max_image_preview_val'     => isset( $adv_raw['max-image-preview'] ) ? (string) $adv_raw['max-image-preview'] : 'large',
			);
			PostMeta::store( $post_id, PostMeta::KEY_ADVANCED_ROBOTS, PostMeta::sanitize_json_advanced_robots( $adv ) );
		}

		$social = array(
			'og_title'            => (string) get_post_meta( $post_id, 'rank_math_facebook_title', true ),
			'og_description'      => (string) get_post_meta( $post_id, 'rank_math_facebook_description', true ),
			'og_image'            => (string) get_post_meta( $post_id, 'rank_math_facebook_image', true ),
			'twitter_title'       => (string) get_post_meta( $post_id, 'rank_math_twitter_title', true ),
			'twitter_description' => (string) get_post_meta( $post_id, 'rank_math_twitter_description', true ),
			'twitter_image'       => (string) get_post_meta( $post_id, 'rank_math_twitter_image', true ),
			'twitter_use_fb'      => 'off' !== get_post_meta( $post_id, 'rank_math_twitter_use_facebook', true ),
		);
		if ( '' !== implode( '', array_filter( $social, 'is_string' ) ) ) {
			PostMeta::store( $post_id, PostMeta::KEY_SOCIAL, PostMeta::sanitize_json_social( $social ) );
		}
	}

	/**
	 * Imports Yoast SEO post meta for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private static function import_yoast_post( $post_id ) {
		$title = self::convert_yoast_vars( (string) get_post_meta( $post_id, '_yoast_wpseo_title', true ) );
		if ( '' !== $title ) {
			PostMeta::store( $post_id, PostMeta::KEY_TITLE, Variables::sanitize_template( $title ) );
		}

		$desc = self::convert_yoast_vars( (string) get_post_meta( $post_id, '_yoast_wpseo_metadesc', true ) );
		if ( '' !== $desc ) {
			PostMeta::store( $post_id, PostMeta::KEY_DESCRIPTION, Variables::sanitize_template( $desc, true ) );
		}

		$kw = (string) get_post_meta( $post_id, '_yoast_wpseo_focuskw', true );
		if ( '' !== $kw ) {
			PostMeta::store(
				$post_id,
				PostMeta::KEY_KEYWORDS,
				PostMeta::sanitize_json_keywords(
					array(
						'primary'   => $kw,
						'secondary' => array(),
					)
				)
			);
		}

		$canonical = (string) get_post_meta( $post_id, '_yoast_wpseo_canonical', true );
		if ( '' !== $canonical ) {
			PostMeta::store( $post_id, PostMeta::KEY_CANONICAL, esc_url_raw( $canonical ) );
		}

		$noindex  = '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true );
		$nofollow = '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-nofollow', true );
		if ( $noindex || $nofollow ) {
			PostMeta::store(
				$post_id,
				PostMeta::KEY_ROBOTS,
				PostMeta::sanitize_json_robots(
					array(
						'index'    => ! $noindex,
						'noindex'  => $noindex,
						'nofollow' => $nofollow,
					)
				)
			);
		}

		$social = array(
			'og_title'            => (string) get_post_meta( $post_id, '_yoast_wpseo_opengraph-title', true ),
			'og_description'      => (string) get_post_meta( $post_id, '_yoast_wpseo_opengraph-description', true ),
			'og_image'            => (string) get_post_meta( $post_id, '_yoast_wpseo_opengraph-image', true ),
			'twitter_title'       => (string) get_post_meta( $post_id, '_yoast_wpseo_twitter-title', true ),
			'twitter_description' => (string) get_post_meta( $post_id, '_yoast_wpseo_twitter-description', true ),
			'twitter_image'       => (string) get_post_meta( $post_id, '_yoast_wpseo_twitter-image', true ),
			'twitter_use_fb'      => false,
		);
		if ( '' !== implode( '', array_filter( $social, 'is_string' ) ) ) {
			PostMeta::store( $post_id, PostMeta::KEY_SOCIAL, PostMeta::sanitize_json_social( $social ) );
		}
	}

	/**
	 * Imports Rank Math global title templates.
	 *
	 * @return bool
	 */
	private static function import_rank_math_settings() {
		$rm_titles = get_option( 'rank-math-options-titles', array() );
		if ( ! is_array( $rm_titles ) || empty( $rm_titles ) ) {
			return false;
		}
		$current = Settings::get_titles();
		$map     = array(
			'title_separator'      => 'separator',
			'homepage_title'       => 'home_title',
			'homepage_description' => 'home_description',
			'pt_post_title'        => 'post_title',
			'pt_post_description'  => 'post_description',
			'pt_page_title'        => 'page_title',
			'pt_page_description'  => 'page_description',
			'tax_category_title'   => 'category_title',
			'tax_post_tag_title'   => 'tag_title',
			'author_archive_title' => 'author_title',
		);
		foreach ( $map as $src => $dest ) {
			if ( ! empty( $rm_titles[ $src ] ) ) {
				$current[ $dest ] = (string) $rm_titles[ $src ];
			}
		}
		Settings::update_titles( $current );
		return true;
	}

	/**
	 * Imports Yoast global title templates.
	 *
	 * @return bool
	 */
	private static function import_yoast_settings() {
		$y_titles = get_option( 'wpseo_titles', array() );
		if ( ! is_array( $y_titles ) || empty( $y_titles ) ) {
			return false;
		}
		$current = Settings::get_titles();
		$map     = array(
			'title-home-wpseo'    => 'home_title',
			'metadesc-home-wpseo' => 'home_description',
			'title-post'          => 'post_title',
			'metadesc-post'       => 'post_description',
			'title-page'          => 'page_title',
			'metadesc-page'       => 'page_description',
			'title-tax-category'  => 'category_title',
			'title-tax-post_tag'  => 'tag_title',
			'title-author-wpseo'  => 'author_title',
		);
		foreach ( $map as $src => $dest ) {
			if ( ! empty( $y_titles[ $src ] ) ) {
				$current[ $dest ] = self::convert_yoast_vars( (string) $y_titles[ $src ] );
			}
		}
		Settings::update_titles( $current );
		return true;
	}

	/**
	 * Imports Rank Math redirections table rows into VSA redirects table.
	 *
	 * @return int Count imported.
	 */
	private static function import_rank_math_redirects() {
		global $wpdb;
		$table = $wpdb->prefix . 'rank_math_redirections';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT sources, url_to, header_code, status FROM %i LIMIT 1000', $table ),
			ARRAY_A
		);

		$count = 0;
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$sources = maybe_unserialize( $row['sources'] );
				if ( is_string( $sources ) ) {
					$decoded = json_decode( $sources, true );
					if ( is_array( $decoded ) ) {
						$sources = $decoded;
					}
				}
				if ( ! is_array( $sources ) ) {
					continue;
				}
				foreach ( $sources as $src ) {
					if ( empty( $src['pattern'] ) ) {
						continue;
					}
					$comp    = isset( $src['comparison'] ) ? (string) $src['comparison'] : 'exact';
					$pattern = (string) $src['pattern'];
					$mt      = 'regex' === $comp ? 'regex' : ( 'start' === $comp ? 'prefix' : 'exact' );
					if ( 'contains' === $comp || 'end' === $comp ) {
						$mt      = 'regex';
						$pattern = str_replace( '\\#', '#', preg_quote( $pattern, '#' ) ) . ( 'end' === $comp ? '$' : '' );
					}
					$res = RedirectRepository::create(
						array(
							'source_url'      => $pattern,
							'match_type'      => $mt,
							'destination_url' => (string) $row['url_to'],
							'status_code'     => absint( $row['header_code'] ) > 0 ? absint( $row['header_code'] ) : 301,
							'status'          => 'active' === $row['status'] ? 'active' : 'inactive',
						)
					);
					if ( ! is_wp_error( $res ) ) {
						++$count;
					}
				}
			}
		}

		return $count;
	}

	/**
	 * Converts Yoast %%tag%% syntax into VSA %tag% syntax.
	 *
	 * @param string $value Raw Yoast template string.
	 * @return string
	 */
	private static function convert_yoast_vars( $value ) {
		if ( '' === $value || false === strpos( $value, '%%' ) ) {
			return $value;
		}
		return strtr(
			$value,
			array(
				'%%title%%'            => '%title%',
				'%%sep%%'              => '%sep%',
				'%%sitename%%'         => '%sitename%',
				'%%sitedesc%%'         => '%sitedesc%',
				'%%excerpt%%'          => '%excerpt%',
				'%%category%%'         => '%category%',
				'%%tag%%'              => '%tag%',
				'%%name%%'             => '%author%',
				'%%page%%'             => '%page%',
				'%%primary_category%%' => '%category%',
				'%%date%%'             => '%date%',
				'%%modified%%'         => '%modified%',
				'%%pagenumber%%'       => '%page%',
				'%%searchphrase%%'     => '%searchphrase%',
				'%%currentyear%%'      => '%currentyear%',
			)
		);
	}
}
