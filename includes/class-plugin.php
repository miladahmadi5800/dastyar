<?php
/**
 * Bootstrap.
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?Plugin $instance = null;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action(
			'init',
			static function (): void {
				load_plugin_textdomain( 'dastyar', false, dirname( plugin_basename( DASTYAR_FILE ) ) . '/languages' );
			}
		);

		Schema::maybe_upgrade();
		( new Indexer() )->hooks();
		( new Rest() )->hooks();
		( new Frontend() )->hooks();

		add_action( 'admin_bar_menu', array( Admin\Admin::class, 'admin_bar' ), 80 );
		if ( is_admin() ) {
			( new Admin\Admin() )->hooks();
		}
	}

	public static function activate(): void {
		Schema::install();
		Indexer::schedule_full_rebuild();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( Indexer::CRON_HOOK );
	}
}
