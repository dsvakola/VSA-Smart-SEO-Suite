<?php
/**
 * Finds the images of a post.
 *
 * @package VSA\SmartSeoSuite\Core
 */

namespace VSA\SmartSeoSuite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class PostImages
 */
final class PostImages {

	/**
	 * Facebook shows no picture that is smaller than this, in pixels.
	 */
	private const MIN_SIDE = 200;

	/**
	 * WhatsApp shows no picture that is larger than this, in bytes.
	 */
	private const MAX_SHARED_BYTES = 600000;

	/**
	 * Returns the addresses of the featured image and of the images in the text.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<int, string>
	 */
	public static function get_all( \WP_Post $post ) {
		$urls = array( (string) get_the_post_thumbnail_url( $post, 'full' ) );
		$tags = new \WP_HTML_Tag_Processor( $post->post_content );
		while ( $tags->next_tag( 'img' ) ) {
			$urls[] = self::absolute( $tags->get_attribute( 'src' ), $post );
		}
		return array_slice( array_values( array_unique( array_filter( $urls ) ) ), 0, 20 );
	}

	/**
	 * Returns the picture that stands for a post: its featured image or else the first image in its text that is
	 * not an icon.
	 *
	 * @param \WP_Post $post      Post.
	 * @param bool     $is_shared Whether the picture is shown with a shared link, where a large file is refused.
	 * @return array{url: string, width: int, height: int} The address is empty when there is no picture.
	 */
	public static function get_main( \WP_Post $post, $is_shared = false ) {
		$image = self::read_attachment( (int) get_post_thumbnail_id( $post ), $is_shared );
		// The text of a password-protected post is hidden, and so are the images in it.
		if ( '' !== $image['url'] || '' !== $post->post_password ) {
			return $image;
		}
		$tags = new \WP_HTML_Tag_Processor( $post->post_content );
		while ( $tags->next_tag( 'img' ) ) {
			$image = self::read_tag( $tags, $post, $is_shared );
			if ( '' !== $image['url'] && self::is_large( $image['width'] ) && self::is_large( $image['height'] ) ) {
				return $image;
			}
		}
		return self::result();
	}

	/**
	 * Says whether one side of an image is long enough. A side of unknown length counts as long enough.
	 *
	 * @param int $length Length in pixels, or 0.
	 * @return bool
	 */
	private static function is_large( $length ) {
		return 0 === $length || $length >= self::MIN_SIDE;
	}

	/**
	 * Reads an image from the text of a post.
	 *
	 * @param \WP_HTML_Tag_Processor $tags      Processor that stands on the image.
	 * @param \WP_Post               $post      Post.
	 * @param bool                   $is_shared Whether the picture is shown with a shared link.
	 * @return array{url: string, width: int, height: int}
	 */
	private static function read_tag( \WP_HTML_Tag_Processor $tags, \WP_Post $post, $is_shared ) {
		$url = self::absolute( $tags->get_attribute( 'src' ), $post );
		if ( '' === $url || preg_match( '/\.svgz?(?:[?#]|$)/i', $url ) ) {
			return self::result();
		}
		// An ID can belong to another picture if the text was copied from another site.
		if ( preg_match( '/\bwp-image-(\d+)\b/', (string) $tags->get_attribute( 'class' ), $match ) ) {
			$id   = (int) $match[1];
			$meta = wp_get_attachment_metadata( $id );
			if ( is_array( $meta ) && wp_image_file_matches_image_meta( $url, $meta, $id ) ) {
				return self::read_attachment( $id, $is_shared );
			}
		}
		return self::result( $url, (int) $tags->get_attribute( 'width' ), (int) $tags->get_attribute( 'height' ) );
	}

	/**
	 * Reads an image of the media library.
	 *
	 * @param int  $id        Attachment ID.
	 * @param bool $is_shared Whether the picture is shown with a shared link.
	 * @return array{url: string, width: int, height: int}
	 */
	private static function read_attachment( $id, $is_shared ) {
		if ( $id < 1 ) {
			return self::result();
		}
		$meta     = $is_shared ? wp_get_attachment_metadata( $id ) : array();
		$is_heavy = isset( $meta['filesize'] ) && (int) $meta['filesize'] > self::MAX_SHARED_BYTES;
		$source   = wp_get_attachment_image_src( $id, $is_heavy ? 'large' : 'full' );
		return $source ? self::result( (string) $source[0], (int) $source[1], (int) $source[2] ) : self::result();
	}

	/**
	 * Turns the "src" of an image into a full address. Images written into the page itself ("data:...") have none.
	 *
	 * @param mixed    $src  Value of the attribute.
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function absolute( $src, \WP_Post $post ) {
		$src = is_string( $src ) ? trim( $src ) : '';
		$url = '' !== $src ? \WP_Http::make_absolute_url( $src, (string) get_permalink( $post ) ) : '';
		return preg_match( '~^https?://~i', $url ) ? $url : '';
	}

	/**
	 * Builds a result.
	 *
	 * @param string $url    Address.
	 * @param int    $width  Width in pixels, or 0 if it is not known.
	 * @param int    $height Height in pixels, or 0 if it is not known.
	 * @return array{url: string, width: int, height: int}
	 */
	private static function result( $url = '', $width = 0, $height = 0 ) {
		return array(
			'url'    => $url,
			'width'  => $width,
			'height' => $height,
		);
	}
}
