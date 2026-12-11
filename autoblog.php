<?php
/**
 * Plugin Name:       AutoBlog
 * Plugin URI:        https://github.com/paulommaeda/autoblog
 * Description:       Importa posts automaticamente de feeds RSS/Atom, com reescrita e tradução por IA (OpenAI ChatGPT, Google Gemini e Anthropic Claude). Sucessor moderno do AutoBlog da WPMU DEV.
 * Version:           5.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Paulo Maeda
 * Author URI:        https://github.com/paulommaeda
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       autoblog
 * Domain Path:       /languages
 * Update URI:        https://github.com/paulommaeda/autoblog
 *
 * Based on AutoBlog 4.1.1 by WPMU DEV / Incsub (GPLv2).
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'AUTOBLOG_VERSION' ) ) {
	return;
}

define( 'AUTOBLOG_VERSION', '5.2.0' );
define( 'AUTOBLOG_FILE', __FILE__ );
define( 'AUTOBLOG_DIR', plugin_dir_path( __FILE__ ) );
define( 'AUTOBLOG_URL', plugin_dir_url( __FILE__ ) );
define( 'AUTOBLOG_GITHUB_REPO', 'paulommaeda/autoblog' );

// Tunables (can be overridden in wp-config.php).
if ( ! defined( 'AUTOBLOG_FEED_FETCHING_TIMEOUT' ) ) {
	define( 'AUTOBLOG_FEED_FETCHING_TIMEOUT', 20 );
}
if ( ! defined( 'AUTOBLOG_POST_DUPLICATE_CHECK' ) ) {
	define( 'AUTOBLOG_POST_DUPLICATE_CHECK', 'both' ); // both | guid | link
}

/**
 * Minimal PSR-4 autoloader for the AutoBlog\ namespace.
 */
spl_autoload_register(
	static function ( $class ) {
		$prefix = 'AutoBlog\\';
		if ( strpos( $class, $prefix ) !== 0 ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$file     = AUTOBLOG_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'AutoBlog\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AutoBlog\\Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'AutoBlog\\Plugin', 'instance' ) );
