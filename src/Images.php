<?php
/**
 * Image handling.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Finds and downloads images into the media library.
 */
class Images {

	/**
	 * Featured image source options.
	 *
	 * @return array
	 */
	public static function sources() {
		return array(
			''          => __( "Don't import a featured image", 'autoblog' ),
			'AUTO'      => __( 'Automatic (media tags, enclosure, og:image, first image)', 'autoblog' ),
			'MEDIA'     => __( 'media:thumbnail / media:content tag', 'autoblog' ),
			'ENCLOSURE' => __( 'Enclosure tag', 'autoblog' ),
			'ASC'       => __( 'First image in the content', 'autoblog' ),
			'DESC'      => __( 'Last image in the content', 'autoblog' ),
		);
	}

	/**
	 * Finds the featured image URL of a feed item.
	 *
	 * @param object $item     SimplePie item.
	 * @param string $content  Item HTML.
	 * @param string $source   Source option.
	 * @param string $og_image og:image of the original page, if known.
	 * @return string
	 */
	public static function find_featured( $item, $content, $source, $og_image = '' ) {
		$candidates = array();
		switch ( $source ) {
			case 'MEDIA':
				$candidates = array( self::from_media( $item ) );
				break;
			case 'ENCLOSURE':
				$candidates = array( self::from_enclosure( $item ) );
				break;
			case 'ASC':
			case 'DESC':
				$candidates = array( self::from_content( $content, 'DESC' === $source ) );
				break;
			case 'AUTO':
				$candidates = array(
					self::from_media( $item ),
					self::from_enclosure( $item ),
					$og_image,
					self::from_content( $content, false ),
				);
				break;
		}
		foreach ( $candidates as $url ) {
			if ( $url && Importer::valid_url( $url ) ) {
				return $url;
			}
		}
		return '';
	}

	/**
	 * Downloads a remote image into the media library.
	 *
	 * @param string $url     Image URL.
	 * @param int    $post_id Parent post.
	 * @param string $title   Description.
	 * @return int|WP_Error Attachment id.
	 */
	public static function sideload( $url, $post_id, $title = '' ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$url = html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );

		// Already downloaded?
		$existing = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_autoblog_source_url', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $url, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( $existing ) {
			return (int) $existing[0];
		}

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		// Many CDNs serve images without an extension: work it out from the content.
		$name = sanitize_file_name( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		$type = wp_get_image_mime( $tmp );
		if ( ! $type ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'autoblog_image_type', __( 'The downloaded file is not an image.', 'autoblog' ) );
		}
		$exts = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
			'image/avif' => 'avif',
		);
		$ext  = isset( $exts[ $type ] ) ? $exts[ $type ] : 'jpg';
		$base = $name ? preg_replace( '/\.[^.]+$/', '', $name ) : '';
		$base = $base ? $base : 'autoblog-image';

		$file = array(
			'name'     => $base . '.' . $ext,
			'tmp_name' => $tmp,
		);

		$attachment_id = media_handle_sideload( $file, $post_id, $title );
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $tmp );
			return $attachment_id;
		}

		update_post_meta( $attachment_id, '_autoblog_source_url', $url );
		if ( $title ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $title ) );
		}
		return (int) $attachment_id;
	}

	/**
	 * Downloads every image of the content and rewrites the src attributes.
	 *
	 * @param string $content HTML.
	 * @param int    $post_id Post.
	 * @param int    $limit   Max images.
	 * @return array{content: string, errors: string[]}
	 */
	public static function localize_content_images( $content, $post_id, $limit = 20 ) {
		$errors = array();
		if ( ! preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $matches ) ) {
			return compact( 'content', 'errors' );
		}
		$host = static function ( $url ) {
			$parts = wp_parse_url( $url );
			return isset( $parts['host'] ) ? strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) : '';
		};
		$home = $host( home_url() );
		$up   = $host( content_url() );
		$done = 0;
		foreach ( array_unique( $matches[1] ) as $src ) {
			if ( $done >= $limit ) {
				break;
			}
			$src_host = $host( $src );
			if ( '' === $src_host || $src_host === $home || $src_host === $up || 0 === strpos( $src, 'data:' ) ) {
				continue;
			}
			$id = self::sideload( $src, $post_id );
			if ( is_wp_error( $id ) ) {
				$errors[] = $src . ': ' . $id->get_error_message();
				continue;
			}
			$local = wp_get_attachment_url( $id );
			if ( $local ) {
				$content = str_replace( $src, $local, $content );
			}
			$done++;
		}
		return compact( 'content', 'errors' );
	}

	/**
	 * Removes all images from the content.
	 *
	 * @param string $content HTML.
	 * @return string
	 */
	public static function strip( $content ) {
		$content = preg_replace( '#<figure[^>]*>\s*(<a[^>]*>)?\s*<img[^>]*>\s*(</a>)?\s*(<figcaption.*?</figcaption>)?\s*</figure>#is', '', $content );
		return preg_replace( '/<img[^>]*>/i', '', $content );
	}

	/**
	 * Image from media:thumbnail / media:content.
	 *
	 * @param object $item SimplePie item.
	 * @return string
	 */
	private static function from_media( $item ) {
		$ns = 'http://search.yahoo.com/mrss/';
		foreach ( array( 'thumbnail', 'content' ) as $tag ) {
			$tags = $item->get_item_tags( $ns, $tag );
			if ( ! empty( $tags[0]['attribs']['']['url'] ) ) {
				$attribs = $tags[0]['attribs'][''];
				if ( 'content' === $tag && ! empty( $attribs['medium'] ) && 'image' !== $attribs['medium'] ) {
					continue;
				}
				return $attribs['url'];
			}
		}
		$enclosure = $item->get_enclosure();
		if ( $enclosure && $enclosure->get_thumbnail() ) {
			return $enclosure->get_thumbnail();
		}
		return '';
	}

	/**
	 * Image from the enclosure.
	 *
	 * @param object $item SimplePie item.
	 * @return string
	 */
	private static function from_enclosure( $item ) {
		foreach ( (array) $item->get_enclosures() as $enclosure ) {
			if ( ! $enclosure ) {
				continue;
			}
			$link = $enclosure->get_link();
			$type = (string) $enclosure->get_type();
			if ( $link && ( 0 === strpos( $type, 'image/' ) || preg_match( '/\.(jpe?g|png|gif|webp|avif)(\?|$)/i', $link ) ) ) {
				return $link;
			}
		}
		return '';
	}

	/**
	 * First (or last) image of the HTML.
	 *
	 * @param string $content HTML.
	 * @param bool   $last    Last instead of first.
	 * @return string
	 */
	private static function from_content( $content, $last ) {
		if ( ! preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\']/i', (string) $content, $matches ) ) {
			return '';
		}
		$list = array_values(
			array_filter(
				$matches[1],
				static function ( $src ) {
					// Skip tracking pixels and emoji.
					return ! preg_match( '/(feedburner|pixel|tracking|emoji|gravatar|1x1|spacer)/i', $src );
				}
			)
		);
		if ( ! $list ) {
			return '';
		}
		return $last ? end( $list ) : $list[0];
	}
}
