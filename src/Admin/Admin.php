<?php
/**
 * Admin screens.
 *
 * @package AutoBlog
 */

namespace AutoBlog\Admin;

use AutoBlog\AI\Provider;
use AutoBlog\AI\Rewriter;
use AutoBlog\Feeds;
use AutoBlog\Importer;
use AutoBlog\Logger;
use AutoBlog\Scheduler;
use AutoBlog\Settings;
use AutoBlog\Sources;
use AutoBlog\Updater;

defined( 'ABSPATH' ) || exit;

/**
 * Menus, pages and form handlers.
 */
class Admin {

	const CAP = 'manage_options';

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_action( 'admin_post_autoblog_save_feed', array( $this, 'save_feed' ) );
		add_action( 'admin_post_autoblog_delete_feed', array( $this, 'delete_feed' ) );
		add_action( 'admin_post_autoblog_run_feed', array( $this, 'run_feed' ) );
		add_action( 'admin_post_autoblog_duplicate_feed', array( $this, 'duplicate_feed' ) );
		add_action( 'admin_post_autoblog_save_settings', array( $this, 'save_settings' ) );
		add_action( 'wp_ajax_autoblog_models', array( $this, 'ajax_models' ) );
		add_action( 'wp_ajax_autoblog_detect', array( $this, 'ajax_detect' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_posts_by_feed' ) );
	}

	/**
	 * Lets edit.php?autoblog_feed=ID list the posts imported from one feed.
	 *
	 * @param \WP_Query $query Query.
	 */
	public function filter_posts_by_feed( $query ) {
		if ( ! $query->is_main_query() || empty( $_GET['autoblog_feed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$query->set(
			'meta_query',
			array(
				array(
					'key'   => 'original_feed_id',
					'value' => absint( $_GET['autoblog_feed'] ), // phpcs:ignore WordPress.Security.NonceVerification
				),
			)
		);
	}

	/**
	 * Menus.
	 */
	public function menu() {
		add_menu_page( 'AutoBlog', 'AutoBlog', self::CAP, 'autoblog', array( $this, 'page_feeds' ), 'dashicons-rss', 30 );
		add_submenu_page( 'autoblog', __( 'Feeds', 'autoblog' ), __( 'Feeds', 'autoblog' ), self::CAP, 'autoblog', array( $this, 'page_feeds' ) );
		add_submenu_page( 'autoblog', __( 'Add feed', 'autoblog' ), __( 'Add feed', 'autoblog' ), self::CAP, 'autoblog-feed', array( $this, 'page_feed_form' ) );
		add_submenu_page( 'autoblog', __( 'Log', 'autoblog' ), __( 'Log', 'autoblog' ), self::CAP, 'autoblog-log', array( $this, 'page_log' ) );
		add_submenu_page( 'autoblog', __( 'Settings', 'autoblog' ), __( 'Settings', 'autoblog' ), self::CAP, 'autoblog-settings', array( $this, 'page_settings' ) );
		add_submenu_page( 'options.php', __( 'Feed preview', 'autoblog' ), '', self::CAP, 'autoblog-preview', array( $this, 'page_preview' ) );
	}

	/**
	 * CSS / JS.
	 *
	 * @param string $hook Screen hook.
	 */
	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'autoblog' ) && ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'autoblog-admin', AUTOBLOG_URL . 'assets/admin.css', array(), AUTOBLOG_VERSION );
		wp_enqueue_script( 'autoblog-admin', AUTOBLOG_URL . 'assets/admin.js', array( 'jquery' ), AUTOBLOG_VERSION, true );
		wp_localize_script(
			'autoblog-admin',
			'AutoBlogAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'autoblog_models' ),
				'detect'  => wp_create_nonce( 'autoblog_detect' ),
				'meta'    => wp_create_nonce( 'autoblog_meta_connect' ),
				'postUrl' => admin_url( 'admin-post.php' ),
				'i18n'    => array(
					'detecting' => __( 'Looking for posts…', 'autoblog' ),
					'copied'    => __( 'Copied!', 'autoblog' ),
					'publishing' => __( 'Publishing…', 'autoblog' ),
					'pickPage'  => __( 'Choose the Facebook Page:', 'autoblog' ),
					'noIg'      => __( 'no Instagram account linked to this Page', 'autoblog' ),
					'connected' => __( 'Connected. Click "Save settings" to keep it.', 'autoblog' ),
					'loading' => __( 'Loading…', 'autoblog' ),
					'found'   => __( '%d models found. Pick one in the field.', 'autoblog' ),
					'confirm' => __( 'Delete this feed? Imported posts are kept.', 'autoblog' ),
				),
			)
		);
	}

	/**
	 * Flash notices.
	 */
	public function notices() {
		if ( class_exists( 'Autoblog_Plugin', false ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The old AutoBlog 4.x plugin is still active. Deactivate it: AutoBlog 5 already uses your existing feeds, and running both would import posts twice.', 'autoblog' ) . '</p></div>';
		}

		$key    = 'autoblog_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! $notice ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( $notice['type'] ),
			wp_kses_post( $notice['message'] )
		);
	}

	/**
	 * Stores a flash notice.
	 *
	 * @param string $message Message.
	 * @param string $type    success|error|warning|info.
	 */
	private static function flash( $message, $type = 'success' ) {
		set_transient(
			'autoblog_notice_' . get_current_user_id(),
			array(
				'message' => $message,
				'type'    => $type,
			),
			MINUTE_IN_SECONDS * 5
		);
	}

	/**
	 * Permission + nonce check.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autoblog' ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Feed list.
	 */
	public function page_feeds() {
		$feeds = Feeds::all();
		$stats = Logger::stats( 7 );
		include __DIR__ . '/views/feeds.php';
	}

	/**
	 * Feed form.
	 */
	public function page_feed_form() {
		$feed_id = isset( $_GET['feed'] ) ? absint( $_GET['feed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$feed    = $feed_id ? Feeds::get( $feed_id ) : null;
		if ( $feed_id && ( ! $feed || $feed['blog_id'] !== get_current_blog_id() ) ) {
			wp_die( esc_html__( 'Feed not found.', 'autoblog' ) );
		}
		$meta = $feed ? $feed['meta'] : Feeds::defaults();
		if ( ! $feed ) {
			$meta['ai_provider'] = '';
			$meta['altauthor']   = get_current_user_id();
		}
		include __DIR__ . '/views/feed-form.php';
	}

	/**
	 * Feed preview (+ AI test).
	 */
	public function page_preview() {
		$feed_id = isset( $_GET['feed'] ) ? absint( $_GET['feed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$feed    = Feeds::get( $feed_id );
		if ( ! $feed || $feed['blog_id'] !== get_current_blog_id() ) {
			wp_die( esc_html__( 'Feed not found.', 'autoblog' ) );
		}
		$meta      = $feed['meta'];
		$simplepie = Sources::load( $meta, $feed_id );
		$ai_item   = null;
		$ai_result = null;

		if ( isset( $_GET['ai_item'] ) && ! is_wp_error( $simplepie ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			check_admin_referer( 'autoblog_ai_preview_' . $feed_id );
			$index   = absint( $_GET['ai_item'] );
			$ai_item = $simplepie->get_item( $index );
			if ( $ai_item ) {
				$content = (string) $ai_item->get_content();
				if ( ! empty( $meta['fullcontent'] ) && ! ( $ai_item instanceof \AutoBlog\Source\Item && $ai_item->is_page() ) ) {
					$full = \AutoBlog\ContentExtractor::fetch( $ai_item->get_permalink() );
					if ( ! is_wp_error( $full ) && strlen( wp_strip_all_tags( $full['content'] ) ) > strlen( wp_strip_all_tags( $content ) ) ) {
						$content = $full['content'];
					}
				}
				$article   = array(
					'title'   => html_entity_decode( (string) $ai_item->get_title(), ENT_QUOTES, 'UTF-8' ),
					'content' => $content,
					'tags'    => array(),
				);
				$ai_result = $meta['ai_mode'] ? Rewriter::process( $article, $meta ) : null;
				$ai_source = $article;
			}
		}
		include __DIR__ . '/views/preview.php';
	}

	/**
	 * Log.
	 */
	public function page_log() {
		// phpcs:disable WordPress.Security.NonceVerification
		$args   = array(
			'feed_id'  => isset( $_GET['feed'] ) ? absint( $_GET['feed'] ) : 0,
			'type'     => isset( $_GET['type'] ) ? sanitize_key( $_GET['type'] ) : '',
			'page'     => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
			'per_page' => 50,
		);
		// phpcs:enable
		$result = Logger::query( $args );
		$feeds  = Feeds::all();
		include __DIR__ . '/views/log.php';
	}

	/**
	 * Settings.
	 */
	public function page_settings() {
		$settings  = Settings::all();
		$providers = Provider::providers();
		$release   = Updater::latest();
		include __DIR__ . '/views/settings.php';
	}

	/**
	 * Saves a feed.
	 */
	public function save_feed() {
		self::guard( 'autoblog_save_feed' );
		$feed_id = isset( $_POST['feed_id'] ) ? absint( $_POST['feed_id'] ) : 0;
		$input   = isset( $_POST['abtble'] ) && is_array( $_POST['abtble'] ) ? wp_unslash( $_POST['abtble'] ) : array(); // phpcs:ignore WordPress.Security.ValidationSanitization.InputNotSanitized -- sanitized below.

		if ( $feed_id ) {
			$feed = Feeds::get( $feed_id );
			if ( ! $feed || $feed['blog_id'] !== get_current_blog_id() ) {
				wp_die( esc_html__( 'Feed not found.', 'autoblog' ) );
			}
		}

		$meta = self::sanitize_feed( $input );
		if ( ! Importer::valid_url( $meta['url'] ) ) {
			self::flash( __( 'Please enter a valid URL.', 'autoblog' ), 'error' );
			wp_safe_redirect( wp_get_referer() );
			exit;
		}

		// Find out how to read the posts, unless the URL and type did not change.
		$old = $feed_id ? $feed['meta'] : null;
		if ( $old && $old['url'] === $meta['url'] && $old['source_type'] === $meta['source_type'] && ! empty( $old['source_resolved'] ) ) {
			$meta['source_resolved'] = $old['source_resolved'];
			$detected                = $old['source_resolved'];
		} else {
			$detected = Sources::detect( $meta['url'], $meta['source_type'], 'no' !== $meta['forcessl'] );
			if ( ! is_wp_error( $detected ) ) {
				$meta['source_resolved'] = $detected;
			}
		}
		if ( ! is_wp_error( $detected ) && '' === $meta['title'] && ! empty( $detected['title'] ) ) {
			$meta['title'] = sanitize_text_field( $detected['title'] );
		}

		if ( $old && $old != $meta ) { // phpcs:ignore Universal.Operators.StrictComparisons -- filters may have changed.
			delete_transient( 'autoblog_rejected_' . $feed_id );
			delete_option( 'autoblog_failed_' . $feed_id );
		}
		$feed_id = Feeds::save( $meta, $feed_id );

		if ( is_wp_error( $detected ) ) {
			/* translators: %s: error message */
			self::flash( sprintf( __( 'Feed saved, but no posts were found at this URL: %s', 'autoblog' ), $detected->get_error_message() ), 'error' );
			wp_safe_redirect( admin_url( 'admin.php?page=autoblog-feed&feed=' . $feed_id ) );
			exit;
		}

		if ( isset( $_POST['save_and_run'] ) ) {
			wp_safe_redirect( wp_nonce_url( admin_url( 'admin-post.php?action=autoblog_run_feed&feed=' . $feed_id ), 'autoblog_run_feed_' . $feed_id ) );
			exit;
		}

		self::flash( __( 'Feed saved.', 'autoblog' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=autoblog' ) );
		exit;
	}

	/**
	 * Sanitizes the feed form.
	 *
	 * @param array $in Raw input.
	 * @return array
	 */
	private static function sanitize_feed( array $in ) {
		$defaults = Feeds::defaults();
		$get      = static function ( $key ) use ( $in, $defaults ) {
			return isset( $in[ $key ] ) ? $in[ $key ] : $defaults[ $key ];
		};
		$bool     = static function ( $key ) use ( $in ) {
			return empty( $in[ $key ] ) ? 0 : 1;
		};
		$choice   = static function ( $key, array $allowed ) use ( $get, $defaults ) {
			$value = (string) $get( $key );
			return in_array( $value, $allowed, true ) ? $value : $defaults[ $key ];
		};
		$date     = static function ( $key ) use ( $in ) {
			if ( empty( $in[ $key ] ) ) {
				return 0;
			}
			try {
				$dt = new \DateTimeImmutable( sanitize_text_field( $in[ $key ] ) . ( 'endon' === $key ? ' 23:59:59' : ' 00:00:00' ), wp_timezone() );
				return $dt->getTimestamp();
			} catch ( \Exception $e ) {
				return 0;
			}
		};

		$post_types = get_post_types( array( 'public' => true ) );
		$taxonomies = array_merge( array( '' ), array_keys( get_taxonomies( array( 'public' => true ) ) ) );

		$regex = trim( (string) $get( 'regex' ) );
		if ( '' !== $regex && false === @preg_match( $regex, '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$regex = '';
		}

		return array(
			'title'              => sanitize_text_field( $get( 'title' ) ),
			'url'                => esc_url_raw( trim( (string) $get( 'url' ) ) ),
			'source_type'        => $choice( 'source_type', array_keys( Sources::types() ) ),
			'social'             => $bool( 'social' ),
			'social_facebook'    => $bool( 'social_facebook' ),
			'social_instagram'   => $bool( 'social_instagram' ),
			'social_instructions' => sanitize_textarea_field( (string) $get( 'social_instructions' ) ),
			'forcessl'           => empty( $in['forcessl'] ) ? 'no' : 'yes',
			'fullcontent'        => $bool( 'fullcontent' ),
			'posttype'           => in_array( $get( 'posttype' ), $post_types, true ) ? $get( 'posttype' ) : 'post',
			'poststatus'         => $choice( 'poststatus', array( 'publish', 'draft', 'pending', 'private' ) ),
			'author'             => absint( $get( 'author' ) ),
			'altauthor'          => absint( $get( 'altauthor' ) ),
			'category'           => (int) $get( 'category' ),
			'tag'                => sanitize_text_field( $get( 'tag' ) ),
			'feedcatsare'        => in_array( $get( 'feedcatsare' ), $taxonomies, true ) ? $get( 'feedcatsare' ) : '',
			'originalcategories' => $bool( 'originalcategories' ),
			'postdate'           => $choice( 'postdate', array( 'existing', 'current' ) ),
			'useexcerpt'         => $choice( 'useexcerpt', array( '1', '2' ) ),
			'excerptnumber'      => absint( $get( 'excerptnumber' ) ),
			'excerptnumberof'    => $choice( 'excerptnumberof', array( 'words', 'sentences', 'paragraphs' ) ),
			'source'             => wp_kses_post( $get( 'source' ) ),
			'nofollow'           => $bool( 'nofollow' ),
			'newwindow'          => $bool( 'newwindow' ),
			'canonical'          => $bool( 'canonical' ),
			'overridedups'       => $bool( 'overridedups' ),
			'featuredimage'      => $choice( 'featuredimage', array( '', 'AUTO', 'MEDIA', 'ENCLOSURE', 'ASC', 'DESC' ) ),
			'cacheimages'        => $bool( 'cacheimages' ),
			'stripimages'        => $bool( 'stripimages' ),
			'ai_mode'            => $choice( 'ai_mode', array_keys( Rewriter::modes() ) ),
			'ai_provider'        => $choice( 'ai_provider', array_merge( array( '' ), array_keys( Provider::providers() ) ) ),
			'ai_model'           => sanitize_text_field( $get( 'ai_model' ) ),
			'ai_language'        => sanitize_text_field( $get( 'ai_language' ) ),
			'ai_instructions'    => sanitize_textarea_field( $get( 'ai_instructions' ) ),
			'ai_title'           => $bool( 'ai_title' ),
			'ai_excerpt'         => $bool( 'ai_excerpt' ),
			'ai_tags'            => $bool( 'ai_tags' ),
			'ai_on_failure'      => $choice( 'ai_on_failure', array( 'skip', 'original', 'draft' ) ),
			'allwords'           => sanitize_text_field( $get( 'allwords' ) ),
			'anywords'           => sanitize_text_field( $get( 'anywords' ) ),
			'phrase'             => sanitize_text_field( $get( 'phrase' ) ),
			'nonewords'          => sanitize_text_field( $get( 'nonewords' ) ),
			'anytags'            => sanitize_text_field( $get( 'anytags' ) ),
			'regex'              => $regex,
			'processfeed'        => absint( $get( 'processfeed' ) ),
			'poststoimport'      => absint( $get( 'poststoimport' ) ),
			'startfrom'          => $date( 'startfrom' ),
			'endon'              => $date( 'endon' ),
		);
	}

	/**
	 * Deletes a feed.
	 */
	public function delete_feed() {
		$feed_id = isset( $_GET['feed'] ) ? absint( $_GET['feed'] ) : 0;
		self::guard( 'autoblog_delete_feed_' . $feed_id );
		$feed = Feeds::get( $feed_id );
		if ( $feed && $feed['blog_id'] === get_current_blog_id() ) {
			Feeds::delete( $feed_id );
			self::flash( __( 'Feed deleted.', 'autoblog' ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=autoblog' ) );
		exit;
	}

	/**
	 * Duplicates a feed.
	 */
	public function duplicate_feed() {
		$feed_id = isset( $_GET['feed'] ) ? absint( $_GET['feed'] ) : 0;
		self::guard( 'autoblog_duplicate_feed_' . $feed_id );
		$feed = Feeds::get( $feed_id );
		if ( $feed && $feed['blog_id'] === get_current_blog_id() ) {
			$meta           = $feed['meta'];
			$meta['title'] .= ' ' . __( '(copy)', 'autoblog' );
			$new_id         = Feeds::save( $meta );
			wp_safe_redirect( admin_url( 'admin.php?page=autoblog-feed&feed=' . $new_id ) );
			exit;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=autoblog' ) );
		exit;
	}

	/**
	 * Processes a feed now.
	 */
	public function run_feed() {
		$feed_id = isset( $_GET['feed'] ) ? absint( $_GET['feed'] ) : 0;
		self::guard( 'autoblog_run_feed_' . $feed_id );
		$feed = Feeds::get( $feed_id );
		if ( ! $feed || $feed['blog_id'] !== get_current_blog_id() ) {
			wp_die( esc_html__( 'Feed not found.', 'autoblog' ) );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$stats = Importer::run( $feed_id, true );

		$message = sprintf(
			/* translators: 1: feed title, 2: imported, 3: updated, 4: skipped */
			__( '<strong>%1$s</strong>: %2$d imported, %3$d updated, %4$d duplicates skipped.', 'autoblog' ),
			esc_html( $feed['meta']['title'] ? $feed['meta']['title'] : $feed['meta']['url'] ),
			$stats['imported'],
			$stats['updated'],
			$stats['skipped']
		);
		if ( $stats['errors'] ) {
			$message .= '<br>' . implode( '<br>', array_map( 'esc_html', array_slice( $stats['errors'], 0, 5 ) ) );
		}
		if ( ! empty( $stats['more'] ) ) {
			$message .= '<br>' . sprintf(
				/* translators: %d: seconds */
				esc_html__( 'The other new posts are imported in the background, one at a time, with a pause of %d seconds between them.', 'autoblog' ),
				max( 10, (int) Settings::get( 'pause', 60 ) )
			);
		}
		self::flash( $message, $stats['errors'] ? 'warning' : 'success' );
		wp_safe_redirect( admin_url( 'admin.php?page=autoblog' ) );
		exit;
	}

	/**
	 * Saves settings.
	 */
	public function save_settings() {
		self::guard( 'autoblog_save_settings' );
		$in = isset( $_POST['autoblog'] ) && is_array( $_POST['autoblog'] ) ? wp_unslash( $_POST['autoblog'] ) : array(); // phpcs:ignore WordPress.Security.ValidationSanitization.InputNotSanitized -- sanitized below.

		$values = array(
			'default_provider' => isset( $in['default_provider'] ) && array_key_exists( $in['default_provider'], Provider::providers() ) ? $in['default_provider'] : 'openai',
			'openai_model'     => sanitize_text_field( isset( $in['openai_model'] ) ? $in['openai_model'] : '' ),
			'anthropic_model'  => sanitize_text_field( isset( $in['anthropic_model'] ) ? $in['anthropic_model'] : '' ),
			'gemini_model'     => sanitize_text_field( isset( $in['gemini_model'] ) ? $in['gemini_model'] : '' ),
			'anthropic_effort' => isset( $in['anthropic_effort'] ) && in_array( $in['anthropic_effort'], array( '', 'low', 'medium', 'high', 'xhigh', 'max' ), true ) ? $in['anthropic_effort'] : 'medium',
			'ai_timeout'       => max( 30, absint( isset( $in['ai_timeout'] ) ? $in['ai_timeout'] : 180 ) ),
			'default_language' => sanitize_text_field( isset( $in['default_language'] ) ? $in['default_language'] : '' ),
			'max_input_chars'  => absint( isset( $in['max_input_chars'] ) ? $in['max_input_chars'] : 60000 ),
			'items_per_run'    => absint( isset( $in['items_per_run'] ) ? $in['items_per_run'] : 1 ),
			'pause'            => absint( isset( $in['pause'] ) ? $in['pause'] : 60 ),
			'fb_page_id'       => preg_replace( '/[^0-9]/', '', isset( $in['fb_page_id'] ) ? (string) $in['fb_page_id'] : '' ),
			'fb_page_name'     => sanitize_text_field( isset( $in['fb_page_name'] ) ? $in['fb_page_name'] : '' ),
			'ig_user_id'       => preg_replace( '/[^0-9]/', '', isset( $in['ig_user_id'] ) ? (string) $in['ig_user_id'] : '' ),
			'ig_username'      => sanitize_text_field( isset( $in['ig_username'] ) ? $in['ig_username'] : '' ),
			'graph_version'    => isset( $in['graph_version'] ) && preg_match( '/^v\d+\.\d+$/', trim( $in['graph_version'] ) ) ? trim( $in['graph_version'] ) : 'v26.0',
			'facebook_mode'    => isset( $in['facebook_mode'] ) && 'link' === $in['facebook_mode'] ? 'link' : 'photo',
			'facebook_format'  => isset( $in['facebook_format'] ) && array_key_exists( $in['facebook_format'], \AutoBlog\Social\Cards::formats() ) ? $in['facebook_format'] : 'landscape',
			'instagram_format' => isset( $in['instagram_format'] ) && in_array( $in['instagram_format'], array( 'square', 'portrait' ), true ) ? $in['instagram_format'] : 'portrait',
			'social_overlay'   => empty( $in['social_overlay'] ) ? 0 : 1,
			'social_auto_facebook'  => empty( $in['social_auto_facebook'] ) ? 0 : 1,
			'social_auto_instagram' => empty( $in['social_auto_instagram'] ) ? 0 : 1,
			'social_post_types' => array_values( array_intersect( isset( $in['social_post_types'] ) ? (array) $in['social_post_types'] : array(), array_keys( get_post_types( array( 'public' => true ) ) ) ) ),
			'social_color'     => isset( $in['social_color'] ) && sanitize_hex_color( $in['social_color'] ) ? sanitize_hex_color( $in['social_color'] ) : '#1e66f5',
			'social_link_text' => sanitize_text_field( isset( $in['social_link_text'] ) ? $in['social_link_text'] : '' ),
			'social_hashtags'  => sanitize_text_field( isset( $in['social_hashtags'] ) ? $in['social_hashtags'] : '' ),
			'social_instructions' => sanitize_textarea_field( isset( $in['social_instructions'] ) ? $in['social_instructions'] : '' ),
			'log_days'         => max( 1, absint( isset( $in['log_days'] ) ? $in['log_days'] : 14 ) ),
		);

		// Keys: empty field keeps the stored value; the "remove" checkbox clears it.
		foreach ( array( 'openai', 'anthropic', 'gemini' ) as $provider ) {
			$field = $provider . '_key';
			if ( ! empty( $in[ 'remove_' . $field ] ) ) {
				$values[ $field ] = '';
			} elseif ( ! empty( $in[ $field ] ) ) {
				$values[ $field ] = trim( sanitize_text_field( $in[ $field ] ) );
			}
		}
		if ( ! empty( $in['remove_meta_token'] ) ) {
			$values['meta_token'] = '';
		} elseif ( ! empty( $in['meta_token'] ) ) {
			$values['meta_token'] = trim( sanitize_text_field( $in['meta_token'] ) );
		}
		if ( ! empty( $in['remove_github_token'] ) ) {
			$values['github_token'] = '';
		} elseif ( ! empty( $in['github_token'] ) ) {
			$values['github_token'] = trim( sanitize_text_field( $in['github_token'] ) );
		}
		if ( ! empty( $in['regenerate_cron_key'] ) ) {
			$values['cron_key'] = wp_generate_password( 24, false );
		}

		Settings::update( $values );
		delete_site_transient( Updater::CACHE_KEY );
		self::flash( __( 'Settings saved.', 'autoblog' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=autoblog-settings' ) );
		exit;
	}

	/**
	 * AJAX: lists the models of a provider (also tests the key).
	 */
	public function ajax_models() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( __( 'You are not allowed to do this.', 'autoblog' ), 403 );
		}
		check_ajax_referer( 'autoblog_models' );
		$id       = isset( $_POST['provider'] ) ? sanitize_key( $_POST['provider'] ) : '';
		$provider = Provider::make( $id );
		if ( is_wp_error( $provider ) ) {
			wp_send_json_error( $provider->get_error_message() );
		}
		$models = $provider->models();
		if ( is_wp_error( $models ) ) {
			wp_send_json_error( $models->get_error_message() );
		}
		wp_send_json_success( $models );
	}

	/**
	 * AJAX: finds out how to read the posts of a URL and lists a few of them.
	 */
	public function ajax_detect() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( __( 'You are not allowed to do this.', 'autoblog' ), 403 );
		}
		check_ajax_referer( 'autoblog_detect' );
		$url    = isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidationSanitization.InputNotSanitized
		$type   = isset( $_POST['type'] ) ? sanitize_key( $_POST['type'] ) : 'auto';
		$type   = array_key_exists( $type, Sources::types() ) ? $type : 'auto';
		$verify = empty( $_POST['noverify'] );

		$source = Sources::detect( $url, $type, $verify );
		if ( is_wp_error( $source ) ) {
			wp_send_json_error( $source->get_error_message() );
		}
		$items = Sources::load_source( $source, 5, $verify );
		if ( is_wp_error( $items ) ) {
			wp_send_json_error( $items->get_error_message() );
		}

		$titles = array();
		foreach ( $items->get_items( 0, 5 ) as $item ) {
			$title    = $item instanceof \AutoBlog\Source\Item ? $item->get_list_title() : (string) $item->get_title();
			$titles[] = wp_strip_all_tags( html_entity_decode( $title ? $title : (string) $item->get_permalink(), ENT_QUOTES, 'UTF-8' ) );
		}
		$messages = array(
			/* translators: %s: feed URL */
			'rss'       => __( 'RSS feed found: %s', 'autoblog' ),
			/* translators: %s: API URL */
			'wordpress' => __( 'WordPress site: the posts will be read from its REST API (%s), with full content and featured images.', 'autoblog' ),
			/* translators: %s: page URL */
			'scrape'    => __( 'No feed found: the article links on this page (%s) will be read and each article downloaded.', 'autoblog' ),
		);
		wp_send_json_success(
			array(
				'type'    => $source['type'],
				'title'   => isset( $source['title'] ) ? $source['title'] : '',
				'message' => sprintf( $messages[ $source['type'] ], $source['url'] ),
				'items'   => $titles,
			)
		);
	}

	/**
	 * Human readable interval.
	 *
	 * @param int $minutes Minutes.
	 * @return string
	 */
	public static function interval_label( $minutes ) {
		$options = self::intervals();
		if ( isset( $options[ $minutes ] ) ) {
			return $options[ $minutes ];
		}
		/* translators: %d: minutes */
		return sprintf( _n( 'Every %d minute', 'Every %d minutes', $minutes, 'autoblog' ), $minutes );
	}

	/**
	 * Interval options (minutes).
	 *
	 * @return array
	 */
	public static function intervals() {
		return array(
			0    => __( 'Manual only (paused)', 'autoblog' ),
			15   => __( 'Every 15 minutes', 'autoblog' ),
			30   => __( 'Every 30 minutes', 'autoblog' ),
			60   => __( 'Every hour', 'autoblog' ),
			120  => __( 'Every 2 hours', 'autoblog' ),
			360  => __( 'Every 6 hours', 'autoblog' ),
			720  => __( 'Every 12 hours', 'autoblog' ),
			1440 => __( 'Once a day', 'autoblog' ),
		);
	}

	/**
	 * The secret cron URL (for the settings view).
	 *
	 * @return string
	 */
	public static function cron_url() {
		return Scheduler::cron_url();
	}
}
