<?php
/**
 * Database tables.
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Schema {

	public const VERSION = '2';

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'dastyar_' . $name;
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'dastyar_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$index   = self::table( 'index' );
		$chats   = self::table( 'chats' );
		$msgs    = self::table( 'messages' );

		dbDelta(
			"CREATE TABLE {$index} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL,
				chunk smallint(5) unsigned NOT NULL DEFAULT 0,
				post_type varchar(40) NOT NULL DEFAULT '',
				title text NOT NULL,
				url text NOT NULL,
				meta text NOT NULL,
				content mediumtext NOT NULL,
				terms mediumtext NOT NULL,
				updated datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY post_id (post_id)
			) {$charset};
			CREATE TABLE {$chats} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				token_hash char(64) NOT NULL,
				name varchar(100) NOT NULL DEFAULT '',
				phone varchar(30) NOT NULL DEFAULT '',
				page text NOT NULL,
				status varchar(10) NOT NULL DEFAULT 'open',
				unread smallint(5) unsigned NOT NULL DEFAULT 0,
				agent_replied tinyint(1) NOT NULL DEFAULT 0,
				last_notified datetime DEFAULT NULL,
				created datetime NOT NULL,
				updated datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY updated (updated)
			) {$charset};
			CREATE TABLE {$msgs} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				chat_id bigint(20) unsigned NOT NULL,
				sender varchar(10) NOT NULL,
				agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				body text NOT NULL,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY chat_id (chat_id, id)
			) {$charset};"
		);
		update_option( 'dastyar_db_version', self::VERSION, false );
	}
}
