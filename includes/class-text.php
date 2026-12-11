<?php
/**
 * Text helpers: normalising (Persian/Arabic aware), tokenising, chunking, snippets.
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Text {

	/**
	 * Common words that carry no meaning for search (Persian + English).
	 */
	private const STOP = array(
		'و', 'در', 'به', 'از', 'که', 'را', 'با', 'این', 'آن', 'برای', 'است', 'هست', 'هستم', 'های', 'ها', 'یک', 'یه', 'من', 'شما', 'ما', 'تو', 'چه', 'چی', 'چطور', 'آیا', 'هم', 'تا', 'بر', 'یا', 'اگر', 'می', 'شود', 'کنم', 'کنید', 'دارید', 'دارم', 'میخوام', 'می‌خواهم', 'خواهم', 'بود', 'باشد', 'رو', 'اون', 'این‌ها', 'انجام', 'میدی', 'میدین', 'میدید', 'میکنی', 'میکنید', 'میکنین', 'داری', 'دارین', 'دارن', 'چنده', 'چقدره', 'چقدر', 'چند', 'لطفا', 'ممنون', 'میشه', 'بگید', 'بگو', 'کنی', 'کنین', 'خب', 'باید', 'نیاز', 'درباره', 'مورد',
		'the', 'a', 'an', 'and', 'or', 'of', 'to', 'in', 'on', 'for', 'is', 'are', 'do', 'does', 'you', 'your', 'i', 'me', 'my', 'we', 'it', 'what', 'how', 'can', 'with', 'about', 'be', 'have', 'has', 'please',
	);

	/**
	 * Lowercase, unify Arabic/Persian letters and digits, drop diacritics and punctuation.
	 */
	public static function normalize( string $s ): string {
		$s = strtr(
			$s,
			array(
				'ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ة' => 'ه', 'ۀ' => 'ه', 'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ؤ' => 'و',
				"\u{200C}" => ' ', "\u{200F}" => '', "\u{200E}" => '',
			)
		);
		$s = Settings::en_digits( $s );
		$s = preg_replace( '/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s );
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		$s = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $s );
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $s ) );
	}

	/**
	 * Meaningful tokens of a text (unique, stop words removed).
	 *
	 * @return string[]
	 */
	public static function tokens( string $s ): array {
		$out = array();
		foreach ( explode( ' ', self::normalize( $s ) ) as $w ) {
			if ( mb_strlen( $w ) < 2 || in_array( $w, self::STOP, true ) ) {
				continue;
			}
			$out[ $w ] = true;
		}
		return array_keys( $out );
	}

	/**
	 * Plain text from HTML / blocks / shortcodes.
	 */
	public static function plain( string $html ): string {
		$html = strip_shortcodes( $html );
		$html = preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', ' ', $html );
		$html = preg_replace( '#<!--.*?-->#s', ' ', (string) $html );
		$html = preg_replace( '#</(p|div|li|h[1-6]|tr|br|section)>#i', "$0\n", (string) $html );
		$text = wp_strip_all_tags( html_entity_decode( (string) $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$text = preg_replace( "/[ \t]+/u", ' ', $text );
		return trim( (string) preg_replace( "/\n\s*\n+/u", "\n", (string) $text ) );
	}

	/**
	 * Split text into ~$size character chunks on sentence boundaries.
	 *
	 * @return string[]
	 */
	public static function chunks( string $text, int $size = 700 ): array {
		$parts  = preg_split( '/(?<=[\.\!\?؟\n])\s+/u', $text ) ?: array( $text );
		$chunks = array();
		$cur    = '';
		foreach ( $parts as $p ) {
			if ( '' !== $cur && mb_strlen( $cur ) + mb_strlen( $p ) > $size ) {
				$chunks[] = trim( $cur );
				$cur      = '';
			}
			$cur .= ' ' . $p;
		}
		if ( '' !== trim( $cur ) ) {
			$chunks[] = trim( $cur );
		}
		return $chunks ?: array( '' );
	}

	/**
	 * The one or two sentences of $text that best match $tokens.
	 *
	 * @param string[] $tokens Query tokens.
	 */
	public static function snippet( string $text, array $tokens, int $max = 320 ): string {
		$sentences = preg_split( '/(?<=[\.\!\?؟])\s+|\s*\n\s*/u', $text ) ?: array( $text );
		$best      = '';
		$best_s    = -1;
		foreach ( $sentences as $i => $s ) {
			$n     = self::normalize( $s );
			$score = 0;
			foreach ( $tokens as $t ) {
				if ( str_contains( $n, $t ) ) {
					++$score;
				}
			}
			if ( $score > $best_s ) {
				$best_s = $score;
				$next   = $sentences[ $i + 1 ] ?? '';
				// Add the next sentence when this one is short, but never a bare heading ("FAQ:").
				$add    = '' !== $next && ( str_ends_with( rtrim( $s ), ':' ) || ( mb_strlen( $s ) < 120 && ! str_ends_with( rtrim( $next ), ':' ) ) );
				$best   = trim( $s . ( $add ? ' ' . $next : '' ) );
			}
		}
		return mb_strlen( $best ) > $max ? rtrim( mb_substr( $best, 0, $max ) ) . '…' : $best;
	}

	/**
	 * Persian digits when the site is in Persian.
	 */
	public static function local_digits( string $s ): string {
		if ( ! str_starts_with( get_locale(), 'fa' ) ) {
			return $s;
		}
		$map   = array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' );
		$parts = preg_split( '#(https?://\S+|\S+@\S+)#u', $s, -1, PREG_SPLIT_DELIM_CAPTURE ) ?: array( $s );
		foreach ( $parts as $i => $p ) {
			if ( 0 === $i % 2 ) { // Text between URLs / e-mail addresses.
				$parts[ $i ] = strtr( $p, $map );
			}
		}
		return implode( '', $parts );
	}
}
