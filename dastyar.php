<?php
/**
 * Plugin Name:       Dastyar – Smart Site Assistant
 * Plugin URI:        https://github.com/miladahmadi5800/dastyar
 * Description:       A chat assistant that answers visitors from your own site content (pages, posts, products, custom post types and your FAQ) and hands the conversation to you for a live reply when needed. Optional AI with any OpenAI-compatible API.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Milad Ahmadi
 * Author URI:        https://miladahmadi.ir
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dastyar
 * Domain Path:       /languages
 * WC requires at least: 8.0
 *
 * @package Dastyar
 */

defined( 'ABSPATH' ) || exit;

define( 'DASTYAR_VERSION', '1.0.0' );
define( 'DASTYAR_FILE', __FILE__ );
define( 'DASTYAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'DASTYAR_URL', plugin_dir_url( __FILE__ ) );

/*
 * Autoloader: Dastyar\Foo_Bar → includes/class-foo-bar.php, Dastyar\Admin\Foo → includes/admin/class-foo.php.
 */
spl_autoload_register(
	static function ( string $class ): void {
		if ( ! str_starts_with( $class, 'Dastyar\\' ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class, 8 ) );
		$name  = 'class-' . strtolower( str_replace( '_', '-', array_pop( $parts ) ) ) . '.php';
		$dir   = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$file  = DASTYAR_DIR . 'includes/' . $dir . $name;
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'Dastyar\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Dastyar\\Plugin', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'Dastyar\\Plugin', 'instance' ) );

/* The plugin only reads products, but declare HPOS compatibility so WooCommerce doesn't warn. */
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DASTYAR_FILE, true );
		}
	}
);
