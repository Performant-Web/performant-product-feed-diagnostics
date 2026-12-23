<?php
/**
 * Plugin Name:       Performant Product Feed Diagnostics
 * Description:       Checks every WooCommerce product against Google's product data rules and shows each problem on the product, with the fix. No account, no connection.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.3
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-product-feed-diagnostics
 *
 * @package Performant\ProductFeedDiagnostics
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFFEED_VERSION', '0.1.0' );
define( 'PERFFEED_FILE', __FILE__ );
define( 'PERFFEED_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

/**
 * Deactivation: stops a running check. Needs only the autoloader, so it works where WooCommerce is not loaded (SPEC §14).
 *
 * @param bool $network_wide Whether deactivated for the whole network.
 */
function perffeed_deactivate( $network_wide = false ): void {
	if ( ! Performant\ProductFeedDiagnostics\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
		return;
	}
	if ( ! class_exists( 'Performant\\ProductFeedDiagnostics\\Autoloader', false ) ) {
		require_once __DIR__ . '/src/Autoloader.php';
		Performant\ProductFeedDiagnostics\Autoloader::register( __DIR__ . '/src' );
	}
	Performant\ProductFeedDiagnostics\Lifecycle::deactivate( (bool) $network_wide );
}
register_deactivation_hook( __FILE__, 'perffeed_deactivate' );

if ( ! Performant\ProductFeedDiagnostics\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\ProductFeedDiagnostics\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ProductFeedDiagnostics\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( __FILE__, array( Performant\ProductFeedDiagnostics\Lifecycle::class, 'activate' ) );

add_action( 'plugins_loaded', array( Performant\ProductFeedDiagnostics\Plugin::class, 'boot' ) );
