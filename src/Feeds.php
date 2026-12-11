<?php
/**
 * Feed repository.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for feeds. Feed settings are stored serialized in `feed_meta`, with the
 * same keys used by AutoBlog 4.x plus the new AI keys.
 */
class Feeds {

	/**
	 * Default feed settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Source.
			'title'              => '',
			'url'                => '',
			'source_type'        => 'auto',
			'source_resolved'    => null,
			'social'             => 0,
			'social_facebook'    => 0,
			'social_instagram'   => 0,
			'social_instructions' => '',
			'forcessl'           => 'yes',
			'fullcontent'        => 0,
			// Publishing.
			'posttype'           => 'post',
			'poststatus'         => 'publish',
			'author'             => 0,
			'altauthor'          => 0,
			'category'           => -1,
			'tag'                => '',
			'feedcatsare'        => 'post_tag',
			'originalcategories' => 0,
			'postdate'           => 'existing',
			// Content.
			'useexcerpt'         => '1',
			'excerptnumber'      => 0,
			'excerptnumberof'    => 'words',
			'source'             => '',
			'nofollow'           => 0,
			'newwindow'          => 0,
			'canonical'          => 0,
			'overridedups'       => 0,
			// Images.
			'featuredimage'      => 'AUTO',
			'cacheimages'        => 0,
			'stripimages'        => 0,
			// AI.
			'ai_mode'            => '',
			'ai_provider'        => '',
			'ai_model'           => '',
			'ai_language'        => '',
			'ai_instructions'    => '',
			'ai_title'           => 1,
			'ai_excerpt'         => 1,
			'ai_tags'            => 0,
			'ai_on_failure'      => 'skip',
			// Filters.
			'allwords'           => '',
			'anywords'           => '',
			'phrase'             => '',
			'nonewords'          => '',
			'anytags'            => '',
			'regex'              => '',
			// Schedule.
			'processfeed'        => 60,
			'poststoimport'      => 0,
			'startfrom'          => 0,
			'endon'              => 0,
		);
	}

	/**
	 * Returns one feed (row + parsed settings) or null.
	 *
	 * @param int $feed_id Feed id.
	 * @return array|null
	 */
	public static function get( $feed_id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . Installer::feeds_table() . ' WHERE feed_id = %d', $feed_id ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			ARRAY_A
		);
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Lists the feeds of the current site.
	 *
	 * @param array $args Query args: blog_id, orderby, order, search.
	 * @return array
	 */
	public static function all( array $args = array() ) {
		global $wpdb;
		$blog_id = isset( $args['blog_id'] ) ? (int) $args['blog_id'] : get_current_blog_id();
		$rows    = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . Installer::feeds_table() . ' WHERE blog_id = %d ORDER BY feed_id DESC', $blog_id ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			ARRAY_A
		);
		$feeds   = array_map( array( __CLASS__, 'hydrate' ), (array) $rows );

		if ( ! empty( $args['search'] ) ) {
			$needle = strtolower( $args['search'] );
			$feeds  = array_values(
				array_filter(
					$feeds,
					static function ( $feed ) use ( $needle ) {
						return false !== strpos( strtolower( $feed['meta']['title'] . ' ' . $feed['meta']['url'] ), $needle );
					}
				)
			);
		}

		return $feeds;
	}

	/**
	 * Returns ids of the feeds of the current site that are due.
	 *
	 * @param int $limit Max feeds.
	 * @return int[]
	 */
	public static function due( $limit = 10 ) {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT feed_id FROM ' . Installer::feeds_table() . ' WHERE blog_id = %d AND ( active IS NULL OR active = 1 ) AND ( nextcheck IS NULL OR nextcheck <= %d ) ORDER BY nextcheck ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				get_current_blog_id(),
				time(),
				$limit
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Inserts or updates a feed.
	 *
	 * @param array $meta    Feed settings.
	 * @param int   $feed_id Feed id (0 = new).
	 * @return int Feed id.
	 */
	public static function save( array $meta, $feed_id = 0 ) {
		global $wpdb;
		$meta = wp_parse_args( $meta, self::defaults() );

		$data = array(
			'site_id'   => get_current_network_id(),
			'blog_id'   => get_current_blog_id(),
			'feed_meta' => serialize( $meta ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- format shared with AutoBlog 4.x.
			'active'    => (int) $meta['processfeed'] > 0 ? 1 : 0,
		);

		if ( $feed_id ) {
			$wpdb->update( Installer::feeds_table(), $data, array( 'feed_id' => $feed_id ) );
			// Reschedule: run at the new interval from the last run.
			$feed = self::get( $feed_id );
			if ( $feed && $feed['lastupdated'] ) {
				self::set_nextcheck( $feed_id, (int) $feed['lastupdated'] + (int) $meta['processfeed'] * MINUTE_IN_SECONDS );
			}
			return (int) $feed_id;
		}

		$data['nextcheck']   = time();
		$data['lastupdated'] = 0;
		$wpdb->insert( Installer::feeds_table(), $data );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Deletes a feed and its logs.
	 *
	 * @param int $feed_id Feed id.
	 */
	public static function delete( $feed_id ) {
		global $wpdb;
		$wpdb->delete( Installer::feeds_table(), array( 'feed_id' => $feed_id ) );
		$wpdb->delete( Installer::logs_table(), array( 'feed_id' => $feed_id ) );
		delete_option( 'autoblog_failed_' . $feed_id );
		delete_transient( 'autoblog_rejected_' . $feed_id );
	}

	/**
	 * Updates the next check timestamp.
	 *
	 * @param int $feed_id Feed id.
	 * @param int $time    Timestamp.
	 */
	public static function set_nextcheck( $feed_id, $time ) {
		global $wpdb;
		$wpdb->update( Installer::feeds_table(), array( 'nextcheck' => (int) $time ), array( 'feed_id' => $feed_id ) );
	}

	/**
	 * Marks the feed as processed now and schedules the next run.
	 *
	 * @param array $feed   Feed.
	 * @param bool  $forced Manual run (keeps the schedule).
	 */
	public static function touch( array $feed, $forced = false ) {
		global $wpdb;
		$now  = time();
		$data = array( 'lastupdated' => $now );
		if ( ! $forced ) {
			$interval          = max( 5, (int) $feed['meta']['processfeed'] );
			$data['nextcheck'] = $now + $interval * MINUTE_IN_SECONDS;
		}
		$wpdb->update( Installer::feeds_table(), $data, array( 'feed_id' => $feed['feed_id'] ) );
	}

	/**
	 * Turns a DB row into a feed array.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function hydrate( array $row ) {
		$meta = array();
		if ( ! empty( $row['feed_meta'] ) && is_serialized( $row['feed_meta'] ) ) {
			$meta = @unserialize( $row['feed_meta'], array( 'allowed_classes' => false ) ); // phpcs:ignore
		}
		$meta = wp_parse_args( is_array( $meta ) ? $meta : array(), self::defaults() );

		// AutoBlog 4.x stored the dates as day/month/year fields too; prefer the timestamps.
		$row['feed_id']     = (int) $row['feed_id'];
		$row['blog_id']     = (int) $row['blog_id'];
		$row['nextcheck']   = (int) $row['nextcheck'];
		$row['lastupdated'] = (int) $row['lastupdated'];
		$row['meta']        = $meta;
		unset( $row['feed_meta'] );
		return $row;
	}
}
