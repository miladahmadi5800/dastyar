<?php
/**
 * Messengers and other ways to reach a person (WhatsApp, Telegram, Bale, Eitaa, Rubika…).
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Channels {

	/**
	 * Channel key => [ link pattern, value type ].
	 * Value types: number (international phone number), user (username), phone, email.
	 */
	private const LIST = array(
		'whatsapp'  => array( 'https://wa.me/%s', 'number' ),
		'telegram'  => array( 'https://t.me/%s', 'user' ),
		'bale'      => array( 'https://ble.ir/%s', 'user' ),
		'eitaa'     => array( 'https://eitaa.com/%s', 'user' ),
		'rubika'    => array( 'https://rubika.ir/%s', 'user' ),
		'instagram' => array( 'https://ig.me/m/%s', 'user' ),
		'phone'     => array( 'tel:%s', 'phone' ),
		'email'     => array( 'mailto:%s', 'email' ),
	);

	/**
	 * Channel keys and their display names.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		$labels = array(
			'whatsapp'  => __( 'WhatsApp', 'dastyar' ),
			'telegram'  => __( 'Telegram', 'dastyar' ),
			'bale'      => __( 'Bale', 'dastyar' ),
			'eitaa'     => __( 'Eitaa', 'dastyar' ),
			'rubika'    => __( 'Rubika', 'dastyar' ),
			'instagram' => __( 'Instagram', 'dastyar' ),
			'phone'     => __( 'Call', 'dastyar' ),
			'email'     => __( 'E-mail', 'dastyar' ),
		);
		return array_intersect_key( $labels, self::LIST );
	}

	/**
	 * Placeholder hint for the settings field of a channel.
	 */
	public static function hint( string $key ): string {
		switch ( self::LIST[ $key ][1] ?? '' ) {
			case 'number':
				return '989121234567';
			case 'phone':
				return '02112345678';
			case 'email':
				return 'info@example.com';
			default:
				return 'username';
		}
	}

	/**
	 * Clean a value typed in the settings.
	 */
	public static function sanitize( string $key, $value ): string {
		$value = trim( Settings::en_digits( (string) $value ) );
		switch ( self::LIST[ $key ][1] ?? '' ) {
			case 'number':
				$value = preg_replace( '/\D/', '', $value );
				// A local Iranian mobile (09…) on a Persian site: add the country code.
				if ( str_starts_with( $value, '09' ) && str_starts_with( get_locale(), 'fa' ) ) {
					$value = '98' . substr( $value, 1 );
				}
				return $value;
			case 'phone':
				return preg_replace( '/[^\d+]/', '', $value );
			case 'email':
				return sanitize_email( $value );
			default:
				// Accept "@name", "name" or a pasted profile link.
				$value = preg_replace( '#^https?://[^/]+/(m/)?#i', '', $value );
				return preg_replace( '/[^A-Za-z0-9_.]/', '', ltrim( $value, '@' ) );
		}
	}

	/**
	 * Links for the channels that have a value.
	 *
	 * @param array $values Channel key => saved value.
	 * @return array<int,array{key:string,label:string,url:string}>
	 */
	public static function links( array $values ): array {
		$out    = array();
		$labels = self::labels();
		foreach ( self::LIST as $key => $def ) {
			$v = isset( $values[ $key ] ) ? (string) $values[ $key ] : '';
			if ( '' === $v ) {
				continue;
			}
			$out[] = array(
				'key'   => $key,
				'label' => $labels[ $key ],
				'url'   => sprintf( $def[0], 'email' === $def[1] ? $v : rawurlencode( $v ) ),
			);
		}
		return $out;
	}

	/**
	 * @return string[]
	 */
	public static function keys(): array {
		return array_keys( self::LIST );
	}
}
