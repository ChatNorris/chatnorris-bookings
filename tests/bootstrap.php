<?php
/**
 * Loads a real WordPress with WooCommerce (WP_PATH) and the plugin.
 * CN_HPOS=1 uses the new order storage; CN_HPOS=0, the legacy one.
 * WooCommerce Bookings is a paid extension: bookings-stubs.php replaces it.
 */

$chatnorris_root = dirname( __DIR__ );
if ( ! getenv( 'WP_PATH' ) || ! file_exists( getenv( 'WP_PATH' ) . '/wp-content/plugins/woocommerce/woocommerce.php' ) ) {
	fwrite( STDERR, "Set WP_PATH: folder of a WordPress with WooCommerce in wp-content/plugins.\n" );
	exit( 1 );
}

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $chatnorris_root . '/vendor/yoast/phpunit-polyfills' );
require_once $chatnorris_root . '/vendor/autoload.php';

$chatnorris_wp_tests = getenv( 'WP_PHPUNIT__DIR' ) ?: $chatnorris_root . '/vendor/wp-phpunit/wp-phpunit';
require_once $chatnorris_wp_tests . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $chatnorris_root ) {
		require WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
		require $chatnorris_root . '/chatnorris-bookings.php';
	}
);
tests_add_filter(
	'setup_theme',
	static function () {
		WC_Install::install();
		$hpos = '1' === getenv( 'CN_HPOS' );
		if ( $hpos ) {
			wc_get_container()->get( Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
		}
		update_option( 'woocommerce_custom_orders_table_enabled', $hpos ? 'yes' : 'no' );
		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
	}
);

require $chatnorris_wp_tests . '/includes/bootstrap.php';
require __DIR__ . '/bookings-stubs.php';
