<?php
/**
 * Looks for common mistakes that keep a site out of the search results.
 *
 * @package VSA\SmartSeoSuite\Admin
 */

namespace VSA\SmartSeoSuite\Admin;

use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Modules\AutoAudit\AuditService;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;
use VSA\SmartSeoSuite\Modules\Sitemap\SitemapModule;

defined( 'ABSPATH' ) || exit;

/**
 * Class SiteCheck
 *
 * Every check returns an entry for the dashboard, or null when it does not apply to the site. The status is "ok",
 * "problem" (search engines are kept away or confused), "todo" (worth doing) or "tip" (can be ticked off by hand).
 */
final class SiteCheck {

	/**
	 * Option with the tips that the owner has ticked off.
	 */
	public const OPTION_DONE = 'vsa_seo_checks_done';

	/**
	 * Other SEO plugins by their main file.
	 */
	private const SEO_PLUGINS = array(
		'wordpress-seo/wp-seo.php'                        => 'Yoast SEO',
		'wordpress-seo-premium/wp-seo-premium.php'        => 'Yoast SEO Premium',
		'seo-by-rank-math/rank-math.php'                  => 'Rank Math SEO',
		'seo-by-rank-math-pro/rank-math-pro.php'          => 'Rank Math SEO PRO',
		'all-in-one-seo-pack/all_in_one_seo_pack.php'     => 'All in One SEO',
		'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' => 'All in One SEO Pro',
		'wp-seopress/seopress.php'                        => 'SEOPress',
		'autodescription/autodescription.php'             => 'The SEO Framework',
		'slim-seo/slim-seo.php'                           => 'Slim SEO',
		'squirrly-seo/squirrly.php'                       => 'Squirrly SEO',
		'smartcrawl-seo/wpmu-dev-seo.php'                 => 'SmartCrawl',
		'surerank/surerank.php'                           => 'SureRank',
	);

	/**
	 * Shortest description of the home page that says something about the site, in characters.
	 */
	private const MIN_DESCRIPTION = 50;

	/**
	 * Runs all checks.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_items() {
		return array_values(
			array_filter(
				array(
					self::check_other_plugins(),
					self::check_visibility(),
					self::check_robots_file(),
					self::check_hidden_types(),
					self::check_permalinks(),
					self::check_home_description(),
					self::check_submission(),
					self::check_scores(),
				)
			)
		);
	}

	/**
	 * Ticks off a tip.
	 *
	 * @param string $id      ID of the entry.
	 * @param bool   $is_done Whether it is done.
	 * @return void
	 */
	public static function set_done( $id, $is_done ) {
		$done = array_diff( (array) get_option( self::OPTION_DONE, array() ), array( $id ) );
		if ( $is_done ) {
			$done[] = $id;
		}
		update_option( self::OPTION_DONE, array_values( $done ), false );
	}

	/**
	 * Returns the names of the other SEO plugins that are active.
	 *
	 * @return array<string, string> Names by main file.
	 */
	public static function get_other_plugins() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return array_intersect_key( self::SEO_PLUGINS, array_flip( array_filter( $active, 'is_string' ) ) );
	}

	/**
	 * Builds an entry.
	 *
	 * @param string                           $id     ID.
	 * @param string                           $status Status.
	 * @param string                           $title  Title.
	 * @param string                           $text   Explanation, empty for a passed check.
	 * @param array<int, array<string,string>> $links  Buttons: "label" with "url" or "tab".
	 * @param string                           $code   Text to copy.
	 * @return array<string, mixed>
	 */
	private static function item( $id, $status, $title, $text = '', array $links = array(), $code = '' ) {
		return array(
			'id'     => $id,
			'status' => $status,
			'title'  => $title,
			'text'   => $text,
			'links'  => $links,
			'code'   => $code,
		);
	}

	/**
	 * Two SEO plugins write everything twice. The Plugins screen warns about this as well.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function check_other_plugins() {
		if ( ! Settings::is_module_enabled( 'titles_meta' ) && ! Settings::is_module_enabled( 'schema' ) && ! Settings::is_module_enabled( 'sitemap' ) ) {
			return null;
		}
		$others = self::get_other_plugins();
		if ( ! $others ) {
			return self::item( 'other_plugin', 'ok', __( 'No second SEO plugin is active', 'vsa-smart-seo-suite' ) );
		}
		$links = array();
		if ( preg_grep( '~^(?:wordpress-seo|seo-by-rank-math)~', array_keys( $others ) ) ) {
			$links[] = array(
				'label' => __( 'Import my SEO texts', 'vsa-smart-seo-suite' ),
				'tab'   => 'import',
			);
		}
		$links[] = array(
			'label' => __( 'Open Plugins', 'vsa-smart-seo-suite' ),
			'url'   => admin_url( 'plugins.php' ),
		);
		return self::item(
			'other_plugin',
			'problem',
			__( 'Two SEO plugins are active', 'vsa-smart-seo-suite' ),
			sprintf(
				/* translators: %s: name of the other SEO plugin. */
				__( '%s and VSA Smart SEO Suite both write titles, descriptions and sitemaps, so search engines get everything twice. Import your texts first if you want to keep them, and then deactivate the plugin that you do not need.', 'vsa-smart-seo-suite' ),
				implode( ', ', $others )
			),
			$links
		);
	}

	/**
	 * WordPress can ask search engines to stay away. The setting is often left on after a site was built.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_visibility() {
		if ( '0' !== (string) get_option( 'blog_public' ) ) {
			return self::item( 'visibility', 'ok', __( 'Search engines may list this site', 'vsa-smart-seo-suite' ) );
		}
		return self::item(
			'visibility',
			'problem',
			__( 'This site is hidden from search engines', 'vsa-smart-seo-suite' ),
			__( 'The WordPress setting "Discourage search engines from indexing this site" is switched on, so the site will not appear in Google. Switch it off when the site is ready for visitors.', 'vsa-smart-seo-suite' ),
			array(
				array(
					'label' => __( 'Open Reading Settings', 'vsa-smart-seo-suite' ),
					'url'   => admin_url( 'options-reading.php' ),
				),
			)
		);
	}

	/**
	 * A robots.txt file made by hand takes the place of the one that WordPress makes.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function check_robots_file() {
		$lines = self::read_robots_file();
		if ( ! $lines ) {
			return null;
		}
		$sitemap = SitemapModule::get_url();
		if ( self::is_blocked( $lines ) ) {
			return self::item(
				'robots_file',
				'problem',
				__( 'The robots.txt file blocks search engines', 'vsa-smart-seo-suite' ),
				__( 'The file robots.txt in the main folder of your website contains the line "Disallow: /", which keeps every search engine out. Remove that line, or delete the file: WordPress then makes a correct one by itself.', 'vsa-smart-seo-suite' )
			);
		}
		if ( Settings::is_module_enabled( 'sitemap' ) && ! preg_grep( '~^\s*sitemap:\s*' . preg_quote( $sitemap, '~' ) . '\s*$~i', $lines ) ) {
			return self::item(
				'robots_file',
				'todo',
				__( 'The robots.txt file does not name your sitemap', 'vsa-smart-seo-suite' ),
				__( 'Your website has a robots.txt file of its own, so the sitemap cannot be added to it automatically. Add this line at its end, or delete the file: WordPress then makes a correct one by itself.', 'vsa-smart-seo-suite' ),
				array(),
				'Sitemap: ' . $sitemap
			);
		}
		return self::item( 'robots_file', 'ok', __( 'The robots.txt file is in order', 'vsa-smart-seo-suite' ) );
	}

	/**
	 * Returns the lines of the robots.txt file. In a subfolder, no search engine looks for one.
	 *
	 * @return array<int, string>
	 */
	private static function read_robots_file() {
		if ( '' !== trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' ) ) {
			return array();
		}
		// WordPress itself can sit in a subfolder of the website.
		$folder = trim( (string) wp_parse_url( site_url(), PHP_URL_PATH ), '/' );
		$root   = trailingslashit( wp_normalize_path( ABSPATH ) );
		if ( '' !== $folder ) {
			$root = (string) preg_replace( '~' . preg_quote( $folder, '~' ) . '/$~', '', $root );
		}
		$file = $root . 'robots.txt';
		return is_file( $file ) && is_readable( $file ) ? (array) file( $file, FILE_IGNORE_NEW_LINES ) : array();
	}

	/**
	 * Says whether the rules for all robots, or for that of Google, close the whole site.
	 *
	 * @param array<int, string> $lines Lines of a robots.txt file.
	 * @return bool
	 */
	private static function is_blocked( array $lines ) {
		$agents   = array();
		$in_rules = false;
		foreach ( $lines as $line ) {
			if ( ! preg_match( '/^\s*([a-z-]+)\s*:\s*([^#]*)/i', (string) $line, $match ) ) {
				continue;
			}
			$name  = strtolower( $match[1] );
			$value = trim( $match[2] );
			if ( 'user-agent' === $name ) {
				$agents   = $in_rules ? array() : $agents;
				$in_rules = false;
				$agents[] = strtolower( $value );
				continue;
			}
			$in_rules = true;
			if ( 'disallow' === $name && '/' === $value && array_intersect( array( '*', 'googlebot' ), $agents ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A setting can hide every post or every page.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function check_hidden_types() {
		$titles = Settings::get_titles();
		if ( ! Settings::is_module_enabled( 'titles_meta' ) || ( empty( $titles['post_noindex'] ) && empty( $titles['page_noindex'] ) ) ) {
			return null;
		}
		return self::item(
			'hidden_types',
			'problem',
			empty( $titles['page_noindex'] )
				? __( 'All your posts are hidden from search engines', 'vsa-smart-seo-suite' )
				: ( empty( $titles['post_noindex'] )
					? __( 'All your pages are hidden from search engines', 'vsa-smart-seo-suite' )
					: __( 'All your posts and pages are hidden from search engines', 'vsa-smart-seo-suite' ) ),
			__( 'This is set in Titles & Meta, under "Posts & Pages". Untick it unless you want this.', 'vsa-smart-seo-suite' ),
			array(
				array(
					'label' => __( 'Open Titles & Meta', 'vsa-smart-seo-suite' ),
					'tab'   => 'titles',
				),
			)
		);
	}

	/**
	 * Addresses such as "?p=123" say nothing about a page.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_permalinks() {
		if ( '' !== (string) get_option( 'permalink_structure' ) ) {
			return self::item( 'permalinks', 'ok', __( 'The addresses of your pages are readable', 'vsa-smart-seo-suite' ) );
		}
		return self::item(
			'permalinks',
			'todo',
			__( 'The addresses of your pages are only numbers', 'vsa-smart-seo-suite' ),
			__( 'An address such as "/chocolate-cake/" helps visitors and search engines more than "/?p=123". In Permalink Settings, choose "Post name" and save. Old links keep working.', 'vsa-smart-seo-suite' ),
			array(
				array(
					'label' => __( 'Open Permalink Settings', 'vsa-smart-seo-suite' ),
					'url'   => admin_url( 'options-permalink.php' ),
				),
			)
		);
	}

	/**
	 * The description of the home page is made from the tagline, which is often empty or a few words long.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function check_home_description() {
		if ( ! Settings::is_module_enabled( 'titles_meta' ) ) {
			return null;
		}
		$text   = self::get_home_description();
		$length = mb_strlen( $text );
		if ( $length >= self::MIN_DESCRIPTION ) {
			return self::item( 'home_description', 'ok', __( 'The home page has a description', 'vsa-smart-seo-suite' ) );
		}
		return self::item(
			'home_description',
			'todo',
			0 === $length ? __( 'The home page has no description', 'vsa-smart-seo-suite' ) : __( 'The description of the home page is very short', 'vsa-smart-seo-suite' ),
			__( 'Google can show this text below the name of your site. Write one or two sentences about what your site offers and for whom.', 'vsa-smart-seo-suite' ),
			array(
				array(
					'label' => __( 'Write it now', 'vsa-smart-seo-suite' ),
					'tab'   => 'titles',
				),
			)
		);
	}

	/**
	 * Returns the description that the home page gets.
	 *
	 * @return string
	 */
	private static function get_home_description() {
		$context = array();
		$page    = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
		if ( $page instanceof \WP_Post ) {
			$context = array( 'post' => $page );
			$own     = (string) get_post_meta( $page->ID, PostMeta::KEY_DESCRIPTION, true );
			if ( '' !== $own ) {
				return Variables::replace( $own, $context );
			}
		}
		$text = Variables::replace( (string) Settings::get_titles()['home_description'], $context );
		return 'Just another WordPress site' === $text ? '' : $text;
	}

	/**
	 * Search engines find the sitemap faster when its address is given to them. Nobody can check this from here.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function check_submission() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! Settings::is_module_enabled( 'sitemap' ) || '0' === (string) get_option( 'blog_public' ) || 'local' === wp_get_environment_type() || preg_match( '/^(?:localhost|127\.|.*\.(?:local|localhost|test)$)/', $host ) ) {
			return null; // Google cannot reach the site.
		}
		if ( in_array( 'submission', (array) get_option( self::OPTION_DONE, array() ), true ) ) {
			return self::item( 'submission', 'ok', __( 'You have told Google about your sitemap', 'vsa-smart-seo-suite' ) );
		}
		return self::item(
			'submission',
			'tip',
			__( 'Tell Google about your sitemap', 'vsa-smart-seo-suite' ),
			__( 'Google then finds your pages sooner and shows you which ones it has trouble with. It is free and takes a few minutes.', 'vsa-smart-seo-suite' ),
			array(
				array(
					'label' => __( 'Show me how', 'vsa-smart-seo-suite' ),
					'tab'   => 'sitemaps',
				),
			)
		);
	}

	/**
	 * Posts written before the plugin was installed have no score.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function check_scores() {
		if ( ! Settings::is_module_enabled( 'seo_analyzer' ) ) {
			return null;
		}
		$count = AuditService::count_new();
		if ( 0 === $count ) {
			return self::item( 'scores', 'ok', __( 'All posts and pages have an SEO score', 'vsa-smart-seo-suite' ) );
		}
		return self::item(
			'scores',
			'todo',
			sprintf(
				/* translators: %s: number of posts and pages. */
				_n( '%s post or page has no SEO score yet', '%s posts and pages have no SEO score yet', $count, 'vsa-smart-seo-suite' ),
				number_format_i18n( $count )
			),
			__( 'The Auto SEO Audit scores them all in one go and shows you where to improve. It changes nothing on your site.', 'vsa-smart-seo-suite' ),
			array(
				array(
					'label' => __( 'Open the audit', 'vsa-smart-seo-suite' ),
					'tab'   => 'audit',
				),
			)
		);
	}
}
