<?php
/**
 * Google Gemini provider.
 *
 * @package AutoBlog
 */

namespace AutoBlog\AI;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Google Gemini (Generative Language API).
 */
class Gemini extends Provider {

	const BASE = 'https://generativelanguage.googleapis.com/v1beta';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'gemini';
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate( $system, $user, array $schema ) {
		$model = preg_replace( '#^models/#', '', $this->model );
		$body  = array(
			'systemInstruction' => array(
				'parts' => array( array( 'text' => $system ) ),
			),
			'contents'          => array(
				array(
					'role'  => 'user',
					'parts' => array( array( 'text' => $user ) ),
				),
			),
			'generationConfig'  => array(
				'responseMimeType'   => 'application/json',
				'responseJsonSchema' => self::loosen_schema( $schema ),
				'maxOutputTokens'    => 16000,
			),
		);

		$data = $this->request(
			'POST',
			self::BASE . '/models/' . rawurlencode( $model ) . ':generateContent',
			$this->headers(),
			apply_filters( 'autoblog_gemini_request', $body )
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( isset( $data['promptFeedback']['blockReason'] ) ) {
			/* translators: %s: reason */
			return new WP_Error( 'autoblog_ai_refusal', sprintf( __( 'Gemini blocked the content (%s).', 'autoblog' ), $data['promptFeedback']['blockReason'] ) );
		}

		$candidate = isset( $data['candidates'][0] ) ? $data['candidates'][0] : array();
		$finish    = isset( $candidate['finishReason'] ) ? $candidate['finishReason'] : '';
		if ( 'MAX_TOKENS' === $finish ) {
			return new WP_Error( 'autoblog_ai_incomplete', __( 'Answer truncated (max tokens). Try a shorter article.', 'autoblog' ) );
		}
		if ( $finish && ! in_array( $finish, array( 'STOP', 'FINISH_REASON_UNSPECIFIED' ), true ) ) {
			/* translators: %s: reason */
			return new WP_Error( 'autoblog_ai_refusal', sprintf( __( 'Gemini stopped early (%s).', 'autoblog' ), $finish ) );
		}

		$text = '';
		foreach ( (array) ( isset( $candidate['content']['parts'] ) ? $candidate['content']['parts'] : array() ) as $part ) {
			if ( ! empty( $part['thought'] ) ) {
				continue;
			}
			if ( isset( $part['text'] ) ) {
				$text .= $part['text'];
			}
		}

		if ( '' === $text ) {
			return new WP_Error( 'autoblog_ai_empty', __( 'Empty answer from Gemini.', 'autoblog' ) );
		}
		return $text;
	}

	/**
	 * {@inheritDoc}
	 */
	public function models() {
		$data = $this->request( 'GET', self::BASE . '/models?pageSize=1000', $this->headers() );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$ids = array();
		foreach ( (array) ( isset( $data['models'] ) ? $data['models'] : array() ) as $model ) {
			$methods = isset( $model['supportedGenerationMethods'] ) ? (array) $model['supportedGenerationMethods'] : array();
			if ( in_array( 'generateContent', $methods, true ) && false !== strpos( $model['name'], 'gemini' ) ) {
				$ids[] = preg_replace( '#^models/#', '', $model['name'] );
			}
		}
		rsort( $ids );
		return $ids;
	}

	/**
	 * Auth headers.
	 *
	 * @return array
	 */
	private function headers() {
		return array( 'x-goog-api-key' => $this->api_key );
	}
}
