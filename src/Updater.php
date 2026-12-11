<?php
/**
 * Updates from GitHub releases.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

defined( 'ABSPATH' ) || exit;

/**
 * Feeds WordPress' own update system with the latest GitHub release, through
 * the "Update URI" header (WordPress 5.8+). Updates then show up in
 * Dashboard → Updates and on the Plugins screen, and auto-updates work.
 */
class Updater {

	const CACHE_KEY = 'autoblog_github_release';
	const ASSET     = 'autoblog.zip';

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_filter( 'update_plugins_github.com', array( $this, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( $this, 'details' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_folder' ), 10, 4 );
		add_filter( 'http_request_args', array( $this, 'auth' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( AUTOBLOG_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_post_autoblog_check_update', array( $this, 'force_check' ) );
		add_action( 'upgrader_process_complete', array( $this, 'clear_cache' ), 10, 0 );
	}

	/**
	 * Latest release info (cached).
	 *
	 * @param bool $force Skip the cache.
	 * @return array|null version, package, url, changelog, published.
	 */
	public static function latest( $force = false ) {
		$cached = get_site_transient( self::CACHE_KEY );
		if ( ! $force && is_array( $cached ) ) {
			return isset( $cached['version'] ) ? $cached : null;
		}

		$repo     = apply_filters( 'autoblog_github_repo', AUTOBLOG_GITHUB_REPO );
		$response = wp_remote_get(
			'https://api.github.com/repos/' . $repo . '/releases/latest',
			array(
				'timeout' => 15,
				'headers' => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);

		$release = null;
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( is_array( $data ) && ! empty( $data['tag_name'] ) ) {
				$package = '';
				foreach ( (array) ( isset( $data['assets'] ) ? $data['assets'] : array() ) as $asset ) {
					if ( isset( $asset['name'] ) && self::ASSET === $asset['name'] ) {
						$package = Settings::get( 'github_token' ) ? $asset['url'] : $asset['browser_download_url'];
						break;
					}
				}
				if ( ! $package ) {
					$package = $data['zipball_url'];
				}
				$release = array(
					'version'   => ltrim( $data['tag_name'], 'vV' ),
					'package'   => $package,
					'url'       => $data['html_url'],
					'changelog' => isset( $data['body'] ) ? (string) $data['body'] : '',
					'published' => isset( $data['published_at'] ) ? $data['published_at'] : '',
				);
			}
		}

		// Cache failures too (shorter), so a GitHub outage doesn't slow the admin down.
		set_site_transient( self::CACHE_KEY, $release ? $release : array( 'error' => true ), $release ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $release;
	}

	/**
	 * update_plugins_github.com filter.
	 *
	 * @param array|false $update      Update data.
	 * @param array       $plugin_data Plugin headers.
	 * @param string      $plugin_file Plugin file.
	 * @return array|false
	 */
	public function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( AUTOBLOG_FILE ) !== $plugin_file ) {
			return $update;
		}
		$release = self::latest();
		if ( ! $release ) {
			return $update;
		}
		return array(
			'id'           => $plugin_data['UpdateURI'],
			'slug'         => 'autoblog',
			'plugin'       => $plugin_file,
			'version'      => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'requires_php' => '7.4',
			'requires'     => '6.0',
		);
	}

	/**
	 * "View details" modal.
	 *
	 * @param false|object $result Result.
	 * @param string       $action Action.
	 * @param object       $args   Args.
	 * @return false|object
	 */
	public function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'autoblog' !== $args->slug ) {
			return $result;
		}
		$release = self::latest();
		if ( ! $release ) {
			return $result;
		}
		return (object) array(
			'name'          => 'AutoBlog',
			'slug'          => 'autoblog',
			'version'       => $release['version'],
			'author'        => '<a href="https://github.com/paulommaeda">Paulo Maeda</a>',
			'homepage'      => 'https://github.com/' . AUTOBLOG_GITHUB_REPO,
			'requires'      => '6.0',
			'requires_php'  => '7.4',
			'last_updated'  => $release['published'],
			'download_link' => $release['package'],
			'sections'      => array(
				'description' => '<p>' . esc_html__( 'Imports posts from RSS/Atom feeds, with AI rewriting and translation (OpenAI ChatGPT, Google Gemini and Anthropic Claude).', 'autoblog' ) . '</p>',
				'changelog'   => self::markdown( $release['changelog'] ),
			),
		);
	}

	/**
	 * Renames the extracted folder (GitHub zipballs are named owner-repo-hash).
	 *
	 * @param string       $source        Extracted folder.
	 * @param string       $remote_source Parent folder.
	 * @param \WP_Upgrader $upgrader      Upgrader.
	 * @param array        $hook_extra    Extra.
	 * @return string|\WP_Error
	 */
	public function fix_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;
		if ( empty( $hook_extra['plugin'] ) || plugin_basename( AUTOBLOG_FILE ) !== $hook_extra['plugin'] ) {
			return $source;
		}
		$wanted = trailingslashit( $remote_source ) . dirname( plugin_basename( AUTOBLOG_FILE ) ) . '/';
		if ( trailingslashit( $source ) === $wanted ) {
			return $source;
		}
		if ( $wp_filesystem && $wp_filesystem->move( $source, $wanted, true ) ) {
			return $wanted;
		}
		return $source;
	}

	/**
	 * Sends the optional GitHub token (private repositories / rate limits).
	 *
	 * @param array  $args HTTP args.
	 * @param string $url  URL.
	 * @return array
	 */
	public function auth( $args, $url ) {
		$token = Settings::get( 'github_token' );
		if ( ! $token || false === strpos( $url, 'github.com/' ) ) {
			return $args;
		}
		$repo = AUTOBLOG_GITHUB_REPO;
		if ( false === strpos( $url, 'api.github.com/repos/' . $repo ) ) {
			return $args;
		}
		$args['headers']                  = isset( $args['headers'] ) ? (array) $args['headers'] : array();
		$args['headers']['Authorization'] = 'Bearer ' . $token;
		if ( false !== strpos( $url, '/releases/assets/' ) ) {
			$args['headers']['Accept'] = 'application/octet-stream';
		}
		return $args;
	}

	/**
	 * Links on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		$check = wp_nonce_url( admin_url( 'admin-post.php?action=autoblog_check_update' ), 'autoblog_check_update' );
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=autoblog' ) ) . '">' . esc_html__( 'Feeds', 'autoblog' ) . '</a>',
			'<a href="' . esc_url( $check ) . '">' . esc_html__( 'Check for updates', 'autoblog' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Forces an update check now.
	 */
	public function force_check() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You are not allowed to update plugins.', 'autoblog' ) );
		}
		check_admin_referer( 'autoblog_check_update' );
		self::latest( true );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( self_admin_url( 'update-core.php?force-check=1' ) );
		exit;
	}

	/**
	 * Clears the cache after an upgrade.
	 */
	public function clear_cache() {
		delete_site_transient( self::CACHE_KEY );
	}

	/**
	 * Very small markdown to HTML (release notes).
	 *
	 * @param string $text Markdown.
	 * @return string
	 */
	private static function markdown( $text ) {
		$html  = '';
		$in_ul = false;
		foreach ( preg_split( '/\r?\n/', (string) $text ) as $line ) {
			$line = rtrim( $line );
			if ( preg_match( '/^\s*[-*]\s+(.*)$/', $line, $m ) ) {
				if ( ! $in_ul ) {
					$html .= '<ul>';
					$in_ul = true;
				}
				$html .= '<li>' . esc_html( $m[1] ) . '</li>';
				continue;
			}
			if ( $in_ul ) {
				$html .= '</ul>';
				$in_ul = false;
			}
			if ( preg_match( '/^#{1,6}\s+(.*)$/', $line, $m ) ) {
				$html .= '<h4>' . esc_html( $m[1] ) . '</h4>';
			} elseif ( '' !== $line ) {
				$html .= '<p>' . esc_html( $line ) . '</p>';
			}
		}
		if ( $in_ul ) {
			$html .= '</ul>';
		}
		return $html ? $html : '<p>' . esc_html__( 'See the release notes on GitHub.', 'autoblog' ) . '</p>';
	}
}
