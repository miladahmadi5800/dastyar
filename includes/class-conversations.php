<?php
/**
 * Live conversations (visitor ↔ site owner).
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Conversations {

	private const SENDERS = array( 'user', 'bot', 'agent', 'system' );

	/**
	 * Start a conversation. Returns [ id, token ] — the token is shown to the visitor once and stored hashed.
	 *
	 * @param array $transcript Earlier bot conversation [ [ from, text ] ].
	 * @return array{id:int,token:string}|null
	 */
	public static function create( string $name, string $phone, string $page, array $transcript ): ?array {
		global $wpdb;
		$token = wp_generate_password( 40, false, false );
		$now   = current_time( 'mysql', true );
		$ok    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Schema::table( 'chats' ),
			array(
				'token_hash' => hash_hmac( 'sha256', $token, wp_salt( 'nonce' ) ),
				'name'       => $name,
				'phone'      => $phone,
				'page'       => $page,
				'status'     => 'open',
				'unread'     => 1,
				'created'    => $now,
				'updated'    => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		if ( ! $ok ) {
			return null;
		}
		$id = (int) $wpdb->insert_id;
		foreach ( array_slice( $transcript, -30 ) as $m ) {
			if ( is_array( $m ) && ! empty( $m['text'] ) ) {
				self::insert_message( $id, 'user' === ( $m['from'] ?? '' ) ? 'user' : 'bot', (string) $m['text'] );
			}
		}
		self::insert_message( $id, 'system', __( 'The visitor asked to talk to you.', 'dastyar' ) );
		return array(
			'id'    => $id,
			'token' => $token,
		);
	}

	public static function verify( int $id, string $token ): bool {
		$chat = self::get( $id );
		return $chat && '' !== $token && hash_equals( $chat['token_hash'], hash_hmac( 'sha256', $token, wp_salt( 'nonce' ) ) );
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		$t   = Schema::table( 'chats' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? $row : null;
	}

	private static function insert_message( int $chat_id, string $sender, string $body, int $agent_id = 0 ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Schema::table( 'messages' ),
			array(
				'chat_id' => $chat_id,
				'sender'   => in_array( $sender, self::SENDERS, true ) ? $sender : 'system',
				'agent_id' => $agent_id,
				'body'     => mb_substr( $body, 0, 2000 ),
				'created'  => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%d', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	public static function add( int $chat_id, string $sender, string $body, int $agent_id = 0 ): int {
		global $wpdb;
		$id = self::insert_message( $chat_id, $sender, $body, $agent_id );
		$t  = Schema::table( 'chats' );
		$now = current_time( 'mysql', true );
		if ( 'user' === $sender ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET unread = unread + 1, updated = %s WHERE id = %d', $t, $now, $chat_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} elseif ( 'agent' === $sender ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET unread = 0, agent_replied = 1, updated = %s WHERE id = %d', $t, $now, $chat_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET updated = %s WHERE id = %d', $t, $now, $chat_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $id;
	}

	/**
	 * Messages after a message ID.
	 *
	 * @param string[] $senders Only these senders (empty = all).
	 */
	public static function messages( int $chat_id, int $after = 0, array $senders = array() ): array {
		global $wpdb;
		$t   = Schema::table( 'messages' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, sender, agent_id, body, created FROM %i WHERE chat_id = %d AND id > %d ORDER BY id ASC LIMIT 200', $t, $chat_id, $after ), ARRAY_A );
		if ( $senders ) {
			$rows = array_values( array_filter( $rows, static fn( $r ) => in_array( $r['sender'], $senders, true ) ) );
		}
		return $rows;
	}

	public static function last_id( int $chat_id ): int {
		global $wpdb;
		$t = Schema::table( 'messages' );
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE chat_id = %d', $t, $chat_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function list( int $limit = 60 ): array {
		global $wpdb;
		$c = Schema::table( 'chats' );
		$m = Schema::table( 'messages' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT c.id, c.name, c.phone, c.status, c.unread, c.updated,
					( SELECT body FROM %i WHERE chat_id = c.id ORDER BY id DESC LIMIT 1 ) AS last
				FROM %i c ORDER BY c.updated DESC LIMIT %d',
				$m,
				$c,
				$limit
			),
			ARRAY_A
		);
	}

	public static function unread_total(): int {
		global $wpdb;
		$t = Schema::table( 'chats' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE unread > 0 AND status = 'open'", $t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function mark_read( int $id ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'chats' ), array( 'unread' => 0 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function close( int $id ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'chats' ), array( 'status' => 'closed', 'unread' => 0 ), array( 'id' => $id ), array( '%s', '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::add( $id, 'system', __( 'Conversation closed.', 'dastyar' ) );
	}

	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'messages' ), array( 'chat_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Schema::table( 'chats' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function touch_notified( int $id ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'chats' ), array( 'last_notified' => current_time( 'mysql', true ) ), array( 'id' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
