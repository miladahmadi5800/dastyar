<?php
/**
 * Turns a visitor message into an answer.
 *
 * Order: wants a person? → FAQ → site content (+ AI when configured) → "I don't know, talk to a person?".
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Responder {

	/**
	 * @param string $message Visitor message.
	 * @param array  $history Recent messages [ [ from => user|bot, text ] ].
	 * @return array{type:string,text:string,links:array}
	 */
	public static function answer( string $message, array $history = array() ): array {
		if ( self::wants_human( $message ) ) {
			return self::out( 'handoff', '' );
		}

		$faq = Search::faq( $message );
		if ( $faq && $faq['score'] >= 5 ) {
			return self::out( 'answer', self::fill( $faq['a'] ) );
		}

		$hits = Search::content( $message, 5 );

		if ( Ai_Client::available() ) {
			$ai = self::ai_answer( $message, $history, $hits, $faq );
			if ( null !== $ai ) {
				return $ai;
			}
		}

		if ( $faq ) {
			return self::out( 'answer', self::fill( $faq['a'] ) );
		}

		// Strong match → answer. Weak match → answer and also offer a person.
		$sure = $hits && $hits[0]['score'] >= 4;
		$hits = array_values( array_filter( $hits, static fn( $h ) => $h['score'] >= 1.5 ) );
		if ( $hits ) {
			$tokens = Text::tokens( $message );
			$top    = $hits[0];
			// Words already in the title don't help choose a sentence inside the page.
			$title  = Text::normalize( $top['title'] );
			$focus  = array_values( array_filter( $tokens, static fn( $t ) => ! str_contains( $title, $t ) ) );
			$text   = Text::snippet( $top['content'], $focus ? $focus : $tokens );
			$facts  = self::product_lines( (string) $top['meta'] );
			// Other facts of the page that answer the question directly (e.g. "Delivery: 3 weeks").
			foreach ( explode( "\n", (string) $top['meta'] ) as $line ) {
				$nl = Text::normalize( $line );
				foreach ( $focus as $t ) {
					if ( '' !== $nl && str_contains( $nl, $t ) && ! in_array( $line, $facts, true ) ) {
						$facts[] = trim( $line );
						break;
					}
				}
			}
			if ( count( $focus ) < count( $tokens ) && '' !== trim( (string) $top['meta'] ) ) {
				// The visitor named the item (its title matched): show its key facts first.
				$lines = array_slice( array_filter( array_map( 'trim', explode( "\n", (string) $top['meta'] ) ) ), 0, 4 );
				$facts = array_values( array_unique( array_merge( $facts, $lines ) ) );
			}
			if ( $facts ) {
				$text = trim( $top['title'] . "\n" . implode( "\n", $facts ) . "\n" . $text );
			}
			return self::out( $sure ? 'answer' : 'answer_handoff', $text, self::links( $sure ? array_values( array_filter( $hits, static fn( $h ) => $h['score'] >= 4 ) ) : array_slice( $hits, 0, 1 ) ) );
		}

		return self::out( 'nomatch', __( "I couldn't find an exact answer to that. Would you like to talk to a person?", 'dastyar' ) );
	}

	public static function wants_human( string $message ): bool {
		$n = Text::normalize( $message );
		if ( '' === $n ) {
			return false;
		}
		if ( Text::normalize( (string) Settings::get( 'human_label' ) ) === $n ) {
			return true;
		}
		foreach ( Settings::lines( 'human_phrases' ) as $p ) {
			$np = Text::normalize( $p );
			if ( '' !== $np && str_contains( ' ' . $n . ' ', ' ' . $np . ' ' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Price / availability lines from an index "meta" field.
	 *
	 * @return string[]
	 */
	private static function product_lines( string $meta ): array {
		$out = array();
		foreach ( preg_split( '/\n/u', $meta ) as $line ) {
			if ( str_starts_with( $line, __( 'Price', 'dastyar' ) ) || str_starts_with( $line, __( 'Availability', 'dastyar' ) ) ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	private static function ai_answer( string $message, array $history, array $hits, ?array $faq ): ?array {
		$context = '';
		foreach ( $hits as $i => $h ) {
			$context .= '[' . ( $i + 1 ) . '] ' . $h['title'] . ' — ' . $h['url'] . "\n" . ( $h['meta'] ? $h['meta'] . "\n" : '' ) . $h['content'] . "\n\n";
		}
		$faq_text = '';
		foreach ( Settings::faq() as $f ) {
			$faq_text .= '- ' . $f['q'] . ': ' . str_replace( "\n", ' ', self::fill( $f['a'] ) ) . "\n";
		}

		$site   = wp_strip_all_tags( get_bloginfo( 'name' ) );
		$system = sprintf(
			"You are the customer assistant of the website \"%s\" (%s).\n"
			. "- Answer in the same language as the visitor. Be short and friendly (at most 4 sentences).\n"
			. "- Use ONLY the information in BUSINESS INFO, FAQ and SITE CONTENT below. Never invent prices, discounts, stock, dates or promises.\n"
			. "- If the answer is not in that information, say you don't know and offer to connect the visitor with a person.\n"
			. "- If the visitor asks for a person, a quote, a contract, an order status or anything that needs a human decision, end your reply with the token [HANDOFF].\n"
			. "- Do not answer questions unrelated to this business; politely steer back.\n"
			. "- When you use SITE CONTENT, you may mention the page title; don't paste long URLs.\n",
			$site,
			home_url( '/' )
		);
		$extra = trim( (string) Settings::get( 'ai_instructions' ) );
		if ( '' !== $extra ) {
			$system .= "\nOWNER INSTRUCTIONS:\n" . $extra . "\n";
		}
		$info = trim( (string) Settings::get( 'business_info' ) );
		if ( '' !== $info ) {
			$system .= "\nBUSINESS INFO:\n" . $info . "\n";
		}
		if ( '' !== $faq_text ) {
			$system .= "\nFAQ:\n" . $faq_text;
		}
		$system .= "\nSITE CONTENT:\n" . ( '' !== $context ? $context : "(nothing relevant found)\n" );

		$messages = array(
			array(
				'role'    => 'system',
				'content' => $system,
			),
		);
		foreach ( array_slice( $history, -6 ) as $h ) {
			if ( is_array( $h ) && ! empty( $h['text'] ) ) {
				$messages[] = array(
					'role'    => ( 'user' === ( $h['from'] ?? '' ) ) ? 'user' : 'assistant',
					'content' => mb_substr( sanitize_textarea_field( (string) $h['text'] ), 0, 600 ),
				);
			}
		}
		$messages[] = array(
			'role'    => 'user',
			'content' => $message,
		);

		$text = Ai_Client::chat( $messages );
		if ( null === $text ) {
			return null;
		}
		$handoff = str_contains( $text, '[HANDOFF]' );
		$text    = trim( str_replace( '[HANDOFF]', '', wp_strip_all_tags( $text ) ) );
		$links   = self::links( array_values( array_filter( $hits, static fn( $h ) => $h['score'] >= 4 ) ) );
		return self::out( $handoff ? 'answer_handoff' : 'answer', $text, $links );
	}

	/**
	 * Replace placeholders in FAQ answers.
	 */
	public static function fill( string $text ): string {
		$map = array(
			'{site_name}'     => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'{site_url}'      => home_url( '/' ),
			'{phone}'         => (string) Settings::get( 'phone' ),
			'{whatsapp}'      => Settings::get( 'whatsapp' ) ? 'https://wa.me/' . Settings::get( 'whatsapp' ) : '',
			'{contact_url}'   => (string) Settings::get( 'contact_url' ),
			'{business_info}' => (string) Settings::get( 'business_info' ),
		);
		/**
		 * Filter the placeholders available in FAQ answers.
		 *
		 * @param array<string,string> $map Placeholder => value.
		 */
		$map = (array) apply_filters( 'dastyar_placeholders', $map );
		return trim( strtr( $text, $map ) );
	}

	/**
	 * @return array<int,array{title:string,url:string,note:string}>
	 */
	private static function links( array $hits ): array {
		$out = array();
		foreach ( array_slice( $hits, 0, (int) Settings::get( 'max_links' ) ) as $h ) {
			$note = '';
			foreach ( self::product_lines( (string) $h['meta'] ) as $line ) {
				if ( str_starts_with( $line, __( 'Price', 'dastyar' ) ) ) {
					$note = trim( substr( $line, strlen( __( 'Price', 'dastyar' ) ) + 1 ) );
				}
			}
			$out[] = array(
				'title' => $h['title'],
				'url'   => $h['url'],
				'note'  => Text::local_digits( $note ),
			);
		}
		return $out;
	}

	private static function out( string $type, string $text, array $links = array() ): array {
		$result = array(
			'type'  => $type,
			'text'  => Text::local_digits( $text ),
			'links' => $links,
		);
		/**
		 * Filter an answer before it is sent to the visitor.
		 *
		 * @param array $result { type, text, links }.
		 */
		return (array) apply_filters( 'dastyar_answer', $result );
	}
}
