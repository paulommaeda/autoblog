<?php
/**
 * Meta Graph API client (Facebook Pages and Instagram).
 *
 * @package AutoBlog
 */

namespace AutoBlog\Social;

use AutoBlog\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Publishes to a Facebook Page and to the Instagram professional account
 * linked to it, with a Page access token (Facebook Login).
 */
class Graph {

	const DEFAULT_VERSION = 'v26.0';

	/**
	 * Access token (Page token, or a user token for discover()).
	 *
	 * @var string
	 */
	private $token;

	/**
	 * Constructor.
	 *
	 * @param string $token Access token ('' = from settings).
	 */
	public function __construct( $token = '' ) {
		$this->token = '' !== $token ? $token : self::stored_token();
	}

	/**
	 * Token from wp-config.php (AUTOBLOG_META_TOKEN) or the settings.
	 *
	 * @return string
	 */
	public static function stored_token() {
		if ( defined( 'AUTOBLOG_META_TOKEN' ) && AUTOBLOG_META_TOKEN ) {
			return (string) AUTOBLOG_META_TOKEN;
		}
		return (string) Settings::get( 'meta_token', '' );
	}

	/**
	 * API base URL.
	 *
	 * @return string
	 */
	private static function base() {
		$version = (string) Settings::get( 'graph_version', self::DEFAULT_VERSION );
		$version = preg_match( '/^v\d+\.\d+$/', $version ) ? $version : self::DEFAULT_VERSION;
		return 'https://graph.facebook.com/' . $version . '/';
	}

	/**
	 * Calls the API.
	 *
	 * @param string $method GET or POST.
	 * @param string $path   Path, e.g. 123/photos.
	 * @param array  $params Parameters.
	 * @return array|WP_Error Decoded answer.
	 */
	public function call( $method, $path, array $params = array() ) {
		if ( '' === $this->token ) {
			return new WP_Error( 'autoblog_meta_token', __( 'No Meta access token. Connect Facebook/Instagram in AutoBlog → Settings.', 'autoblog' ) );
		}
		$url  = self::base() . ltrim( $path, '/' );
		$args = array(
			'timeout' => 60,
			'headers' => array( 'Authorization' => 'Bearer ' . $this->token ),
		);
		if ( 'GET' === $method ) {
			$response = wp_remote_get( add_query_arg( array_map( 'rawurlencode', $params ), $url ), $args );
		} else {
			$args['body'] = $params;
			$response     = wp_remote_post( $url, $args );
		}
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code >= 400 || ! is_array( $body ) || isset( $body['error'] ) ) {
			$error   = is_array( $body ) && isset( $body['error'] ) && is_array( $body['error'] ) ? $body['error'] : array();
			$message = isset( $error['error_user_msg'] ) ? $error['error_user_msg'] : ( isset( $error['message'] ) ? $error['message'] : 'HTTP ' . $code );
			if ( isset( $error['code'] ) && 190 === (int) $error['code'] ) {
				$message .= ' — ' . __( 'The access token expired or was revoked. Connect again in AutoBlog → Settings.', 'autoblog' );
			}
			return new WP_Error( 'autoblog_meta_api', 'Meta: ' . $message, array( 'status' => $code ) );
		}
		return $body;
	}

	/**
	 * Lists the Pages (and their Instagram accounts) the token can manage.
	 *
	 * Accepts a user token (lists /me/accounts with each Page token) or a
	 * Page token (returns that Page).
	 *
	 * @return array|WP_Error List of id, name, token, ig_id, ig_username.
	 */
	public function discover() {
		$fields = 'id,name,access_token,instagram_business_account{id,username}';
		$pages  = $this->call( 'GET', 'me/accounts', array( 'fields' => $fields, 'limit' => 100 ) );

		if ( is_wp_error( $pages ) || empty( $pages['data'] ) ) {
			// Maybe a Page token: /me is the Page itself.
			$me = $this->call( 'GET', 'me', array( 'fields' => 'id,name,instagram_business_account{id,username}' ) );
			if ( is_wp_error( $me ) ) {
				return is_wp_error( $pages ) ? $pages : $me;
			}
			if ( ! isset( $me['instagram_business_account'] ) && ! isset( $me['name'] ) ) {
				return new WP_Error( 'autoblog_meta_no_pages', __( 'No Facebook Page found for this token. Give it the pages_show_list, pages_manage_posts, pages_read_engagement, instagram_basic and instagram_content_publish permissions.', 'autoblog' ) );
			}
			$pages = array(
				'data' => array(
					array_merge( $me, array( 'access_token' => $this->token ) ),
				),
			);
		}

		$list = array();
		foreach ( $pages['data'] as $page ) {
			$list[] = array(
				'id'          => (string) $page['id'],
				'name'        => isset( $page['name'] ) ? (string) $page['name'] : '',
				'token'       => isset( $page['access_token'] ) ? (string) $page['access_token'] : '',
				'ig_id'       => isset( $page['instagram_business_account']['id'] ) ? (string) $page['instagram_business_account']['id'] : '',
				'ig_username' => isset( $page['instagram_business_account']['username'] ) ? (string) $page['instagram_business_account']['username'] : '',
			);
		}
		if ( ! $list ) {
			return new WP_Error( 'autoblog_meta_no_pages', __( 'No Facebook Page found for this token. Give it the pages_show_list, pages_manage_posts, pages_read_engagement, instagram_basic and instagram_content_publish permissions.', 'autoblog' ) );
		}
		return $list;
	}

	/**
	 * Publishes a photo with a caption on the Page.
	 *
	 * @param string $page_id   Page id.
	 * @param string $image_url Public image URL.
	 * @param string $message   Caption.
	 * @return array|WP_Error id and url of the post.
	 */
	public function facebook_photo( $page_id, $image_url, $message ) {
		$result = $this->call(
			'POST',
			rawurlencode( $page_id ) . '/photos',
			array(
				'url'       => $image_url,
				'message'   => $message,
				'published' => 'true',
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$id = isset( $result['post_id'] ) ? $result['post_id'] : ( isset( $result['id'] ) ? $result['id'] : '' );
		return array(
			'id'  => (string) $id,
			'url' => 'https://www.facebook.com/' . rawurlencode( (string) $id ),
		);
	}

	/**
	 * Publishes a link post on the Page (Facebook builds the preview from the
	 * page's og:image).
	 *
	 * @param string $page_id Page id.
	 * @param string $link    Post URL.
	 * @param string $message Text.
	 * @return array|WP_Error
	 */
	public function facebook_link( $page_id, $link, $message ) {
		$result = $this->call(
			'POST',
			rawurlencode( $page_id ) . '/feed',
			array(
				'link'    => $link,
				'message' => $message,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'id'  => (string) $result['id'],
			'url' => 'https://www.facebook.com/' . rawurlencode( (string) $result['id'] ),
		);
	}

	/**
	 * Publishes an image on Instagram: creates the container, waits until
	 * Instagram has downloaded the image, then publishes it.
	 *
	 * @param string $ig_id     Instagram professional account id.
	 * @param string $image_url Public JPEG URL.
	 * @param string $caption   Caption.
	 * @return array|WP_Error id and url.
	 */
	public function instagram_photo( $ig_id, $image_url, $caption ) {
		$container = $this->call(
			'POST',
			rawurlencode( $ig_id ) . '/media',
			array(
				'image_url' => $image_url,
				'caption'   => $caption,
			)
		);
		if ( is_wp_error( $container ) ) {
			return $container;
		}
		$creation_id = (string) $container['id'];

		$status = '';
		for ( $try = 0; $try < 10; $try++ ) {
			$info = $this->call( 'GET', rawurlencode( $creation_id ), array( 'fields' => 'status_code,status' ) );
			if ( is_wp_error( $info ) ) {
				return $info;
			}
			$status = isset( $info['status_code'] ) ? $info['status_code'] : '';
			if ( 'FINISHED' === $status ) {
				break;
			}
			if ( in_array( $status, array( 'ERROR', 'EXPIRED' ), true ) ) {
				/* translators: %s: Instagram status */
				return new WP_Error( 'autoblog_ig_container', sprintf( __( 'Instagram could not process the image (%s). The image must be a public JPEG on your site.', 'autoblog' ), isset( $info['status'] ) ? $info['status'] : $status ) );
			}
			sleep( (int) apply_filters( 'autoblog_instagram_poll_seconds', 3 ) );
		}
		if ( 'FINISHED' !== $status ) {
			return new WP_Error( 'autoblog_ig_timeout', __( 'Instagram is still processing the image. It will be tried again later.', 'autoblog' ) );
		}

		$published = $this->call( 'POST', rawurlencode( $ig_id ) . '/media_publish', array( 'creation_id' => $creation_id ) );
		if ( is_wp_error( $published ) ) {
			return $published;
		}
		$media_id = (string) $published['id'];
		$link     = $this->call( 'GET', rawurlencode( $media_id ), array( 'fields' => 'permalink' ) );
		return array(
			'id'  => $media_id,
			'url' => ! is_wp_error( $link ) && ! empty( $link['permalink'] ) ? (string) $link['permalink'] : '',
		);
	}
}
