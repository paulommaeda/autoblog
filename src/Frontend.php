<?php
/**
 * Front-end output.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

defined( 'ABSPATH' ) || exit;

/**
 * Appends the source link and outputs the canonical URL of imported posts.
 */
class Frontend {

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_filter( 'the_content', array( $this, 'source_link' ), PHP_INT_MAX - 1 );
		add_filter( 'get_canonical_url', array( $this, 'canonical' ), 10, 2 );
		add_filter( 'wpseo_canonical', array( $this, 'seo_canonical' ) );
		add_filter( 'rank_math/frontend/canonical', array( $this, 'seo_canonical' ) );
	}

	/**
	 * Adds the "source" line to imported posts.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public function source_link( $content ) {
		$post = get_post();
		if ( ! $post || ( is_feed() && ! apply_filters( 'autoblog_source_link_in_feeds', true ) ) ) {
			return $content;
		}
		$source = trim( (string) get_post_meta( $post->ID, 'original_source_link_html', true ) );
		if ( '' === $source ) {
			return $content;
		}
		return $content . '<p class="autoblog-source">' . wp_kses_post( $source ) . '</p>';
	}

	/**
	 * Canonical URL pointing to the original article.
	 *
	 * @param string   $url  Canonical URL.
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public function canonical( $url, $post ) {
		if ( $post && get_post_meta( $post->ID, '_autoblog_canonical', true ) ) {
			$original = get_post_meta( $post->ID, 'original_source', true );
			if ( $original ) {
				return esc_url_raw( $original );
			}
		}
		return $url;
	}

	/**
	 * Canonical for Yoast SEO / Rank Math.
	 *
	 * @param string $url Canonical URL.
	 * @return string
	 */
	public function seo_canonical( $url ) {
		if ( is_singular() ) {
			return $this->canonical( $url, get_post() );
		}
		return $url;
	}
}
