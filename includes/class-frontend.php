<?php
/**
 * Loads the chat widget on the front end.
 *
 * The page HTML only gets a small config object (no secrets, no knowledge base), so the widget
 * works behind full-page caches. Answers come from the REST API.
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Frontend {

	public function hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * URL of a built asset (assets/dist/*.min.*) or, if the build has not run, the readable source.
	 *
	 * @param string $name e.g. "js/widget.js".
	 * @return array{0:string,1:string} URL and version.
	 */
	public static function asset( string $name ): array {
		$min = preg_replace( '/\.(js|css)$/', '.min.$1', basename( $name ) );
		foreach ( array( 'assets/dist/' . $min, 'assets/src/' . $name ) as $rel ) {
			$file = DASTYAR_DIR . $rel;
			if ( is_readable( $file ) ) {
				return array( DASTYAR_URL . $rel, DASTYAR_VERSION . '.' . filemtime( $file ) );
			}
		}
		return array( DASTYAR_URL . 'assets/src/' . $name, DASTYAR_VERSION );
	}

	private function visible(): bool {
		if ( ! Settings::get( 'enabled' ) || is_admin() || is_feed() || is_embed() ) {
			return false;
		}
		$excluded = array_filter( array_map( 'absint', explode( ',', (string) Settings::get( 'exclude_pages' ) ) ) );
		if ( $excluded && is_singular() && in_array( get_queried_object_id(), $excluded, true ) ) {
			return false;
		}
		/**
		 * Show the widget on this request?
		 *
		 * @param bool $show Default true.
		 */
		return (bool) apply_filters( 'dastyar_show_widget', true );
	}

	public function enqueue(): void {
		if ( ! $this->visible() ) {
			return;
		}
		[ $css, $css_ver ] = self::asset( 'css/widget.css' );
		[ $js, $js_ver ]   = self::asset( 'js/widget.js' );

		wp_enqueue_style( 'dastyar', $css, array(), $css_ver );
		wp_add_inline_style( 'dastyar', self::css_vars() );
		wp_enqueue_script(
			'dastyar',
			$js,
			array(),
			$js_ver,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( 'dastyar', 'window.dastyarConfig=' . wp_json_encode( self::config() ) . ';', 'before' );
	}

	private static function css_vars(): string {
		$p = sanitize_hex_color( (string) Settings::get( 'color_primary' ) );
		$a = sanitize_hex_color( (string) Settings::get( 'color_accent' ) );
		return '.dastyar{' . ( $p ? '--dy-primary:' . $p . ';' : '' ) . ( $a ? '--dy-accent:' . $a . ';' : '' ) . '}';
	}

	public static function config(): array {
		$s       = Settings::all();
		$wa      = preg_replace( '/\D/', '', (string) $s['whatsapp'] );
		$tg      = ltrim( (string) $s['telegram'], '@' );
		$contact = array_filter(
			array(
				'whatsapp' => $wa ? 'https://wa.me/' . $wa : '',
				'telegram' => $tg ? 'https://t.me/' . rawurlencode( $tg ) : '',
				'phone'    => $s['phone'] ? 'tel:' . preg_replace( '/[^0-9+]/', '', Settings::en_digits( (string) $s['phone'] ) ) : '',
				'page'     => $s['contact_url'] ? esc_url_raw( (string) $s['contact_url'] ) : '',
			)
		);

		$config = array(
			'api'      => esc_url_raw( rest_url( Rest::NS . '/' ) ),
			'rtl'      => is_rtl(),
			'position' => 'left' === $s['position'] ? 'left' : 'right',
			'title'    => (string) $s['title'],
			'subtitle' => (string) $s['subtitle'],
			'welcome'  => (string) $s['welcome'],
			'hint'     => (string) $s['hint'],
			'avatar'   => $s['avatar'] ? esc_url_raw( (string) $s['avatar'] ) : '',
			'quick'    => Settings::lines( 'quick' ),
			'human'    => (string) $s['human_label'],
			'live'     => (bool) $s['live'],
			'wait'     => max( 1, (int) $s['wait_minutes'] ),
			'contact'  => $contact,
			'i18n'     => array(
				'open'        => __( 'Open chat', 'dastyar' ),
				'close'       => __( 'Close chat', 'dastyar' ),
				'placeholder' => __( 'Type your question…', 'dastyar' ),
				'send'        => __( 'Send', 'dastyar' ),
				'typing'      => __( 'Typing…', 'dastyar' ),
				'error'       => __( 'Connection problem. Please try again.', 'dastyar' ),
				'handoff'     => __( 'Sure! Leave your name and phone number and a person will reply right here.', 'dastyar' ),
				'name'        => __( 'Your name', 'dastyar' ),
				'phone'       => __( 'Phone number', 'dastyar' ),
				'start'       => __( 'Start chat', 'dastyar' ),
				'cancel'      => __( 'Back', 'dastyar' ),
				'connected'   => __( 'Your message was sent. Please stay on this page — the reply will appear here.', 'dastyar' ),
				'noReply'     => __( 'No one is available right now. We have your number and will contact you soon. You can also reach us here:', 'dastyar' ),
				'closed'      => __( 'This conversation has been closed.', 'dastyar' ),
				'agent'       => __( 'Support', 'dastyar' ),
				'otherWays'   => __( 'Or contact us directly:', 'dastyar' ),
				'whatsapp'    => __( 'WhatsApp', 'dastyar' ),
				'telegram'    => __( 'Telegram', 'dastyar' ),
				'phoneLink'   => __( 'Call', 'dastyar' ),
				'page'        => __( 'Contact page', 'dastyar' ),
				'more'        => __( 'Related pages:', 'dastyar' ),
				'newChat'     => __( 'New conversation', 'dastyar' ),
			),
		);
		/**
		 * Filter the widget configuration printed in the page. Never add secrets here.
		 *
		 * @param array $config Config.
		 */
		return (array) apply_filters( 'dastyar_widget_config', $config );
	}
}
