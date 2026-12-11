<?php
/**
 * Full-article extractor.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

use DOMDocument;
use DOMElement;
use DOMXPath;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Many feeds only carry a summary. This downloads the original page and finds
 * the main article body with a few simple heuristics.
 */
class ContentExtractor {

	/**
	 * Fetches the page and extracts the article.
	 *
	 * @param string $url Page URL.
	 * @return array|WP_Error content (HTML), image (og:image URL).
	 */
	public static function fetch( $url ) {
		$page = self::request( $url );
		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$result = self::extract( $page['body'], $page['url'] );
		if ( '' === $result['content'] ) {
			return new WP_Error( 'autoblog_fullcontent_empty', __( 'Could not find the article text on the original page.', 'autoblog' ) );
		}
		return $result;
	}

	/**
	 * Downloads a page.
	 *
	 * @param string $url URL.
	 * @return array|WP_Error body, url (after redirects), type (content type), link (Link header).
	 */
	public static function request( $url ) {
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 5,
				'user-agent'  => apply_filters( 'autoblog_user_agent', 'Mozilla/5.0 (compatible; AutoBlog/' . AUTOBLOG_VERSION . '; +' . home_url( '/' ) . ')' ),
				'headers'     => array( 'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			/* translators: %d: HTTP status */
			return new WP_Error( 'autoblog_fullcontent_http', sprintf( __( 'The page returned HTTP %d.', 'autoblog' ), $code ) );
		}

		$final = $url;
		if ( isset( $response['http_response'] ) && is_object( $response['http_response'] ) && method_exists( $response['http_response'], 'get_response_object' ) ) {
			$object = $response['http_response']->get_response_object();
			if ( ! empty( $object->url ) ) {
				$final = $object->url;
			}
		}

		$link = wp_remote_retrieve_header( $response, 'link' );
		return array(
			'body' => (string) wp_remote_retrieve_body( $response ),
			'url'  => $final,
			'type' => strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) ),
			'link' => is_array( $link ) ? implode( ', ', $link ) : (string) $link,
		);
	}

	/**
	 * Parses HTML into a DOMXPath.
	 *
	 * @param string $html HTML.
	 * @return DOMXPath|null
	 */
	public static function xpath( $html ) {
		if ( '' === trim( (string) $html ) || ! class_exists( 'DOMDocument' ) ) {
			return null;
		}
		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		return new DOMXPath( $dom );
	}

	/**
	 * Extracts the main content of an HTML page.
	 *
	 * @param string $html     HTML.
	 * @param string $base_url Page URL (to resolve relative links).
	 * @return array content, image.
	 */
	public static function extract( $html, $base_url = '' ) {
		$result = array(
			'content' => '',
			'image'   => '',
			'title'   => '',
			'date'    => 0,
			'author'  => '',
			'tags'    => array(),
		);
		$xpath  = self::xpath( $html );
		if ( ! $xpath ) {
			return $result;
		}
		$dom = $xpath->document;

		$result = array_merge( $result, self::metadata( $xpath, $base_url ) );

		// Remove noise.
		$noise = '//script|//style|//noscript|//nav|//header|//footer|//aside|//form|//button|//svg|//iframe[not(contains(@src,"youtube") or contains(@src,"vimeo"))]'
			. '|//*[contains(concat(" ",normalize-space(@class)," ")," share ") or contains(@class,"related") or contains(@class,"comment") or contains(@class,"newsletter") or contains(@class,"advert") or contains(@class,"sidebar") or contains(@class,"social")]';
		foreach ( iterator_to_array( $xpath->query( $noise ) ) as $node ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}

		// Known article containers, best first.
		$selectors = array(
			'//*[@itemprop="articleBody"]',
			'//article//*[contains(@class,"entry-content") or contains(@class,"post-content") or contains(@class,"article-content") or contains(@class,"article-body") or contains(@class,"story-body")]',
			'//*[contains(@class,"entry-content") or contains(@class,"post-content") or contains(@class,"article-content") or contains(@class,"article-body") or contains(@class,"story-body") or contains(@class,"post-body")]',
			'//article',
			'//main',
		);

		$best       = null;
		$best_score = 0;
		foreach ( $selectors as $selector ) {
			$nodes = $xpath->query( $selector );
			if ( ! $nodes ) {
				continue;
			}
			foreach ( $nodes as $node ) {
				$score = self::score( $node );
				if ( $score > $best_score ) {
					$best       = $node;
					$best_score = $score;
				}
			}
			if ( $best && $best_score > 500 ) {
				break;
			}
		}

		// Fallback: the element that holds the most paragraph text.
		if ( ! $best || $best_score < 500 ) {
			$parents = array();
			foreach ( $xpath->query( '//p' ) as $p ) {
				$parent = $p->parentNode;
				if ( ! $parent instanceof DOMElement ) {
					continue;
				}
				$hash = spl_object_hash( $parent );
				if ( ! isset( $parents[ $hash ] ) ) {
					$parents[ $hash ] = array( $parent, 0 );
				}
				$parents[ $hash ][1] += strlen( trim( $p->textContent ) );
			}
			foreach ( $parents as $entry ) {
				if ( $entry[1] > $best_score ) {
					$best       = $entry[0];
					$best_score = $entry[1];
				}
			}
		}

		if ( ! $best ) {
			return $result;
		}

		// The title is stored separately: drop the article's h1.
		foreach ( iterator_to_array( $xpath->query( './/h1', $best ) ) as $h1 ) {
			$h1->parentNode->removeChild( $h1 );
		}

		// Absolute URLs for images and links; lazy-loaded images.
		foreach ( $xpath->query( './/img', $best ) as $img ) {
			foreach ( array( 'data-src', 'data-lazy-src', 'data-original' ) as $attr ) {
				if ( $img->getAttribute( $attr ) ) {
					$img->setAttribute( 'src', $img->getAttribute( $attr ) );
					break;
				}
			}
			$img->setAttribute( 'src', self::absolute( $img->getAttribute( 'src' ), $base_url ) );
			$img->removeAttribute( 'srcset' );
		}
		foreach ( $xpath->query( './/a[@href]', $best ) as $a ) {
			$a->setAttribute( 'href', self::absolute( $a->getAttribute( 'href' ), $base_url ) );
		}

		$html = '';
		foreach ( $best->childNodes as $child ) {
			$html .= $dom->saveHTML( $child );
		}

		$html              = wp_kses_post( $html );
		$html              = preg_replace( '/\n{3,}/', "\n\n", $html );
		$result['content'] = trim( $html );
		return $result;
	}

	/**
	 * Title, date, author, image and tags from meta tags and JSON-LD.
	 *
	 * @param DOMXPath $xpath    Document.
	 * @param string   $base_url Page URL.
	 * @return array
	 */
	public static function metadata( $xpath, $base_url = '' ) {
		$meta  = static function ( $query ) use ( $xpath ) {
			$nodes = $xpath->query( $query );
			return $nodes && $nodes->length ? trim( $nodes->item( 0 )->nodeValue ) : '';
		};
		$data  = array(
			'title'  => '',
			'date'   => 0,
			'author' => '',
			'image'  => '',
			'tags'   => array(),
		);

		// JSON-LD (Article / BlogPosting / NewsArticle).
		foreach ( $xpath->query( '//script[@type="application/ld+json"]' ) as $script ) {
			$json = json_decode( trim( $script->textContent ), true );
			if ( ! is_array( $json ) ) {
				continue;
			}
			$nodes = isset( $json['@graph'] ) ? (array) $json['@graph'] : ( isset( $json[0] ) ? $json : array( $json ) );
			foreach ( $nodes as $node ) {
				$type = isset( $node['@type'] ) ? implode( ' ', (array) $node['@type'] ) : '';
				if ( ! preg_match( '/Article|BlogPosting|Posting/i', $type ) ) {
					continue;
				}
				if ( ! $data['title'] && ! empty( $node['headline'] ) && is_string( $node['headline'] ) ) {
					$data['title'] = $node['headline'];
				}
				if ( ! $data['date'] && ! empty( $node['datePublished'] ) && is_string( $node['datePublished'] ) ) {
					$data['date'] = (int) strtotime( $node['datePublished'] );
				}
				if ( ! $data['author'] && ! empty( $node['author'] ) ) {
					$author         = isset( $node['author'][0] ) ? $node['author'][0] : $node['author'];
					$data['author'] = is_array( $author ) ? ( isset( $author['name'] ) && is_string( $author['name'] ) ? $author['name'] : '' ) : (string) $author;
				}
				if ( ! $data['image'] && ! empty( $node['image'] ) ) {
					$image         = isset( $node['image'][0] ) ? $node['image'][0] : $node['image'];
					$data['image'] = is_array( $image ) ? ( isset( $image['url'] ) && is_string( $image['url'] ) ? $image['url'] : '' ) : (string) $image;
				}
				if ( ! $data['tags'] && ! empty( $node['keywords'] ) ) {
					$keywords     = is_array( $node['keywords'] ) ? $node['keywords'] : explode( ',', (string) $node['keywords'] );
					$data['tags'] = array_values( array_filter( array_map( 'trim', array_filter( $keywords, 'is_string' ) ) ) );
				}
			}
		}

		if ( ! $data['title'] ) {
			$data['title'] = $meta( '//meta[@property="og:title"]/@content' );
		}
		if ( ! $data['title'] ) {
			$data['title'] = $meta( '//h1' );
		}
		if ( ! $data['title'] ) {
			$data['title'] = $meta( '//title' );
		}
		if ( ! $data['date'] ) {
			$date = $meta( '//meta[@property="article:published_time" or @name="date" or @itemprop="datePublished"]/@content' );
			$date = $date ? $date : $meta( '//time[@datetime]/@datetime' );
			$data['date'] = $date ? (int) strtotime( $date ) : 0;
		}
		if ( ! $data['author'] ) {
			$data['author'] = $meta( '//meta[@name="author"]/@content' );
		}
		if ( ! $data['image'] ) {
			$data['image'] = $meta( '//meta[@property="og:image" or @name="og:image" or @name="twitter:image"]/@content' );
		}
		if ( ! $data['tags'] ) {
			foreach ( $xpath->query( '//meta[@property="article:tag"]/@content' ) as $tag ) {
				$data['tags'][] = trim( $tag->nodeValue );
			}
		}

		$data['title'] = trim( html_entity_decode( wp_strip_all_tags( $data['title'] ), ENT_QUOTES, 'UTF-8' ) );
		$data['image'] = $data['image'] ? self::absolute( $data['image'], $base_url ) : '';
		$data['tags']  = array_values( array_unique( array_filter( $data['tags'] ) ) );
		return $data;
	}

	/**
	 * Scores a candidate by its paragraph text, penalizing link-heavy blocks.
	 *
	 * @param DOMElement $node Node.
	 * @return int
	 */
	private static function score( $node ) {
		if ( ! $node instanceof DOMElement ) {
			return 0;
		}
		$text  = 0;
		$links = 0;
		foreach ( $node->getElementsByTagName( 'p' ) as $p ) {
			$text += strlen( trim( $p->textContent ) );
		}
		foreach ( $node->getElementsByTagName( 'a' ) as $a ) {
			$links += strlen( trim( $a->textContent ) );
		}
		$total = max( 1, strlen( trim( $node->textContent ) ) );
		return (int) ( $text * ( 1 - min( 0.9, $links / $total ) ) );
	}

	/**
	 * Resolves a relative URL.
	 *
	 * @param string $url  URL.
	 * @param string $base Base URL.
	 * @return string
	 */
	public static function absolute( $url, $base ) {
		$url = trim( (string) $url );
		if ( '' === $url || preg_match( '#^(https?:)?//#i', $url ) || preg_match( '#^(data|mailto|tel):#i', $url ) ) {
			return 0 === strpos( $url, '//' ) ? 'https:' . $url : $url;
		}
		if ( '' === $base ) {
			return $url;
		}
		$parts = wp_parse_url( $base );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $url;
		}
		$root = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		if ( '/' === $url[0] ) {
			return $root . $url;
		}
		if ( '#' === $url[0] || '?' === $url[0] ) {
			return $base . $url;
		}
		$path = isset( $parts['path'] ) ? preg_replace( '#/[^/]*$#', '/', $parts['path'] ) : '/';
		return $root . $path . $url;
	}
}
