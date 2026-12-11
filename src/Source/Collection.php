<?php
/**
 * List of generic items.
 *
 * @package AutoBlog
 */

namespace AutoBlog\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Implements the subset of the SimplePie object used by the importer and
 * the preview screen.
 */
class Collection {

	/**
	 * Site / list title.
	 *
	 * @var string
	 */
	private $title;

	/**
	 * Items.
	 *
	 * @var Item[]
	 */
	private $items;

	/**
	 * Constructor.
	 *
	 * @param string $title Title.
	 * @param Item[] $items Items.
	 */
	public function __construct( $title, array $items ) {
		$this->title = (string) $title;
		$this->items = array_values( $items );
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return $this->title;
	}

	/**
	 * Number of items.
	 *
	 * @return int
	 */
	public function get_item_quantity() {
		return count( $this->items );
	}

	/**
	 * Slice of items.
	 *
	 * @param int $start  Offset.
	 * @param int $length Length (0 = all).
	 * @return Item[]
	 */
	public function get_items( $start = 0, $length = 0 ) {
		return array_slice( $this->items, (int) $start, $length ? (int) $length : null );
	}

	/**
	 * One item.
	 *
	 * @param int $index Index.
	 * @return Item|null
	 */
	public function get_item( $index = 0 ) {
		return isset( $this->items[ $index ] ) ? $this->items[ $index ] : null;
	}
}
