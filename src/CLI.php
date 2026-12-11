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
	 * ## EXAMPLES
	 *
	 *     wp autoblog run
	 *     wp autoblog run --feed=3
	 */
	public function run( $args, $assoc_args ) {
		if ( ! empty( $assoc_args['feed'] ) ) {
			$results = array( (int) $assoc_args['feed'] => Importer::run( (int) $assoc_args['feed'], true ) );
		} elseif ( ! empty( $assoc_args['all'] ) ) {
			$results = array();
			foreach ( Feeds::all() as $feed ) {
				$results[ $feed['feed_id'] ] = Importer::run( $feed['feed_id'], true );
			}
		} else {
			$results = Scheduler::run_due( 3600 );
		}

		if ( ! $results ) {
			WP_CLI::log( 'No feeds due.' );
			return;
		}
		foreach ( $results as $feed_id => $stats ) {
			WP_CLI::log( sprintf( 'Feed #%d: %d imported, %d updated, %d skipped.', $feed_id, $stats['imported'], $stats['updated'], $stats['skipped'] ) );
			foreach ( $stats['errors'] as $error ) {
				WP_CLI::warning( $error );
			}
		}
		WP_CLI::success( 'Done.' );
	}
}
