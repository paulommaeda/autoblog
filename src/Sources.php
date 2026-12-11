<?php
/**
 * Post sources: RSS/Atom feeds, the WordPress REST API and plain blog pages.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

use AutoBlog\Source\Collection;
use AutoBlog\Source\Item;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Finds out how to read the posts of a URL and loads them.
 *
 * A source is an array: type (rss|wordpress|scrape), url, title.
 */
class Sources {

	/**
	 * Feed paths tried on sites that do not announce their feed.
	 */
	const FEED_PATHS = array( 'feed/', 'rss', 'rss.xml', 'feed.xml', 'atom.xml', 'index.xml', 'feeds/posts/default' );

	/**
	 * Source type labels.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'auto'      => __( 'Detect automatically', 'autoblog' ),
			'rss'       => __( 'RSS / Atom feed', 'autoblog' ),
			'wordpress' => __( 'WordPress site (REST API)', 'autoblog' ),
			'scrape'    => __( 'Blog page (read the article links)', 'autoblog' ),
		);
	}

	/**
	 * Short label of a resolved source.
	 *
	 * @param array|null $source Source.
	 * @return string
	 */
	public static function label( $source ) {
		$labels = array(
			'rss'       => __( 'RSS', 'autoblog' ),
			'wordpress' => __( 'WordPress API', 'autoblog' ),
			'scrape'    => __( 'Page', 'autoblog' ),
		);
		return is_array( $source ) && isset( $source['type'], $labels[ $source['type'] ] ) ? $labels[ $source['type'] ] : '';
	}

	/**
	 * Loads the items of a feed.
	 *
	 * Uses the source found when the feed was saved; when it stops working, the
	 * source is detected again (and stored if a feed id is given).
	 *
	 * @param array $meta    Feed meta.
	 * @param int   $feed_id Feed id, to store a new detection.
	 * @return object|WP_Error SimplePie or Collection.
	 */
	public static function load( array $meta, $feed_id = 0 ) {
		$type      = isset( $meta['source_type'] ) ? $meta['source_type'] : 'auto';
		$sslverify = ! isset( $meta['forcessl'] ) || 'no' !== $meta['forcessl'];
		$limit     = (int) $meta['poststoimport'] > 0 ? min( 50, (int) $meta['poststoimport'] ) : 20;

		$source = isset( $meta['source_resolved'] ) && is_array( $meta['source_resolved'] ) ? $meta['source_resolved'] : null;
		if ( 'rss' === $type || ( 'auto' === $type && ! $source && self::looks_like_feed_url( $meta['url'] ) ) ) {
			$source = array(
				'type' => 'rss',
				'url'  => $meta['url'],
			);
		} elseif ( $source && 'auto' !== $type && $source['type'] !== $type ) {
			$source = null;
		}

		if ( $source ) {
			$result = self::load_source( $source, $limit, $sslverify );
			if ( ! is_wp_error( $result ) || 'rss' === $type ) {
				return $result;
			}
		}

		$detected = self::detect( $meta['url'], $type, $sslverify );
		if ( is_wp_error( $detected ) ) {
			return isset( $result ) ? $result : $detected;
		}
		if ( $feed_id && $detected !== $source ) {
			$meta['source_resolved'] = $detected;
			if ( '' === $meta['title'] && ! empty( $detected['title'] ) ) {
				$meta['title'] = sanitize_text_field( $detected['title'] );
			}
			Feeds::save( $meta, $feed_id );
		}
		return self::load_source( $detected, $limit, $sslverify );
	}

	/**
	 * Loads the items of a detected source.
	 *
	 * @param array $source    Source.
	 * @param int   $limit     Maximum items.
	 * @param bool  $sslverify Verify SSL.
	 * @return object|WP_Error
	 */
	public static function load_source( array $source, $limit = 20, $sslverify = true ) {
		switch ( $source['type'] ) {
			case 'wordpress':
				return self::load_wordpress( $source, $limit, $sslverify );
			case 'scrape':
				return self::load_page( $source['url'], $limit, $sslverify );
			default:
				return Importer::fetch( $source['url'], $sslverify );
		}
	}

	/**
	 * Finds out how to read the posts of a URL.
	 *
	 * Order: the URL is a feed; a feed of the section that was pasted (e.g. a
	 * category); the WordPress REST API (home page only); the feed the page
	 * announces; common feed paths; the article links of the page.
	 *
	 * @param string $url       URL pasted by the user.
	 * @param string $only      auto, or the only type to try.
	 * @param bool   $sslverify Verify SSL.
	 * @return array|WP_Error Source.
	 */
	public static function detect( $url, $only = 'auto', $sslverify = true ) {
		if ( ! Importer::valid_url( $url ) ) {
			return new WP_Error( 'autoblog_invalid_url', __( 'Invalid URL.', 'autoblog' ) );
		}

		$page = self::request( $url, $sslverify );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$allowed = static function ( $type ) use ( $only ) {
			return 'auto' === $only || $only === $type;
		};

		// 1. The URL itself is a feed.
		if ( self::is_feed( $page ) ) {
			if ( ! $allowed( 'rss' ) ) {
				return new WP_Error( 'autoblog_source_is_feed', __( 'This URL is an RSS feed. Choose "RSS / Atom feed" or "Detect automatically".', 'autoblog' ) );
			}
			return array(
				'type'  => 'rss',
				'url'   => $url,
				'title' => '',
			);
		}

		$xpath = ContentExtractor::xpath( $page['body'] );
		if ( ! $xpath ) {
			return new WP_Error( 'autoblog_source_unreadable', __( 'Could not read the page.', 'autoblog' ) );
		}
		$base    = $page['url'];
		$title   = self::page_title( $xpath );
		$path    = trim( (string) wp_parse_url( $base, PHP_URL_PATH ), '/' );
		$is_home = '' === $path || preg_match( '#^(blog|news|noticias|posts|artigos|articles)$#i', $path );
		$feeds   = self::announced_feeds( $xpath, $base );

		if ( $allowed( 'rss' ) && '' !== $path ) {
			// 2. A feed of the section that was pasted (category, tag, author...).
			foreach ( $feeds as $feed ) {
				$feed_path = trim( (string) wp_parse_url( $feed, PHP_URL_PATH ), '/' );
				if ( 0 === strpos( $feed_path . '/', $path . '/' ) && self::feed_works( $feed, $sslverify ) ) {
					return array(
						'type'  => 'rss',
						'url'   => $feed,
						'title' => $title,
					);
				}
			}
		}

		// 3. WordPress REST API: full content, featured image and tags.
		if ( $allowed( 'wordpress' ) && ( $is_home || 'wordpress' === $only ) ) {
			$api = self::wordpress_api( $xpath, $page['link'], $base );
			if ( $api ) {
				$source = array(
					'type'  => 'wordpress',
					'url'   => $api,
					'title' => $title,
				);
				$test = self::load_wordpress( $source, 1, $sslverify );
				if ( ! is_wp_error( $test ) ) {
					return $source;
				}
				if ( 'wordpress' === $only ) {
					return $test;
				}
			} elseif ( 'wordpress' === $only ) {
				return new WP_Error( 'autoblog_source_not_wordpress', __( 'The WordPress REST API was not found on this site.', 'autoblog' ) );
			}
		}

		if ( $allowed( 'rss' ) && $is_home ) {
			// 4. The feed the page announces.
			foreach ( $feeds as $feed ) {
				if ( self::feed_works( $feed, $sslverify ) ) {
					return array(
						'type'  => 'rss',
						'url'   => $feed,
						'title' => $title,
					);
				}
			}
			// 5. Common feed paths.
			foreach ( self::FEED_PATHS as $feed_path ) {
				$feed = trailingslashit( $base ) . $feed_path;
				if ( self::feed_works( $feed, $sslverify ) ) {
					return array(
						'type'  => 'rss',
						'url'   => $feed,
						'title' => $title,
					);
				}
			}
		}

		// 6. The article links of the page.
		if ( $allowed( 'scrape' ) ) {
			if ( self::article_links( $xpath, $base, 1 ) ) {
				return array(
					'type'  => 'scrape',
					'url'   => $base,
					'title' => $title,
				);
			}
		}

		if ( 'rss' === $only ) {
			return new WP_Error( 'autoblog_source_no_feed', __( 'No RSS feed was found for this URL.', 'autoblog' ) );
		}
		return new WP_Error( 'autoblog_source_not_found', __( 'No posts were found on this page. Try the URL of the blog\'s post list.', 'autoblog' ) );
	}

	/**
	 * Downloads a URL.
	 *
	 * @param string $url       URL.
	 * @param bool   $sslverify Verify SSL.
	 * @return array|WP_Error
	 */
	private static function request( $url, $sslverify = true ) {
		$ssl = static function ( $args ) {
			$args['sslverify'] = false;
			return $args;
		};
		if ( ! $sslverify ) {
			add_filter( 'http_request_args', $ssl );
		}
		$page = ContentExtractor::request( $url );
		remove_filter( 'http_request_args', $ssl );
		return $page;
	}

	/**
	 * Whether a URL looks like a feed (so it is not downloaded twice).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function looks_like_feed_url( $url ) {
		return (bool) preg_match( '#(/feed/?$|/rss/?$|\.(rss|xml|atom)$|/atom/?$|[?&]feed=)#i', (string) $url );
	}

	/**
	 * Whether a downloaded document is a feed.
	 *
	 * @param array $page Page from ContentExtractor::request().
	 * @return bool
	 */
	private static function is_feed( array $page ) {
		if ( preg_match( '#(rss|atom|rdf)\+xml|/xml|text/xml#', $page['type'] ) && ! preg_match( '#xhtml#', $page['type'] ) ) {
			return true;
		}
		$start = ltrim( substr( $page['body'], 0, 1000 ) );
		return (bool) preg_match( '#^(\xEF\xBB\xBF)?(<\?xml[^>]*>\s*)?(<!--.*?-->\s*|<\?xml-stylesheet[^>]*>\s*)*<(rss|feed|rdf:RDF)[\s>]#is', $start );
	}

	/**
	 * Whether a feed URL returns items.
	 *
	 * @param string $url       Feed URL.
	 * @param bool   $sslverify Verify SSL.
	 * @return bool
	 */
	private static function feed_works( $url, $sslverify ) {
		return ! is_wp_error( Importer::fetch( $url, $sslverify ) );
	}

	/**
	 * Page title (site name or <title>).
	 *
	 * @param \DOMXPath $xpath Document.
	 * @return string
	 */
	private static function page_title( $xpath ) {
		foreach ( array( '//meta[@property="og:site_name"]/@content', '//title' ) as $query ) {
			$nodes = $xpath->query( $query );
			if ( $nodes && $nodes->length && '' !== trim( $nodes->item( 0 )->nodeValue ) ) {
				return trim( html_entity_decode( $nodes->item( 0 )->nodeValue, ENT_QUOTES, 'UTF-8' ) );
			}
		}
		return '';
	}

	/**
	 * Feeds announced by <link rel="alternate">, without comment feeds.
	 *
	 * @param \DOMXPath $xpath Document.
	 * @param string    $base  Page URL.
	 * @return string[]
	 */
	private static function announced_feeds( $xpath, $base ) {
		$feeds = array();
		$nodes = $xpath->query( '//link[@rel="alternate"][contains(@type,"rss") or contains(@type,"atom")][@href]' );
		foreach ( $nodes as $node ) {
			$href  = ContentExtractor::absolute( trim( $node->getAttribute( 'href' ) ), $base );
			$label = strtolower( $node->getAttribute( 'title' ) . ' ' . $href );
			if ( '' === $href || preg_match( '#comment|coment[aá]rio|/comments/#u', $label ) || preg_match( '#/wp-json/#', $href ) ) {
				continue;
			}
			$feeds[] = $href;
		}
		return array_values( array_unique( $feeds ) );
	}

	/**
	 * WordPress REST API root of a page, if it is a WordPress site.
	 *
	 * @param \DOMXPath $xpath  Document.
	 * @param string    $header Link header.
	 * @param string    $base   Page URL.
	 * @return string
	 */
	private static function wordpress_api( $xpath, $header, $base ) {
		if ( $header && preg_match( '#<([^>]+)>\s*;\s*rel="https://api\.w\.org/"#', $header, $match ) ) {
			return ContentExtractor::absolute( $match[1], $base );
		}
		$nodes = $xpath->query( '//link[@rel="https://api.w.org/"]/@href' );
		if ( $nodes && $nodes->length ) {
			return ContentExtractor::absolute( trim( $nodes->item( 0 )->nodeValue ), $base );
		}
		return '';
	}

	/**
	 * Builds a REST API URL from the API root.
	 *
	 * @param string $root  API root (…/wp-json/ or …/?rest_route=/).
	 * @param string $route Route, e.g. wp/v2/posts.
	 * @param array  $args  Query args.
	 * @return string
	 */
	private static function api_url( $root, $route, array $args ) {
		if ( false !== strpos( $root, 'rest_route=' ) ) {
			$url = add_query_arg( 'rest_route', '/' . $route, remove_query_arg( 'rest_route', $root ) );
		} else {
			$url = trailingslashit( $root ) . $route;
		}
		return add_query_arg( $args, $url );
	}

	/**
	 * Loads posts from the WordPress REST API.
	 *
	 * @param array $source    Source.
	 * @param int   $limit     Maximum items.
	 * @param bool  $sslverify Verify SSL.
	 * @return Collection|WP_Error
	 */
	public static function load_wordpress( array $source, $limit = 20, $sslverify = true ) {
		$url = self::api_url(
			$source['url'],
			'wp/v2/posts',
			array(
				'per_page' => max( 1, min( 50, (int) $limit ) ),
				'_embed'   => 1,
			)
		);

		$args = array(
			'timeout'    => (int) AUTOBLOG_FEED_FETCHING_TIMEOUT,
			'user-agent' => 'Mozilla/5.0 (compatible; AutoBlog/' . AUTOBLOG_VERSION . '; +' . home_url( '/' ) . ')',
			'sslverify'  => (bool) $sslverify,
		);
		$response = wp_safe_remote_get( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code  = (int) wp_remote_retrieve_response_code( $response );
		$posts = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $posts ) || ( $posts && ! isset( $posts[0] ) ) ) {
			/* translators: %d: HTTP status */
			return new WP_Error( 'autoblog_wp_api', sprintf( __( 'The WordPress REST API did not return the posts (HTTP %d).', 'autoblog' ), $code ) );
		}
		if ( ! $posts ) {
			return new WP_Error( 'autoblog_empty_feed', __( 'No entries found in the feed.', 'autoblog' ) );
		}

		$items = array();
		foreach ( $posts as $post ) {
			if ( ! is_array( $post ) || empty( $post['link'] ) ) {
				continue;
			}
			$embedded = isset( $post['_embedded'] ) && is_array( $post['_embedded'] ) ? $post['_embedded'] : array();
			$terms    = array();
			if ( ! empty( $embedded['wp:term'] ) && is_array( $embedded['wp:term'] ) ) {
				foreach ( $embedded['wp:term'] as $group ) {
					foreach ( (array) $group as $term ) {
						if ( is_array( $term ) && ! empty( $term['name'] ) && in_array( isset( $term['taxonomy'] ) ? $term['taxonomy'] : '', array( 'category', 'post_tag' ), true ) ) {
							$terms[] = html_entity_decode( $term['name'], ENT_QUOTES, 'UTF-8' );
						}
					}
				}
			}
			$date = ! empty( $post['date_gmt'] ) ? strtotime( $post['date_gmt'] . ' UTC' ) : ( ! empty( $post['date'] ) ? strtotime( $post['date'] ) : 0 );

			$items[] = new Item(
				array(
					'id'         => isset( $post['guid']['rendered'] ) ? html_entity_decode( $post['guid']['rendered'], ENT_QUOTES, 'UTF-8' ) : $post['link'],
					'link'       => $post['link'],
					'title'      => isset( $post['title']['rendered'] ) ? html_entity_decode( wp_strip_all_tags( $post['title']['rendered'] ), ENT_QUOTES, 'UTF-8' ) : '',
					'content'    => isset( $post['content']['rendered'] ) ? (string) $post['content']['rendered'] : '',
					'date'       => (int) $date,
					'author'     => isset( $embedded['author'][0]['name'] ) ? (string) $embedded['author'][0]['name'] : '',
					'categories' => array_values( array_unique( $terms ) ),
					'image'      => isset( $embedded['wp:featuredmedia'][0]['source_url'] ) ? (string) $embedded['wp:featuredmedia'][0]['source_url'] : '',
				)
			);
		}

		$title = isset( $source['title'] ) && $source['title'] ? $source['title'] : (string) wp_parse_url( $source['url'], PHP_URL_HOST );
		return new Collection( $title, $items );
	}

	/**
	 * Loads the article links of a blog page; each article is downloaded only
	 * when the importer needs it.
	 *
	 * @param string $url       Page URL.
	 * @param int    $limit     Maximum items.
	 * @param bool   $sslverify Verify SSL.
	 * @return Collection|WP_Error
	 */
	public static function load_page( $url, $limit = 20, $sslverify = true ) {
		$page = self::request( $url, $sslverify );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$xpath = ContentExtractor::xpath( $page['body'] );
		$links = $xpath ? self::article_links( $xpath, $page['url'], $limit ) : array();
		if ( ! $links ) {
			return new WP_Error( 'autoblog_source_not_found', __( 'No posts were found on this page. Try the URL of the blog\'s post list.', 'autoblog' ) );
		}

		$items = array();
		foreach ( $links as $link => $text ) {
			$items[] = new Item(
				array(
					'id'    => $link,
					'link'  => $link,
					'title' => $text,
				),
				true
			);
		}
		return new Collection( self::page_title( $xpath ), $items );
	}

	/**
	 * Finds the links to articles on a blog page.
	 *
	 * Links are scored by where they are (inside <article> or a heading, in an
	 * element whose class mentions post/entry/card...) and by how they look (a
	 * slug with words, a date in the path, a long anchor text). Menus, headers,
	 * footers, sidebars and archive pages are ignored.
	 *
	 * @param \DOMXPath $xpath Document.
	 * @param string    $base  Page URL.
	 * @param int       $limit Maximum links.
	 * @return array URL => link text, in page order.
	 */
	public static function article_links( $xpath, $base, $limit = 20 ) {
		$host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $base, PHP_URL_HOST ) ) );
		$self = untrailingslashit( strtok( $base, '#' ) );
		$skip = '#/(tag|tags|category|categories|categoria|author|autor|page|pagina|feed|comments|wp-admin|wp-login\.php|wp-content|wp-json|search|busca|login|signin|signup|register|cart|carrinho|checkout|account|minha-conta|contact|contato|about|sobre|privacy|privacidade|terms|termos|cdn-cgi)(/|$)#i';

		$found = array();
		$order = 0;
		foreach ( $xpath->query( '//body//a[@href]' ) as $anchor ) {
			$href = trim( $anchor->getAttribute( 'href' ) );
			if ( '' === $href || '#' === $href[0] || preg_match( '#^(mailto|tel|javascript):#i', $href ) ) {
				continue;
			}
			$url = strtok( ContentExtractor::absolute( $href, $base ), '#' );
			if ( ! $url || ! Importer::valid_url( $url ) ) {
				continue;
			}
			$parts = wp_parse_url( $url );
			if ( preg_replace( '/^www\./', '', strtolower( isset( $parts['host'] ) ? $parts['host'] : '' ) ) !== $host ) {
				continue;
			}
			$path = isset( $parts['path'] ) ? $parts['path'] : '/';
			if ( '/' === $path || untrailingslashit( $url ) === $self || preg_match( $skip, $path ) ) {
				continue;
			}
			if ( preg_match( '#\.(jpe?g|png|gif|webp|svg|pdf|zip|mp3|mp4|xml|css|js)$#i', $path ) ) {
				continue;
			}
			if ( isset( $parts['query'] ) && preg_match( '#(^|&)(s|page|paged|replytocom|share|lang)=#', $parts['query'] ) ) {
				continue;
			}

			$score = 0;
			$node  = $anchor;
			for ( $depth = 0; $node && $depth < 8; $depth++ ) {
				if ( ! $node instanceof \DOMElement ) {
					break;
				}
				$tag = strtolower( $node->tagName );
				if ( in_array( $tag, array( 'nav', 'header', 'footer', 'aside', 'menu' ), true ) ) {
					continue 2;
				}
				$class = strtolower( $node->getAttribute( 'class' ) . ' ' . $node->getAttribute( 'id' ) . ' ' . $node->getAttribute( 'role' ) );
				if ( preg_match( '#\b(menu|navbar|nav|navigation|sidebar|widget|footer|breadcrumb|pagination|share|social|related|comment)#', $class ) && 'article' !== $tag ) {
					continue 2;
				}
				if ( 'article' === $tag ) {
					$score += 3;
				} elseif ( in_array( $tag, array( 'h1', 'h2', 'h3', 'h4' ), true ) && $depth < 3 ) {
					$score += 3;
				}
				if ( preg_match( '#(post|entry|article|card|story|blog|news|noticia|materia|headline|title)#', $class ) ) {
					$score += 1;
				}
				$node = $node->parentNode;
			}

			$slug = basename( untrailingslashit( $path ) );
			if ( substr_count( $slug, '-' ) >= 2 ) {
				$score += 2;
			}
			if ( preg_match( '#/(19|20)\d{2}/\d{1,2}/#', $path ) ) {
				$score += 2;
			}
			$text = trim( preg_replace( '/\s+/u', ' ', $anchor->textContent ) );
			if ( '' === $text ) {
				$text = trim( $anchor->getAttribute( 'title' ) );
			}
			if ( '' === $text ) {
				$images = $anchor->getElementsByTagName( 'img' );
				$text   = $images->length ? trim( $images->item( 0 )->getAttribute( 'alt' ) ) : '';
			}
			$words = count( preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) );
			if ( $words >= 4 ) {
				$score += 2;
			} elseif ( $words <= 2 ) {
				$score -= 1;
			}

			if ( ! isset( $found[ $url ] ) ) {
				$found[ $url ] = array(
					'score' => $score,
					'text'  => $text,
					'order' => $order++,
				);
			} else {
				$found[ $url ]['score'] = max( $found[ $url ]['score'], $score );
				if ( mb_strlen( $text ) > mb_strlen( $found[ $url ]['text'] ) && $words <= 30 ) {
					$found[ $url ]['text'] = $text;
				}
			}
		}

		$min   = (int) apply_filters( 'autoblog_article_link_min_score', 4 );
		$links = array();
		foreach ( $found as $url => $info ) {
			if ( $info['score'] >= $min ) {
				$links[ $url ] = wp_html_excerpt( $info['text'], 200 );
			}
		}
		$links = apply_filters( 'autoblog_article_links', $links, $base );
		return array_slice( $links, 0, max( 1, (int) $limit ), true );
	}
}
