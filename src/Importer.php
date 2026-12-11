<?php
/**
 * Feed importer.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

use AutoBlog\AI\Rewriter;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Fetches a feed and turns its items into posts.
 */
class Importer {

	/**
	 * Feed being processed.
	 *
	 * @var array
	 */
	private $feed;

	/**
	 * Feed settings.
	 *
	 * @var array
	 */
	private $meta;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Manual run.
	 *
	 * @var bool
	 */
	private $forced;

	/**
	 * Run summary.
	 *
	 * @var array
	 */
	private $stats = array(
		'imported' => 0,
		'updated'  => 0,
		'skipped'  => 0,
		'errors'   => array(),
		'more'     => false,
		'busy'     => false,
	);

	/**
	 * Maximum posts to work on in this run (0 = no limit).
	 *
	 * @var int
	 */
	private $limit = 1;

	/**
	 * Posts worked on in this run (downloaded, sent to the AI or saved).
	 *
	 * @var int
	 */
	private $work = 0;

	/**
	 * Whether the current item cost any request.
	 *
	 * @var bool
	 */
	private $item_work = false;

	/**
	 * Processes one feed.
	 *
	 * Only one import runs at a time on the site (see Lock). Each run works on
	 * at most `$limit` posts; when items are left, the feed stays due and
	 * the next run is queued after a pause (see Scheduler::queue_next()).
	 *
	 * @param int      $feed_id Feed id.
	 * @param bool     $forced  Manual run: ignores the date window and keeps the schedule.
	 * @param int|null $limit   Posts per run; null = the "Posts per run" setting; 0 = no limit.
	 * @return array Summary: imported, updated, skipped, errors, more (items left), busy (another import running).
	 */
	public static function run( $feed_id, $forced = false, $limit = null ) {
		$importer        = new self();
		$importer->limit = null === $limit ? self::per_run() : max( 0, (int) $limit );

		if ( ! Lock::acquire() ) {
			$importer->stats['busy']     = true;
			$importer->stats['errors'][] = __( 'Another import is running. Posts are imported one at a time; try again in a moment.', 'autoblog' );
			return $importer->stats;
		}
		try {
			$stats = $importer->process( (int) $feed_id, (bool) $forced );
		} finally {
			Lock::release();
		}
		if ( $stats['more'] ) {
			Scheduler::queue_next();
		}
		return $stats;
	}

	/**
	 * The "Posts per run" setting (0 = no limit).
	 *
	 * @return int
	 */
	public static function per_run() {
		return max( 0, (int) Settings::get( 'items_per_run', 1 ) );
	}

	/**
	 * Posts worked on so far.
	 *
	 * @return int
	 */
	public function work() {
		return $this->work;
	}

	/**
	 * Processes one feed.
	 *
	 * @param int  $feed_id Feed id.
	 * @param bool $forced  Manual run.
	 * @return array
	 */
	private function process( $feed_id, $forced ) {
		$feed = Feeds::get( $feed_id );
		if ( ! $feed ) {
			$this->stats['errors'][] = __( 'Feed not found.', 'autoblog' );
			return $this->stats;
		}

		$this->feed   = $feed;
		$this->meta   = apply_filters( 'autoblog_feed_details', $feed['meta'], $feed_id );
		$this->forced = $forced;
		$this->logger = new Logger( $feed_id, time() );

		$switched = false;
		if ( is_multisite() && $feed['blog_id'] && get_current_blog_id() !== $feed['blog_id'] ) {
			switch_to_blog( $feed['blog_id'] );
			$switched = true;
		}

		try {
			$this->process_feed();
		} catch ( \Throwable $e ) {
			$this->error( Logger::PROCESSING_ERRORS, $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')' );
		}

		Feeds::touch( $feed, $forced );
		if ( $this->stats['more'] ) {
			// Items left: keep the feed due so the queue continues with it.
			Feeds::set_nextcheck( $feed_id, time() );
		}

		if ( $switched ) {
			restore_current_blog();
		}
		$this->stats['work'] = $this->work;
		return $this->stats;
	}

	/**
	 * Fetches and walks the feed.
	 */
	private function process_feed() {
		$meta = $this->meta;
		$now  = time();

		if ( ! $this->forced ) {
			if ( ! empty( $meta['startfrom'] ) && $now < (int) $meta['startfrom'] ) {
				$this->logger->log( Logger::FEED_SKIPPED_TOO_EARLY, (int) $meta['startfrom'] );
				return;
			}
			if ( ! empty( $meta['endon'] ) && (int) $meta['endon'] < $now ) {
				$this->logger->log( Logger::FEED_SKIPPED_TOO_LATE, (int) $meta['endon'] );
				return;
			}
		}

		do_action( 'autoblog_pre_process_feed', $this->feed['feed_id'], $meta );

		$simplepie = Sources::load( $meta, (int) $this->feed['feed_id'] );
		if ( is_wp_error( $simplepie ) ) {
			$this->error( Logger::FETCHING_ERRORS, $simplepie->get_error_message() );
			return;
		}

		$max_items = (int) $meta['poststoimport'] > 0 ? (int) $meta['poststoimport'] : $simplepie->get_item_quantity();
		$items     = $simplepie->get_items( 0, $max_items );

		foreach ( $items as $item ) {
			if ( $this->limit > 0 && $this->work >= $this->limit ) {
				// One post at a time: the rest goes to the next run.
				$this->stats['more'] = true;
				break;
			}
			$this->item_work = false;
			$this->process_item( $item );
			if ( $this->item_work ) {
				$this->work++;
				Lock::refresh();
			}
		}

		$total = $this->stats['imported'] + $this->stats['updated'];
		$this->logger->log( $total ? Logger::FEED_PROCESSED : Logger::FEED_PROCESSED_NO_RESULTS, $total );

		do_action( 'autoblog_post_process_feed', $this->feed['feed_id'], $meta );
	}

	/**
	 * Fetches a feed with SimplePie.
	 *
	 * @param string $url       Feed URL.
	 * @param bool   $sslverify Verify SSL certificates.
	 * @return \SimplePie\SimplePie|\SimplePie|WP_Error
	 */
	public static function fetch( $url, $sslverify = true ) {
		if ( ! self::valid_url( $url ) ) {
			return new WP_Error( 'autoblog_invalid_url', __( 'Invalid feed URL.', 'autoblog' ) );
		}

		require_once ABSPATH . WPINC . '/feed.php';

		$cache = static function () {
			return 5 * MINUTE_IN_SECONDS;
		};
		$options = static function ( $feed ) {
			$feed->set_timeout( (int) AUTOBLOG_FEED_FETCHING_TIMEOUT );
		};
		$ssl = static function ( $args ) {
			$args['sslverify'] = false;
			return $args;
		};

		add_filter( 'wp_feed_cache_transient_lifetime', $cache, PHP_INT_MAX );
		add_action( 'wp_feed_options', $options );
		if ( ! $sslverify ) {
			add_filter( 'http_request_args', $ssl );
		}

		$feed = fetch_feed( $url );

		remove_filter( 'wp_feed_cache_transient_lifetime', $cache, PHP_INT_MAX );
		remove_action( 'wp_feed_options', $options );
		remove_filter( 'http_request_args', $ssl );

		if ( is_wp_error( $feed ) ) {
			return $feed;
		}
		if ( ! $feed->get_item_quantity() ) {
			return new WP_Error( 'autoblog_empty_feed', __( 'No entries found in the feed.', 'autoblog' ) );
		}
		return $feed;
	}

	/**
	 * Basic URL check (http/https with a host).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function valid_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return false;
		}
		return in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true );
	}

	/**
	 * Processes one item.
	 *
	 * @param object $item SimplePie item.
	 */
	private function process_item( $item ) {
		$meta     = $this->meta;
		$link     = trim( (string) $item->get_permalink() );
		$existing = self::find_duplicate( $item );
		$update   = $existing && apply_filters( 'autoblog_update_duplicates', ! empty( $meta['overridedups'] ), $meta );

		// Already imported: skip before downloading anything else.
		if ( $existing && ! $update ) {
			$this->stats['skipped']++;
			$this->logger->log(
				Logger::DUPLICATE_POST,
				array(
					'post_id' => $existing,
					'title'   => get_the_title( $existing ),
				)
			);
			return;
		}

		$is_page = $item instanceof Source\Item && $item->is_page();
		if ( $is_page && ! $existing && $this->was_rejected( $link ) ) {
			return;
		}
		$retry_key = $item->get_id() ? (string) $item->get_id() : $link;
		if ( ! $this->forced && $this->must_wait( $retry_key ) ) {
			return; // Failed recently: other posts go first.
		}
		if ( $is_page ) {
			$this->item_work = true; // The article page is downloaded.
		}
		if ( $is_page && '' !== $item->get_error() ) {
			$this->logger->log(
				Logger::FULLCONTENT_FAILED,
				array(
					'title'   => $item->get_list_title() ? $item->get_list_title() : $link,
					'message' => $item->get_error(),
				)
			);
			$this->retry_later( $retry_key );
			return;
		}

		$title = trim( html_entity_decode( (string) $item->get_title(), ENT_QUOTES, 'UTF-8' ) );

		if ( ! self::matches_filters( $item, $meta ) ) {
			$this->logger->log( Logger::POST_DOESNT_MATCH, array( 'title' => $title ) );
			if ( $is_page ) {
				$this->remember_rejected( $link );
			}
			return;
		}

		$original_content = trim( (string) $item->get_content() );
		$hash             = md5( $title . "\n" . $original_content );

		if ( $existing ) {
			if ( get_post_meta( $existing, '_autoblog_hash', true ) === $hash ) {
				$this->stats['skipped']++;
				$this->logger->log(
					Logger::DUPLICATE_POST,
					array(
						'post_id' => $existing,
						'title'   => $title,
					)
				);
				return;
			}
		}

		// Build the article.
		$article = array(
			'title'      => $title,
			'content'    => $original_content,
			'excerpt'    => '',
			'tags'       => self::item_categories( $item ),
			'source_url' => $link,
			'og_image'   => '',
		);

		$this->item_work = true; // From here on, the item costs requests.

		if ( ! empty( $meta['fullcontent'] ) && $link && ! $is_page ) {
			$full = ContentExtractor::fetch( $link );
			if ( is_wp_error( $full ) ) {
				$this->logger->log(
					Logger::FULLCONTENT_FAILED,
					array(
						'title'   => $title,
						'message' => $full->get_error_message(),
					)
				);
			} else {
				if ( strlen( wp_strip_all_tags( $full['content'] ) ) > strlen( wp_strip_all_tags( $article['content'] ) ) ) {
					$article['content'] = $full['content'];
				}
				$article['og_image'] = $full['image'];
			}
		}

		$article['content'] = apply_filters( 'autoblog_post_content_before_import', $article['content'], $meta, $item );
		$article['content'] = self::truncate( $article['content'], $meta );

		$force_draft = false;
		$ai_result   = null;
		if ( ! empty( $meta['ai_mode'] ) ) {
			$ai_result = Rewriter::process( $article, $meta );
			if ( is_wp_error( $ai_result ) ) {
				$this->error(
					Logger::AI_FAILED,
					array(
						'title'   => $title,
						'message' => $ai_result->get_error_message(),
					)
				);
				$on_failure = $meta['ai_on_failure'];
				if ( 'skip' === $on_failure ) {
					// Not marked as imported: it will be retried later.
					$this->retry_later( $retry_key );
					return;
				}
				$force_draft = 'draft' === $on_failure;
				$ai_result   = null;
			} else {
				$this->logger->log(
					Logger::AI_SUCCESS,
					array(
						'title'   => $title,
						'message' => $ai_result['provider'] . ' / ' . $ai_result['model'],
					)
				);
				if ( '' !== $ai_result['title'] ) {
					$article['title'] = $ai_result['title'];
				}
				$article['content'] = $ai_result['content'];
				$article['excerpt'] = $ai_result['excerpt'];
			}
		}

		if ( ! empty( $meta['stripimages'] ) ) {
			$article['content'] = Images::strip( $article['content'] );
		}

		$post_id = $this->save_post( $item, $article, $existing, $force_draft );
		if ( is_wp_error( $post_id ) ) {
			$this->error(
				Logger::POST_INSERT_FAILED,
				array(
					'title'   => $title,
					'message' => $post_id->get_error_message(),
				)
			);
			$this->retry_later( $retry_key );
			return;
		}

		update_post_meta( $post_id, '_autoblog_hash', $hash );
		if ( $ai_result ) {
			update_post_meta( $post_id, '_autoblog_ai', $ai_result['provider'] . ':' . $ai_result['model'] );
			if ( ! empty( $ai_result['tags'] ) && is_object_in_taxonomy( get_post_type( $post_id ), 'post_tag' ) ) {
				wp_set_post_terms( $post_id, $ai_result['tags'], 'post_tag', true );
			}
		}

		$this->handle_images( $post_id, $item, $original_content, $article );

		if ( ! $existing ) {
			try {
				Social\Social::after_import( $post_id, $meta );
			} catch ( \Throwable $e ) {
				$this->error( Logger::PROCESSING_ERRORS, 'Social: ' . $e->getMessage() );
			}
		}

		if ( $existing ) {
			$this->stats['updated']++;
			do_action( 'autoblog_post_post_update', $post_id, $meta, $item );
		} else {
			$this->stats['imported']++;
		}
		$this->logger->log(
			$existing ? Logger::POST_UPDATE_SUCCESS : Logger::POST_INSERT_SUCCESS,
			array(
				'post_id' => $post_id,
				'title'   => $article['title'],
				'link'    => $link,
			)
		);
	}

	/**
	 * Inserts or updates the post.
	 *
	 * @param object $item        SimplePie item.
	 * @param array  $article     Article.
	 * @param int    $existing    Existing post id (update) or 0.
	 * @param bool   $force_draft Save as draft.
	 * @return int|WP_Error
	 */
	private function save_post( $item, array $article, $existing, $force_draft ) {
		$meta = $this->meta;

		if ( $existing ) {
			$data = array(
				'ID'           => $existing,
				'post_title'   => $article['title'],
				'post_content' => $article['content'],
			);
			if ( '' !== $article['excerpt'] ) {
				$data['post_excerpt'] = $article['excerpt'];
			}
			$data    = apply_filters( 'autoblog_pre_post_update', $data, $meta, $item );
			$post_id = wp_update_post( wp_slash( $data ), true );
			return $post_id;
		}

		$data = array(
			'post_title'   => $article['title'],
			'post_content' => $article['content'],
			'post_excerpt' => $article['excerpt'],
			'post_status'  => $force_draft ? 'draft' : $meta['poststatus'],
			'post_type'    => $meta['posttype'],
			'post_author'  => $this->author_id( $item ),
		);
		$data = array_merge( $data, $this->post_dates( $item ) );
		$data = apply_filters( 'autoblog_pre_post_insert', $data, $meta, $item );

		$post_id = wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$this->add_post_meta( $post_id, $item );
		$this->add_taxonomies( $post_id, $item );
		do_action( 'autoblog_post_post_insert', $post_id, $meta, $item );

		return $post_id;
	}

	/**
	 * Stores the origin of the post (same keys as AutoBlog 4.x).
	 *
	 * @param int    $post_id Post.
	 * @param object $item    SimplePie item.
	 */
	private function add_post_meta( $post_id, $item ) {
		$meta = $this->meta;
		$link = trim( (string) $item->get_permalink() );

		update_post_meta( $post_id, 'original_feed_id', $this->feed['feed_id'] );
		update_post_meta( $post_id, 'original_feed', $meta['url'] );
		update_post_meta( $post_id, 'original_feed_title', $meta['title'] );
		update_post_meta( $post_id, 'original_guid', trim( (string) $item->get_id() ) );
		update_post_meta( $post_id, 'original_source', $link );
		update_post_meta( $post_id, 'original_imported_time', time() );

		$author = $item->get_author();
		if ( $author ) {
			if ( $author->get_name() ) {
				update_post_meta( $post_id, 'original_author_name', $author->get_name() );
			}
			if ( $author->get_email() ) {
				update_post_meta( $post_id, 'original_author_email', $author->get_email() );
			}
			if ( $author->get_link() ) {
				update_post_meta( $post_id, 'original_author_link', $author->get_link() );
			}
		}

		if ( ! empty( $meta['canonical'] ) && $link ) {
			update_post_meta( $post_id, '_autoblog_canonical', 1 );
		}

		if ( '' !== trim( (string) $meta['source'] ) && $link ) {
			$text = str_replace(
				array( '%POSTURL%', '%FEEDURL%', '%FEEDTITLE%', '%ORIGINALTITLE%' ),
				array( esc_url( $link ), esc_url( $meta['url'] ), esc_html( $meta['title'] ), esc_html( trim( (string) $item->get_title() ) ) ),
				wp_kses_post( $meta['source'] )
			);
			$rel  = array();
			if ( ! empty( $meta['nofollow'] ) ) {
				$rel[] = 'nofollow';
			}
			if ( ! empty( $meta['newwindow'] ) ) {
				$rel[] = 'noopener';
			}
			$html = sprintf(
				'<a href="%s"%s%s>%s</a>',
				esc_url( $link ),
				$rel ? ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"' : '',
				! empty( $meta['newwindow'] ) ? ' target="_blank"' : '',
				$text
			);
			update_post_meta( $post_id, 'original_source_link_html', apply_filters( 'autoblog_source_link', $html, $meta ) );
		}
	}

	/**
	 * Category, tags and feed terms.
	 *
	 * @param int    $post_id Post.
	 * @param object $item    SimplePie item.
	 */
	private function add_taxonomies( $post_id, $item ) {
		$meta      = $this->meta;
		$post_type = $meta['posttype'];

		if ( is_object_in_taxonomy( $post_type, 'category' ) && (int) $meta['category'] > 0 ) {
			wp_set_object_terms( $post_id, array( (int) $meta['category'] ), 'category' );
		}

		if ( is_object_in_taxonomy( $post_type, 'post_tag' ) && '' !== trim( (string) $meta['tag'] ) ) {
			$tags = array_filter( array_map( 'trim', explode( ',', $meta['tag'] ) ) );
			wp_set_object_terms( $post_id, $tags, 'post_tag', true );
		}

		$taxonomy = 'tag' === $meta['feedcatsare'] ? 'post_tag' : $meta['feedcatsare'];
		if ( ! $taxonomy || ! is_object_in_taxonomy( $post_type, $taxonomy ) ) {
			return;
		}

		$terms = array();
		foreach ( self::item_categories( $item ) as $name ) {
			$term = term_exists( $name, $taxonomy );
			if ( ! $term && ! empty( $meta['originalcategories'] ) ) {
				$term = wp_insert_term( $name, $taxonomy );
			}
			if ( $term && ! is_wp_error( $term ) ) {
				$terms[] = (int) ( is_array( $term ) ? $term['term_id'] : $term );
			}
		}
		$terms = apply_filters( 'autoblog_terms_assigned', array_unique( array_filter( $terms ) ) );
		if ( $terms ) {
			wp_set_object_terms( $post_id, $terms, $taxonomy, true );
		}
	}

	/**
	 * Featured image and content images.
	 *
	 * @param int    $post_id          Post.
	 * @param object $item             SimplePie item.
	 * @param string $original_content Feed content.
	 * @param array  $article          Final article.
	 */
	private function handle_images( $post_id, $item, $original_content, array $article ) {
		$meta = $this->meta;

		if ( ! empty( $meta['cacheimages'] ) && empty( $meta['stripimages'] ) ) {
			$result = Images::localize_content_images( $article['content'], $post_id );
			if ( $result['content'] !== $article['content'] ) {
				wp_update_post(
					wp_slash(
						array(
							'ID'           => $post_id,
							'post_content' => $result['content'],
						)
					)
				);
			}
			foreach ( $result['errors'] as $message ) {
				$this->logger->log(
					Logger::IMAGE_FAILED,
					array(
						'post_id' => $post_id,
						'message' => $message,
					)
				);
			}
		}

		if ( empty( $meta['featuredimage'] ) || has_post_thumbnail( $post_id ) ) {
			return;
		}

		// Look in the original feed content first, then in the full article.
		$url = Images::find_featured( $item, $original_content . "\n" . $article['content'], $meta['featuredimage'], $article['og_image'] );
		if ( ! $url ) {
			return;
		}
		$attachment = Images::sideload( $url, $post_id, $article['title'] );
		if ( is_wp_error( $attachment ) ) {
			$this->logger->log(
				Logger::IMAGE_FAILED,
				array(
					'post_id' => $post_id,
					'message' => $url . ': ' . $attachment->get_error_message(),
				)
			);
			return;
		}
		set_post_thumbnail( $post_id, $attachment );
	}

	/**
	 * Finds the author of the post.
	 *
	 * @param object $item SimplePie item.
	 * @return int
	 */
	private function author_id( $item ) {
		$meta = $this->meta;
		if ( ! empty( $meta['author'] ) ) {
			return (int) $meta['author'];
		}

		$author = $item->get_author();
		if ( $author ) {
			$email = is_email( (string) $author->get_email() );
			if ( $email ) {
				$user = get_user_by( 'email', $email );
				if ( $user ) {
					return (int) $user->ID;
				}
			}
			$name = trim( (string) $author->get_name() );
			if ( $name ) {
				$user = get_user_by( 'login', $name );
				if ( $user ) {
					return (int) $user->ID;
				}
			}
		}

		if ( ! empty( $meta['altauthor'] ) ) {
			return (int) $meta['altauthor'];
		}

		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		return $admins ? (int) $admins[0] : 0;
	}

	/**
	 * Post dates.
	 *
	 * @param object $item SimplePie item.
	 * @return array
	 */
	private function post_dates( $item ) {
		$timestamp = 'existing' === $this->meta['postdate'] ? (int) $item->get_date( 'U' ) : 0;
		if ( $timestamp <= 0 || $timestamp > time() ) {
			return array();
		}
		return array(
			'post_date'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $timestamp ) ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $timestamp ),
		);
	}

	/**
	 * Keeps the first N words/sentences/paragraphs (AutoBlog 4.x "excerpt" option).
	 *
	 * @param string $content HTML.
	 * @param array  $meta    Feed settings.
	 * @return string
	 */
	private static function truncate( $content, array $meta ) {
		$length = absint( $meta['excerptnumber'] );
		if ( '1' === (string) $meta['useexcerpt'] || ! $length ) {
			return $content;
		}

		switch ( $meta['excerptnumberof'] ) {
			case 'sentences':
				$parts = preg_split( '/(?<=[.!?])\s+/u', trim( wp_strip_all_tags( $content ) ) );
				return '<p>' . esc_html( implode( ' ', array_slice( array_filter( $parts ), 0, $length ) ) ) . '</p>';
			case 'paragraphs':
				$text  = preg_replace( '#<br\s*/?>|</p>#i', "\n\n", $content );
				$parts = array_filter( array_map( 'trim', preg_split( '/\n\s*\n/', wp_strip_all_tags( $text ) ) ) );
				return '<p>' . implode( "</p>\n<p>", array_map( 'esc_html', array_slice( $parts, 0, $length ) ) ) . '</p>';
			default:
				return '<p>' . esc_html( wp_trim_words( wp_strip_all_tags( $content ), $length, '…' ) ) . '</p>';
		}
	}

	/**
	 * Labels of the item categories.
	 *
	 * @param object $item SimplePie item.
	 * @return string[]
	 */
	private static function item_categories( $item ) {
		$names = array();
		foreach ( (array) $item->get_categories() as $category ) {
			if ( ! $category ) {
				continue;
			}
			$name = trim( (string) $category->get_label() );
			$name = '' === $name ? trim( (string) $category->get_term() ) : $name;
			if ( '' !== $name ) {
				$names[] = html_entity_decode( $name, ENT_QUOTES, 'UTF-8' );
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Keyword / tag / regex filters.
	 *
	 * @param object $item SimplePie item.
	 * @param array  $meta Feed settings.
	 * @return bool
	 */
	public static function matches_filters( $item, array $meta ) {
		$text = wp_strip_all_tags( $item->get_title() . ' ' . $item->get_content() );

		$has = static function ( $word ) use ( $text ) {
			return (bool) preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $word, '/' ) . '(?![\p{L}\p{N}])/iu', $text );
		};
		$list = static function ( $value ) {
			return array_filter( array_map( 'trim', explode( ',', (string) $value ) ), 'strlen' );
		};

		foreach ( $list( $meta['allwords'] ) as $word ) {
			if ( ! $has( $word ) ) {
				return false;
			}
		}

		$any = $list( $meta['anywords'] );
		if ( $any && ! array_filter( $any, $has ) ) {
			return false;
		}

		if ( '' !== trim( (string) $meta['phrase'] ) && ! $has( trim( $meta['phrase'] ) ) ) {
			return false;
		}

		foreach ( $list( $meta['nonewords'] ) as $word ) {
			if ( $has( $word ) ) {
				return false;
			}
		}

		$tags = $list( $meta['anytags'] );
		if ( $tags ) {
			$item_tags = array_map( 'mb_strtolower', self::item_categories( $item ) );
			if ( ! array_intersect( array_map( 'mb_strtolower', $tags ), $item_tags ) ) {
				return false;
			}
		}

		if ( '' !== trim( (string) $meta['regex'] ) ) {
			$result = @preg_match( $meta['regex'], $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( 1 !== $result ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Items that failed (download, AI or saving) wait before being tried
	 * again, so one broken post does not block the queue: 15 minutes after
	 * the first failure, then 1 hour, 6 hours and 1 day.
	 *
	 * @param string $key Item id or link.
	 * @return bool
	 */
	private function must_wait( $key ) {
		$failed = get_option( 'autoblog_failed_' . $this->feed['feed_id'] );
		$hash   = md5( $key );
		if ( ! is_array( $failed ) || ! isset( $failed[ $hash ] ) ) {
			return false;
		}
		$waits = array( 15 * MINUTE_IN_SECONDS, HOUR_IN_SECONDS, 6 * HOUR_IN_SECONDS, DAY_IN_SECONDS );
		$tries = (int) $failed[ $hash ]['tries'];
		$wait  = $waits[ min( $tries, count( $waits ) ) - 1 ];
		return time() - (int) $failed[ $hash ]['time'] < $wait;
	}

	/**
	 * Remembers a failed item (see must_wait()).
	 *
	 * @param string $key Item id or link.
	 */
	private function retry_later( $key ) {
		$option = 'autoblog_failed_' . $this->feed['feed_id'];
		$failed = get_option( $option );
		$failed = is_array( $failed ) ? $failed : array();
		$hash   = md5( $key );
		$failed[ $hash ] = array(
			'tries' => isset( $failed[ $hash ] ) ? (int) $failed[ $hash ]['tries'] + 1 : 1,
			'time'  => time(),
		);
		// Forget entries older than a week.
		$failed = array_filter(
			$failed,
			static function ( $entry ) {
				return time() - (int) $entry['time'] < WEEK_IN_SECONDS;
			}
		);
		update_option( $option, array_slice( $failed, -300, null, true ), false );
	}

	/**
	 * Pages read from a blog listing that did not pass the filters are
	 * remembered for a week, so they are not downloaded on every run.
	 *
	 * @param string $link Article URL.
	 * @return bool
	 */
	private function was_rejected( $link ) {
		$seen = get_transient( 'autoblog_rejected_' . $this->feed['feed_id'] );
		return is_array( $seen ) && in_array( md5( $link ), $seen, true );
	}

	/**
	 * Remembers a page that did not pass the filters.
	 *
	 * @param string $link Article URL.
	 */
	private function remember_rejected( $link ) {
		$key    = 'autoblog_rejected_' . $this->feed['feed_id'];
		$seen   = get_transient( $key );
		$seen   = is_array( $seen ) ? $seen : array();
		$seen[] = md5( $link );
		set_transient( $key, array_slice( array_unique( $seen ), -300 ), WEEK_IN_SECONDS );
	}

	/**
	 * Finds a post already imported from this item.
	 *
	 * @param object $item SimplePie item.
	 * @return int Post id or 0.
	 */
	public static function find_duplicate( $item ) {
		global $wpdb;
		$checks = array();
		$mode   = AUTOBLOG_POST_DUPLICATE_CHECK;
		if ( 'link' !== $mode && $item->get_id() ) {
			$checks['original_guid'] = trim( (string) $item->get_id() );
		}
		if ( 'guid' !== $mode && $item->get_permalink() ) {
			$checks['original_source'] = trim( (string) $item->get_permalink() );
		}
		foreach ( $checks as $key => $value ) {
			$post_id = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value = %s LIMIT 1",
					$key,
					$value
				)
			);
			if ( $post_id ) {
				return (int) $post_id;
			}
		}
		return 0;
	}

	/**
	 * Logs an error and adds it to the summary.
	 *
	 * @param int   $type Log code.
	 * @param mixed $info Info.
	 */
	private function error( $type, $info ) {
		$this->logger->log( $type, $info );
		$this->stats['errors'][] = Logger::describe( $info );
	}
}
