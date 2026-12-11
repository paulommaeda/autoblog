<?php
/**
 * WP-CLI commands.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manage AutoBlog feeds from the command line.
 */
class CLI {

	/**
	 * Lists the feeds of the current site.
	 *
	 * ## EXAMPLES
	 *
	 *     wp autoblog list
	 *
	 * @subcommand list
	 */
	public function list_( $args, $assoc_args ) {
		$rows = array();
		foreach ( Feeds::all() as $feed ) {
			$rows[] = array(
				'id'        => $feed['feed_id'],
				'title'     => $feed['meta']['title'],
				'url'       => $feed['meta']['url'],
				'ai'        => $feed['meta']['ai_mode'] ? $feed['meta']['ai_mode'] : '-',
				'interval'  => $feed['meta']['processfeed'],
				'last_run'  => $feed['lastupdated'] ? wp_date( 'Y-m-d H:i', $feed['lastupdated'] ) : '-',
				'next_run'  => $feed['nextcheck'] ? wp_date( 'Y-m-d H:i', $feed['nextcheck'] ) : '-',
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'title', 'url', 'ai', 'interval', 'last_run', 'next_run' ) );
	}

	/**
	 * Processes feeds.
	 *
	 * ## OPTIONS
	 *
	 * [--feed=<id>]
	 * : Process only this feed (ignores the schedule).
	 *
	 * [--all]
	 * : Process every feed now, ignoring the schedule.
	 *
	 * [--limit=<number>]
	 * : Posts to import in this run (default: the "Posts per run" setting; 0 = no limit).
	 *
	 * ## EXAMPLES
	 *
	 *     wp autoblog run
	 *     wp autoblog run --feed=3
	 */
	public function run( $args, $assoc_args ) {
		$limit = isset( $assoc_args['limit'] ) ? max( 0, (int) $assoc_args['limit'] ) : null;
		if ( ! empty( $assoc_args['feed'] ) ) {
			$results = array( (int) $assoc_args['feed'] => Importer::run( (int) $assoc_args['feed'], true, $limit ) );
		} elseif ( ! empty( $assoc_args['all'] ) ) {
			$results = array();
			$left    = null === $limit ? Importer::per_run() : $limit;
			foreach ( Feeds::all() as $feed ) {
				$stats                         = Importer::run( $feed['feed_id'], true, $left );
				$results[ $feed['feed_id'] ] = $stats;
				if ( $left > 0 ) {
					$left -= (int) $stats['work'];
					if ( $left <= 0 ) {
						break;
					}
				}
			}
		} else {
			if ( \AutoBlog\Lock::is_locked() ) {
				WP_CLI::warning( 'Another import is running.' );
				return;
			}
			$results = Scheduler::run_due( 3600, $limit );
		}

		if ( ! $results ) {
			WP_CLI::log( 'No feeds due.' );
			return;
		}
		foreach ( $results as $feed_id => $stats ) {
			if ( 'social' === $feed_id ) {
				WP_CLI::log( 'Published one post on Facebook/Instagram.' );
				continue;
			}
			WP_CLI::log( sprintf( 'Feed #%d: %d imported, %d updated, %d skipped.', $feed_id, $stats['imported'], $stats['updated'], $stats['skipped'] ) );
			foreach ( $stats['errors'] as $error ) {
				WP_CLI::warning( $error );
			}
		}
		WP_CLI::success( 'Done.' );
	}
}
