<?php
/**
 * Recheck's delete hooks: rows go when a product or variation leaves publish (SPEC §9, F1).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Recheck;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Covers SPEC §9 Recheck (its delete hooks) and F1. The by-hand check and its link are in RecheckProductTest.
 */
class RecheckTest extends WP_UnitTestCase {

	/**
	 * Queries on our tables since track().
	 *
	 * @var string[]
	 */
	private $queries = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::install();
		set_current_screen( 'edit-product' );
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
	}

	public function tear_down(): void {
		remove_action( 'transition_post_status', array( Recheck::class, 'on_transition' ), 10 );
		remove_action( 'before_delete_post', array( Recheck::class, 'on_delete' ), 10 );
		remove_action( 'shutdown', array( Recheck::class, 'flush' ) );
		set_current_screen( 'front' );
		remove_all_filters( 'query' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::items_table() . ', ' . Lifecycle::problems_table() ); // phpcs:ignore WordPress.DB
		delete_option( 'perffeed_db_version' );
		$posts = get_posts(
			array(
				'post_type'   => array( 'product', 'product_variation' ),
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		); // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( $posts as $id ) {
			wp_delete_post( $id, true );
		}
	}

	private function track(): void {
		$this->queries = array();
	}

	private function problems( array $levels ): array {
		$out = array();
		foreach ( $levels as $i => $level ) {
			$out[] = array(
				'rule'   => 'rule_' . $i,
				'level'  => $level,
				'detail' => 'd',
			);
		}
		return $out;
	}

	/**
	 * Rows of our two tables that name this ID as an item or as a product.
	 *
	 * @param int $id Item or product ID.
	 */
	private function rows_of( int $id ): int {
		global $wpdb;
		$seen  = $this->queries; // The reads below are the test's own, not the request's.
		$count = 0;
		foreach ( array( Lifecycle::items_table(), Lifecycle::problems_table() ) as $table ) {
			$count += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE item_id = %d OR product_id = %d", $id, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Our table names.
		}
		$this->queries = $seen;
		return $count;
	}

	private function simple(): int {
		$p = new WC_Product_Simple();
		$p->set_name( 'Simple ' . wp_generate_password( 6, false ) );
		$p->set_regular_price( '10' );
		$p->set_status( 'publish' );
		return $p->save();
	}

	/**
	 * A published variable product with enabled variations.
	 *
	 * @param int $enabled Enabled variations.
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

	/**
	 * Finish the request: the callback that deletes the collected rows. Called directly, because
	 * do_action( 'shutdown' ) would also run core's output-buffer flush, which PHPUnit's buffers trip.
	 */
	private function end_request(): void {
		Recheck::flush();
	}

	/**
	 * Set a post's status, as the editor does.
	 *
	 * @param int    $id     Post ID.
	 * @param string $status New status.
	 */
	private function set_status( int $id, string $status ): void {
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => $status,
			)
		);
	}

	/**
	 * Write a checked item with one error, as a run would.
	 *
	 * @param int    $item_id    Item ID.
	 * @param int    $product_id Its product.
	 * @param string $kind       simple, variable or variation.
	 */
	private function check( int $item_id, int $product_id, string $kind ): void {
		Items::write( $item_id, $product_id, $kind, $this->problems( array( 'error' ) ), '2026-01-01 00:00:00' );
	}

	public function test_trashing_a_simple_product_removes_its_rows_in_two_queries() {
		$pid = $this->simple();
		$this->check( $pid, $pid, 'simple' );
		$this->track();
		wp_trash_post( $pid );
		$this->end_request();
		$this->assertSame( 0, $this->rows_of( $pid ) );
		$this->assertCount( 2, $this->queries );
	}

	public function test_trashing_a_variable_product_with_450_variations_takes_two_queries() {
		list( $pid, $vids ) = $this->variable( 450 );
		$this->check( $pid, $pid, 'variable' );
		foreach ( $vids as $vid ) {
			$this->check( $vid, $pid, 'variation' );
		}
		$this->track();
		wp_trash_post( $pid );
		$this->end_request();
		$this->assertSame( 0, $this->rows_of( $pid ) );
		$this->assertCount( 2, $this->queries );
	}

	public function test_a_product_set_to_draft_loses_its_rows() {
		$pid = $this->simple();
		$this->check( $pid, $pid, 'simple' );
		$this->track();
		$this->set_status( $pid, 'draft' );
		$this->end_request();
		$this->assertSame( 0, $this->rows_of( $pid ) );
		$this->assertCount( 2, $this->queries );
	}

	public function test_a_variation_set_to_private_loses_only_its_own_rows() {
		list( $pid, $vids ) = $this->variable( 2 );
		$this->check( $pid, $pid, 'variable' );
		$this->check( $vids[0], $pid, 'variation' );
		$this->check( $vids[1], $pid, 'variation' );
		$this->set_status( $vids[0], 'private' );
		$this->end_request();
		$this->assertSame( 0, $this->rows_of( $vids[0] ) );
		$this->assertGreaterThan( 0, $this->rows_of( $vids[1] ) );
		$this->assertGreaterThan( 0, $this->rows_of( $pid ) );
	}

	public function test_a_permanent_delete_of_a_published_product_removes_its_rows() {
		$pid = $this->simple();
		$this->check( $pid, $pid, 'simple' );
		$this->track();
		wp_delete_post( $pid, true );
		$this->end_request();
		$this->assertSame( 0, $this->rows_of( $pid ) );
		$this->assertCount( 2, $this->queries );
	}

	public function test_a_publish_update_removes_nothing_and_runs_no_query() {
		$pid = $this->simple();
		$this->check( $pid, $pid, 'simple' );
		$before = $this->rows_of( $pid );
		$this->track();
		wp_update_post(
			array(
				'ID'         => $pid,
				'post_title' => 'Renamed',
			)
		);
		$this->end_request();
		$this->assertSame( $before, $this->rows_of( $pid ) );
		$this->assertCount( 0, $this->queries );
	}

	public function test_without_the_tables_trashing_runs_no_query_of_ours() {
		$pid = $this->simple();
		delete_option( 'perffeed_db_version' );
		$this->track();
		wp_trash_post( $pid );
		$this->end_request();
		$this->assertCount( 0, $this->queries );
	}

	public function test_the_hooks_apply_only_in_admin_or_cli() {
		$this->assertTrue( Recheck::applies() );
		set_current_screen( 'front' );
		$this->assertFalse( is_admin() );
		$this->assertFalse( Recheck::applies() );
	}
}
