<?php
/**
 * Which products are items, of which kind, and the ID queries a check run walks (SPEC §8 F1).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

use WC_Product;
use WC_Product_Grouped;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * Reads only. Writes nothing, throws nothing; a failed query gives an empty answer.
 */
final class Catalogue {

	/** Kind of an item for a product without variations. */
	public const SIMPLE = 'simple';

	/** Kind of an item for a variable product. */
	public const VARIABLE = 'variable';

	/** Kind of an item for one enabled variation. */
	public const VARIATION = 'variation';

	/**
	 * Whether this is a product in the sense of SPEC §8 Words: published, no password, not skipped.
	 * The filter runs last: it is the first code of ours that can throw in a product's turn.
	 *
	 * @param WC_Product|null $product The product, or null when it could not be loaded.
	 * @return bool
	 */
	public static function is_product( ?WC_Product $product ): bool {
		if ( null === $product || $product instanceof WC_Product_Variation ) {
			return false;
		}
		if ( 'publish' !== $product->get_status( 'edit' ) ) {
			return false;
		}
		if ( '' !== (string) get_post_field( 'post_password', $product->get_id() ) ) {
			return false;
		}
		return ! apply_filters( 'perffeed_skip_product', false, $product );
	}

	/**
	 * The kind of the product's own item.
	 *
	 * @param WC_Product $product The product.
	 * @return string|null Null for a grouped product, which gives no item.
	 */
	public static function kind( WC_Product $product ): ?string {
		if ( $product instanceof WC_Product_Variable ) {
			return self::VARIABLE;
		}
		if ( $product instanceof WC_Product_Grouped ) {
			return null;
		}
		return self::SIMPLE;
	}

	/**
	 * The items a product gives: its own first, then its enabled variations by ascending ID.
	 *
	 * @param WC_Product $product         The product.
	 * @param int        $after_variation When above 0, resume after this variation: no own item.
	 * @return array<int,array{item_id:int,product_id:int,kind:string}>
	 */
	public static function items( WC_Product $product, int $after_variation = 0 ): array {
		$kind = self::kind( $product );
		if ( null === $kind ) {
			return array();
		}
		$product_id = $product->get_id();
		$items      = array();
		if ( $after_variation <= 0 ) {
			$items[] = array(
				'item_id'    => $product_id,
				'product_id' => $product_id,
				'kind'       => $kind,
			);
		}
		if ( self::VARIABLE === $kind ) {
			foreach ( self::variation_ids( $product_id, max( 0, $after_variation ) ) as $id ) {
				$items[] = array(
					'item_id'    => $id,
					'product_id' => $product_id,
					'kind'       => self::VARIATION,
				);
			}
		}
		return $items;
	}

	/**
	 * Enabled variations of a product, ascending ID, from one query.
	 *
	 * @param int $product_id The parent.
	 * @param int $after      Only IDs above this.
	 * @param int $limit      At most this many; 0 for all.
	 * @return int[]
	 */
	public static function variation_ids( int $product_id, int $after = 0, int $limit = 0 ): array {
		global $wpdb;
		if ( $limit > 0 ) {
			return self::ids( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_type = 'product_variation' AND post_status = 'publish' AND post_parent = %d AND ID > %d ORDER BY ID ASC LIMIT %d", $wpdb->posts, $product_id, $after, $limit ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return self::ids( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_type = 'product_variation' AND post_status = 'publish' AND post_parent = %d AND ID > %d ORDER BY ID ASC", $wpdb->posts, $product_id, $after ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * How many products there are and the highest ID, from one query.
	 *
	 * @return array{total:int,max_id:int}
	 */
	public static function totals(): array {
		global $wpdb;
		$row = $wpdb->get_row( "SELECT COUNT(*) AS total, MAX(ID) AS max_id FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND post_password = ''", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( ! is_array( $row ) ) {
			return array(
				'total'  => 0,
				'max_id' => 0,
			);
		}
		return array(
			'total'  => (int) $row['total'],
			'max_id' => (int) $row['max_id'],
		);
	}

	/**
	 * The next product IDs below one, highest first. The skip filter is not applied here.
	 *
	 * @param int $below Only IDs below this.
	 * @param int $limit At most this many.
	 * @return int[]
	 */
	public static function next_ids( int $below, int $limit = 50 ): array {
		global $wpdb;
		if ( $limit < 1 ) {
			return array();
		}
		return self::ids( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_type = 'product' AND post_status = 'publish' AND post_password = '' AND ID < %d ORDER BY ID DESC LIMIT %d", $wpdb->posts, $below, $limit ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Turns a query's column into integers.
	 *
	 * @param mixed $column What get_col() returned.
	 * @return int[]
	 */
	private static function ids( $column ): array {
		return is_array( $column ) ? array_map( 'intval', $column ) : array();
	}
}
