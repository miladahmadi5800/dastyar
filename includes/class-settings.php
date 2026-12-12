<?php
/**
 * Settings storage, defaults and sanitizing.
 *
 * Small settings live in one autoloaded option (needed on every front-end page);
 * the FAQ lives in its own non-autoloaded option (only read by the REST answer route);
 * secrets live in Secrets (encrypted, never autoloaded, never sent to the browser).
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION     = 'dastyar_settings';
	public const FAQ_OPTION = 'dastyar_faq';

	private static ?array $cache = null;

	/**
	 * Default values. Translatable, so a Persian site gets Persian defaults.
	 */
	public static function defaults(): array {
		return array(
			// General.
			'enabled'          => true,
			'auto_show'        => true,
			'hide_shop_pages'  => true,
			'title'            => __( 'Site assistant', 'dastyar' ),
			'subtitle'         => __( 'Usually replies in a few minutes', 'dastyar' ),
			'welcome'          => __( "Hi! I'm the assistant of this site.\nAsk me anything about our products, services, prices or how to reach us.", 'dastyar' ),
			'hint'             => __( 'Have a question? Ask me 👋', 'dastyar' ),
			'quick'            => implode(
				"\n",
				array(
					__( 'What services do you offer?', 'dastyar' ),
					__( 'How much does it cost?', 'dastyar' ),
					__( 'How can I contact you?', 'dastyar' ),
				)
			),
			// Appearance.
			'position'         => 'right',
			'color_primary'    => '#0E3A6E',
			'color_accent'     => '#FFC107',
			'color_button'     => '#FFC107',
			'avatar'           => '',
			// Knowledge.
			'post_types'       => array(),
			'include_meta'     => false,
			'extra_fields'     => '',
			'exclude_ids'      => '',
			'business_info'    => '',
			'max_links'        => 3,
			// Human hand-off.
			'human_label'      => __( 'Talk to a person', 'dastyar' ),
			'human_phrases'    => __( "talk to a person\nhuman\noperator\nagent\nsupport\ncall me", 'dastyar' ),
			'live'             => true,
			'wait_minutes'     => 3,
			'channels'         => array(),
			'operators'        => array(),
			'contact_url'      => '',
			'notify_email'     => '',
			'telegram_chat_id' => '',
			// AI.
			'ai_enabled'       => false,
			'ai_endpoint'      => 'https://api.openai.com/v1/chat/completions',
			'ai_model'         => 'gpt-4o-mini',
			'ai_daily_cap'     => 300,
			'ai_instructions'  => '',
			// Advanced.
			'exclude_pages'    => '',
			'keep_data'        => false,
		);
	}

	public static function all(): array {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * The business's own messengers (channel key => value). Reads the 1.x single fields too.
	 */
	public static function channels(): array {
		$all      = self::all();
		$channels = is_array( $all['channels'] ) ? $all['channels'] : array();
		foreach ( array( 'whatsapp', 'telegram', 'phone' ) as $legacy ) {
			if ( empty( $channels[ $legacy ] ) && ! empty( $all[ $legacy ] ) ) {
				$channels[ $legacy ] = $all[ $legacy ];
			}
		}
		return array_filter( $channels );
	}

	/**
	 * Support people: [ [ name, title, photo, user_id, channels => [ key => value ] ], … ].
	 */
	public static function operators(): array {
		$ops = self::get( 'operators' );
		return is_array( $ops ) ? array_values( array_filter( $ops, static fn( $o ) => is_array( $o ) && '' !== ( $o['name'] ?? '' ) ) ) : array();
	}

	/**
	 * The operator profile of a WordPress user, if one is linked.
	 */
	public static function operator_for_user( int $user_id ): ?array {
		foreach ( self::operators() as $op ) {
			if ( $user_id && (int) ( $op['user_id'] ?? 0 ) === $user_id ) {
				return $op;
			}
		}
		return null;
	}

	/**
	 * Quick replies as a list.
	 */
	public static function lines( string $key ): array {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\R/u', (string) self::get( $key ) ) ) ) );
	}

	/**
	 * Post types to index (all public ones when nothing is chosen).
	 */
	public static function post_types(): array {
		$chosen = (array) self::get( 'post_types' );
		$public = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
		$types  = $chosen ? array_values( array_intersect( $chosen, $public ) ) : array_values( $public );
		/**
		 * Filter the post types Dastyar reads.
		 *
		 * @param string[] $types Post type names.
		 */
		return (array) apply_filters( 'dastyar_post_types', $types );
	}

	/**
	 * FAQ entries: [ [ 'q' => '', 'keys' => '', 'a' => '' ], … ].
	 */
	public static function faq(): array {
		$faq = get_option( self::FAQ_OPTION, null );
		if ( null === $faq ) {
			$faq = self::default_faq();
		}
		return is_array( $faq ) ? $faq : array();
	}

	public static function default_faq(): array {
		return array(
			array(
				'q'    => __( 'Contact', 'dastyar' ),
				'keys' => __( 'phone, contact, call, address, email, working hours', 'dastyar' ),
				'a'    => __( "You can reach us here:\n{business_info}", 'dastyar' ),
			),
			array(
				'q'    => __( 'Greeting', 'dastyar' ),
				'keys' => __( 'hi, hello, hey, good morning', 'dastyar' ),
				'a'    => __( 'Hello! How can I help you today?', 'dastyar' ),
			),
		);
	}

	private static function sanitize_channels( $values ): array {
		$out = array();
		foreach ( Channels::keys() as $key ) {
			$v = Channels::sanitize( $key, is_array( $values ) ? ( $values[ $key ] ?? '' ) : '' );
			if ( '' !== $v ) {
				$out[ $key ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Sanitize the main option (register_setting callback).
	 *
	 * @param mixed $input Raw form data.
	 */
	public static function sanitize( $input ): array {
		$in  = is_array( $input ) ? wp_unslash( $input ) : array();
		$d   = self::defaults();
		$out = array();

		$bools = array( 'enabled', 'auto_show', 'hide_shop_pages', 'include_meta', 'live', 'ai_enabled', 'keep_data' );
		foreach ( $bools as $k ) {
			$out[ $k ] = ! empty( $in[ $k ] );
		}
		$texts = array( 'title', 'subtitle', 'hint', 'human_label', 'ai_model', 'telegram_chat_id' );
		foreach ( $texts as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : $d[ $k ];
		}
		$areas = array( 'welcome', 'quick', 'business_info', 'human_phrases', 'ai_instructions', 'extra_fields' );
		foreach ( $areas as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) ? sanitize_textarea_field( $in[ $k ] ) : $d[ $k ];
		}
		$out['position']      = ( isset( $in['position'] ) && 'left' === $in['position'] ) ? 'left' : 'right';
		$out['color_primary'] = sanitize_hex_color( $in['color_primary'] ?? '' ) ? sanitize_hex_color( $in['color_primary'] ) : $d['color_primary'];
		$out['color_accent']  = sanitize_hex_color( $in['color_accent'] ?? '' ) ? sanitize_hex_color( $in['color_accent'] ) : $d['color_accent'];
		$out['avatar']        = esc_url_raw( $in['avatar'] ?? '' );
		$out['contact_url']   = esc_url_raw( $in['contact_url'] ?? '' );
		$out['ai_endpoint']   = esc_url_raw( $in['ai_endpoint'] ?? $d['ai_endpoint'], array( 'https' ) );
		$out['notify_email']  = sanitize_email( $in['notify_email'] ?? '' );
		$out['max_links']     = min( 6, max( 0, absint( $in['max_links'] ?? 3 ) ) );
		$out['wait_minutes']  = min( 60, max( 1, absint( $in['wait_minutes'] ?? 3 ) ) );
		$out['ai_daily_cap']  = min( 100000, max( 0, absint( $in['ai_daily_cap'] ?? 300 ) ) );
		$out['color_button']  = sanitize_hex_color( $in['color_button'] ?? '' ) ? sanitize_hex_color( $in['color_button'] ) : $d['color_button'];
		$out['channels']      = self::sanitize_channels( $in['channels'] ?? array() );

		$out['operators'] = array();
		foreach ( (array) ( $in['operators'] ?? array() ) as $k => $row ) {
			if ( '__i__' === (string) $k || ! is_array( $row ) || '' === trim( (string) ( $row['name'] ?? '' ) ) ) {
				continue;
			}
			$user                = absint( $row['user_id'] ?? 0 );
			$out['operators'][] = array(
				'name'     => sanitize_text_field( $row['name'] ),
				'title'    => sanitize_text_field( $row['title'] ?? '' ),
				'photo'    => esc_url_raw( $row['photo'] ?? '' ),
				'user_id'  => $user && get_userdata( $user ) ? $user : 0,
				'channels' => self::sanitize_channels( $row['channels'] ?? array() ),
			);
			if ( count( $out['operators'] ) >= 20 ) {
				break;
			}
		}
		$out['exclude_ids']   = implode( ',', array_filter( array_map( 'absint', explode( ',', (string) ( $in['exclude_ids'] ?? '' ) ) ) ) );
		$out['exclude_pages'] = implode( ',', array_filter( array_map( 'absint', explode( ',', (string) ( $in['exclude_pages'] ?? '' ) ) ) ) );

		$public            = get_post_types( array( 'public' => true ) );
		$out['post_types'] = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $in['post_types'] ?? array() ) ), $public ) );

		// Secrets are stored apart from the settings, encrypted.
		Secrets::save_from_form( 'ai', $in['secret_ai'] ?? '', ! empty( $in['secret_ai_clear'] ) );
		Secrets::save_from_form( 'telegram', $in['secret_telegram'] ?? '', ! empty( $in['secret_telegram_clear'] ) );

		// FAQ (separate, not autoloaded).
		if ( ! empty( $in['faq_present'] ) ) {
			$faq = array();
			foreach ( (array) ( $in['faq'] ?? array() ) as $k => $row ) {
				if ( '__i__' === (string) $k || ! is_array( $row ) ) {
					continue;
				}
				$entry = array(
					'q'    => sanitize_text_field( $row['q'] ?? '' ),
					'keys' => sanitize_text_field( $row['keys'] ?? '' ),
					'a'    => sanitize_textarea_field( $row['a'] ?? '' ),
				);
				if ( '' !== $entry['a'] ) {
					$faq[] = $entry;
				}
			}
			update_option( self::FAQ_OPTION, $faq, false );
		}

		// Knowledge settings changed → rebuild the index in the background.
		$old = get_option( self::OPTION, array() );
		if ( ! is_array( $old ) || ( $old['post_types'] ?? null ) !== $out['post_types'] || ( $old['include_meta'] ?? null ) !== $out['include_meta'] || ( $old['exclude_ids'] ?? null ) !== $out['exclude_ids'] || ( $old['extra_fields'] ?? '' ) !== $out['extra_fields'] ) {
			Indexer::schedule_full_rebuild();
		}

		self::flush();
		return $out;
	}

	/**
	 * Extra (also private) custom fields to read: one "meta_key | Label" per line.
	 *
	 * @return array<string,string> meta key => label.
	 */
	public static function extra_fields(): array {
		$out = array();
		foreach ( self::lines( 'extra_fields' ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$key   = preg_replace( '/[^A-Za-z0-9_\-]/', '', $parts[0] );
			if ( '' !== $key ) {
				$out[ $key ] = '' !== ( $parts[1] ?? '' ) ? $parts[1] : str_replace( array( '_', '-' ), ' ', trim( $key, '_' ) );
			}
		}
		return $out;
	}

	public static function en_digits( string $s ): string {
		return strtr(
			$s,
			array(
				'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
				'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
			)
		);
	}
}
