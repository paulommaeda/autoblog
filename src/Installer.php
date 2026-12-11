<?php
/**
 * Database install / upgrade.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the tables. The schema is the same as AutoBlog 4.x so feeds
 * created with the old plugin keep working after the upgrade.
 */
class Installer {

	const DB_VERSION = '5.2.0';
	const OPTION     = 'autoblog_db_version';

	/**
	 * Feeds table name.
	 *
	 * @return string
	 */
	public static function feeds_table() {
		global $wpdb;
		return $wpdb->base_prefix . 'autoblog';
	}

	/**
	 * Logs table name.
	 *
	 * @return string
	 */
	public static function logs_table() {
		global $wpdb;
		return $wpdb->base_prefix . 'autoblog_log';
	}

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ) {
		self::install();

		// Remove events left behind by AutoBlog 4.x.
		wp_unschedule_hook( 'autoblog_process_feeds' );
		wp_unschedule_hook( 'autoblog_process_all_feeds_for_cron' );

		Scheduler::schedule();
	}

	/**
	 * Deactivation hook.
	 */
	public static function deactivate() {
		Scheduler::unschedule();
	}

	/**
	 * Upgrades the schema when the stored version is older.
	 */
	public static function maybe_upgrade() {
		if ( get_site_option( self::OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Creates / updates the tables.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$feeds   = self::feeds_table();
		$logs    = self::logs_table();

		dbDelta(
			"CREATE TABLE {$feeds} (
  feed_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
  blog_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
  feed_meta LONGTEXT,
  active INT DEFAULT NULL,
  nextcheck BIGINT UNSIGNED DEFAULT NULL,
  lastupdated BIGINT UNSIGNED DEFAULT NULL,
  PRIMARY KEY  (feed_id),
  KEY site_id (site_id),
  KEY blog_id (blog_id),
  KEY nextcheck (nextcheck)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$logs} (
  log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  feed_id BIGINT UNSIGNED NOT NULL,
  cron_id BIGINT UNSIGNED NOT NULL,
  log_at BIGINT UNSIGNED NOT NULL,
  log_type SMALLINT UNSIGNED NOT NULL,
  log_info LONGTEXT,
  PRIMARY KEY  (log_id),
  KEY feed_id (feed_id),
  KEY cron_id (cron_id),
  KEY feed_log_type (feed_id,log_type)
) {$charset};"
		);

		$previous = get_site_option( self::OPTION );
		if ( $previous && version_compare( $previous, '5.2.0', '<' ) ) {
			// 5.2.0: one post at a time by default (the old default of 5 could overload shared hosting).
			$settings = get_option( 'autoblog_settings' );
			if ( is_array( $settings ) && ( ! isset( $settings['items_per_run'] ) || 5 === (int) $settings['items_per_run'] ) ) {
				$settings['items_per_run'] = 1;
				update_option( 'autoblog_settings', $settings );
			}
		}
		if ( ! $previous || version_compare( $previous, '5.0.0', '<' ) ) {
			self::migrate_legacy();
		}

		update_site_option( self::OPTION, self::DB_VERSION );
	}

	/**
	 * AutoBlog 4.x never filled the `active` column: derive it from each
	 * feed's interval so the scheduler picks the old feeds up.
	 */
	private static function migrate_legacy() {
		global $wpdb;
		$table = self::feeds_table();
		$rows  = $wpdb->get_results( "SELECT feed_id, feed_meta FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $rows as $row ) {
			$meta = is_serialized( $row['feed_meta'] ) ? @unserialize( $row['feed_meta'], array( 'allowed_classes' => false ) ) : array(); // phpcs:ignore
			$on   = is_array( $meta ) && ! empty( $meta['processfeed'] ) && (int) $meta['processfeed'] > 0;
			$data = array( 'active' => $on ? 1 : 0 );
			// 4.x feeds created in the network admin kept the target site in the "blog" setting.
			if ( is_array( $meta ) && ! empty( $meta['blog'] ) && (int) $meta['blog'] > 0 ) {
				$data['blog_id'] = (int) $meta['blog'];
			}
			$wpdb->update( $table, $data, array( 'feed_id' => (int) $row['feed_id'] ) );
		}
	}
}
