<?php
/**
 * Removes everything Dastyar created, unless the owner chose to keep the data.
 *
 * @package Dastyar
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Clean one site.
 */
function dastyar_uninstall_site(): void {
	global $wpdb;

	wp_clear_scheduled_hook( 'dastyar_reindex_batch' );

	$settings = get_option( 'dastyar_settings', array() );
	if ( is_array( $settings ) && ! empty( $settings['keep_data'] ) ) {
		return;
	}

	foreach ( array( 'index', 'chats', 'messages' ) as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'dastyar_' . $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
	}

	foreach ( array( 'dastyar_settings', 'dastyar_faq', 'dastyar_db_version', 'dastyar_rebuild_offset', 'dastyar_secret_ai', 'dastyar_secret_telegram' ) as $option ) {
		delete_option( $option );
	}

	// Rate-limit and daily-cap transients.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_dastyar\\_%' OR option_name LIKE '\\_transient\\_timeout\\_dastyar\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $dastyar_site ) {
		switch_to_blog( (int) $dastyar_site );
		dastyar_uninstall_site();
		restore_current_blog();
	}
} else {
	dastyar_uninstall_site();
}
