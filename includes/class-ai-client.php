<?php
/**
 * Minimal client for any OpenAI-compatible chat/completions API (server side only).
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Ai_Client {

	public static function available(): bool {
		return Settings::get( 'ai_enabled' ) && '' !== Secrets::get( 'ai' ) && '' !== (string) Settings::get( 'ai_endpoint' );
	}

	/**
	 * Daily cap so a flood of questions can't run up the bill.
	 */
	private static function within_cap(): bool {
		$cap = (int) Settings::get( 'ai_daily_cap' );
		if ( $cap <= 0 ) {
			return false;
		}
		$key = 'dastyar_ai_' . gmdate( 'Ymd' );
		$n   = (int) get_transient( $key );
		if ( $n >= $cap ) {
			return false;
		}
		set_transient( $key, $n + 1, DAY_IN_SECONDS );
		return true;
	}

	/**
	 * @param array<int,array{role:string,content:string}> $messages Chat messages.
	 * @return string|null Answer text, or null on any failure (the caller falls back).
	 */
	public static function chat( array $messages ): ?string {
		if ( ! self::available() || ! self::within_cap() ) {
			return null;
		}
		/**
		 * Filter the messages sent to the AI.
		 *
		 * @param array $messages Messages.
		 */
		$messages = (array) apply_filters( 'dastyar_ai_messages', $messages );
		$res      = wp_safe_remote_post(
			(string) Settings::get( 'ai_endpoint' ),
			array(
				'timeout' => 25,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . Secrets::get( 'ai' ),
				),
				'body'    => wp_json_encode(
					array(
						'model'       => (string) Settings::get( 'ai_model' ),
						'messages'    => $messages,
						'temperature' => 0.2,
						'max_tokens'  => 450,
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			error_log( 'Dastyar AI request failed: ' . $res->get_error_code() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- code only, no secrets.
			return null;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			error_log( 'Dastyar AI request failed: HTTP ' . $code ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return null;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$text = $data['choices'][0]['message']['content'] ?? '';
		return is_string( $text ) && '' !== trim( $text ) ? trim( $text ) : null;
	}
}
