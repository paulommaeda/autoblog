<?php
/**
 * Category of a generic item.
 *
 * @package AutoBlog
 */

namespace AutoBlog\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal category object (SimplePie_Category subset).
 */
class Category {

	/**
	 * Label.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * Constructor.
	 *
	 * @param string $label Label.
	 */
	public function __construct( $label ) {
		$this->label = (string) $label;
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return $this->label;
	}

	/**
	 * Term.
	 *
	 * @return string
	 */
	public function get_term() {
		return $this->label;
	}
}
