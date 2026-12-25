<?php
/**
 * XML Sitemap & XSL Renderer.
 *
 * @package VSA\SmartSeoSuite\Modules\Sitemap
 */

namespace VSA\SmartSeoSuite\Modules\Sitemap;

use VSA\SmartSeoSuite\Core\PostImages;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Class SitemapRenderer
 */
final class SitemapRenderer {

	/**
	 * Outputs XSL stylesheet locally (zero external CDN calls).
	 *
	 * @return void
	 */
	public static function output_xsl() {
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: text/xsl; charset=UTF-8' );
			header( 'X-Robots-Tag: noindex, follow', true );
		}

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		?>
<xsl:stylesheet version="2.0"
	xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
	xmlns:sitemap="http://www.sitemaps.org/schemas/sitemap/0.9"
	xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"
	xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"
	xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">
<xsl:output method="html" version="1.0" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html lang="en">
<head>
	<meta charset="UTF-8"/>
	<title><?php echo esc_html__( 'XML Sitemap', 'vsa-smart-seo-suite' ); ?> - <?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
	<style>
		body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1e293b; background: #f8fafc; margin: 0; padding: 24px; }
		.wrap { max-width: 1020px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 24px; }
		h1 { margin: 0 0 18px; font-size: 20px; color: #0f172a; }
		table { width: 100%; border-collapse: collapse; font-size: 13px; }
		th, td { padding: 10px 12px; border-bottom: 1px solid #e2e8f0; text-align: left; }
		th { background: #f1f5f9; font-weight: 600; color: #0f172a; }
		a { color: #1d4ed8; text-decoration: none; }
		a:hover { text-decoration: underline; }
	</style>
</head>
<body>
<div class="wrap">
	<h1><?php echo esc_html( get_bloginfo( 'name' ) ); ?> - <?php echo esc_html__( 'XML Sitemap', 'vsa-smart-seo-suite' ); ?></h1>
	<xsl:choose>
		<xsl:when test="sitemap:sitemapindex">
			<table>
				<thead><tr><th><?php echo esc_html__( 'Sitemap', 'vsa-smart-seo-suite' ); ?></th><th><?php echo esc_html__( 'Last Modified', 'vsa-smart-seo-suite' ); ?></th></tr></thead>
				<tbody>
				<xsl:for-each select="sitemap:sitemapindex/sitemap:sitemap">
					<tr>
						<td><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc"/></a></td>
						<td><xsl:value-of select="sitemap:lastmod"/></td>
					</tr>
				</xsl:for-each>
				</tbody>
			</table>
		</xsl:when>
		<xsl:otherwise>
			<table>
				<thead><tr><th><?php echo esc_html__( 'URL', 'vsa-smart-seo-suite' ); ?></th><th><?php echo esc_html__( 'Images', 'vsa-smart-seo-suite' ); ?></th><th><?php echo esc_html__( 'Last Modified', 'vsa-smart-seo-suite' ); ?></th></tr></thead>
				<tbody>
				<xsl:for-each select="sitemap:urlset/sitemap:url">
					<tr>
						<td><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc"/></a></td>
						<td><xsl:value-of select="count(image:image)"/></td>
						<td><xsl:value-of select="sitemap:lastmod"/></td>
					</tr>
				</xsl:for-each>
				</tbody>
			</table>
		</xsl:otherwise>
	</xsl:choose>
</div>
</body>
</html>
</xsl:template>
</xsl:stylesheet>
		<?php
	}

	/**
	 * Outputs a sitemap.
	 *
	 * @param string $slug Slug of the sitemap ('index', 'news', 'video', 'image', or one from SitemapModule::get_sources()).
	 * @param int    $page 1-based page number.
	 * @return bool False when there is no such sitemap.
	 */
	public static function output_xml( $slug, $page ) {
		$xml = self::get_xml( $slug, $page );
		if ( '' === $xml ) {
			return false;
		}

		$raw_view = self::is_raw_view();
		if ( ! $raw_view && self::is_browser_page_view() ) {
			$html = self::build_html_view( $xml, $slug, $page );
			if ( '' !== $html ) {
				if ( ! defined( 'DONOTCACHEPAGE' ) ) {
					define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Constant shared by page cache plugins.
				}
				if ( ! headers_sent() ) {
					status_header( 200 );
					// Never stored by any cache, so a crawler can only ever receive the XML version.
					header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
					header( 'Vary: Sec-Fetch-Dest', false );
					header( 'Content-Type: text/html; charset=UTF-8' );
					header( 'X-Robots-Tag: noindex, follow', true );
				}
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside build_html_view().
				echo $html;
				return true;
			}
		}
		if ( $raw_view ) {
			// Chrome 158+ shows a warning bar for XSL stylesheets it no longer supports.
			$xml = (string) preg_replace( '/<\?xml-stylesheet[^>]*\?>\s*/', '', $xml, 1 );
		}

		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Vary: Sec-Fetch-Dest', false );
			header( 'Content-Type: application/xml; charset=UTF-8' );
			header( 'X-Robots-Tag: noindex, follow', true );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Properly XML-escaped inside builder methods.
		echo $xml;
		return true;
	}

	/**
	 * Returns the XML of a sitemap from the cache, or builds it.
	 *
	 * @param string $slug Slug of the sitemap.
	 * @param int    $page 1-based page number.
	 * @return string Empty when there is no such sitemap.
	 */
	private static function get_xml( $slug, $page ) {
		$key     = 'vsa_seo_sm_' . $slug . '_' . $page;
		$version = VSA_SEO_VERSION . '|' . SitemapModule::cache_version();
		$cached  = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached[1] ) && $cached[0] === $version ) {
			return (string) $cached[1];
		}

		$xml = self::build_xml( $slug, $page );
		if ( '' !== $xml ) {
			// These two change although nothing is edited: a post counts as news for two days only.
			$is_short_lived = in_array( $slug, array( 'index', 'news' ), true );
			set_transient( $key, array( $version, $xml ), $is_short_lived ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
		}
		return $xml;
	}

	/**
	 * Builds the XML of a sitemap.
	 *
	 * @param string $slug Slug of the sitemap.
	 * @param int    $page 1-based page number.
	 * @return string Empty when there is no such sitemap.
	 */
	private static function build_xml( $slug, $page ) {
		if ( $page > self::count_pages( $slug ) ) {
			return '';
		}
		switch ( $slug ) {
			case 'index':
				return self::build_index_xml();
			case 'image':
				return self::build_image_xml( $page );
			case 'news':
				return self::build_news_xml();
			case 'video':
				return self::build_video_xml();
		}
		list( $kind, $name ) = SitemapModule::get_sources()[ $slug ];
		return 'post_type' === $kind ? self::build_post_type_xml( $name, $page ) : self::build_taxonomy_xml( $name, $page );
	}

	/**
	 * Returns how many pages a sitemap has.
	 *
	 * @param string $slug Slug of the sitemap.
	 * @return int 0 when there is no such sitemap.
	 */
	private static function count_pages( $slug ) {
		if ( 'image' === $slug ) {
			return self::has_images() ? max( 1, (int) ceil( count( self::find_image_posts() ) / self::per_page() ) ) : 0;
		}
		if ( in_array( $slug, array( 'index', 'news', 'video' ), true ) ) {
			return 1;
		}

		$sources = SitemapModule::get_sources();
		if ( ! isset( $sources[ $slug ] ) ) {
			return 0;
		}
		list( $kind, $name ) = $sources[ $slug ];
		if ( 'taxonomy' === $kind ) {
			$ids   = get_terms(
				array(
					'taxonomy'   => $name,
					'hide_empty' => true,
					'fields'     => 'ids',
				)
			);
			$total = is_array( $ids ) ? count( $ids ) : 0;
		} elseif ( self::is_hidden_type( $name ) ) {
			$total = count( self::find_exceptions( $name ) );
		} else {
			$counts = wp_count_posts( $name );
			$total  = isset( $counts->publish ) ? (int) $counts->publish : 0;
		}
		return max( self::lists_home( $name ) ? 1 : 0, (int) ceil( $total / self::per_page() ) );
	}

	/**
	 * Number of addresses on one page of a sitemap.
	 *
	 * @return int
	 */
	private static function per_page() {
		return max( 100, absint( Settings::get_general()['sitemap_items_per_page'] ) );
	}

	/**
	 * Whether images are listed.
	 *
	 * @return bool
	 */
	private static function has_images() {
		return ! empty( Settings::get_general()['sitemap_include_images'] );
	}

	/**
	 * Whether the home address is listed with this post type. A home page that shows the latest posts is not a
	 * page of its own in WordPress.
	 *
	 * @param string $name Post type.
	 * @return bool
	 */
	private static function lists_home( $name ) {
		return 'page' === $name && ( 'page' !== get_option( 'show_on_front' ) || ! get_option( 'page_on_front' ) );
	}

	/**
	 * Whether "No index" is chosen for all posts of a type.
	 *
	 * @param string $name Post type.
	 * @return bool
	 */
	private static function is_hidden_type( $name ) {
		return ! empty( PostMeta::default_robots( $name )['noindex'] );
	}

	/**
	 * Returns the published posts that stay in the sitemap although "No index" is chosen for their whole type.
	 *
	 * @param string $name Post type.
	 * @return array<int, int> Post IDs.
	 */
	private static function find_exceptions( $name ) {
		$args = array(
			'post_type'      => $name,
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => -1,
		);
		$ids  = get_posts(
			$args + array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Cached with the sitemap.
					array(
						'key'     => PostMeta::KEY_ROBOTS,
						'value'   => '"noindex":false',
						'compare' => 'LIKE',
					),
				),
			)
		);

		$listings = PostMeta::get_listing_pages();
		return array_values( array_unique( array_merge( $ids, $listings ? get_posts( $args + array( 'post__in' => $listings ) ) : array() ) ) );
	}

	/**
	 * Whether the raw XML was explicitly requested (?raw=1).
	 *
	 * @return bool
	 */
	private static function is_raw_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display switch on a public URL.
		return isset( $_GET['raw'] );
	}

	/**
	 * Whether a person opened the sitemap in a browser tab.
	 *
	 * Browsers send "Sec-Fetch-Dest: document" for page views. Sitemap fetchers do not, and they always get XML.
	 *
	 * @return bool
	 */
	private static function is_browser_page_view() {
		$dest  = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : '';
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return 'document' === $dest && ! preg_match( '/bot|crawl|spider|slurp|google|bing|yandex|baidu/i', $agent );
	}

	/**
	 * Builds a readable page with clickable links from sitemap XML, for people using a browser.
	 *
	 * @param string $xml  Sitemap XML.
	 * @param string $slug Slug of the sitemap.
	 * @param int    $page Page number.
	 * @return string HTML, or '' when the XML cannot be read.
	 */
	private static function build_html_view( $xml, $slug, $page ) {
		if ( ! class_exists( 'DOMDocument' ) ) {
			return '';
		}
		$dom      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $dom->loadXML( $xml, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded ) {
			return '';
		}

		$ns       = 'http://www.sitemaps.org/schemas/sitemap/0.9';
		$is_index = 'index' === $slug;
		$media    = array(
			'image' => array( 'http://www.google.com/schemas/sitemap-image/1.1', 'image', __( 'Images', 'vsa-smart-seo-suite' ) ),
			'video' => array( 'http://www.google.com/schemas/sitemap-video/1.1', 'video', __( 'Videos', 'vsa-smart-seo-suite' ) ),
		);
		$columns  = array();
		foreach ( $media as $key => $def ) {
			if ( $dom->getElementsByTagNameNS( $def[0], $def[1] )->length > 0 ) {
				$columns[ $key ] = $def;
			}
		}
		$items    = $dom->getElementsByTagNameNS( $ns, $is_index ? 'sitemap' : 'url' );
		$has_date = $dom->getElementsByTagNameNS( $ns, 'lastmod' )->length > 0;

		$rows = '';
		foreach ( $items as $item ) {
			$loc_node = $item->getElementsByTagNameNS( $ns, 'loc' )->item( 0 );
			$mod_node = $item->getElementsByTagNameNS( $ns, 'lastmod' )->item( 0 );
			$loc      = $loc_node ? trim( $loc_node->textContent ) : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			$time     = $mod_node ? strtotime( trim( $mod_node->textContent ) ) : false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			$rows    .= '<tr><td><a href="' . esc_url( $loc ) . '">' . esc_html( $loc ) . '</a></td>';
			foreach ( $columns as $def ) {
				$rows .= '<td>' . esc_html( (string) $item->getElementsByTagNameNS( $def[0], $def[1] )->length ) . '</td>';
			}
			if ( $has_date ) {
				$rows .= '<td>' . esc_html( $time ? (string) wp_date( 'Y-m-d H:i', $time ) : '' ) . '</td>';
			}
			$rows .= "</tr>\n";
		}

		$head = '<th>' . esc_html( $is_index ? __( 'Sitemap', 'vsa-smart-seo-suite' ) : __( 'URL', 'vsa-smart-seo-suite' ) ) . '</th>';
		foreach ( $columns as $def ) {
			$head .= '<th>' . esc_html( $def[2] ) . '</th>';
		}
		if ( $has_date ) {
			$head .= '<th>' . esc_html__( 'Last Modified', 'vsa-smart-seo-suite' ) . '</th>';
		}

		/* translators: %d: number of links listed. */
		$count = sprintf( _n( '%d link', '%d links', $items->length, 'vsa-smart-seo-suite' ), $items->length );
		$nav   = '<a href="' . esc_url( add_query_arg( 'raw', '1', SitemapModule::get_url( $slug, $page ) ) ) . '">' . esc_html__( 'View raw XML', 'vsa-smart-seo-suite' ) . '</a>';
		if ( ! $is_index ) {
			$nav = '<a href="' . esc_url( SitemapModule::get_url() ) . '">' . esc_html__( 'Sitemap index', 'vsa-smart-seo-suite' ) . '</a> &#183; ' . $nav;
		}

		return '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="UTF-8"/><meta name="viewport" content="width=device-width, initial-scale=1"/>'
			. '<title>' . esc_html__( 'XML Sitemap', 'vsa-smart-seo-suite' ) . ' - ' . esc_html( get_bloginfo( 'name' ) ) . '</title><style>'
			. 'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1e293b;background:#f8fafc;margin:0;padding:24px}'
			. '.wrap{max-width:1020px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:24px;box-sizing:border-box}'
			. 'h1{margin:0 0 6px;font-size:20px;color:#0f172a}p{margin:0 0 18px;font-size:13px;color:#64748b}table{width:100%;border-collapse:collapse;font-size:13px}'
			. 'th,td{padding:10px 12px;border-bottom:1px solid #e2e8f0;text-align:left;vertical-align:top}th{background:#f1f5f9;color:#0f172a}'
			. 'td:first-child{overflow-wrap:anywhere}td:not(:first-child),th{white-space:nowrap}a{color:#1d4ed8;text-decoration:none}a:hover{text-decoration:underline}'
			. '@media(max-width:600px){body{padding:8px}.wrap{padding:14px}th,td{padding:8px 6px}td:not(:first-child),th{white-space:normal}}'
			. '</style></head><body><div class="wrap"><h1>' . esc_html( get_bloginfo( 'name' ) ) . ' - ' . esc_html__( 'XML Sitemap', 'vsa-smart-seo-suite' ) . '</h1>'
			. '<p>' . esc_html( $count ) . ' &#183; ' . $nav . '</p><table><thead><tr>' . $head . "</tr></thead><tbody>\n" . $rows . '</tbody></table></div></body></html>';
	}

	/**
	 * Escapes text for XML. HTML entities such as &hellip; are not defined in XML, so they become real characters first.
	 *
	 * @param string $text Text that may hold HTML entities.
	 * @return string
	 */
	private static function xml_text( $text ) {
		$text = html_entity_decode( wp_check_invalid_utf8( (string) $text, true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text );
		return htmlspecialchars( $text, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	/**
	 * Builds XML header + stylesheet processing instruction.
	 *
	 * @return string
	 */
	private static function xml_header() {
		$path = get_option( 'permalink_structure' ) ? '/vsa-sitemap.xsl' : '/?vsa_seo_sitemap_xsl=1';
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<?xml-stylesheet type="text/xsl" href="' . esc_url( home_url( $path ) ) . '"?>' . "\n";
	}

	/**
	 * Builds one entry of the sitemap index.
	 *
	 * @param string $slug    Slug of the sitemap.
	 * @param int    $page    Page number.
	 * @param string $lastmod Date in UTC as stored in the database, or ''.
	 * @return string
	 */
	private static function index_entry( $slug, $page, $lastmod ) {
		return "\t<sitemap>\n\t\t<loc>" . esc_url( SitemapModule::get_url( $slug, $page ) ) . "</loc>\n" . self::lastmod( $lastmod ) . "\t</sitemap>\n";
	}

	/**
	 * Builds the date of an entry.
	 *
	 * @param string $date Date in UTC as stored in the database, or ''.
	 * @return string
	 */
	private static function lastmod( $date ) {
		$time = $date ? strtotime( $date . ' UTC' ) : false;
		return $time ? "\t\t<lastmod>" . gmdate( DATE_W3C, $time ) . "</lastmod>\n" : '';
	}

	/**
	 * Builds the image tags of an entry.
	 *
	 * @param array<int, string> $images Image addresses.
	 * @return string
	 */
	private static function image_tags( array $images ) {
		$out = '';
		foreach ( $images as $url ) {
			$out .= "\t\t<image:image>\n\t\t\t<image:loc>" . esc_url( $url ) . "</image:loc>\n\t\t</image:image>\n";
		}
		return $out;
	}

	/**
	 * Builds the sitemap index. Only sitemaps that have entries are listed.
	 *
	 * @return string
	 */
	private static function build_index_xml() {
		$latest = (string) get_lastpostmodified( 'gmt' );
		$out    = self::xml_header() . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach ( SitemapModule::get_sources() as $slug => $source ) {
			$changed = 'post_type' === $source[0] ? (string) get_lastpostmodified( 'gmt', $source[1] ) : '';
			$pages   = self::count_pages( $slug );
			for ( $page = 1; $page <= $pages; $page++ ) {
				$out .= self::index_entry( $slug, $page, '' !== $changed ? $changed : $latest );
			}
		}

		if ( self::has_images() ) {
			$pages = (int) ceil( count( self::find_image_posts() ) / self::per_page() );
			for ( $page = 1; $page <= $pages; $page++ ) {
				$out .= self::index_entry( 'image', $page, $latest );
			}
		}

		foreach ( array( 'news', 'video' ) as $slug ) {
			if ( false !== strpos( self::get_xml( $slug, 1 ), '<url>' ) ) {
				$out .= self::index_entry( $slug, 1, $latest );
			}
		}

		return $out . '</sitemapindex>';
	}

	/**
	 * Whether a post does not belong in a sitemap: it is set to "No index", protected by a password, redirected,
	 * or a copy of another page.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private static function is_excluded( \WP_Post $post ) {
		if ( '' !== $post->post_password || PostMeta::is_noindex( $post->ID ) ) {
			return true;
		}
		$redirect = PostMeta::decode_input( get_post_meta( $post->ID, PostMeta::KEY_REDIRECT, true ) );
		if ( ! empty( $redirect['enabled'] ) && ! empty( $redirect['destination_url'] ) ) {
			return true;
		}
		$canonical = (string) get_post_meta( $post->ID, PostMeta::KEY_CANONICAL, true );
		return '' !== $canonical && untrailingslashit( $canonical ) !== untrailingslashit( (string) get_permalink( $post ) );
	}

	/**
	 * Builds the sitemap of a post type (one page).
	 *
	 * @param string $post_type Post type slug.
	 * @param int    $page      1-based page number.
	 * @return string
	 */
	private static function build_post_type_xml( $post_type, $page ) {
		$args = array(
			'post_type'              => $post_type,
			'post_status'            => 'publish',
			'posts_per_page'         => self::per_page(),
			'paged'                  => $page,
			'orderby'                => array(
				'modified' => 'DESC',
				'ID'       => 'DESC',
			),
			'ignore_sticky_posts'    => true, // Otherwise sticky (often old) posts are pushed to the top of page 1.
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);
		if ( self::is_hidden_type( $post_type ) ) {
			$exceptions       = self::find_exceptions( $post_type );
			$args['post__in'] = $exceptions ? $exceptions : array( 0 );
		}
		$query      = new \WP_Query( $args );
		$has_images = self::has_images();
		if ( $has_images ) {
			update_post_thumbnail_cache( $query );
		}

		$out = self::xml_header() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
		if ( 1 === $page && self::lists_home( $post_type ) ) {
			$out .= "\t<url>\n\t\t<loc>" . esc_url( home_url( '/' ) ) . "</loc>\n" . self::lastmod( (string) get_lastpostmodified( 'gmt', 'post' ) ) . "\t</url>\n";
		}
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post || self::is_excluded( $post ) ) {
				continue;
			}
			$out .= "\t<url>\n\t\t<loc>" . esc_url( (string) get_permalink( $post ) ) . "</loc>\n" . self::lastmod( $post->post_modified_gmt );
			$out .= $has_images ? self::image_tags( PostImages::get_all( $post ) ) : '';
			$out .= "\t</url>\n";
		}
		return $out . '</urlset>';
	}

	/**
	 * Builds the sitemap of a taxonomy (one page).
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @param int    $page     1-based page number.
	 * @return string
	 */
	private static function build_taxonomy_xml( $taxonomy, $page ) {
		$per_page = self::per_page();
		$terms    = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => $per_page,
				'offset'     => ( $page - 1 ) * $per_page,
			)
		);

		$out = self::xml_header() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) ) {
				$out .= "\t<url>\n\t\t<loc>" . esc_url( $link ) . "</loc>\n\t</url>\n";
			}
		}
		return $out . '</urlset>';
	}

	/**
	 * Builds the Google News sitemap (posts published in the last 48 hours).
	 *
	 * @return string
	 */
	private static function build_news_xml() {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Google News sitemap allows up to 1000 items.
				'date_query'     => array( array( 'after' => '48 hours ago' ) ),
			)
		);
		$lang  = substr( get_bloginfo( 'language' ), 0, 2 );

		$out = self::xml_header() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
		foreach ( $posts as $post ) {
			if ( self::is_excluded( $post ) ) {
				continue;
			}
			$out .= "\t<url>\n\t\t<loc>" . esc_url( (string) get_permalink( $post ) ) . "</loc>\n";
			$out .= "\t\t<news:news>\n";
			$out .= "\t\t\t<news:publication>\n";
			$out .= "\t\t\t\t<news:name>" . self::xml_text( get_bloginfo( 'name' ) ) . "</news:name>\n";
			$out .= "\t\t\t\t<news:language>" . esc_html( $lang ? $lang : 'en' ) . "</news:language>\n";
			$out .= "\t\t\t</news:publication>\n";
			$out .= "\t\t\t<news:publication_date>" . esc_html( (string) get_the_date( DATE_W3C, $post ) ) . "</news:publication_date>\n";
			$out .= "\t\t\t<news:title>" . self::xml_text( Variables::plain_title( $post ) ) . "</news:title>\n";
			$out .= "\t\t</news:news>\n\t</url>\n";
		}
		return $out . '</urlset>';
	}

	/**
	 * Finds published posts by their content or one of their fields, last modified first.
	 *
	 * @param string $first      Pattern to look for in the content.
	 * @param string $second     Another pattern.
	 * @param string $meta_key   Field to look at as well.
	 * @param string $meta_value Pattern for the value of the field.
	 * @return array<int, int> Post IDs.
	 */
	private static function find_posts( $first, $second, $meta_key, $meta_value ) {
		global $wpdb;
		// ",post,page," for an INSTR() match, which works on MySQL, MariaDB and SQLite.
		$types = ',' . implode( ',', SitemapModule::get_public_post_types() ) . ',';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The sitemap itself is cached.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM %i p WHERE p.post_status = 'publish' AND p.post_password = '' AND INSTR( %s, CONCAT( ',', p.post_type, ',' ) ) > 0 AND ( p.post_content LIKE %s OR p.post_content LIKE %s OR EXISTS ( SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value LIKE %s AND m.meta_value NOT IN ( '', '0' ) ) ) ORDER BY p.post_modified_gmt DESC, p.ID DESC",
				$wpdb->posts,
				$types,
				$first,
				$second,
				$wpdb->postmeta,
				$meta_key,
				$meta_value
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Loads posts in the given order.
	 *
	 * @param array<int, int> $ids Post IDs.
	 * @return array<int, \WP_Post>
	 */
	private static function load_posts( array $ids ) {
		if ( ! $ids ) {
			return array();
		}
		$query = new \WP_Query(
			array(
				'post__in'               => $ids,
				'post_type'              => 'any',
				'post_status'            => 'publish',
				'orderby'                => 'post__in',
				'posts_per_page'         => count( $ids ),
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		update_post_thumbnail_cache( $query );
		return $query->posts;
	}

	/**
	 * Finds the published posts that have at least one image.
	 *
	 * @return array<int, int> Post IDs.
	 */
	private static function find_image_posts() {
		return self::find_posts( '%<img%', '%<img%', '_thumbnail_id', '%' );
	}

	/**
	 * Builds the image sitemap (one page).
	 *
	 * @param int $page 1-based page number.
	 * @return string
	 */
	private static function build_image_xml( $page ) {
		$per_page = self::per_page();
		$out      = self::xml_header() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
		foreach ( self::load_posts( array_slice( self::find_image_posts(), ( $page - 1 ) * $per_page, $per_page ) ) as $post ) {
			$images = self::is_excluded( $post ) ? array() : PostImages::get_all( $post );
			if ( $images ) {
				$out .= "\t<url>\n\t\t<loc>" . esc_url( (string) get_permalink( $post ) ) . "</loc>\n" . self::image_tags( $images ) . "\t</url>\n";
			}
		}
		return $out . '</urlset>';
	}

	/**
	 * Builds the video sitemap from VideoObject schemas and embedded YouTube or Vimeo videos.
	 *
	 * @return string
	 */
	private static function build_video_xml() {
		$out = self::xml_header() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";
		$ids = self::find_posts( '%youtu%', '%vimeo.com%', PostMeta::KEY_SCHEMA, '%VideoObject%' );
		foreach ( self::load_posts( array_slice( $ids, 0, 1000 ) ) as $post ) {
			$videos = self::is_excluded( $post ) ? array() : self::extract_post_videos( $post );
			if ( ! $videos ) {
				continue;
			}
			$out .= "\t<url>\n\t\t<loc>" . esc_url( (string) get_permalink( $post ) ) . "</loc>\n";
			foreach ( $videos as $video ) {
				$out .= "\t\t<video:video>\n";
				$out .= "\t\t\t<video:thumbnail_loc>" . esc_url( $video['thumb'] ) . "</video:thumbnail_loc>\n";
				$out .= "\t\t\t<video:title>" . self::xml_text( $video['title'] ) . "</video:title>\n";
				$out .= "\t\t\t<video:description>" . self::xml_text( $video['desc'] ) . "</video:description>\n";
				$out .= "\t\t\t<video:{$video['tag']}>" . esc_url( $video['url'] ) . "</video:{$video['tag']}>\n";
				$out .= "\t\t</video:video>\n";
			}
			$out .= "\t</url>\n";
		}
		return $out . '</urlset>';
	}

	/**
	 * Extracts video metadata from VideoObject schema or YouTube/Vimeo embeds.
	 *
	 * @param \WP_Post $post Post object.
	 * @return array<int, array{thumb: string, title: string, desc: string, tag: string, url: string}>
	 */
	private static function extract_post_videos( \WP_Post $post ) {
		$videos  = array();
		$context = array( 'post' => $post );
		$images  = PostImages::get_all( $post );
		$title   = Variables::plain_title( $post );
		$desc    = Variables::replace( (string) get_post_meta( $post->ID, PostMeta::KEY_DESCRIPTION, true ), $context );
		$desc    = '' !== $desc ? $desc : Variables::replace( '%excerpt%', $context );
		$desc    = '' !== $desc ? $desc : $title;

		foreach ( PostMeta::decode_input( get_post_meta( $post->ID, PostMeta::KEY_SCHEMA, true ) ) as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['type'] ) || 'VideoObject' !== $entry['type'] ) {
				continue;
			}
			$fields = array();
			foreach ( array( 'name', 'description', 'thumbnailUrl', 'embedUrl', 'contentUrl' ) as $field ) {
				$fields[ $field ] = isset( $entry['fields'][ $field ] ) ? Variables::replace( (string) $entry['fields'][ $field ], $context ) : '';
			}
			$thumb = '' !== $fields['thumbnailUrl'] ? $fields['thumbnailUrl'] : ( $images[0] ?? '' );
			$url   = '' !== $fields['embedUrl'] ? $fields['embedUrl'] : $fields['contentUrl'];
			if ( '' !== $thumb && '' !== $url ) {
				$videos[] = array(
					'thumb' => $thumb,
					'title' => '' !== $fields['name'] ? $fields['name'] : $title,
					'desc'  => '' !== $fields['description'] ? $fields['description'] : $desc,
					'tag'   => '' !== $fields['embedUrl'] ? 'player_loc' : 'content_loc', // A page that plays the video, or the video file.
					'url'   => $url,
				);
			}
		}
		if ( $videos ) {
			return $videos;
		}

		// A link to a video does not put the video on the page.
		$content = (string) preg_replace( '~<a\s.*?</a>~is', '', $post->post_content );
		$thumb   = has_post_thumbnail( $post ) && $images ? $images[0] : '';
		if ( preg_match( '~(?:youtube(?:-nocookie)?\.com/(?:(?:embed|shorts|live|v)/|watch\?(?:[^"\'\s<>]*?[&;])?v=)|youtu\.be/)(?!videoseries)([\w-]{11})(?![\w-])~i', $content, $match ) ) {
			$thumb = '' !== $thumb ? $thumb : 'https://i.ytimg.com/vi/' . $match[1] . '/hqdefault.jpg';
			$url   = 'https://www.youtube.com/embed/' . $match[1];
		} elseif ( $images && preg_match( '~vimeo\.com/(?:video/|channels/[\w-]+/|groups/[\w-]+/videos/)?(\d{6,})~i', $content, $match ) ) {
			// Google needs a picture, and the address of a Vimeo video does not tell where its picture is.
			$thumb = $images[0];
			$url   = 'https://player.vimeo.com/video/' . $match[1];
		} else {
			return array();
		}
		return array(
			array(
				'thumb' => $thumb,
				'title' => $title,
				'desc'  => $desc,
				'tag'   => 'player_loc',
				'url'   => $url,
			),
		);
	}
}
