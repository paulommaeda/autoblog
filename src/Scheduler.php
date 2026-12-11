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
	const DAILY_HOOK = 'autoblog_daily';
	const INTERVAL   = 'autoblog_five_minutes';

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_filter( 'cron_schedules', array( $this, 'add_interval' ) ); // phpcs:ignore WordPress.WP.CronInterval
		add_action( self::HOOK, array( __CLASS__, 'run_due' ) );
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
		wp_clear_scheduled_hook( self::DAILY_HOOK );
	}

	/**
	 * Processes every due feed of the current site, within a time budget.
	 *
	 * @param int $budget Seconds.
	 * @return array Summaries keyed by feed id.
	 */
	public static function run_due( $budget = 0 ) {
		$budget = $budget ? (int) $budget : (int) apply_filters( 'autoblog_run_time_budget', 240 );
		$start  = time();
		$result = array();

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( max( 300, $budget + 60 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		ignore_user_abort( true );

		foreach ( Feeds::due( 20 ) as $feed_id ) {
			if ( time() - $start > $budget ) {
				break;
			}
			$result[ $feed_id ] = Importer::run( $feed_id );
		}
		return $result;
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
