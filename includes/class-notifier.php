<?php
/**
 * Tells the site owner about new conversations (e-mail, optional Telegram).
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Notifier {

	/**
	 * @param bool   $is_new New conversation (always notify) or a follow-up message (throttled).
	 * @param string $text   Latest visitor message.
	 */
	public static function notify( int $chat_id, bool $is_new, string $text = '' ): void {
		$chat = Conversations::get( $chat_id );
		if ( ! $chat ) {
			return;
		}
		// Follow-ups: at most one notice per conversation every 10 minutes, and only while nobody has answered.
		if ( ! $is_new ) {
			$last = $chat['last_notified'] ? strtotime( $chat['last_notified'] . ' UTC' ) : 0;
			if ( (int) $chat['agent_replied'] || time() - $last < 10 * MINUTE_IN_SECONDS ) {
				return;
			}
		}
		Conversations::touch_notified( $chat_id );

		$link  = admin_url( 'admin.php?page=dastyar&chat=' . $chat_id );
		$who   = $chat['name'] . ' (' . $chat['phone'] . ')';
		$email = Settings::get( 'notify_email' ) ? Settings::get( 'notify_email' ) : get_option( 'admin_email' );

		/* translators: %s: visitor name and phone. */
		$subject = sprintf( __( 'New chat on your site: %s', 'dastyar' ), $who );
		$body    = $is_new
			/* translators: 1: visitor, 2: link to the inbox. */
			? sprintf( __( "%1\$s wants to talk to you.\n\nReply here: %2\$s", 'dastyar' ), $who, $link )
			/* translators: 1: visitor, 2: message, 3: link. */
			: sprintf( __( "%1\$s is waiting for your reply:\n\n%2\$s\n\nReply here: %3\$s", 'dastyar' ), $who, $text, $link );
		// Operators linked to a WordPress account get the notice too.
		$to = array( $email );
		foreach ( Settings::operators() as $op ) {
			$user = ! empty( $op['user_id'] ) ? get_userdata( (int) $op['user_id'] ) : false;
			if ( $user && $user->user_email ) {
				$to[] = $user->user_email;
			}
		}
		wp_mail( array_values( array_unique( $to ) ), $subject, $body );

		$token = Secrets::get( 'telegram' );
		$to    = (string) Settings::get( 'telegram_chat_id' );
		if ( '' !== $token && '' !== $to ) {
			wp_remote_post(
				'https://api.telegram.org/bot' . rawurlencode( $token ) . '/sendMessage',
				array(
					'timeout'  => 5,
					'blocking' => false,
					'body'     => array(
						'chat_id' => $to,
						'text'    => '💬 ' . $who . ( $text ? "\n" . $text : '' ) . "\n" . $link,
					),
				)
			);
		}
	}
}
