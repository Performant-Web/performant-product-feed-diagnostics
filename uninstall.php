<?php
/**
 * Uninstall. Nothing is stored yet; each component that stores data adds its cleanup here (SPEC §14).
 *
 * @package Performant\ProductFeedDiagnostics
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// If the requirements were never met the plugin never ran, so it created nothing.
if ( ! Performant\ProductFeedDiagnostics\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ProductFeedDiagnostics\Autoloader::register( __DIR__ . '/src' );

if ( is_multisite() && get_site_option( 'perffeed_cleaned' ) ) {
	// `wp performant-feed cleanup --network` already did the walk.
	delete_site_option( 'perffeed_cleaned' );
} elseif ( is_multisite() ) {
	$perffeed_offset = 0;
	$perffeed_more   = false;
	do {
		$perffeed_ids = get_sites(
			array(
				'number'  => 100,
				'offset'  => $perffeed_offset,
				'fields'  => 'ids',
				'orderby' => 'id',
			)
		);
		foreach ( $perffeed_ids as $perffeed_id ) {
			switch_to_blog( $perffeed_id );
			Performant\ProductFeedDiagnostics\Lifecycle::uninstall();
			restore_current_blog();
		}
		$perffeed_offset += 100;
		$perffeed_more    = ( 100 === count( $perffeed_ids ) );
	} while ( $perffeed_more );
	delete_site_option( 'perffeed_cleaned' );
} else {
	Performant\ProductFeedDiagnostics\Lifecycle::uninstall();
}
