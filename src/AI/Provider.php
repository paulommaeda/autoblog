<?php
/**
 * Base class for AI providers.
 *
 * @package AutoBlog
 */

namespace AutoBlog\AI;

use AutoBlog\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Each provider turns (system prompt, user prompt, JSON schema) into a JSON
 * string, using the provider's HTTP API through wp_remote_*().
 */
abstract class Provider {

	/**
	 * API key.
	 *
	 * @var string
	 */
	protected $api_key;

	/**
	 * Model id.
	 *
	 * @var string
	 */
	protected $model;

	/**
	 * Constructor.
	 *
	 * @param string $api_key API key.
	 * @param string $model   Model id.
	 */
	public function __construct( $api_key, $model ) {
		$this->api_key = (string) $api_key;
		$this->model   = (string) $model;
	}

	/**
	 * Provider id (openai, anthropic, gemini).
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Generates a JSON answer.
	 *
	 * @param string $system System instructions.
	 * @param string $user   User content.
	 * @param array  $schema JSON schema of the answer.
	 * @return string|WP_Error Raw JSON text.
	 */
	abstract public function generate( $system, $user, array $schema );

	/**
	 * Lists model ids available to the key.
	 *
	 * @return string[]|WP_Error
	 */
	abstract public function models();

	/**
	 * Builds a provider from settings.
	 *
	 * @param string $id    Provider id ('' = default).
	 * @param string $model Model ('' = default for provider).
	 * @return Provider|WP_Error
	 */
	public static function make( $id = '', $model = '' ) {
		$id = $id ? $id : Settings::get( 'default_provider', 'openai' );
		$classes = self::providers();
		if ( ! isset( $classes[ $id ] ) ) {
			return new WP_Error( 'autoblog_ai_provider', __( 'Unknown AI provider.', 'autoblog' ) );
		}
		$key = Settings::api_key( $id );
		if ( '' === $key ) {
			/* translators: %s: provider name */
			return new WP_Error( 'autoblog_ai_key', sprintf( __( 'No API key configured for %s.', 'autoblog' ), $classes[ $id ]['label'] ) );
		}
		$model = $model ? $model : Settings::get( $id . '_model', '' );
		$class = $classes[ $id ]['class'];
		return new $class( $key, $model );
	}

	/**
	 * Registered providers.
	 *
	 * @return array
	 */
	public static function providers() {
		return apply_filters(
			'autoblog_ai_providers',
			array(
				'openai'    => array(
					'label' => 'OpenAI (ChatGPT)',
					'class' => OpenAI::class,
				),
				'anthropic' => array(
					'label' => 'Anthropic (Claude)',
					'class' => Anthropic::class,
				),
				'gemini'    => array(
					'label' => 'Google Gemini',
					'class' => Gemini::class,
				),
			)
		);
	}

	/**
	 * Performs a JSON HTTP request.
	 *
	 * @param string     $method  GET|POST.
	 * @param string     $url     URL.
	 * @param array      $headers Headers.
	 * @param array|null $body    JSON body.
	 * @return array|WP_Error Decoded response.
	 */
	protected function request( $method, $url, array $headers, $body = null ) {
		$args = array(
			'method'  => $method,
			'timeout' => max( 30, (int) Settings::get( 'ai_timeout', 180 ) ),
			'headers' => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$message = '';
			if ( is_array( $data ) && isset( $data['error'] ) ) {
				$message = is_array( $data['error'] ) && isset( $data['error']['message'] ) ? $data['error']['message'] : ( is_string( $data['error'] ) ? $data['error'] : '' );
			}
			if ( '' === $message ) {
				$message = wp_trim_words( wp_strip_all_tags( wp_remote_retrieve_body( $response ) ), 40 );
			}
			/* translators: 1: HTTP status, 2: error message */
			return new WP_Error( 'autoblog_ai_http', sprintf( __( 'HTTP %1$d: %2$s', 'autoblog' ), $code, $message ) );
		}

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'autoblog_ai_json', __( 'Invalid response from the AI provider.', 'autoblog' ) );
		}

		return $data;
	}

	/**
	 * Removes `additionalProperties` (not accepted by every provider).
	 *
	 * @param array $schema Schema.
	 * @return array
	 */
	protected static function loosen_schema( array $schema ) {
		unset( $schema['additionalProperties'] );
		foreach ( $schema as $key => $value ) {
			if ( is_array( $value ) ) {
				$schema[ $key ] = self::loosen_schema( $value );
			}
		}
		return $schema;
	}
}
