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
		add_shortcode( 'dastyar_button', array( $this, 'shortcode_button' ) );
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
		$has  = is_singular() && $post && ( has_shortcode( (string) $post->post_content, 'dastyar' ) || has_shortcode( (string) $post->post_content, 'dastyar_button' ) );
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
	 * [dastyar]        — a chat box inside the page.
	 * [dastyar_button] — the floating chat button, on this page only.
	 */
	public function shortcode(): string {
		return $this->embed( 'inline' );
	}

	public function shortcode_button(): string {
		return $this->embed( 'floating' );
	}

	private function embed( string $mode ): string {
		if ( ! Settings::get( 'enabled' ) || is_feed() ) {
			return '';
		}
		self::load( false );
		return 'floating' === $mode
			? '<div class="dastyar-embed" data-mode="floating" hidden></div>'
			: '<div class="dastyar-embed" data-mode="inline"></div>';
	}

	/**
	 * Black or white, whichever reads better on a background color.
	 */
	public static function text_on( string $hex ): string {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$lum = array_map(
			static function ( $c ) {
				$c = hexdec( $c ) / 255;
				return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
			},
			str_split( $hex, 2 )
		);
		$l = 0.2126 * $lum[0] + 0.7152 * $lum[1] + 0.0722 * $lum[2];
		return $l > 0.4 ? '#14213d' : '#ffffff';
	}

	private static function css_vars(): string {
		$p   = sanitize_hex_color( (string) Settings::get( 'color_primary' ) );
		$a   = sanitize_hex_color( (string) Settings::get( 'color_accent' ) );
		$b   = sanitize_hex_color( (string) Settings::get( 'color_button' ) );
		$b   = $b ? $b : ( $a ? $a : '#FFC107' );
		$css = ( $p ? '--dy-primary:' . $p . ';' : '' ) . ( $a ? '--dy-accent:' . $a . ';' : '' );
		$css .= '--dy-button:' . $b . ';--dy-button-text:' . self::text_on( $b ) . ';';
		return '.dastyar{' . $css . '}';
	}

	/**
	 * Name and photo shown to the visitor for a reply from a WordPress user.
	 *
	 * @return array{name:string,photo:string}
	 */
	public static function agent_profile( int $user_id ): array {
		$op   = Settings::operator_for_user( $user_id );
		$user = $user_id ? get_userdata( $user_id ) : false;
		$name = $op ? $op['name'] : ( $user ? $user->display_name : '' );
		$pic  = $op && $op['photo'] ? $op['photo'] : ( $user ? (string) get_avatar_url( $user_id, array( 'size' => 64 ) ) : '' );
		return array(
			'name'  => (string) $name,
			'photo' => (string) $pic,
		);
	}

	/**
	 * Ways to reach a person: operators with their messengers, or the business's own channels.
	 */
	private static function people(): array {
		$ops = array();
		foreach ( Settings::operators() as $op ) {
			$links = Channels::links( $op['channels'] ?? array() );
			if ( $links ) {
				$ops[] = array(
					'name'  => $op['name'],
					'title' => $op['title'] ?? '',
					'photo' => $op['photo'] ?? '',
					'links' => $links,
				);
			}
		}
		$links = Channels::links( Settings::channels() );
		if ( Settings::get( 'contact_url' ) ) {
			$links[] = array(
				'key'   => 'page',
				'label' => __( 'Contact page', 'dastyar' ),
				'url'   => esc_url_raw( (string) Settings::get( 'contact_url' ) ),
			);
		}
		return array(
			'operators' => $ops,
			'channels'  => $links,
		);
	}

	public static function config(): array {
		$s       = Settings::all();
		$people = self::people();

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
			'operators' => $people['operators'],
			'channels'  => $people['channels'],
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
				'team'        => __( 'Message one of our team directly:', 'dastyar' ),
				'suggest'     => __( 'Suggested questions', 'dastyar' ),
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
