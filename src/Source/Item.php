<?php
/**
 * Generic feed item.
 *
 * @package AutoBlog
 */

namespace AutoBlog\Source;

use AutoBlog\ContentExtractor;

defined( 'ABSPATH' ) || exit;

/**
 * An item that is not from an RSS feed (WordPress REST API or a scraped page).
 *
 * It implements the subset of SimplePie_Item used by the importer, so every
 * source goes through the same import pipeline. Scraped items are "lazy": the
 * article page is only downloaded when its content is needed, so links that
 * were already imported cost nothing.
 */
class Item {

	/**
	 * Item data: id, link, title, content, date (timestamp), author,
	 * categories (string[]), image.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Whether the article page still has to be downloaded.
	 *
	 * @var bool
	 */
	private $lazy;

	/**
	 * Whether the content comes from the article page itself.
	 *
	 * @var bool
	 */
	private $page;

	/**
	 * Error of the last download, if any.
	 *
	 * @var string
	 */
	private $error = '';

	/**
	 * Constructor.
	 *
	 * @param array $data Item data.
	 * @param bool  $lazy Download the article on demand.
	 */
	public function __construct( array $data, $lazy = false ) {
		$this->data = wp_parse_args(
			$data,
			array(
				'id'         => '',
				'link'       => '',
				'title'      => '',
				'content'    => '',
				'date'       => 0,
				'author'     => '',
				'categories' => array(),
				'image'      => '',
			)
		);
		$this->lazy = (bool) $lazy;
		$this->page = (bool) $lazy;
	}

	/**
	 * Downloads the article page (once).
	 */
	private function load() {
		if ( ! $this->lazy ) {
			return;
		}
		$this->lazy = false;

		$article = ContentExtractor::fetch( $this->data['link'] );
		if ( is_wp_error( $article ) ) {
			$this->error = $article->get_error_message();
			return;
		}
		foreach ( array( 'title', 'content', 'date', 'author', 'image' ) as $key ) {
			if ( ! empty( $article[ $key ] ) ) {
				$this->data[ $key ] = $article[ $key ];
			}
		}
		if ( ! empty( $article['tags'] ) ) {
			$this->data['categories'] = array_values( array_unique( array_merge( $this->data['categories'], $article['tags'] ) ) );
		}
	}

	/**
	 * Whether the article was not downloaded yet.
	 *
	 * @return bool
	 */
	public function is_lazy() {
		return $this->lazy;
	}

	/**
	 * Whether the content was (or will be) read from the article page, so
	 * there is no need to download it again for the full content.
	 *
	 * @return bool
	 */
	public function is_page() {
		return $this->page;
	}

	/**
	 * Title known without downloading the article (link text).
	 *
	 * @return string
	 */
	public function get_list_title() {
		return $this->data['title'];
	}

	/**
	 * Download error, if any.
	 *
	 * @return string
	 */
	public function get_error() {
		$this->load();
		return $this->error;
	}

	/**
	 * Unique id (stored as original_guid).
	 *
	 * @return string
	 */
	public function get_id() {
		return $this->data['id'] ? $this->data['id'] : $this->data['link'];
	}

	/**
	 * Original URL.
	 *
	 * @return string
	 */
	public function get_permalink() {
		return $this->data['link'];
	}

	/**
	 * Alias used by some code paths.
	 *
	 * @return string
	 */
	public function get_link() {
		return $this->data['link'];
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		$this->load();
		return $this->data['title'];
	}

	/**
	 * HTML content.
	 *
	 * @return string
	 */
	public function get_content() {
		$this->load();
		return $this->data['content'];
	}

	/**
	 * Same as get_content().
	 *
	 * @return string
	 */
	public function get_description() {
		return $this->get_content();
	}

	/**
	 * Publication date.
	 *
	 * @param string $format 'U' for a timestamp, otherwise a date() format.
	 * @return int|string|null
	 */
	public function get_date( $format = 'j F Y, g:i a' ) {
		$this->load();
		$timestamp = (int) $this->data['date'];
		if ( ! $timestamp ) {
			return null;
		}
		return 'U' === $format ? $timestamp : gmdate( $format, $timestamp );
	}

	/**
	 * Author.
	 *
	 * @return Author|null
	 */
	public function get_author() {
		$this->load();
		return '' !== trim( (string) $this->data['author'] ) ? new Author( $this->data['author'] ) : null;
	}

	/**
	 * Categories / tags.
	 *
	 * @return Category[]
	 */
	public function get_categories() {
		$this->load();
		return array_map(
			static function ( $name ) {
				return new Category( $name );
			},
			(array) $this->data['categories']
		);
	}

	/**
	 * Exposes the image as a media:content tag, so the featured image logic
	 * works the same as with RSS.
	 *
	 * @param string $namespace Namespace.
	 * @param string $tag       Tag.
	 * @return array|null
	 */
	public function get_item_tags( $namespace, $tag ) {
		$this->load();
		if ( 'http://search.yahoo.com/mrss/' === $namespace && 'content' === $tag && $this->data['image'] ) {
			return array(
				array(
					'attribs' => array(
						'' => array(
							'url'    => $this->data['image'],
							'medium' => 'image',
						),
					),
				),
			);
		}
		return null;
	}

	/**
	 * No enclosures.
	 *
	 * @return null
	 */
	public function get_enclosure() {
		return null;
	}

	/**
	 * No enclosures.
	 *
	 * @return array
	 */
	public function get_enclosures() {
		return array();
	}
}
