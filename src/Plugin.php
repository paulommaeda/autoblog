<?php
/**
 * Plugin bootstrap.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every module of the plugin together.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns (and boots) the plugin.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Registers every module.
	 */
	private function boot() {
		load_plugin_textdomain( 'autoblog', false, dirname( plugin_basename( AUTOBLOG_FILE ) ) . '/languages' );

		Installer::maybe_upgrade();

		( new Scheduler() )->register();
		( new Frontend() )->register();
		( new Updater() )->register();
		( new Social\Social() )->register();

		if ( is_admin() ) {
			( new Admin\Admin() )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'autoblog', CLI::class );
		}
	}
}
