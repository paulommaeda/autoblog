<?php
/**
 * Global import lock.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

defined( 'ABSPATH' ) || exit;

/**
 * Makes sure only one import runs at a time on the whole site, whatever
 * started it (WP-Cron, the cron URL, "Run now" or WP-CLI).
 *
 * The lock is a row in the options table created with INSERT IGNORE, which is
 * atomic: when two requests try at the same time, only one gets it. A lock
 * older than the timeout (a run that died) is taken over.
 */
class Lock {

	const OPTION = 'autoblog_import_lock';

	/**
	 * Seconds after which a lock is considered abandoned.
	 */
	const TIMEOUT = 15 * MINUTE_IN_SECONDS;

	/**
	 * Nesting level in this request (the lock is reentrant).
	 *
	 * @var int
	 */
	private static $depth = 0;

	/**
	 * Tries to take the lock.
	 *
	 * @return bool
	 */
	public static function acquire() {
		if ( self::$depth > 0 ) {
			self::$depth++;
			return true;
		}

		global $wpdb;
		$now = time();
		$got = $wpdb->query(
			$wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::OPTION, (string) $now )
		);

		if ( ! $got ) {
			$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );
			if ( $since && $now - $since < self::TIMEOUT ) {
				return false;
			}
			// Abandoned lock: take it over only if nobody else did meanwhile.
			$got = $wpdb->query(
				$wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, self::OPTION, (string) $since )
			);
			if ( ! $got ) {
				return false;
			}
		}

		wp_cache_delete( self::OPTION, 'options' );
		self::$depth = 1;
		return true;
	}

	/**
	 * Keeps the lock alive during a long run.
	 */
	public static function refresh() {
		global $wpdb;
		if ( self::$depth > 0 ) {
			$wpdb->update( $wpdb->options, array( 'option_value' => (string) time() ), array( 'option_name' => self::OPTION ) );
		}
	}

	/**
	 * Releases the lock.
	 */
	public static function release() {
		if ( self::$depth <= 0 ) {
			return;
		}
		self::$depth--;
		if ( 0 === self::$depth ) {
			global $wpdb;
			$wpdb->delete( $wpdb->options, array( 'option_name' => self::OPTION ) );
			wp_cache_delete( self::OPTION, 'options' );
		}
	}

	/**
	 * Whether an import is running (in any request).
	 *
	 * @return bool
	 */
	public static function is_locked() {
		global $wpdb;
		$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );
		return $since && time() - $since < self::TIMEOUT;
	}
}
