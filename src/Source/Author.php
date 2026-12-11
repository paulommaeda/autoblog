<?php
/**
 * Author of a generic item.
 *
 * @package AutoBlog
 */

namespace AutoBlog\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal author object (SimplePie_Author subset).
 */
class Author {

	/**
	 * Name.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * Constructor.
	 *
	 * @param string $name Name.
	 */
	public function __construct( $name ) {
		$this->name = (string) $name;
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->name;
	}

	/**
	 * Unknown.
	 *
	 * @return string
	 */
	public function get_email() {
		return '';
	}

	/**
	 * Unknown.
	 *
	 * @return string
	 */
	public function get_link() {
		return '';
	}
}
