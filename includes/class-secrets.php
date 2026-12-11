<?php
/**
 * Secrets (AI key, Telegram bot token).
 *
 * Resolution order: environment variable → wp-config.php constant → encrypted option.
 * A secret is never printed into a form, never localized to a script and never returned by REST.
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Secrets {

	public const NAMES = array(
		'ai'       => 'DASTYAR_AI_KEY',
		'telegram' => 'DASTYAR_TELEGRAM_TOKEN',
	);

	public static function get( string $name ): string {
		$const = self::NAMES[ $name ] ?? '';
		if ( '' === $const ) {
			return '';
		}
		$env = getenv( $const );
		if ( is_string( $env ) && '' !== $env ) {
			return $env;
		}
		if ( defined( $const ) ) {
			return (string) constant( $const );
		}
		$stored = get_option( 'dastyar_secret_' . $name, '' );
		return $stored ? self::decrypt( (string) $stored ) : '';
	}

	/**
	 * Where the active value comes from: env | constant | option | none.
	 */
	public static function source( string $name ): string {
		$const = self::NAMES[ $name ] ?? '';
		$env   = $const ? getenv( $const ) : false;
		if ( is_string( $env ) && '' !== $env ) {
			return 'env';
		}
		if ( $const && defined( $const ) ) {
			return 'constant';
		}
		return get_option( 'dastyar_secret_' . $name, '' ) ? 'option' : 'none';
	}

	/**
	 * Masked form for the admin screen: "sk-…3f9A".
	 */
	public static function mask( string $name ): string {
		$v = self::get( $name );
		if ( '' === $v ) {
			return '';
		}
		return ( strlen( $v ) > 10 ? substr( $v, 0, 3 ) : '' ) . '…' . substr( $v, -4 );
	}

	/**
	 * Empty input keeps the current value; $clear removes it.
	 */
	public static function save_from_form( string $name, $value, bool $clear ): void {
		if ( ! isset( self::NAMES[ $name ] ) ) {
			return;
		}
		if ( $clear ) {
			delete_option( 'dastyar_secret_' . $name );
			return;
		}
		$value = trim( sanitize_text_field( (string) $value ) );
		if ( '' !== $value ) {
			update_option( 'dastyar_secret_' . $name, self::encrypt( $value ), false );
		}
	}

	private static function key(): string {
		$material = defined( 'DASTYAR_ENCRYPTION_KEY' ) ? DASTYAR_ENCRYPTION_KEY : ( ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '' ) );
		if ( '' === $material ) {
			$material = wp_salt( 'auth' );
		}
		return sodium_crypto_generichash( $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	private static function encrypt( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		// Text-safe storage of the ciphertext (constant-time encoder).
		return sodium_bin2base64( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ), SODIUM_BASE64_VARIANT_ORIGINAL );
	}

	private static function decrypt( string $stored ): string {
		try {
			$raw = sodium_base642bin( $stored, SODIUM_BASE64_VARIANT_ORIGINAL );
		} catch ( \SodiumException $e ) {
			return '';
		}
		if ( strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
		return false === $plain ? '' : $plain;
	}
}
