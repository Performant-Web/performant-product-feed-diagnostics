<?php
/**
 * WP-CLI for the feed lab (dev only): `wp perffeed-lab build [--format=json]` and `wp perffeed-lab reset`.
 *
 * @package Performant\ProductFeedDiagnostics
 */

// phpcs:disable -- a test-only fixture.

use Performant\ProductFeedDiagnostics\Tests\FeedLab;

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'perffeed-lab build',
		static function ( $args, $assoc ) {
			$map = FeedLab::build();
			if ( 'json' === ( $assoc['format'] ?? '' ) ) {
				WP_CLI::print_value( $map, array( 'format' => 'json' ) );
				return;
			}
			$rows = array();
			foreach ( $map as $case => $ids ) {
				$rows[] = array(
					'case'       => $case,
					'product'    => $ids['product'],
					'variations' => implode( ',', $ids['variations'] ),
				);
			}
			WP_CLI\Utils\format_items( 'table', $rows, array( 'case', 'product', 'variations' ) );
		},
		array( 'shortdesc' => 'Build the feed lab catalogue.' )
	);
	WP_CLI::add_command(
		'perffeed-lab reset',
		static function () {
			FeedLab::reset();
			WP_CLI::success( 'Feed lab removed.' );
		},
		array( 'shortdesc' => 'Remove the feed lab catalogue.' )
	);
}
