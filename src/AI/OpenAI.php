<?php
/**
 * OpenAI provider (Responses API).
 *
 * @package AutoBlog
 */

namespace AutoBlog\AI;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * OpenAI / ChatGPT.
 */
class OpenAI extends Provider {

	const BASE = 'https://api.openai.com/v1';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'openai';
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate( $system, $user, array $schema ) {
		$body = array(
			'model'             => $this->model,
			'instructions'      => $system,
			'input'             => $user,
			'max_output_tokens' => 16000,
			'text'              => array(
				'format' => array(
					'type'   => 'json_schema',
					'name'   => 'autoblog_post',
					'schema' => $schema,
					'strict' => true,
				),
			),
		);

		$data = $this->request( 'POST', self::BASE . '/responses', $this->headers(), apply_filters( 'autoblog_openai_request', $body ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( isset( $data['status'] ) && 'completed' !== $data['status'] ) {
			$reason = isset( $data['incomplete_details']['reason'] ) ? $data['incomplete_details']['reason'] : $data['status'];
			/* translators: %s: reason */
			return new WP_Error( 'autoblog_ai_incomplete', sprintf( __( 'Incomplete answer from OpenAI (%s).', 'autoblog' ), $reason ) );
		}

		$text = '';
		foreach ( (array) ( isset( $data['output'] ) ? $data['output'] : array() ) as $item ) {
			if ( isset( $item['type'] ) && 'message' === $item['type'] ) {
				foreach ( (array) $item['content'] as $part ) {
					if ( isset( $part['type'] ) && 'output_text' === $part['type'] ) {
						$text .= $part['text'];
					} elseif ( isset( $part['type'] ) && 'refusal' === $part['type'] ) {
						/* translators: %s: refusal text */
						return new WP_Error( 'autoblog_ai_refusal', sprintf( __( 'The model refused: %s', 'autoblog' ), $part['refusal'] ) );
					}
				}
			}
		}

		if ( '' === $text ) {
			return new WP_Error( 'autoblog_ai_empty', __( 'Empty answer from OpenAI.', 'autoblog' ) );
		}
		return $text;
	}

	/**
	 * {@inheritDoc}
	 */
	public function models() {
		$data = $this->request( 'GET', self::BASE . '/models', $this->headers() );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$ids = wp_list_pluck( isset( $data['data'] ) ? $data['data'] : array(), 'id' );
		$ids = array_values(
			array_filter(
				$ids,
				static function ( $id ) {
					return (bool) preg_match( '/^(gpt|o\d|chatgpt)/', $id ) && ! preg_match( '/(audio|realtime|tts|transcribe|image|search|embedding)/', $id );
				}
			)
		);
		rsort( $ids );
		return $ids;
	}

	/**
	 * Auth headers.
	 *
	 * @return array
	 */
	private function headers() {
		return array( 'Authorization' => 'Bearer ' . $this->api_key );
	}
}
