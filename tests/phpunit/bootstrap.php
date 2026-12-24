<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite (wp-env tests-cli sets WP_TESTS_DIR) and the plugin.
 *
 * @package Performant\ProductFeedDiagnostics
 */

$perffeed_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $perffeed_tests_dir ) {
	$perffeed_tests_dir = '/wordpress-phpunit';
}

if ( ! file_exists( $perffeed_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test suite not found in {$perffeed_tests_dir}. Run the tests inside wp-env (see CLAUDE.md).\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// The WordPress test suite reads this exact name.
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

require_once $perffeed_tests_dir . '/includes/functions.php';

// WooCommerce is required (SPEC §11). It is loaded here if present; the check after the WordPress bootstrap fails the run if not.
$perffeed_woocommerce = dirname( __DIR__, 3 ) . '/woocommerce/woocommerce.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $perffeed_woocommerce ) {
		if ( file_exists( $perffeed_woocommerce ) ) {
			require $perffeed_woocommerce;
		}
		require dirname( __DIR__, 2 ) . '/performant-product-feed-diagnostics.php';
	}
);

// WooCommerce's tables in the test database, as its own test suite creates them.
tests_add_filter(
	'setup_theme',
	static function () {
		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::install();
			// Headers are already sent in a test run: no session cookie at logout.
			add_filter( 'woocommerce_set_cookie_enabled', '__return_false' );
		}
	}
);

require_once __DIR__ . '/../stubs/wp-cli.php';

require $perffeed_tests_dir . '/includes/bootstrap.php';

// A missing WooCommerce must fail the run, not skip its tests: CI installs it on every leg.
if ( ! class_exists( 'WooCommerce' ) ) {
	fwrite( STDERR, "WooCommerce is not loaded, and the PHPUnit suite needs it (SPEC §11). Start the dev site with WOOCOMMERCE=on (bin/dev up).\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// get_plugin_data() for the header tests.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
