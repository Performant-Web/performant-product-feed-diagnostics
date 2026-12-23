<?php
/**
 * WP-CLI for the items fixture (dev only): `wp perffeed-items build --rows=<n>` and `wp perffeed-items reset`.
 *
 * @package Performant\ProductFeedDiagnostics
 */

// phpcs:disable -- a test-only fixture.

use Performant\ProductFeedDiagnostics\Tests\ItemsFixture;

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'perffeed-items build',
		static function ( $args, $assoc ) {
			$made = ItemsFixture::build( (int) ( $assoc['rows'] ?? 5000 ) );
			WP_CLI::success( sprintf( '%d products, %d variations, %d deleted products.', count( $made['products'] ), count( $made['variations'] ), count( $made['deleted'] ) ) );
		},
		array( 'shortdesc' => 'Build the items fixture (--rows=<n>, a multiple of 10).' )
	);
	WP_CLI::add_command(
		'perffeed-items reset',
		static function () {
			ItemsFixture::reset();
			WP_CLI::success( 'Items fixture removed.' );
		},
		array( 'shortdesc' => 'Remove the items fixture.' )
	);
}
