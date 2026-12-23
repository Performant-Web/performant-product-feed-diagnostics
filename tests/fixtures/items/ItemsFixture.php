<?php
/**
 * The large items fixture (SPEC §10): real product and variation posts with names, and their rows in the
 * two tables, written with multi-row INSERTs so 50,000 rows build in seconds. Dev and tests only.
 *
 * Each block of 10 item rows is 5 simple products and 1 variable product with 5 variations. One item row
 * in 100 points at a product whose post was deleted.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Rules;

// phpcs:disable -- a test-only fixture.

/**
 * Builds and removes the fixture.
 */
class ItemsFixture {

	public const CHECKED = '2026-12-01 00:00:00';
	private const OPTION = 'perffeed_items_fixture';
	private const CHUNK  = 1000;

	/**
	 * Build about $rows item rows (a multiple of 10, at least 10).
	 *
	 * @return array{products:int[],variations:int[],deleted:int[]}
	 */
	public static function build( int $rows ): array {
		self::reset();
		$blocks = max( 1, intdiv( $rows, 10 ) );

		$specs = array();
		for ( $b = 0; $b < $blocks; $b++ ) {
			for ( $s = 0; $s < 5; $s++ ) {
				$specs[] = array( 's', $b, $s );
			}
			$specs[] = array( 'v', $b, 0 );
			if ( 9 === $b % 10 ) {
				$specs[] = array( 'g', $b, 0 );
			}
		}
		$ids = self::insert_posts( $specs, 'product', array() );

		$var_specs = array();
		$var_args  = array();
		for ( $b = 0; $b < $blocks; $b++ ) {
			for ( $j = 0; $j < 5; $j++ ) {
				$var_specs[] = array( 'x', $b, $j );
				$var_args[]  = $ids[ "v-$b-0" ];
			}
		}
		$var_ids = self::insert_posts( $var_specs, 'product_variation', $var_args );

		$deleted = array();
		foreach ( $ids as $key => $id ) {
			if ( 0 === strpos( $key, 'g-' ) ) {
				$deleted[] = $id;
			}
		}
		self::delete_posts( $deleted );

		self::insert_meta( array_values( $var_ids ) );
		$items = self::item_rows( $blocks, $ids, $var_ids );
		self::insert_items( $items );

		$products   = array();
		foreach ( $ids as $key => $id ) {
			if ( 0 !== strpos( $key, 'g-' ) ) {
				$products[] = $id;
			}
		}
		$result = array(
			'products'   => $products,
			'variations' => array_values( $var_ids ),
			'deleted'    => $deleted,
		);
		update_option( self::OPTION, array( $result['products'], $result['variations'] ), false );
		wp_cache_flush();
		return $result;
	}

	/**
	 * Remove what build() made and empty both tables.
	 */
	public static function reset(): void {
		global $wpdb;
		$saved = get_option( self::OPTION );
		if ( is_array( $saved ) ) {
			foreach ( array_chunk( array_merge( ...$saved ), self::CHUNK ) as $chunk ) {
				self::delete_posts( $chunk );
			}
		}
		delete_option( self::OPTION );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::problems_table() );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::items_table() );
		wp_cache_flush();
	}

	private static function delete_posts( array $ids ): void {
		global $wpdb;
		foreach ( array_chunk( $ids, self::CHUNK ) as $chunk ) {
			$list = implode( ',', array_map( 'intval', $chunk ) );
			$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ($list)" );
			$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE ID IN ($list)" );
		}
	}

	/**
	 * Insert posts and return their IDs by "<kind>-<block>-<n>".
	 *
	 * @param array<int, array{0:string,1:int,2:int}> $specs   Kind, block and number of each post.
	 * @param array<int, int>                         $parents Parent of each post, by index; none when empty.
	 * @return array<string,int>
	 */
	private static function insert_posts( array $specs, string $type, array $parents ): array {
		global $wpdb;
		$start = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
		$now   = '2026-12-01 00:00:00';
		$all   = array();
		foreach ( $specs as $i => $spec ) {
			$n     = $spec[1] * 20 + $spec[2] + array( 's' => 0, 'v' => 5, 'g' => 6, 'x' => 7 )[ $spec[0] ];
			$title = "Items fixture product {$n}";
			$all[] = $wpdb->prepare(
				"(1, %s, %s, '', %s, %s, 'publish', 'closed', 'closed', %s, %s, %s, '', %d, '', %s, '', '', '')",
				$now,
				$now,
				$title,
				'x' === $spec[0] ? 'Size: S' : '',
				'perffeed-items-' . $type . '-' . $i,
				$now,
				$now,
				$parents[ $i ] ?? 0,
				$type
			);
		}
		foreach ( array_chunk( $all, self::CHUNK ) as $chunk ) {
			$wpdb->query( "INSERT INTO {$wpdb->posts} (post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt, post_status, comment_status, ping_status, post_name, post_modified, post_modified_gmt, post_content_filtered, post_parent, guid, post_type, to_ping, pinged, post_password) VALUES " . implode( ', ', $chunk ) );
		}
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name FROM {$wpdb->posts} WHERE ID > %d AND post_name LIKE %s ORDER BY ID", $start, 'perffeed-items-' . $type . '-%' ), ARRAY_A );
		$out   = array();
		foreach ( $found as $row ) {
			$spec                                         = $specs[ (int) substr( $row['post_name'], strlen( 'perffeed-items-' . $type . '-' ) ) ];
			$out[ $spec[0] . '-' . $spec[1] . '-' . $spec[2] ] = (int) $row['ID'];
		}
		return $out;
	}

	private static function insert_meta( array $variation_ids ): void {
		global $wpdb;
		foreach ( array_chunk( $variation_ids, self::CHUNK ) as $chunk ) {
			$values = array_map( static fn( $id ) => $wpdb->prepare( "(%d, 'attribute_pa_size', 's')", $id ), $chunk );
			$wpdb->query( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ', ', $values ) );
		}
	}

	/**
	 * The item rows: item_id, product_id, kind.
	 *
	 * @return array<int, array{0:int,1:int,2:string}>
	 */
	private static function item_rows( int $blocks, array $ids, array $var_ids ): array {
		$items = array();
		for ( $b = 0; $b < $blocks; $b++ ) {
			for ( $j = 0; $j < 10; $j++ ) {
				$i = $b * 10 + $j;
				if ( $j < 5 ) {
					$id      = $ids[ "s-$b-$j" ];
					$items[] = array( $id, $id, 'simple' );
					continue;
				}
				$parent  = 99 === $i % 100 ? $ids[ "g-$b-0" ] : $ids[ "v-$b-0" ];
				$items[] = array( $var_ids[ 'x-' . $b . '-' . ( $j - 5 ) ], $parent, 'variation' );
			}
		}
		return $items;
	}

	private static function insert_items( array $items ): void {
		global $wpdb;
		$rules = array();
		foreach ( Rules::all() as $rule ) {
			foreach ( $rule['kinds'] as $kind ) {
				$rules[ $kind ][ $rule['level'] ][] = $rule['rule'];
			}
		}
		$item_values = array();
		$prob_values = array();
		foreach ( $items as $i => $item ) {
			list( $item_id, $product_id, $kind ) = $item;
			$item_values[] = $wpdb->prepare( '(%d, %d, %s, 1, 1, %s)', $item_id, $product_id, $kind, self::CHECKED );
			foreach ( array( 'error', 'warning' ) as $level ) {
				$list          = $rules[ $kind ][ $level ];
				$prob_values[] = $wpdb->prepare( '(%d, %d, %s, %s, %s)', $item_id, $product_id, $list[ $i % count( $list ) ], $level, "Fixture detail for item {$i}" );
			}
		}
		foreach ( array_chunk( $item_values, self::CHUNK ) as $chunk ) {
			$wpdb->query( 'INSERT INTO ' . Lifecycle::items_table() . ' (item_id, product_id, kind, errors, warnings, checked) VALUES ' . implode( ', ', $chunk ) );
		}
		foreach ( array_chunk( $prob_values, self::CHUNK ) as $chunk ) {
			$wpdb->query( 'INSERT INTO ' . Lifecycle::problems_table() . ' (item_id, product_id, rule, level, detail) VALUES ' . implode( ', ', $chunk ) );
		}
	}
}
