<?php
/**
 * REST API: public endpoints for the widget and protected endpoints for the inbox.
 *
 * @package Dastyar
 */

namespace Dastyar;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class Rest {

	public const NS = 'dastyar/v1';

	public function hooks(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public static function capability(): string {
		/**
		 * Capability needed to read and answer conversations.
		 *
		 * @param string $cap Default edit_others_posts (Editors and Administrators).
		 */
		return (string) apply_filters( 'dastyar_capability', 'edit_others_posts' );
	}

	public function routes(): void {
		$public = '__return_true'; // Public on purpose: protected by rate limits and, for conversations, a secret token.
		$admin  = static fn() => current_user_can( self::capability() );
		$manage = static fn() => current_user_can( 'manage_options' );
		$id     = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 1,
			),
		);

		register_rest_route(
			self::NS,
			'/ask',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'ask' ),
				'permission_callback' => $public,
				'args'                => array(
					'message' => array(
						'type'     => 'string',
						'required' => true,
					),
					'history' => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/chats',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'start' ),
				'permission_callback' => $public,
			)
		);
		register_rest_route(
			self::NS,
			'/chats/(?P<id>\d+)/messages',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'visitor_poll' ),
					'permission_callback' => $public,
					'args'                => $id,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'visitor_send' ),
					'permission_callback' => $public,
					'args'                => $id,
				),
			)
		);

		register_rest_route(
			self::NS,
			'/admin/chats',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'admin_list' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/admin/chats/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'admin_get' ),
					'permission_callback' => $admin,
					'args'                => $id,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'admin_delete' ),
					'permission_callback' => $admin,
					'args'                => $id,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/chats/(?P<id>\d+)/reply',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'admin_reply' ),
				'permission_callback' => $admin,
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NS,
			'/admin/chats/(?P<id>\d+)/close',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'admin_close' ),
				'permission_callback' => $admin,
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NS,
			'/admin/index',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static fn() => rest_ensure_response( Indexer::stats() ),
					'permission_callback' => $manage,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'admin_rebuild' ),
					'permission_callback' => $manage,
					'args'                => array(
						'offset' => array(
							'type'    => 'integer',
							'default' => 0,
							'minimum' => 0,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'admin_test' ),
				'permission_callback' => $manage,
			)
		);
	}

	/* ------------------------------------------------------------------
	 * Helpers
	 * --------------------------------------------------------------- */

	private static function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	/**
	 * Fixed-window rate limit per IP and bucket.
	 */
	private static function limited( string $bucket, int $max, int $window ): bool {
		$key = 'dastyar_rl_' . $bucket . '_' . md5( self::ip() );
		$n   = (int) get_transient( $key );
		if ( $n >= $max ) {
			return true;
		}
		set_transient( $key, $n + 1, $window );
		return false;
	}

	private static function too_many(): WP_Error {
		return new WP_Error( 'dastyar_rate_limited', __( 'Too many messages. Please wait a moment.', 'dastyar' ), array( 'status' => 429 ) );
	}

	private static function clean( $text, int $max = 1000 ): string {
		return mb_substr( trim( sanitize_textarea_field( (string) $text ) ), 0, $max );
	}

	private static function token( WP_REST_Request $req ): string {
		return preg_replace( '/[^A-Za-z0-9]/', '', (string) $req->get_header( 'x_dastyar_token' ) );
	}

	private static function guard_chat( WP_REST_Request $req ) {
		$id = (int) $req['id'];
		if ( ! Conversations::verify( $id, self::token( $req ) ) ) {
			return new WP_Error( 'dastyar_forbidden', __( 'Conversation not found.', 'dastyar' ), array( 'status' => 403 ) );
		}
		return $id;
	}

	private static function public_messages( array $rows ): array {
		$people = array();
		return array_map(
			static function ( $r ) use ( &$people ) {
				$m   = array(
					'id'   => (int) $r['id'],
					'from' => $r['sender'],
					'text' => $r['body'],
					'time' => mysql2date( 'c', $r['created'] . ' UTC', false ),
				);
				$uid = (int) ( $r['agent_id'] ?? 0 );
				if ( 'agent' === $r['sender'] && $uid ) {
					if ( ! isset( $people[ $uid ] ) ) {
						$people[ $uid ] = Frontend::agent_profile( $uid );
					}
					$m['agent'] = $people[ $uid ];
				}
				return $m;
			},
			$rows
		);
	}

	/* ------------------------------------------------------------------
	 * Public
	 * --------------------------------------------------------------- */

	public function ask( WP_REST_Request $req ) {
		if ( ! Settings::get( 'enabled' ) ) {
			return new WP_Error( 'dastyar_disabled', '', array( 'status' => 404 ) );
		}
		if ( self::limited( 'ask', 30, 5 * MINUTE_IN_SECONDS ) ) {
			return self::too_many();
		}
		$message = self::clean( $req['message'], 500 );
		if ( '' === $message ) {
			return new WP_Error( 'dastyar_empty', __( 'Please type a question.', 'dastyar' ), array( 'status' => 400 ) );
		}
		$history = array();
		foreach ( array_slice( (array) $req['history'], -6 ) as $h ) {
			if ( is_array( $h ) ) {
				$history[] = array(
					'from' => 'user' === ( $h['from'] ?? '' ) ? 'user' : 'bot',
					'text' => self::clean( $h['text'] ?? '', 600 ),
				);
			}
		}
		$res = new WP_REST_Response( Responder::answer( $message, $history ) );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	public function start( WP_REST_Request $req ) {
		if ( ! Settings::get( 'enabled' ) || ! Settings::get( 'live' ) ) {
			return new WP_Error( 'dastyar_disabled', '', array( 'status' => 404 ) );
		}
		// Bots fill hidden fields and submit instantly.
		if ( '' !== (string) $req['website'] || (int) $req['elapsed'] < 2 ) {
			return new WP_Error( 'dastyar_spam', __( 'Please try again.', 'dastyar' ), array( 'status' => 400 ) );
		}
		if ( self::limited( 'start', 4, HOUR_IN_SECONDS ) ) {
			return self::too_many();
		}
		$name  = self::clean( $req['name'], 80 );
		$phone = Settings::en_digits( self::clean( $req['phone'], 30 ) );
		$phone = preg_replace( '/[^0-9+\s\-()]/', '', $phone );
		if ( mb_strlen( $name ) < 2 || strlen( preg_replace( '/\D/', '', $phone ) ) < 7 ) {
			return new WP_Error( 'dastyar_invalid', __( 'Please enter your name and a valid phone number.', 'dastyar' ), array( 'status' => 400 ) );
		}
		$page       = esc_url_raw( (string) $req['page'] );
		$page       = wp_validate_redirect( $page, '' );
		$transcript = array();
		foreach ( array_slice( (array) $req['transcript'], -30 ) as $m ) {
			if ( is_array( $m ) ) {
				$transcript[] = array(
					'from' => 'user' === ( $m['from'] ?? '' ) ? 'user' : 'bot',
					'text' => self::clean( $m['text'] ?? '', 1000 ),
				);
			}
		}
		$chat = Conversations::create( $name, $phone, $page, $transcript );
		if ( ! $chat ) {
			return new WP_Error( 'dastyar_error', __( 'Something went wrong. Please try again.', 'dastyar' ), array( 'status' => 500 ) );
		}
		Notifier::notify( $chat['id'], true );
		return rest_ensure_response(
			array(
				'id'     => $chat['id'],
				'token'  => $chat['token'],
				'lastId' => Conversations::last_id( $chat['id'] ),
			)
		);
	}

	public function visitor_send( WP_REST_Request $req ) {
		$id = self::guard_chat( $req );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( self::limited( 'send', 20, MINUTE_IN_SECONDS ) ) {
			return self::too_many();
		}
		$chat = Conversations::get( $id );
		if ( 'open' !== $chat['status'] ) {
			return new WP_Error( 'dastyar_closed', __( 'This conversation has been closed.', 'dastyar' ), array( 'status' => 409 ) );
		}
		$text = self::clean( $req['text'], 1000 );
		if ( '' === $text ) {
			return new WP_Error( 'dastyar_empty', __( 'Please type a message.', 'dastyar' ), array( 'status' => 400 ) );
		}
		$mid = Conversations::add( $id, 'user', $text );
		Notifier::notify( $id, false, $text );
		return rest_ensure_response( array( 'id' => $mid ) );
	}

	public function visitor_poll( WP_REST_Request $req ) {
		$id = self::guard_chat( $req );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( self::limited( 'poll', 40, MINUTE_IN_SECONDS ) ) {
			return self::too_many();
		}
		$chat = Conversations::get( $id );
		$res  = new WP_REST_Response(
			array(
				'messages' => self::public_messages( Conversations::messages( $id, absint( $req['after'] ), array( 'agent', 'system' ) ) ),
				'status'   => $chat['status'],
				'replied'  => (bool) $chat['agent_replied'],
			)
		);
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/* ------------------------------------------------------------------
	 * Admin
	 * --------------------------------------------------------------- */

	public function admin_list() {
		$rows = array_map(
			static fn( $r ) => array(
				'id'      => (int) $r['id'],
				'name'    => $r['name'],
				'phone'   => $r['phone'],
				'status'  => $r['status'],
				'unread'  => (int) $r['unread'],
				'last'    => wp_html_excerpt( (string) $r['last'], 80, '…' ),
				'updated' => mysql2date( 'c', $r['updated'] . ' UTC', false ),
			),
			Conversations::list()
		);
		return rest_ensure_response( $rows );
	}

	public function admin_get( WP_REST_Request $req ) {
		$id   = (int) $req['id'];
		$chat = Conversations::get( $id );
		if ( ! $chat ) {
			return new WP_Error( 'dastyar_not_found', __( 'Conversation not found.', 'dastyar' ), array( 'status' => 404 ) );
		}
		Conversations::mark_read( $id );
		$rows     = Conversations::messages( $id, absint( $req['after'] ) );
		$messages = self::public_messages( $rows );
		foreach ( $rows as $k => $r ) {
			$messages[ $k ]['mine'] = 'agent' === $r['sender'] && (int) $r['agent_id'] === get_current_user_id();
		}
		return rest_ensure_response(
			array(
				'id'       => $id,
				'name'     => $chat['name'],
				'phone'    => $chat['phone'],
				'page'     => $chat['page'],
				'status'   => $chat['status'],
				'created'  => mysql2date( 'c', $chat['created'] . ' UTC', false ),
				'messages' => $messages,
			)
		);
	}

	public function admin_reply( WP_REST_Request $req ) {
		$id = (int) $req['id'];
		if ( ! Conversations::get( $id ) ) {
			return new WP_Error( 'dastyar_not_found', __( 'Conversation not found.', 'dastyar' ), array( 'status' => 404 ) );
		}
		$text = self::clean( $req['text'], 2000 );
		if ( '' === $text ) {
			return new WP_Error( 'dastyar_empty', __( 'Please type a message.', 'dastyar' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'id' => Conversations::add( $id, 'agent', $text, get_current_user_id() ) ) );
	}

	public function admin_close( WP_REST_Request $req ) {
		Conversations::close( (int) $req['id'] );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	public function admin_delete( WP_REST_Request $req ) {
		Conversations::delete( (int) $req['id'] );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	public function admin_rebuild( WP_REST_Request $req ) {
		$offset = (int) $req['offset'];
		if ( 0 === $offset ) {
			wp_clear_scheduled_hook( Indexer::CRON_HOOK );
			update_option( 'dastyar_rebuild_offset', -1, false );
		}
		return rest_ensure_response( Indexer::batch( $offset ) );
	}

	public function admin_test( WP_REST_Request $req ) {
		$message = self::clean( $req['message'], 500 );
		return rest_ensure_response(
			array(
				'answer'  => Responder::answer( $message ),
				'faq'     => Search::faq( $message ),
				'matches' => array_map(
					static fn( $h ) => array(
						'title' => $h['title'],
						'url'   => $h['url'],
						'score' => $h['score'],
					),
					Search::content( $message, 5 )
				),
			)
		);
	}
}
