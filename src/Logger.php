<?php
/**
 * Processing log.
 *
 * @package AutoBlog
 */

namespace AutoBlog;

defined( 'ABSPATH' ) || exit;

/**
 * Writes and reads the processing log. Codes are compatible with AutoBlog 4.x.
 */
class Logger {

	const DUPLICATE_POST            = 100;
	const POST_DOESNT_MATCH         = 110;
	const POST_INSERT_FAILED        = 120;
	const POST_INSERT_SUCCESS       = 130;
	const POST_UPDATE_SUCCESS       = 140;
	const AI_SUCCESS                = 150;
	const AI_FAILED                 = 160;
	const IMAGE_FAILED              = 170;
	const FULLCONTENT_FAILED        = 180;
	const INVALID_FEED_URL          = 200;
	const FETCHING_ERRORS           = 210;
	const PROCESSING_ERRORS         = 211;
	const FEED_PROCESSED            = 220;
	const FEED_SKIPPED_TOO_EARLY    = 230;
	const FEED_SKIPPED_TOO_LATE     = 240;
	const FEED_PROCESSED_NO_RESULTS = 250;

	/**
	 * Current feed id.
	 *
	 * @var int
	 */
	private $feed_id;

	/**
	 * Current run id.
	 *
	 * @var int
	 */
	private $run_id;

	/**
	 * Constructor.
	 *
	 * @param int $feed_id Feed id.
	 * @param int $run_id  Run id (timestamp).
	 */
	public function __construct( $feed_id, $run_id ) {
		$this->feed_id = (int) $feed_id;
		$this->run_id  = (int) $run_id;
	}

	/**
	 * Adds a log line.
	 *
	 * @param int   $type Code.
	 * @param mixed $info Extra info.
	 */
	public function log( $type, $info = '' ) {
		global $wpdb;
		$wpdb->insert(
			Installer::logs_table(),
			array(
				'feed_id'  => $this->feed_id,
				'cron_id'  => $this->run_id,
				'log_at'   => time(),
				'log_type' => (int) $type,
				'log_info' => wp_json_encode( $info ),
			),
			array( '%d', '%d', '%d', '%d', '%s' )
		);
	}

	/**
	 * Reads log rows.
	 *
	 * @param array $args feed_id, type ('error'|'success'|''), per_page, page.
	 * @return array{rows: array, total: int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'feed_id'  => 0,
				'type'     => '',
				'per_page' => 50,
				'page'     => 1,
			)
		);

		$feeds_table = Installer::feeds_table();
		$logs_table  = Installer::logs_table();
		$where       = $wpdb->prepare( 'f.blog_id = %d', get_current_blog_id() );

		if ( $args['feed_id'] ) {
			$where .= $wpdb->prepare( ' AND l.feed_id = %d', $args['feed_id'] );
		}
		if ( 'error' === $args['type'] ) {
			$where .= ' AND l.log_type IN (' . implode( ',', self::error_types() ) . ')';
		} elseif ( 'success' === $args['type'] ) {
			$where .= ' AND l.log_type IN (' . self::POST_INSERT_SUCCESS . ',' . self::POST_UPDATE_SUCCESS . ')';
		}

		$offset = max( 0, ( (int) $args['page'] - 1 ) * (int) $args['per_page'] );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$logs_table} l INNER JOIN {$feeds_table} f ON f.feed_id = l.feed_id WHERE {$where}" );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.*, f.feed_meta FROM {$logs_table} l INNER JOIN {$feeds_table} f ON f.feed_id = l.feed_id WHERE {$where} ORDER BY l.log_id DESC LIMIT %d OFFSET %d",
				$args['per_page'],
				$offset
			),
			ARRAY_A
		);
		// phpcs:enable

		foreach ( $rows as &$row ) {
			$row['info']       = self::decode_info( $row['log_info'] );
			$meta              = is_serialized( $row['feed_meta'] ) ? @unserialize( $row['feed_meta'], array( 'allowed_classes' => false ) ) : array(); // phpcs:ignore
			$row['feed_title'] = is_array( $meta ) && ! empty( $meta['title'] ) ? $meta['title'] : '#' . $row['feed_id'];
			unset( $row['feed_meta'] );
		}

		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Counters for the dashboard.
	 *
	 * @param int $days Window in days.
	 * @return array
	 */
	public static function stats( $days = 7 ) {
		global $wpdb;
		$since       = time() - $days * DAY_IN_SECONDS;
		$feeds_table = Installer::feeds_table();
		$logs_table  = Installer::logs_table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.log_type, COUNT(*) AS total FROM {$logs_table} l INNER JOIN {$feeds_table} f ON f.feed_id = l.feed_id WHERE f.blog_id = %d AND l.log_at >= %d GROUP BY l.log_type",
				get_current_blog_id(),
				$since
			),
			ARRAY_A
		);
		// phpcs:enable
		$stats = array(
			'imported'   => 0,
			'updated'    => 0,
			'duplicates' => 0,
			'ai'         => 0,
			'errors'     => 0,
		);
		foreach ( $rows as $row ) {
			$type = (int) $row['log_type'];
			$n    = (int) $row['total'];
			if ( self::POST_INSERT_SUCCESS === $type ) {
				$stats['imported'] += $n;
			} elseif ( self::POST_UPDATE_SUCCESS === $type ) {
				$stats['updated'] += $n;
			} elseif ( self::DUPLICATE_POST === $type ) {
				$stats['duplicates'] += $n;
			} elseif ( self::AI_SUCCESS === $type ) {
				$stats['ai'] += $n;
			} elseif ( in_array( $type, self::error_types(), true ) ) {
				$stats['errors'] += $n;
			}
		}
		return $stats;
	}

	/**
	 * Deletes old log entries.
	 *
	 * @param int $days Keep this many days.
	 */
	public static function purge( $days ) {
		global $wpdb;
		$days = max( 1, (int) $days );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Installer::logs_table() . ' WHERE log_at < %d', time() - $days * DAY_IN_SECONDS ) ); // phpcs:ignore
	}

	/**
	 * Codes considered errors.
	 *
	 * @return int[]
	 */
	public static function error_types() {
		return array(
			self::POST_INSERT_FAILED,
			self::AI_FAILED,
			self::IMAGE_FAILED,
			self::FULLCONTENT_FAILED,
			self::INVALID_FEED_URL,
			self::FETCHING_ERRORS,
			self::PROCESSING_ERRORS,
		);
	}

	/**
	 * Human label of a code.
	 *
	 * @param int $type Code.
	 * @return string
	 */
	public static function label( $type ) {
		$labels = array(
			self::DUPLICATE_POST            => __( 'Duplicate skipped', 'autoblog' ),
			self::POST_DOESNT_MATCH         => __( 'Did not match filters', 'autoblog' ),
			self::POST_INSERT_FAILED        => __( 'Post insert failed', 'autoblog' ),
			self::POST_INSERT_SUCCESS       => __( 'Post imported', 'autoblog' ),
			self::POST_UPDATE_SUCCESS       => __( 'Post updated', 'autoblog' ),
			self::AI_SUCCESS                => __( 'AI processed', 'autoblog' ),
			self::AI_FAILED                 => __( 'AI error', 'autoblog' ),
			self::IMAGE_FAILED              => __( 'Image error', 'autoblog' ),
			self::FULLCONTENT_FAILED        => __( 'Full content error', 'autoblog' ),
			self::INVALID_FEED_URL          => __( 'Invalid feed URL', 'autoblog' ),
			self::FETCHING_ERRORS           => __( 'Feed fetch error', 'autoblog' ),
			self::PROCESSING_ERRORS         => __( 'Processing error', 'autoblog' ),
			self::FEED_PROCESSED            => __( 'Feed processed', 'autoblog' ),
			self::FEED_SKIPPED_TOO_EARLY    => __( 'Skipped (before start date)', 'autoblog' ),
			self::FEED_SKIPPED_TOO_LATE     => __( 'Skipped (after end date)', 'autoblog' ),
			self::FEED_PROCESSED_NO_RESULTS => __( 'Feed processed, nothing new', 'autoblog' ),
		);
		return isset( $labels[ $type ] ) ? $labels[ $type ] : (string) $type;
	}

	/**
	 * Turns stored info into a readable string.
	 *
	 * @param mixed $info Decoded info.
	 * @return string
	 */
	public static function describe( $info ) {
		if ( is_scalar( $info ) || null === $info ) {
			return (string) $info;
		}
		$info = (array) $info;
		if ( isset( $info['title'] ) ) {
			$text = $info['title'];
			if ( ! empty( $info['message'] ) ) {
				$text .= ' — ' . $info['message'];
			}
			return $text;
		}
		if ( isset( $info['message'] ) ) {
			return (string) $info['message'];
		}
		$flat = array();
		array_walk_recursive(
			$info,
			static function ( $value ) use ( &$flat ) {
				$flat[] = (string) $value;
			}
		);
		return implode( '; ', $flat );
	}

	/**
	 * Decodes JSON (5.x) or serialized (4.x) info.
	 *
	 * @param string $raw Raw value.
	 * @return mixed
	 */
	private static function decode_info( $raw ) {
		if ( null === $raw || '' === $raw ) {
			return '';
		}
		if ( is_serialized( $raw ) ) {
			return @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore
		}
		$decoded = json_decode( $raw, true );
		return null === $decoded ? $raw : $decoded;
	}
}
