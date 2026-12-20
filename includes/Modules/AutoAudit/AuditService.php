<?php
/**
 * Auto SEO Audit: queries, image checks and (opt-in) fixes.
 *
 * @package VSA\SmartSeoSuite\Modules\AutoAudit
 */

namespace VSA\SmartSeoSuite\Modules\AutoAudit;

use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Class AuditService
 */
final class AuditService {

	public const META_MISSING_ALT = '_vsa_seo_audit_missing_alt';
	public const META_AUDITED_AT  = '_vsa_seo_audit_time';
	public const META_UNDO        = '_vsa_seo_audit_undo';

	/**
	 * Post statuses covered by the audit.
	 *
	 * @return string[]
	 */
	public static function statuses() {
		$cfg = Settings::get_audit();
		return ! empty( $cfg['include_drafts'] ) ? array( 'publish', 'draft', 'pending', 'future', 'private' ) : array( 'publish', 'future', 'private' );
	}

	/**
	 * Post types covered by the audit.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$cfg    = Settings::get_audit();
		$public = array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) );
		$types  = array_values( array_intersect( (array) $cfg['post_types'], $public ) );
		return $types ? $types : array( 'post', 'page' );
	}

	/**
	 * Base query arguments.
	 *
	 * @return array<string, mixed>
	 */
	private static function base_args() {
		return array(
			'post_type'              => self::post_types(),
			'post_status'            => self::statuses(),
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'update_post_term_cache' => false,
		);
	}

	/**
	 * Unscored meta query (missing or zero).
	 *
	 * @return array<mixed>
	 */
	private static function unscored_meta() {
		return array(
			'relation' => 'OR',
			array(
				'key'     => PostMeta::KEY_SCORE,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => PostMeta::KEY_SCORE,
				'value'   => 0,
				'type'    => 'NUMERIC',
				'compare' => '=',
			),
		);
	}

	/**
	 * Counts for the summary cards.
	 *
	 * @return array<string, int>
	 */
	public static function summary() {
		$count    = static function ( array $extra ) {
			$q = new \WP_Query(
				array_merge(
					self::base_args(),
					array(
						'posts_per_page' => 1,
						'fields'         => 'ids',
					),
					$extra
				)
			);
			return (int) $q->found_posts;
		};
		$total    = $count( array() );
		$unscored = $count( array( 'meta_query' => self::unscored_meta() ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$alt      = $count(
			array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => self::META_MISSING_ALT,
						'value'   => 0,
						'type'    => 'NUMERIC',
						'compare' => '>',
					),
				),
			)
		);
		$audited  = $count(
			array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => self::META_AUDITED_AT,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		return array(
			'total'     => $total,
			'unscored'  => $unscored,
			'scored'    => max( 0, $total - $unscored ),
			'audited'   => $audited,
			'alt_posts' => $alt,
		);
	}

	/**
	 * Next batch of posts for the browser to score.
	 *
	 * @param string $mode     unscored|all.
	 * @param int    $after_id Return posts with ID greater than this.
	 * @param int    $limit    Batch size.
	 * @param int[]  $ids      Explicit IDs (list screen).
	 * @param bool   $ids_only Return only ID, title and edit link (light request).
	 * @return array<int, array<string, mixed>>
	 */
	public static function batch( $mode, $after_id, $limit, array $ids = array(), $ids_only = false ) {
		$args = array_merge(
			self::base_args(),
			array(
				'posts_per_page' => max( 1, min( 10, $limit ) ),
				'no_found_rows'  => true,
			)
		);
		if ( $ids ) {
			$args['post__in'] = $ids;
		} else {
			$args['post_status'] = self::statuses();
			if ( $after_id > 0 ) {
				$args['_vsa_after_id'] = $after_id;
			}
			if ( 'unscored' === $mode ) {
				$args['meta_query'] = self::unscored_meta(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			}
		}

		$filter = static function ( $where, $query ) {
			global $wpdb;
			$after = (int) $query->get( '_vsa_after_id' );
			if ( $after > 0 ) {
				$where .= $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			return $where;
		};
		add_filter( 'posts_where', $filter, 10, 2 );
		$q = new \WP_Query( $args );
		remove_filter( 'posts_where', $filter, 10 );

		$out = array();
		foreach ( $q->posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$out[] = $ids_only ? array(
				'id'       => (int) $post->ID,
				'title'    => self::plain_title( $post ),
				'editLink' => get_edit_post_link( $post->ID, 'raw' ),
			) : self::describe( $post );
		}
		return $out;
	}

	/**
	 * Data the browser needs to score one post with the same analyzer as the editor.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	public static function describe( \WP_Post $post ) {
		$kw   = PostMeta::decode_input( get_post_meta( $post->ID, PostMeta::KEY_KEYWORDS, true ) );
		$imgs = self::image_report( $post );
		return array(
			'id'        => (int) $post->ID,
			'title'     => self::plain_title( $post ),
			'status'    => $post->post_status,
			'type'      => $post->post_type,
			'slug'      => '' !== $post->post_name ? $post->post_name : sanitize_title( $post->post_title ),
			'content'   => (string) $post->post_content,
			'excerpt'   => (string) $post->post_excerpt,
			'primary'   => isset( $kw['primary'] ) ? (string) $kw['primary'] : '',
			'secondary' => isset( $kw['secondary'] ) && is_array( $kw['secondary'] ) ? array_values( $kw['secondary'] ) : array(),
			'pillar'    => '1' === (string) get_post_meta( $post->ID, PostMeta::KEY_PILLAR, true ),
			'seoTitle'  => (string) get_post_meta( $post->ID, PostMeta::KEY_TITLE, true ),
			'seoDesc'   => (string) get_post_meta( $post->ID, PostMeta::KEY_DESCRIPTION, true ),
			'score'     => absint( get_post_meta( $post->ID, PostMeta::KEY_SCORE, true ) ),
			'images'    => $imgs,
			'editLink'  => get_edit_post_link( $post->ID, 'raw' ),
		);
	}

	/**
	 * Post title as plain text (no HTML entities such as &#8217;).
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function plain_title( \WP_Post $post ) {
		return html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Scoring context shared by all posts.
	 *
	 * @return array<string, string>
	 */
	public static function context() {
		$titles = Settings::get_titles();
		return array(
			'siteUrl'           => home_url( '/' ),
			'siteName'          => get_bloginfo( 'name' ),
			'siteDesc'          => get_bloginfo( 'description' ),
			'separator'         => (string) $titles['separator'],
			'postTitleTemplate' => (string) $titles['post_title'],
			'pageTitleTemplate' => (string) $titles['page_title'],
			'postDescTemplate'  => (string) $titles['post_description'],
			'pageDescTemplate'  => (string) $titles['page_description'],
		);
	}

	/**
	 * Whether an <img> tag has a usable alt attribute.
	 *
	 * @param string $tag Image tag.
	 * @return bool
	 */
	private static function tag_has_alt( $tag ) {
		if ( preg_match( '/\salt\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $m ) ) {
			$val = '' !== $m[1] ? $m[1] : ( $m[2] ?? '' );
			return '' !== trim( $val );
		}
		return false;
	}

	/**
	 * Image alt report for one post.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, int|bool>
	 */
	public static function image_report( \WP_Post $post ) {
		$total   = 0;
		$missing = 0;
		if ( preg_match_all( '/<img\b[^>]*>/i', (string) $post->post_content, $m ) ) {
			foreach ( $m[0] as $tag ) {
				++$total;
				if ( ! self::tag_has_alt( $tag ) ) {
					++$missing;
				}
			}
		}
		$thumb_id         = (int) get_post_thumbnail_id( $post->ID );
		$featured_missing = $thumb_id > 0 && '' === trim( (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) );
		return array(
			'embedded'        => $total,
			'missing'         => $missing,
			'hasFeatured'     => $thumb_id > 0,
			'featuredMissing' => $featured_missing,
		);
	}

	/**
	 * Stores a score computed in the browser plus a fresh server-side image check.
	 *
	 * @param int $post_id  Post ID.
	 * @param int $score    SEO score 0-100.
	 * @param int $insights Insights score 0-100.
	 * @return array<string, mixed>|null
	 */
	public static function save_result( $post_id, $score, $insights ) {
		$post = get_post( $post_id );
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			return null;
		}
		PostMeta::store( $post_id, PostMeta::KEY_SCORE, PostMeta::sanitize_score( $score ) );
		PostMeta::store( $post_id, PostMeta::KEY_INSIGHTS_SCORE, PostMeta::sanitize_score( $insights ) );
		$imgs  = self::image_report( $post );
		$count = (int) $imgs['missing'] + ( $imgs['featuredMissing'] ? 1 : 0 );
		update_post_meta( $post_id, self::META_MISSING_ALT, $count );
		update_post_meta( $post_id, self::META_AUDITED_AT, time() );
		return array(
			'id'         => (int) $post_id,
			'score'      => PostMeta::sanitize_score( $score ),
			'missingAlt' => $count,
		);
	}

	/**
	 * Posts that still have images without alt text.
	 *
	 * @param int $page     Page.
	 * @param int $per_page Per page.
	 * @return array<string, mixed>
	 */
	public static function issues( $page, $per_page ) {
		$q     = new \WP_Query(
			array_merge(
				self::base_args(),
				array(
					'posts_per_page' => $per_page,
					'paged'          => max( 1, $page ),
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'     => self::META_MISSING_ALT,
							'value'   => 0,
							'type'    => 'NUMERIC',
							'compare' => '>',
						),
					),
				)
			)
		);
		$items = array();
		foreach ( $q->posts as $post ) {
			$imgs  = self::image_report( $post );
			$count = (int) $imgs['missing'] + ( $imgs['featuredMissing'] ? 1 : 0 );
			if ( 0 === $count ) {
				// Fixed elsewhere (for example in the editor): keep the list honest.
				update_post_meta( $post->ID, self::META_MISSING_ALT, 0 );
				continue;
			}
			$items[] = array(
				'id'              => (int) $post->ID,
				'title'           => self::plain_title( $post ),
				'type'            => $post->post_type,
				'status'          => $post->post_status,
				'missing'         => (int) $imgs['missing'],
				'featuredMissing' => (bool) $imgs['featuredMissing'],
				'canUndo'         => '' !== (string) get_post_meta( $post->ID, self::META_UNDO, true ),
				'editLink'        => get_edit_post_link( $post->ID, 'raw' ),
			);
		}
		$fixed = array();
		$fq    = new \WP_Query(
			array_merge(
				self::base_args(),
				array(
					'posts_per_page' => 20,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'no_found_rows'  => true,
					'meta_key'       => self::META_UNDO, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				)
			)
		);
		foreach ( $fq->posts as $post ) {
			$fixed[] = array(
				'id'       => (int) $post->ID,
				'title'    => self::plain_title( $post ),
				'type'     => $post->post_type,
				'editLink' => get_edit_post_link( $post->ID, 'raw' ),
			);
		}
		return array(
			'items' => $items,
			'fixed' => $fixed,
			'total' => (int) $q->found_posts,
			'pages' => (int) $q->max_num_pages,
			'page'  => max( 1, $page ),
		);
	}

	/**
	 * Builds alt text for an image.
	 *
	 * @param int      $att_id Attachment ID (0 when unknown).
	 * @param string   $src    Image URL.
	 * @param \WP_Post $post   Post being fixed.
	 * @return string
	 */
	private static function make_alt( $att_id, $src, \WP_Post $post ) {
		if ( $att_id > 0 ) {
			$existing = trim( (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true ) );
			if ( '' !== $existing ) {
				return $existing;
			}
		}
		$candidate = $att_id > 0 ? (string) get_the_title( $att_id ) : '';
		if ( '' === $candidate && '' !== $src ) {
			$path      = (string) wp_parse_url( $src, PHP_URL_PATH );
			$candidate = pathinfo( $path, PATHINFO_FILENAME );
			$candidate = (string) preg_replace( '/-\d+x\d+$/', '', $candidate );
		}
		$candidate = trim( (string) preg_replace( '/\s+/', ' ', str_replace( array( '-', '_' ), ' ', $candidate ) ) );
		$generic   = '' === $candidate
			|| strlen( $candidate ) < 4
			|| preg_match( '/^(img|dsc|dscn|image|images|photo|pic|picture|screenshot|screen shot|scan|untitled|wp|download)?[\s]*[\d\s]*$/i', $candidate )
			|| preg_match( '/^[0-9a-f\s]{12,}$/i', $candidate );
		if ( $generic ) {
			$kw        = PostMeta::decode_input( get_post_meta( $post->ID, PostMeta::KEY_KEYWORDS, true ) );
			$candidate = ! empty( $kw['primary'] ) ? (string) $kw['primary'] : self::plain_title( $post );
		}
		$candidate = trim( wp_strip_all_tags( $candidate ) );
		// Cut by characters, never bytes, so titles in any script stay valid text.
		if ( mb_strlen( $candidate, 'UTF-8' ) > 125 ) {
			$candidate = rtrim( mb_substr( $candidate, 0, 125, 'UTF-8' ) );
		}
		if ( '' === wp_check_invalid_utf8( $candidate ) ) {
			return '';
		}
		return ucfirst( $candidate );
	}

	/**
	 * Meta description built from the excerpt or opening text.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function make_description( \WP_Post $post ) {
		$text = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
		$text = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $text ) ) ) );
		if ( mb_strlen( $text, 'UTF-8' ) < 40 ) {
			return '';
		}
		if ( mb_strlen( $text, 'UTF-8' ) > 155 ) {
			$cut  = mb_substr( $text, 0, 155, 'UTF-8' );
			$pos  = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
			$text = rtrim( false !== $pos && $pos > 100 ? mb_substr( $cut, 0, $pos, 'UTF-8' ) : $cut, ' ,;:-' ) . '...';
		}
		return $text;
	}

	/**
	 * Plans or applies the opt-in fixes for one post.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $dry_run Only report what would change.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function fix_post( $post_id, $dry_run ) {
		$post = get_post( $post_id );
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'vsa_seo_forbidden', __( 'You cannot edit this post.', 'vsa-smart-seo-suite' ), array( 'status' => 403 ) );
		}
		$cfg     = Settings::get_audit();
		$changes = array(
			'alt'         => array(),
			'description' => '',
		);
		$undo    = array(
			'content' => null,
			'desc'    => false,
			'atts'    => array(),
		);

		if ( ! empty( $cfg['allow_alt_fix'] ) ) {
			$content     = (string) $post->post_content;
			$new_content = preg_replace_callback(
				'/<img\b[^>]*>/i',
				static function ( $m ) use ( $post, $dry_run, &$changes, &$undo ) {
					$tag = $m[0];
					if ( self::tag_has_alt( $tag ) ) {
						return $tag;
					}
					$att_id = 0;
					if ( preg_match( '/wp-image-(\d+)/', $tag, $c ) ) {
						$att_id = (int) $c[1];
					}
					$src = preg_match( '/\ssrc\s*=\s*["\']([^"\']+)["\']/i', $tag, $s ) ? $s[1] : '';
					$alt = self::make_alt( $att_id, $src, $post );
					if ( '' === trim( esc_attr( $alt ) ) ) {
						return $tag;
					}
					$changes['alt'][] = array(
						'where' => 'content',
						'alt'   => $alt,
					);
					if ( $att_id > 0 && '' === trim( (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true ) ) ) {
						$undo['atts'][ $att_id ] = true;
						if ( ! $dry_run ) {
							update_post_meta( $att_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
						}
					}
					$attr = ' alt="' . esc_attr( $alt ) . '"';
					if ( preg_match( '/\salt\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', $tag ) ) {
						return preg_replace( '/\salt\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', $attr, $tag, 1 );
					}
					return (string) preg_replace( '/^<img\b/i', '<img' . $attr, $tag, 1 );
				},
				$content
			);
			if ( null !== $new_content && $new_content !== $content ) {
				$undo['content'] = $content;
				if ( ! $dry_run ) {
					self::write_content( $post_id, $new_content );
				}
			}

			$thumb = (int) get_post_thumbnail_id( $post_id );
			if ( $thumb > 0 && '' === trim( (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) ) ) {
				$alt = self::make_alt( $thumb, '', $post );
				if ( '' !== $alt ) {
					$changes['alt'][]       = array(
						'where' => 'featured',
						'alt'   => $alt,
					);
					$undo['atts'][ $thumb ] = true;
					if ( ! $dry_run ) {
						update_post_meta( $thumb, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
					}
				}
			}
		}

		if ( ! empty( $cfg['allow_desc_fix'] ) && '' === trim( (string) get_post_meta( $post_id, PostMeta::KEY_DESCRIPTION, true ) ) ) {
			$desc = self::make_description( $post );
			if ( '' !== $desc ) {
				$changes['description'] = $desc;
				$undo['desc']           = true;
				if ( ! $dry_run ) {
					PostMeta::store( $post_id, PostMeta::KEY_DESCRIPTION, sanitize_textarea_field( $desc ) );
				}
			}
		}

		if ( ! $dry_run && ( $changes['alt'] || '' !== $changes['description'] ) ) {
			$undo['atts'] = array_keys( $undo['atts'] );
			update_post_meta( $post_id, self::META_UNDO, wp_slash( wp_json_encode( $undo ) ) );
			$fresh = get_post( $post_id );
			if ( $fresh ) {
				$imgs = self::image_report( $fresh );
				update_post_meta( $post_id, self::META_MISSING_ALT, (int) $imgs['missing'] + ( $imgs['featuredMissing'] ? 1 : 0 ) );
			}
		}

		$changes['id']    = (int) $post_id;
		$changes['title'] = self::plain_title( $post );
		return $changes;
	}

	/**
	 * Writes post content directly, without running other plugins' save hooks
	 * (some of them print scripts or redirect, which breaks the REST answer).
	 * Our own undo record keeps the previous content.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content New content.
	 * @return void
	 */
	private static function write_content( $post_id, $content ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => (int) $post_id ), array( '%s' ), array( '%d' ) );
		clean_post_cache( (int) $post_id );
	}

	/**
	 * Reverses the last fix applied to a post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool|\WP_Error
	 */
	public static function undo_post( $post_id ) {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'vsa_seo_forbidden', __( 'You cannot edit this post.', 'vsa-smart-seo-suite' ), array( 'status' => 403 ) );
		}
		$raw  = (string) get_post_meta( $post_id, self::META_UNDO, true );
		$undo = json_decode( $raw, true );
		if ( ! is_array( $undo ) ) {
			return new \WP_Error( 'vsa_seo_no_undo', __( 'Nothing to undo for this post.', 'vsa-smart-seo-suite' ), array( 'status' => 404 ) );
		}
		if ( isset( $undo['content'] ) && is_string( $undo['content'] ) ) {
			self::write_content( $post_id, $undo['content'] );
		}
		foreach ( (array) ( $undo['atts'] ?? array() ) as $att_id ) {
			delete_post_meta( (int) $att_id, '_wp_attachment_image_alt' );
		}
		if ( ! empty( $undo['desc'] ) ) {
			delete_post_meta( $post_id, PostMeta::KEY_DESCRIPTION );
		}
		delete_post_meta( $post_id, self::META_UNDO );
		$fresh = get_post( $post_id );
		if ( $fresh ) {
			$imgs = self::image_report( $fresh );
			update_post_meta( $post_id, self::META_MISSING_ALT, (int) $imgs['missing'] + ( $imgs['featuredMissing'] ? 1 : 0 ) );
		}
		return true;
	}
}
