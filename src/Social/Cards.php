<?php
/**
 * Social images.
 *
 * @package AutoBlog
 */

namespace AutoBlog\Social;

use AutoBlog\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Adapts the featured image to each network: crops it to the right shape
 * (filling the frame, centered), resizes it and, optionally, writes the post
 * title over a dark gradient at the bottom. Posts without a featured image
 * get a plain card with the title.
 *
 * Files are JPEGs in uploads/autoblog-social/ (Instagram only accepts JPEG).
 */
class Cards {

	/**
	 * Formats: label, width, height.
	 *
	 * @return array
	 */
	public static function formats() {
		return array(
			'landscape' => array( __( 'Landscape 1.91:1 (1200×630)', 'autoblog' ), 1200, 630 ),
			'square'    => array( __( 'Square 1:1 (1080×1080)', 'autoblog' ), 1080, 1080 ),
			'portrait'  => array( __( 'Portrait 4:5 (1080×1350)', 'autoblog' ), 1080, 1350 ),
		);
	}

	/**
	 * Format of a network.
	 *
	 * @param string $network facebook|instagram.
	 * @return array width, height.
	 */
	public static function size( $network ) {
		$formats = self::formats();
		$default = 'instagram' === $network ? 'portrait' : 'landscape';
		$format  = (string) Settings::get( $network . '_format', $default );
		if ( 'instagram' === $network && 'landscape' === $format ) {
			$format = 'portrait'; // Instagram crops anything wider than 1.91:1 badly; keep it simple.
		}
		$format = isset( $formats[ $format ] ) ? $format : $default;
		return array( $formats[ $format ][1], $formats[ $format ][2] );
	}

	/**
	 * Creates the image of a post for a network.
	 *
	 * @param int    $post_id Post id.
	 * @param string $network facebook|instagram.
	 * @return array|WP_Error path, url.
	 */
	public static function make( $post_id, $network ) {
		list( $width, $height ) = self::size( $network );

		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return new WP_Error( 'autoblog_social_uploads', $uploads['error'] );
		}
		$dir = trailingslashit( $uploads['basedir'] ) . 'autoblog-social';
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'autoblog_social_dir', __( 'Could not create the uploads/autoblog-social folder.', 'autoblog' ) );
		}

		// A new name on every change, so Meta and browsers never use an old cached copy.
		$name = sprintf( '%d-%s-%s.jpg', $post_id, $network, substr( md5( uniqid( '', true ) ), 0, 8 ) );
		$path = $dir . '/' . $name;
		$url  = trailingslashit( $uploads['baseurl'] ) . 'autoblog-social/' . $name;

		$source  = self::source_file( $post_id );
		$overlay = (bool) Settings::get( 'social_overlay', 1 );
		$title   = html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES, 'UTF-8' );

		if ( function_exists( 'imagecreatetruecolor' ) ) {
			$done = self::make_gd( $source, $path, $width, $height, $overlay ? $title : '', ! $source ? $title : '' );
		} elseif ( $source ) {
			$done = self::make_editor( $source, $path, $width, $height );
		} else {
			$done = new WP_Error( 'autoblog_social_noimage', __( 'The post has no featured image and the server has no GD library to draw one.', 'autoblog' ) );
		}
		if ( is_wp_error( $done ) ) {
			return $done;
		}

		self::delete_old( $post_id, $network );
		return array(
			'path' => $path,
			'url'  => $url,
		);
	}

	/**
	 * Deletes the previous images of a post.
	 *
	 * @param int    $post_id Post id.
	 * @param string $network Network ('' = all).
	 */
	public static function delete_old( $post_id, $network = '' ) {
		$data = get_post_meta( $post_id, Social::META, true );
		if ( ! is_array( $data ) || empty( $data['images'] ) ) {
			return;
		}
		foreach ( $data['images'] as $key => $image ) {
			if ( ( '' === $network || $key === $network ) && ! empty( $image['path'] ) && file_exists( $image['path'] ) && 0 === strpos( wp_normalize_path( $image['path'] ), wp_normalize_path( wp_upload_dir()['basedir'] ) ) ) {
				wp_delete_file( $image['path'] );
			}
		}
	}

	/**
	 * Featured image file (the largest available).
	 *
	 * @param int $post_id Post id.
	 * @return string Path or ''.
	 */
	private static function source_file( $post_id ) {
		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( ! $thumb ) {
			return '';
		}
		$file = function_exists( 'wp_get_original_image_path' ) ? wp_get_original_image_path( $thumb ) : '';
		$file = $file && file_exists( $file ) ? $file : get_attached_file( $thumb );
		return $file && file_exists( $file ) ? $file : '';
	}

	/**
	 * Builds the image with GD.
	 *
	 * @param string $source  Source file ('' = plain card).
	 * @param string $path    Output file.
	 * @param int    $width   Width.
	 * @param int    $height  Height.
	 * @param string $overlay Title to write over the photo ('' = none).
	 * @param string $card    Title for a card without photo.
	 * @return true|WP_Error
	 */
	private static function make_gd( $source, $path, $width, $height, $overlay, $card ) {
		$canvas = imagecreatetruecolor( $width, $height );

		$photo = $source ? @imagecreatefromstring( (string) file_get_contents( $source ) ) : false; // phpcs:ignore
		if ( $photo ) {
			$src_w = imagesx( $photo );
			$src_h = imagesy( $photo );
			// Cover: the largest centered area with the target proportion.
			$ratio = $width / $height;
			if ( $src_w / $src_h > $ratio ) {
				$crop_h = $src_h;
				$crop_w = (int) round( $src_h * $ratio );
			} else {
				$crop_w = $src_w;
				$crop_h = (int) round( $src_w / $ratio );
			}
			$crop_x = (int) floor( ( $src_w - $crop_w ) / 2 );
			$crop_y = (int) floor( ( $src_h - $crop_h ) / 3 ); // A little above center: faces and headlines are usually at the top.
			imagecopyresampled( $canvas, $photo, 0, 0, $crop_x, $crop_y, $width, $height, $crop_w, $crop_h );
			imagedestroy( $photo );
			$title = $overlay;
		} else {
			// No photo: diagonal gradient card.
			list( $r1, $g1, $b1 ) = self::accent();
			for ( $y = 0; $y < $height; $y++ ) {
				$t     = $y / $height;
				$color = imagecolorallocate( $canvas, (int) ( $r1 * ( 1 - $t ) + 15 * $t ), (int) ( $g1 * ( 1 - $t ) + 23 * $t ), (int) ( $b1 * ( 1 - $t ) + 42 * $t ) );
				imageline( $canvas, 0, $y, $width, $y, $color );
			}
			$title = '' !== $card ? $card : $overlay;
		}

		if ( '' !== $title && function_exists( 'imagettftext' ) ) {
			self::write_title( $canvas, $title, $width, $height, (bool) $photo );
		}

		$ok = imagejpeg( $canvas, $path, 88 );
		imagedestroy( $canvas );
		if ( ! $ok ) {
			return new WP_Error( 'autoblog_social_write', __( 'Could not save the social image.', 'autoblog' ) );
		}
		return true;
	}

	/**
	 * Writes the title (and the site name) at the bottom of the image.
	 *
	 * @param resource|\GdImage $canvas   Image.
	 * @param string            $title    Title.
	 * @param int               $width    Width.
	 * @param int               $height   Height.
	 * @param bool              $gradient Darken the bottom of a photo.
	 */
	private static function write_title( $canvas, $title, $width, $height, $gradient ) {
		$font = apply_filters( 'autoblog_social_font', AUTOBLOG_DIR . 'assets/fonts/DejaVuSans-Bold.ttf' );
		if ( ! file_exists( $font ) ) {
			return;
		}
		$margin = (int) round( min( $width, $height ) * 0.07 );
		$max_w  = $width - 2 * $margin;

		// Largest font size (within limits) that fits in the maximum lines.
		// Landscape images are short: smaller text and fewer lines.
		$landscape = $width > $height * 1.3;
		$max_lines = $landscape ? 3 : ( $height > $width ? 5 : 4 );
		$size      = (int) round( min( $width * 0.058, $height * ( $landscape ? 0.07 : 0.075 ) ) );
		$min       = (int) round( $size * 0.65 );
		$lines     = array();
		for ( ; $size >= $min; $size -= 2 ) {
			$lines = self::wrap( $title, $font, $size, $max_w );
			if ( count( $lines ) <= $max_lines ) {
				break;
			}
		}
		if ( count( $lines ) > $max_lines ) {
			$lines                  = array_slice( $lines, 0, $max_lines );
			$lines[ $max_lines - 1 ] = rtrim( $lines[ $max_lines - 1 ], ' .,;:' ) . '…';
		}

		$line_h  = (int) round( $size * 1.6 ); // GD sizes are points (96 dpi): 1 pt ≈ 1.33 px.
		$site    = mb_strtoupper( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );
		$small   = (int) round( $size * 0.45 );
		$block_h = count( $lines ) * $line_h + ( '' !== $site ? $small * 2.6 : 0 );
		$bottom  = $height - $margin;
		$top     = (int) ( $bottom - $block_h );

		if ( $gradient ) {
			// Black gradient from the middle down, so the text is readable on any photo.
			$start = max( 0, $top - (int) round( $height * 0.25 ) );
			for ( $y = $start; $y < $height; $y++ ) {
				$alpha = (int) round( 127 - min( 1, ( $y - $start ) / max( 1, $top - $start + $line_h ) ) * 100 ); // 127 = transparent.
				imageline( $canvas, 0, $y, $width, $y, imagecolorallocatealpha( $canvas, 0, 0, 0, max( 27, $alpha ) ) );
			}
		}

		$white = imagecolorallocate( $canvas, 255, 255, 255 );
		list( $r, $g, $b ) = self::accent();
		$accent = imagecolorallocate( $canvas, min( 255, $r + 60 ), min( 255, $g + 60 ), min( 255, $b + 60 ) );

		$y = $top;
		if ( '' !== $site ) {
			imagettftext( $canvas, $small, 0, $margin, (int) ( $y + $small ), $accent, $font, $site );
			$y += (int) round( $small * 2.6 );
		}
		foreach ( $lines as $line ) {
			$y += $line_h;
			imagettftext( $canvas, $size, 0, $margin, (int) ( $y - ( $line_h - $size * 1.33 ) / 2 ), $white, $font, $line );
		}
	}

	/**
	 * Breaks a text into lines that fit a width.
	 *
	 * @param string $text  Text.
	 * @param string $font  Font file.
	 * @param int    $size  Font size.
	 * @param int    $width Max width.
	 * @return string[]
	 */
	private static function wrap( $text, $font, $size, $width ) {
		$words = preg_split( '/\s+/u', trim( $text ) );
		$lines = array();
		$line  = '';
		foreach ( $words as $word ) {
			$try = '' === $line ? $word : $line . ' ' . $word;
			$box = imagettfbbox( $size, 0, $font, $try );
			if ( $box && abs( $box[2] - $box[0] ) > $width && '' !== $line ) {
				$lines[] = $line;
				$line    = $word;
			} else {
				$line = $try;
			}
		}
		if ( '' !== $line ) {
			$lines[] = $line;
		}
		return $lines;
	}

	/**
	 * Accent color (setting, default blue).
	 *
	 * @return int[] r, g, b.
	 */
	private static function accent() {
		$hex = ltrim( (string) Settings::get( 'social_color', '#1e66f5' ), '#' );
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			$hex = '1e66f5';
		}
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	/**
	 * Fallback without GD: crop with the WordPress image editor (Imagick).
	 *
	 * @param string $source Source.
	 * @param string $path   Output.
	 * @param int    $width  Width.
	 * @param int    $height Height.
	 * @return true|WP_Error
	 */
	private static function make_editor( $source, $path, $width, $height ) {
		$editor = wp_get_image_editor( $source );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		$size  = $editor->get_size();
		$ratio = $width / $height;
		if ( $size['width'] / $size['height'] > $ratio ) {
			$crop_h = $size['height'];
			$crop_w = (int) round( $size['height'] * $ratio );
		} else {
			$crop_w = $size['width'];
			$crop_h = (int) round( $size['width'] / $ratio );
		}
		$result = $editor->crop( (int) floor( ( $size['width'] - $crop_w ) / 2 ), (int) floor( ( $size['height'] - $crop_h ) / 3 ), $crop_w, $crop_h, $width, $height );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$editor->set_quality( 88 );
		$saved = $editor->save( $path, 'image/jpeg' );
		return is_wp_error( $saved ) ? $saved : true;
	}
}
