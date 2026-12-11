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
		add_shortcode( 'dastyar', array( $this, 'shortcode' ) );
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

	/**
	 * Cart, checkout and account pages: the visitor is busy paying, so the floating button stays away.
	 */
	private static function is_shop_flow(): bool {
		$flow = ( function_exists( 'is_cart' ) && is_cart() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() )
			|| ( function_exists( 'is_account_page' ) && is_account_page() )
			|| ( function_exists( 'edd_is_checkout' ) && edd_is_checkout() );
		/**
		 * Is this a cart / checkout / account page?
		 *
		 * @param bool $flow Detected value.
		 */
		return (bool) apply_filters( 'dastyar_is_shop_flow', $flow );
	}

	/**
	 * May the floating button load automatically on this request?
	 */
	private function auto_visible(): bool {
		if ( ! Settings::get( 'enabled' ) || ! Settings::get( 'auto_show' ) || is_admin() || is_feed() || is_embed() ) {
			return false;
		}
		$excluded = array_filter( array_map( 'absint', explode( ',', (string) Settings::get( 'exclude_pages' ) ) ) );
		if ( $excluded && is_singular() && in_array( get_queried_object_id(), $excluded, true ) ) {
			return false;
		}
		if ( Settings::get( 'hide_shop_pages' ) && self::is_shop_flow() ) {
			return false;
		}
		/**
		 * Show the floating widget on this request?
		 *
		 * @param bool $show Default true.
		 */
		return (bool) apply_filters( 'dastyar_show_widget', true );
	}

	public function enqueue(): void {
		$post = get_post();
		$has  = is_singular() && $post && has_shortcode( (string) $post->post_content, 'dastyar' );
		if ( $has && Settings::get( 'enabled' ) ) {
			self::load( false );
		} elseif ( $this->auto_visible() ) {
			self::load( true );
		}
	}

	/**
	 * Enqueue the widget once per request.
	 *
	 * @param bool $auto Mount the floating button on its own (no shortcode needed).
	 */
	public static function load( bool $auto ): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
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
		$config         = self::config();
		$config['auto'] = $auto;
		wp_add_inline_script( 'dastyar', 'window.dastyarConfig=' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * [dastyar] — a chat box inside the page.
	 * [dastyar mode="floating"] — the floating button, on this page only.
	 * [dastyar height="520"] — height of the inline box in pixels.
	 *
	 * @param array|string $atts Attributes.
	 */
	public function shortcode( $atts ): string {
		if ( ! Settings::get( 'enabled' ) || is_feed() ) {
			return '';
		}
		$atts = shortcode_atts(
			array(
				'mode'   => 'inline',
				'height' => 560,
			),
			$atts,
			'dastyar'
		);
		self::load( false );
		$mode   = 'floating' === $atts['mode'] ? 'floating' : 'inline';
		$height = min( 900, max( 360, absint( $atts['height'] ) ) );
		if ( 'floating' === $mode ) {
			return '<div class="dastyar-embed" data-mode="floating" hidden></div>';
		}
		return '<div class="dastyar-embed" data-mode="inline" style="--dy-height:' . (int) $height . 'px"></div>';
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
