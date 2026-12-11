<?php
/**
 * Anthropic provider (Messages API).
 *
 * @package AutoBlog
 */

namespace AutoBlog\AI;

use AutoBlog\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Anthropic / Claude.
 */
class Anthropic extends Provider {

	const BASE        = 'https://api.anthropic.com/v1';
	const API_VERSION = '2026-10-21';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'anthropic';
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate( $system, $user, array $schema ) {
		$headers = $this->headers();
		$body    = array(
			'model'      => $this->model,
			'max_tokens' => 16000,
			'system'     => $system,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => $user,
				),
			),
		);

		if ( $this->is_current_generation() ) {
			// Structured outputs guarantee the JSON shape; effort trades depth for cost/latency.
			$body['output_config'] = array(
				'format' => array(
					'type'   => 'json_schema',
					'schema' => $schema,
				),
			);
			$effort = Settings::get( 'anthropic_effort', 'medium' );
			if ( $effort ) {
				$body['output_config']['effort'] = $effort;
			}
		}

		if ( $this->supports_fallbacks() ) {
			// If a safety classifier declines the request, retry server-side on a fallback model.
			$body['fallbacks']         = 'default';
			$headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
		}

		$data = $this->request( 'POST', self::BASE . '/messages', $headers, apply_filters( 'autoblog_anthropic_request', $body ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$stop = isset( $data['stop_reason'] ) ? $data['stop_reason'] : '';
		if ( 'refusal' === $stop ) {
			$detail = isset( $data['stop_details']['explanation'] ) ? $data['stop_details']['explanation'] : '';
			/* translators: %s: explanation */
			return new WP_Error( 'autoblog_ai_refusal', trim( sprintf( __( 'Claude declined to process this content. %s', 'autoblog' ), $detail ) ) );
		}
		if ( 'max_tokens' === $stop ) {
			return new WP_Error( 'autoblog_ai_incomplete', __( 'Answer truncated (max_tokens). Try a shorter article.', 'autoblog' ) );
		}

		$text = '';
		foreach ( (array) ( isset( $data['content'] ) ? $data['content'] : array() ) as $block ) {
			if ( isset( $block['type'] ) && 'text' === $block['type'] ) {
				$text .= $block['text'];
			}
		}

		if ( '' === $text ) {
			return new WP_Error( 'autoblog_ai_empty', __( 'Empty answer from Claude.', 'autoblog' ) );
		}
		return $text;
	}

	/**
	 * {@inheritDoc}
	 */
	public function models() {
		$data = $this->request( 'GET', self::BASE . '/models?limit=100', $this->headers() );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array_values( wp_list_pluck( isset( $data['data'] ) ? $data['data'] : array(), 'id' ) );
	}

	/**
	 * Models that accept output_config (effort + structured outputs).
	 *
	 * @return bool
	 */
	private function is_current_generation() {
		return (bool) preg_match( '/^claude-((opus|sonnet|haiku|fable|mythos)-5|opus-4-[5-8]|sonnet-4-6)/', $this->model );
	}

	/**
	 * Models that accept server-side refusal fallbacks.
	 *
	 * @return bool
	 */
	private function supports_fallbacks() {
		return (bool) preg_match( '/^claude-(fable-5|opus-5|sonnet-5-5)/', $this->model );
	}

	/**
	 * Auth headers.
	 *
	 * @return array
	 */
	private function headers() {
		return array(
			'x-api-key'         => $this->api_key,
			'anthropic-version' => self::API_VERSION,
		);
	}
}
