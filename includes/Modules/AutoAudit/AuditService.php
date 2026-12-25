<?php
/**
 * Auto SEO Audit: queries, image checks and (opt-in) fixes.
 *
 * @package VSA\SmartSeoSuite\Modules\AutoAudit
 */

namespace VSA\SmartSeoSuite\Modules\AutoAudit;

use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\AnalyzerData;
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
		$types = array_values( array_intersect( (array) Settings::get_audit()['post_types'], PostMeta::get_post_types() ) );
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
	 * Counts the published posts that have no score and that the audit has not looked at. (An empty page has no
	 * score after an audit either.)
	 *
	 * @return int
	 */
	public static function count_new() {
		$query = new \WP_Query(
			array_merge(
				self::base_args(),
				array(
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						self::unscored_meta(),
						array(
							'key'     => self::META_AUDITED_AT,
							'compare' => 'NOT EXISTS',
						),
					),
				)
			)
		);
		return (int) $query->found_posts;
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
	 * @return array{items: array<int, array<string, mixed>>, last_id: int} The ID is 0 when no post is left.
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

		$items = array();
		$last  = 0;
		foreach ( $q->posts as $post ) {
			$last = (int) $post->ID;
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$items[] = $ids_only ? array(
				'id'       => (int) $post->ID,
				'title'    => Variables::plain_title( $post ),
				'editLink' => get_edit_post_link( $post->ID, 'raw' ),
			) : self::describe( $post );
		}
		return array(
			'items'   => $items,
			'last_id' => $last,
		);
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
		$data = AnalyzerData::for_post( $post );
		// The editor works these two out from what is being typed.
		foreach ( array( '%title%', '%excerpt%' ) as $tag ) {
			$data['variables'][ $tag ] = Variables::replace( $tag, array( 'post' => $post ) );
		}
		return array_merge(
			$data,
			array(
				'id'        => (int) $post->ID,
				'title'     => Variables::plain_title( $post ),
				'status'    => $post->post_status,
				'type'      => $post->post_type,
				'slug'      => '' !== $post->post_name ? $post->post_name : sanitize_title( $post->post_title ),
				'content'   => (string) $post->post_content,
				'primary'   => isset( $kw['primary'] ) ? (string) $kw['primary'] : '',
				'secondary' => isset( $kw['secondary'] ) && is_array( $kw['secondary'] ) ? array_values( $kw['secondary'] ) : array(),
				'pillar'    => '1' === (string) get_post_meta( $post->ID, PostMeta::KEY_PILLAR, true ),
				'seoTitle'  => (string) get_post_meta( $post->ID, PostMeta::KEY_TITLE, true ),
				'seoDesc'   => (string) get_post_meta( $post->ID, PostMeta::KEY_DESCRIPTION, true ),
				'score'     => absint( get_post_meta( $post->ID, PostMeta::KEY_SCORE, true ) ),
				'images'    => $imgs,
				'editLink'  => get_edit_post_link( $post->ID, 'raw' ),
			)
		);
	}

	/**
	 * Finds the images of a post that alt text matters for. The background of a Cover block is decoration.
	 *
	 * @param string $content Post content.
	 * @return array<int, array{tag: string, pos: int, fixable: bool}>
	 */
	private static function find_images( $content ) {
		$images = array();
		$blocks = array();
		preg_match_all( '/<!--\s+(\/?)wp:(\S+)\s.*?(\/?)-->|<img\b[^>]*>/is', $content, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		foreach ( $found as $match ) {
			if ( isset( $match[2] ) ) {
				if ( '' !== $match[1][0] ) {
					array_pop( $blocks );
				} elseif ( '' === $match[3][0] ) {
					$blocks[] = $match[2][0];
				}
			} elseif ( false === strpos( $match[0][0], 'wp-block-cover__image-background' ) ) {
				$images[] = array(
					'tag'     => $match[0][0],
					'pos'     => (int) $match[0][1],
					// Blocks of other plugins ("plugin/name") may keep the alt text in their settings too. The editor
					// calls such a block damaged when only the tag changes.
					'fixable' => false === strpos( (string) end( $blocks ), '/' ),
				);
			}
		}
		return $images;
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
		$images  = self::find_images( (string) $post->post_content );
		$missing = 0;
		foreach ( $images as $image ) {
			$missing += self::tag_has_alt( $image['tag'] ) ? 0 : 1;
		}
		$thumb_id         = (int) get_post_thumbnail_id( $post->ID );
		$featured_missing = $thumb_id > 0 && '' === trim( (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) );
		return array(
			'embedded'        => count( $images ),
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
				'title'           => Variables::plain_title( $post ),
				'type'            => $post->post_type,
				'status'          => $post->post_status,
				'missing'         => (int) $imgs['missing'],
				'featuredMissing' => (bool) $imgs['featuredMissing'],
				'canUndo'         => '' !== (string) get_post_meta( $post->ID, self::META_UNDO, true ),
				'editLink'        => get_edit_post_link( $post->ID, 'raw' ),
			);
		}
		return array(
			'items' => $items,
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
		$attachment = $att_id > 0 ? get_post( $att_id ) : null;
		$candidate  = $attachment instanceof \WP_Post ? Variables::plain_title( $attachment ) : '';
		$candidate  = '' !== $candidate
			? trim( (string) preg_replace( '/[\s_-]+/', ' ', $candidate ) )
			: Variables::file_label( $src );
		$generic    = '' === $candidate
			|| strlen( $candidate ) < 4
			|| preg_match( '/^(img|dsc|dscn|image|images|photo|pic|picture|screenshot|screen shot|scan|untitled|wp|download)?[\s]*[\d\s]*$/i', $candidate )
			|| preg_match( '/^[0-9a-f\s]{12,}$/i', $candidate );
		if ( $generic ) {
			$kw        = PostMeta::decode_input( get_post_meta( $post->ID, PostMeta::KEY_KEYWORDS, true ) );
			$candidate = ! empty( $kw['primary'] ) ? (string) $kw['primary'] : Variables::plain_title( $post );
		}
		$candidate = trim( wp_strip_all_tags( $candidate ) );
		// Cut by characters, never bytes: a curly quote or a dash takes several bytes.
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
		$text = Variables::replace( '%excerpt%', array( 'post' => $post ) );
		return mb_strlen( $text ) < 40 ? '' : $text;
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
		// Keeps the record of an earlier fix, so that fix can still be undone as well.
		$undo = self::read_undo( $post );

		if ( ! empty( $cfg['allow_alt_fix'] ) ) {
			$content     = (string) $post->post_content;
			$new_content = '';
			$copied      = 0;
			foreach ( self::find_images( $content ) as $image ) {
				$tag = $image['tag'];
				if ( ! $image['fixable'] || self::tag_has_alt( $tag ) ) {
					continue;
				}
				list( $new_tag, $alt, $att_id ) = self::fill_alt( $tag, $post );
				if ( $new_tag === $tag ) {
					continue;
				}
				$new_content     .= substr( $content, $copied, $image['pos'] - $copied ) . $new_tag;
				$copied           = $image['pos'] + strlen( $tag );
				$undo['imgs'][]   = array( $tag, $new_tag );
				$changes['alt'][] = array(
					'where' => 'content',
					'alt'   => $alt,
				);
				if ( $att_id > 0 && '' === trim( (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true ) ) ) {
					$undo['atts'][] = array( $att_id, sanitize_text_field( $alt ) );
					if ( ! $dry_run ) {
						update_post_meta( $att_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
					}
				}
			}
			if ( $copied > 0 && ! $dry_run ) {
				self::write_content( $post_id, $new_content . substr( $content, $copied ) );
			}

			$thumb = (int) get_post_thumbnail_id( $post_id );
			if ( $thumb > 0 && '' === trim( (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) ) ) {
				$alt = self::make_alt( $thumb, '', $post );
				if ( '' !== $alt ) {
					$changes['alt'][] = array(
						'where' => 'featured',
						'alt'   => $alt,
					);
					$undo['atts'][]   = array( $thumb, sanitize_text_field( $alt ) );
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
				$undo['desc']           = sanitize_textarea_field( $desc );
				if ( ! $dry_run ) {
					PostMeta::store( $post_id, PostMeta::KEY_DESCRIPTION, sanitize_textarea_field( $desc ) );
				}
			}
		}

		if ( ! $dry_run && ( $changes['alt'] || '' !== $changes['description'] ) ) {
			update_post_meta( $post_id, self::META_UNDO, wp_slash( wp_json_encode( $undo ) ) );
			$fresh = get_post( $post_id );
			if ( $fresh ) {
				$imgs = self::image_report( $fresh );
				update_post_meta( $post_id, self::META_MISSING_ALT, (int) $imgs['missing'] + ( $imgs['featuredMissing'] ? 1 : 0 ) );
			}
		}

		$changes['id']    = (int) $post_id;
		$changes['title'] = Variables::plain_title( $post );
		return $changes;
	}

	/**
	 * Adds alt text to one image tag that has none.
	 *
	 * @param string   $tag  Image tag.
	 * @param \WP_Post $post Post that holds the image.
	 * @return array{0: string, 1: string, 2: int} New tag (unchanged when no text was found), alt text, attachment ID.
	 */
	private static function fill_alt( $tag, \WP_Post $post ) {
		$att_id = preg_match( '/wp-image-(\d+)/', $tag, $c ) ? (int) $c[1] : 0;
		$src    = preg_match( '/\ssrc\s*=\s*["\']([^"\']+)["\']/i', $tag, $s ) ? $s[1] : '';
		$alt    = self::make_alt( $att_id, $src, $post );
		if ( '' === trim( esc_attr( $alt ) ) ) {
			return array( $tag, '', $att_id );
		}
		$attr  = ' alt="' . esc_attr( $alt ) . '"';
		$start = 4; // Right after "<img".
		$len   = 0;
		if ( preg_match( '/\salt\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', $tag, $m, PREG_OFFSET_CAPTURE ) ) {
			$start = (int) $m[0][1];
			$len   = strlen( $m[0][0] );
		}
		return array( substr_replace( $tag, $attr, $start, $len ), $alt, $att_id );
	}

	/**
	 * Reads the undo record of a post, converting records written before version 1.6.2.
	 *
	 * @param \WP_Post $post Post.
	 * @return array{imgs: array<int, array{0: string, 1: string}>, desc: string, atts: array<int, array{0: int, 1: string}>}
	 */
	private static function read_undo( \WP_Post $post ) {
		$out = array(
			'imgs' => array(),
			'desc' => '',
			'atts' => array(),
		);
		$raw = json_decode( (string) get_post_meta( $post->ID, self::META_UNDO, true ), true );
		if ( ! is_array( $raw ) ) {
			return $out;
		}

		foreach ( (array) ( $raw['imgs'] ?? array() ) as $pair ) {
			if ( is_array( $pair ) && isset( $pair[0], $pair[1] ) ) {
				$out['imgs'][] = array( (string) $pair[0], (string) $pair[1] );
			}
		}
		// Older records hold the whole previous text: work out which image tags the fix changed.
		if ( isset( $raw['content'] ) && is_string( $raw['content'] ) && preg_match_all( '/<img\b[^>]*>/i', $raw['content'], $m ) ) {
			foreach ( $m[0] as $tag ) {
				if ( ! self::tag_has_alt( $tag ) ) {
					list( $new_tag ) = self::fill_alt( $tag, $post );
					if ( $new_tag !== $tag ) {
						$out['imgs'][] = array( $tag, $new_tag );
					}
				}
			}
		}

		foreach ( (array) ( $raw['atts'] ?? array() ) as $row ) {
			if ( is_array( $row ) && isset( $row[0], $row[1] ) ) {
				$out['atts'][] = array( (int) $row[0], (string) $row[1] );
			} elseif ( is_int( $row ) ) {
				$out['atts'][] = array( $row, (string) get_post_meta( $row, '_wp_attachment_image_alt', true ) );
			}
		}

		$desc = $raw['desc'] ?? '';
		if ( true === $desc ) {
			// Older records say only that a description was written. It is still that one if the text of the post starts with it.
			$current = (string) get_post_meta( $post->ID, PostMeta::KEY_DESCRIPTION, true );
			$letters = static function ( $text ) {
				return (string) preg_replace( '/\s+/', '', wp_strip_all_tags( strip_shortcodes( $text ) ) );
			};
			$source  = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
			$desc    = '' !== $current && 0 === strpos( $letters( $source ), $letters( rtrim( $current, '.' ) ) ) ? $current : '';
		}
		$out['desc'] = is_string( $desc ) ? $desc : '';
		return $out;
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
		$post = get_post( $post_id );
		if ( ! $post || '' === (string) get_post_meta( $post_id, self::META_UNDO, true ) ) {
			return new \WP_Error( 'vsa_seo_no_undo', __( 'Nothing to undo for this post.', 'vsa-smart-seo-suite' ), array( 'status' => 404 ) );
		}
		$undo = self::read_undo( $post );

		// Put back only what the fix changed and nobody has edited since; every later edit stays.
		$content = (string) $post->post_content;
		foreach ( array_reverse( $undo['imgs'] ) as $pair ) {
			$pos = strrpos( $content, $pair[1] );
			if ( false !== $pos ) {
				$content = substr_replace( $content, $pair[0], $pos, strlen( $pair[1] ) );
			}
		}
		if ( $content !== (string) $post->post_content ) {
			self::write_content( $post_id, $content );
		}
		foreach ( $undo['atts'] as $row ) {
			if ( (string) get_post_meta( $row[0], '_wp_attachment_image_alt', true ) === $row[1] ) {
				delete_post_meta( $row[0], '_wp_attachment_image_alt' );
			}
		}
		if ( '' !== $undo['desc'] && (string) get_post_meta( $post_id, PostMeta::KEY_DESCRIPTION, true ) === $undo['desc'] ) {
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
