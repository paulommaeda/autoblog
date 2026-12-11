<?php
/**
 * Scheduling.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

defined( 'ABSPATH' ) || exit;

/**
 * A single recurring WP-Cron event checks which feeds are due. Hosts with
 * WP-Cron disabled can call the secret cron URL or `wp autoblog run` instead.
 */
class Scheduler {

	const HOOK       = 'autoblog_tick';
	const NEXT_HOOK  = 'autoblog_next';
	const DAILY_HOOK = 'autoblog_daily';
	const INTERVAL   = 'autoblog_five_minutes';

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_filter( 'cron_schedules', array( $this, 'add_interval' ) ); // phpcs:ignore WordPress.WP.CronInterval
		add_action( self::HOOK, array( __CLASS__, 'run_due' ) );
		add_action( self::NEXT_HOOK, array( __CLASS__, 'run_due' ) );
		add_action( self::DAILY_HOOK, array( $this, 'daily' ) );
		add_action( 'init', array( $this, 'external_cron' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Adds the five minute interval.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public function add_interval( $schedules ) {
		$schedules[ self::INTERVAL ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 minutes (AutoBlog)', 'autoblog' ),
		);
		return $schedules;
	}

	/**
	 * Makes sure the events are scheduled.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::INTERVAL, self::HOOK );
		}
		if ( ! wp_next_scheduled( self::DAILY_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY_HOOK );
		}
	}

	/**
	 * Removes the events.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::NEXT_HOOK );
		wp_clear_scheduled_hook( self::DAILY_HOOK );
	}

	/**
	 * Processes the due feeds, one post at a time.
	 *
	 * Only one run happens at a time on the site (Lock). A run works on at
	 * most "Posts per run" posts in total, across all feeds; when there is
	 * more to do, the next run is queued only after this one has finished,
	 * with the "Pause between posts" setting in between.
	 *
	 * @param int      $budget Seconds.
	 * @param int|null $limit  Posts per run; null = setting; 0 = no limit.
	 * @return array Summaries keyed by feed id.
	 */
	public static function run_due( $budget = 0, $limit = null ) {
		$budget = $budget ? (int) $budget : (int) apply_filters( 'autoblog_run_time_budget', 240 );
		$limit  = null === $limit ? Importer::per_run() : max( 0, (int) $limit );
		$start  = time();
		$result = array();

		if ( ! Lock::acquire() ) {
			return $result; // Another run is in progress: it will queue the next one.
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( max( 300, $budget + 60 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		ignore_user_abort( true );

		$done = 0;
		try {
			// Facebook/Instagram publishing shares the same one-at-a-time queue.
			if ( ( 0 === $limit || $done < $limit ) && Social\Social::run_one() ) {
				$result['social'] = array(
					'imported' => 0,
					'updated'  => 0,
					'skipped'  => 0,
					'errors'   => array(),
					'work'     => 1,
				);
				++$done;
			}
			foreach ( Feeds::due( 20 ) as $feed_id ) {
				if ( time() - $start > $budget || ( $limit > 0 && $done >= $limit ) ) {
					break;
				}
				$stats              = Importer::run( $feed_id, false, $limit > 0 ? $limit - $done : 0 );
				$result[ $feed_id ] = $stats;
				$done              += isset( $stats['work'] ) ? (int) $stats['work'] : 0;
			}
		} finally {
			Lock::release();
		}

		if ( Feeds::due( 1 ) || Social\Social::has_pending() ) {
			self::queue_next();
		}
		return $result;
	}

	/**
	 * Queues the next run after the pause, unless one is already queued.
	 * Called only when a run has finished, so runs never overlap.
	 */
	public static function queue_next() {
		if ( wp_next_scheduled( self::NEXT_HOOK ) ) {
			return;
		}
		$pause = max( 0, (int) Settings::get( 'pause', 60 ) );
		wp_schedule_single_event( time() + max( 10, $pause ), self::NEXT_HOOK );
	}

	/**
	 * Daily housekeeping.
	 */
	public function daily() {
		Logger::purge( (int) Settings::get( 'log_days', 14 ) );
	}

	/**
	 * Secret URL for a real cron job: https://site/?autoblog_cron=KEY
	 */
	public function external_cron() {
		if ( empty( $_GET['autoblog_cron'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$key = sanitize_text_field( wp_unslash( $_GET['autoblog_cron'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! hash_equals( (string) Settings::get( 'cron_key' ), $key ) ) {
			wp_send_json_error( 'invalid key', 403 );
		}
		nocache_headers();
		wp_send_json_success( self::run_due() );
	}

	/**
	 * The secret cron URL.
	 *
	 * @return string
	 */
	public static function cron_url() {
		return add_query_arg( 'autoblog_cron', Settings::get( 'cron_key' ), home_url( '/' ) );
	}
}
