<?php
/**
 * Recheck on save: the product save, a variation save and Quick Edit (SPEC §8 F4).
 *
 * @package Performant\ProductFeedDiagnostics
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The tests fire WooCommerce's own actions.

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Recheck;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Fires WooCommerce's own actions with real products.
 */
class RecheckSaveTest extends WP_UnitTestCase {

	/**
	 * Queries on our tables since the last reset.
	 *
	 * @var string[]
	 */
	private $queries = array();

	/**
	 * Whether an HTTP request was attempted.
	 *
	 * @var bool
	 */
	private $http = false;

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::install();
		$this->wipe();
		Recheck::register();
		add_filter(
			'query',
			function ( $sql ) {
				if ( str_contains( $sql, Lifecycle::items_table() ) || str_contains( $sql, Lifecycle::problems_table() ) ) {
					$this->queries[] = $sql;
				}
				return $sql;
			}
		);
		add_filter(
			'pre_http_request',
			function () {
				$this->http = true;
				return new \WP_Error( 'no', 'no' );
			}
		);
	}

	public function tear_down(): void {
		remove_action( 'woocommerce_process_product_meta', array( Recheck::class, 'on_product_saved' ), 100 );
		remove_action( 'woocommerce_save_product_variation', array( Recheck::class, 'on_variation_saved' ), 100 );
		remove_action( 'woocommerce_product_quick_edit_save', array( Recheck::class, 'on_quick_edit' ), 10 );
		remove_action( 'transition_post_status', array( Recheck::class, 'on_transition' ), 10 );
		remove_action( 'before_delete_post', array( Recheck::class, 'on_delete' ), 10 );
		remove_all_filters( 'query' );
		remove_all_filters( 'pre_http_request' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::items_table() ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'DELETE FROM ' . Lifecycle::problems_table() ); // phpcs:ignore WordPress.DB
	}

	private function simple( string $price = '' ): int {
		$p = new WC_Product_Simple();
		$p->set_name( 'Simple ' . wp_generate_password( 6, false ) );
		if ( '' !== $price ) {
			$p->set_regular_price( $price );
		}
		$p->set_status( 'publish' );
		return $p->save();
	}

	/**
	 * A published variable product with enabled variations.
	 *
	 * @param int $enabled How many.
	 * @return array{int, int[]}
	 */
	private function variable( int $enabled ): array {
		$p = new WC_Product_Variable();
		$p->set_name( 'Variable ' . wp_generate_password( 6, false ) );
		$p->set_status( 'publish' );
		$pid = $p->save();
		$ids = array();
		for ( $i = 0; $i < $enabled; $i++ ) {
			$v = new WC_Product_Variation();
			$v->set_parent_id( $pid );
			$v->set_regular_price( '5' );
			$v->set_status( 'publish' );
			$ids[] = $v->save();
		}
		return array( $pid, $ids );
	}

	private function has_row( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . Lifecycle::items_table() . ' WHERE item_id = %d', $id ) ); // phpcs:ignore WordPress.DB
	}

	private function rules( int $id ): array {
		$all = Items::problems_of( array( $id ) );
		return isset( $all[ $id ] ) ? wp_list_pluck( $all[ $id ], 'rule' ) : array();
	}

	private function checked_at( int $id ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT checked FROM ' . Lifecycle::items_table() . ' WHERE item_id = %d', $id ) ); // phpcs:ignore WordPress.DB
	}

	public function test_price_entered_and_saved_clears_the_problem(): void {
		$pid = $this->simple();
		Recheck::product( $pid );
		$this->assertContains( 'price-missing', $this->rules( $pid ) );

		$p = wc_get_product( $pid );
		$p->set_regular_price( '12' );
		$p->save();
		$this->queries = array();
		do_action( 'woocommerce_process_product_meta', $pid, get_post( $pid ) );

		$this->assertNotContains( 'price-missing', $this->rules( $pid ) );
		$this->assertLessThanOrEqual( 10, count( $this->queries ) );
		$this->assertFalse( $this->http );
		$this->assertFalse( wp_next_scheduled( 'perffeed_check_batch' ) );
	}

	public function test_variation_save_changes_only_that_row(): void {
		list( $pid, $ids ) = $this->variable( 2 );
		Recheck::product( $pid );
		global $wpdb;
		$wpdb->update( Lifecycle::items_table(), array( 'checked' => '2020-01-01 00:00:00' ), array( 'item_id' => $ids[1] ) ); // phpcs:ignore WordPress.DB

		$v = wc_get_product( $ids[0] );
		$v->set_global_unique_id( '4006381333932' );
		$v->save();
		$this->queries = array();
		do_action( 'woocommerce_save_product_variation', $ids[0], 0 );

		$this->assertContains( 'gtin-invalid', $this->rules( $ids[0] ) );
		$this->assertSame( '2020-01-01 00:00:00', $this->checked_at( $ids[1] ) );
		$this->assertLessThanOrEqual( 6, count( $this->queries ) );
		$this->assertFalse( $this->http );
	}

	public function test_never_checked_product_variation_save_writes_nothing_then_product_save_writes_variable_row(): void {
		list( $pid, $ids ) = $this->variable( 2 );
		do_action( 'woocommerce_save_product_variation', $ids[0], 0 );
		$this->assertSame( 0, Items::count() );

		do_action( 'woocommerce_process_product_meta', $pid, get_post( $pid ) );
		$this->assertSame( 1, Items::count() );
		$this->assertTrue( $this->has_row( $pid ) );
	}

	public function test_variable_changed_to_simple_leaves_one_row(): void {
		list( $pid ) = $this->variable( 3 );
		Recheck::product( $pid );
		$this->assertSame( 4, Items::count() );

		( new WC_Product_Simple( $pid ) )->save();
		clean_post_cache( $pid );
		do_action( 'woocommerce_process_product_meta', $pid, get_post( $pid ) );

		$this->assertSame( 1, Items::count() );
		$this->assertTrue( $this->has_row( $pid ) );
	}

	public function test_draft_product_loses_its_row(): void {
		$pid = $this->simple( '5' );
		Recheck::product( $pid );
		wp_update_post(
			array(
				'ID'          => $pid,
				'post_status' => 'draft',
			)
		);
		do_action( 'woocommerce_process_product_meta', $pid, get_post( $pid ) );
		$this->assertFalse( $this->has_row( $pid ) );
	}

	public function test_disabled_variation_loses_its_row(): void {
		list( $pid, $ids ) = $this->variable( 2 );
		Recheck::product( $pid );
		wp_update_post(
			array(
				'ID'          => $ids[0],
				'post_status' => 'private',
			)
		);
		do_action( 'woocommerce_save_product_variation', $ids[0], 0 );
		$this->assertFalse( $this->has_row( $ids[0] ) );
		$this->assertTrue( $this->has_row( $ids[1] ) );
	}

	public function test_quick_edit_rechecks_the_own_item(): void {
		$pid = $this->simple();
		Recheck::product( $pid );
		$p = wc_get_product( $pid );
		$p->set_regular_price( '9' );
		$p->save();
		do_action( 'woocommerce_product_quick_edit_save', wc_get_product( $pid ) );
		$this->assertNotContains( 'price-missing', $this->rules( $pid ) );
	}

	public function test_without_the_schema_version_no_query_of_ours(): void {
		$pid = $this->simple();
		$var = $this->variable( 1 );
		$ids = $var[1];
		delete_option( 'perffeed_db_version' );
		$this->queries = array();
		do_action( 'woocommerce_process_product_meta', $pid, get_post( $pid ) );
		do_action( 'woocommerce_save_product_variation', $ids[0], 0 );
		do_action( 'woocommerce_product_quick_edit_save', wc_get_product( $pid ) );
		$this->assertSame( array(), $this->queries );
	}

	public function test_an_order_changes_nothing(): void {
		$pid = $this->simple( '5' );
		Recheck::product( $pid );
		$before = $this->checked_at( $pid );
		$count  = Items::count();
		$order  = wc_create_order();
		$order->add_product( wc_get_product( $pid ), 1 );
		$order->calculate_totals();
		$order->payment_complete();
		$this->assertSame( $count, Items::count() );
		$this->assertSame( $before, $this->checked_at( $pid ) );
	}
}
