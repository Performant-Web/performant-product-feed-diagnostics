<?php
/**
 * Which products are items (SPEC §8 F1).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Catalogue;
use WC_Product;
use WC_Product_External;
use WC_Product_Grouped;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Covers Catalogue.
 */
class CatalogueTest extends WP_UnitTestCase {

	/**
	 * Saves a simple product.
	 *
	 * @param string $status Post status.
	 * @return WC_Product_Simple
	 */
	private function simple( string $status = 'publish' ): WC_Product_Simple {
		$p = new WC_Product_Simple();
		$p->set_name( 'P' );
		$p->set_status( $status );
		$p->save();
		return $p;
	}

	/**
	 * Saves a variable product with variations of the given statuses.
	 *
	 * @param string[] $statuses One per variation.
	 * @return array{0:WC_Product_Variable,1:int[]}
	 */
	private function variable( array $statuses ): array {
		$p = new WC_Product_Variable();
		$p->set_name( 'V' );
		$p->set_status( 'publish' );
		$p->save();
		$ids = array();
		foreach ( $statuses as $i => $status ) {
			$v = new WC_Product_Variation();
			$v->set_parent_id( $p->get_id() );
			$v->set_status( $status );
			$v->set_menu_order( 10 - $i );
			$v->save();
			$ids[] = $v->get_id();
		}
		return array( wc_get_product( $p->get_id() ), $ids );
	}

	/**
	 * Every item of every product that passes is_product().
	 *
	 * @return array
	 */
	private function all_items(): array {
		$items = array();
		foreach ( get_posts(
			array(
				'post_type'   => 'product',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		) as $id ) {
			$product = wc_get_product( $id );
			if ( Catalogue::is_product( $product ) ) {
				$items = array_merge( $items, Catalogue::items( $product ) );
			}
		}
		return $items;
	}

	/**
	 * The mixed catalogue of the issue.
	 */
	public function test_mixed_catalogue(): void {
		for ( $i = 0; $i < 6; $i++ ) {
			$this->simple();
		}
		$this->variable( array( 'publish', 'publish', 'publish', 'private' ) );
		$g = new WC_Product_Grouped();
		$g->set_name( 'G' );
		$g->set_status( 'publish' );
		$g->save();
		$this->simple( 'draft' );
		$locked = $this->simple();
		wp_update_post(
			array(
				'ID'            => $locked->get_id(),
				'post_password' => 'secret',
			)
		);

		$this->assertSame( 8, Catalogue::totals()['total'] );
		$items = $this->all_items();
		$this->assertCount( 10, $items );
		$kinds = array_count_values( array_column( $items, 'kind' ) );
		$this->assertSame( 6, $kinds['simple'] );
		$this->assertSame( 1, $kinds['variable'] );
		$this->assertSame( 3, $kinds['variation'] );
		foreach ( $items as $item ) {
			if ( 'variation' === $item['kind'] ) {
				$this->assertSame( (int) get_post( $item['item_id'] )->post_parent, $item['product_id'] );
			}
		}
	}

	/**
	 * Own item first, variations by ID whatever the menu order.
	 */
	public function test_variable_order_and_resume(): void {
		list( $p, $ids ) = $this->variable( array( 'publish', 'publish', 'publish' ) );
		$items           = Catalogue::items( $p );
		$this->assertSame( 'variable', $items[0]['kind'] );
		$this->assertSame( $ids, array_column( array_slice( $items, 1 ), 'item_id' ) );

		$rest = Catalogue::items( $p, $ids[1] );
		$this->assertSame( array( $ids[2] ), array_column( $rest, 'item_id' ) );
		$this->assertSame( array_slice( $ids, 0, 2 ), Catalogue::variation_ids( $p->get_id(), 0, 2 ) );
	}

	/**
	 * Edge kinds.
	 */
	public function test_kinds(): void {
		list( $none ) = $this->variable( array( 'private' ) );
		$items        = Catalogue::items( $none );
		$this->assertCount( 1, $items );
		$this->assertSame( 'variable', $items[0]['kind'] );

		$ext = new WC_Product_External();
		$ext->set_name( 'E' );
		$ext->save();
		$this->assertSame( 'simple', Catalogue::kind( $ext ) );

		add_filter(
			'woocommerce_product_class',
			static function ( $classname, $type ) {
				return 'perffeed_test' === $type ? PerffeedTestVariable::class : $classname;
			},
			10,
			2
		);
		// Load it the way a store does, so the filter above decides the class.
		$id = $this->simple()->get_id();
		wp_set_object_terms( $id, 'perffeed_test', 'product_type' );
		// The save above cached the type as simple; bump the cache so the new term is read.
		\WC_Cache_Helper::invalidate_cache_group( 'product_' . $id );
		$custom = wc_get_product( $id );
		$this->assertInstanceOf( PerffeedTestVariable::class, $custom );
		$this->assertSame( 'variable', Catalogue::kind( $custom ) );
	}

	/**
	 * Paging and the skip filter.
	 */
	public function test_next_ids_and_skip(): void {
		$ids = array();
		for ( $i = 0; $i < 60; $i++ ) {
			$ids[] = $this->simple()->get_id();
		}
		$max = Catalogue::totals()['max_id'];
		$this->assertSame( max( $ids ), $max );
		$page = Catalogue::next_ids( $max + 1, 50 );
		$this->assertSame( array_slice( array_reverse( $ids ), 0, 50 ), $page );

		$skip = $ids[3];
		add_filter(
			'perffeed_skip_product',
			static function ( $s, $product ) use ( $skip ) {
				return $product->get_id() === $skip ? true : $s;
			},
			10,
			2
		);
		$this->assertFalse( Catalogue::is_product( wc_get_product( $skip ) ) );
		$this->assertTrue( Catalogue::is_product( wc_get_product( $ids[4] ) ) );
		$this->assertFalse( Catalogue::is_product( null ) );
	}

	/**
	 * One query each.
	 */
	public function test_one_query_each(): void {
		global $wpdb;
		$this->simple();
		$before = $wpdb->num_queries;
		Catalogue::totals();
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$before = $wpdb->num_queries;
		Catalogue::next_ids( PHP_INT_MAX, 50 );
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
/**
 * A product type from another plugin that extends the variable product.
 */
class PerffeedTestVariable extends WC_Product_Variable {
}
