<?php
/**
 * Items: writes, deletes, the sweep, the cap and the counts.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers SPEC §9 Items and F1, F5.
 */
class ItemsTest extends WP_UnitTestCase {

	/**
	 * Queries seen since track().
	 *
	 * @var string[]
	 */
	private $queries = array();

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::install();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		remove_all_filters( 'perffeed_max_items' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::items_table() . ', ' . Lifecycle::problems_table() ); // phpcs:ignore WordPress.DB
		delete_option( 'perffeed_db_version' );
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

	private function p( string $rule, string $level ): array {
		return array(
			'rule'   => $rule,
			'level'  => $level,
			'detail' => '',
		);
	}

	private function track(): void {
		// On a network the perffeed_cleaned site option costs one query once per request (SPEC §11); read it first.
		Lifecycle::cleaned();
		$this->queries = array();
		add_filter(
			'query',
			function ( $sql ) {
				$this->queries[] = $sql;
				return $sql;
			}
		);
	}

	private function rows( string $table, string $where = '1=1' ): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" ); // phpcs:ignore WordPress.DB
	}

	private function bulk( int $n, int $product, string $checked, int $start ): void {
		global $wpdb;
		$items = array();
		$probs = array();
		for ( $i = $start; $i < $start + $n; $i++ ) {
			$items[] = $wpdb->prepare( '(%d, %d, %s, 1, 0, %s)', $i, $product, 'variation', $checked );
			$probs[] = $wpdb->prepare( "(%d, %d, 'r', 'error', '')", $i, $product );
		}
		$wpdb->query( 'INSERT INTO ' . Lifecycle::items_table() . ' (item_id, product_id, kind, errors, warnings, checked) VALUES ' . implode( ',', $items ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'INSERT INTO ' . Lifecycle::problems_table() . ' (item_id, product_id, rule, level, detail) VALUES ' . implode( ',', $probs ) ); // phpcs:ignore WordPress.DB
	}

	public function test_write_stores_row_problems_and_fires_action() {
		$fired = array();
		add_action(
			'perffeed_item_checked',
			function ( $id, $problems ) use ( &$fired ) {
				$fired[] = array( $id, $problems );
			},
			10,
			2
		);
		$problems = $this->problems( array( 'error', 'error', 'warning' ) );
		$this->track();
		$this->assertTrue( Items::write( 10, 10, 'simple', $problems, '2026-01-01 00:00:00' ) );
		$this->assertLessThanOrEqual( 3, count( $this->queries ) );
		$this->assertCount( 1, $fired );
		$this->assertSame( array( 10, $problems ), $fired[0] );

		global $wpdb;
		$row = $wpdb->get_row( 'SELECT * FROM ' . Lifecycle::items_table() . ' WHERE item_id = 10', ARRAY_A ); // phpcs:ignore WordPress.DB
		$this->assertSame( '2', $row['errors'] );
		$this->assertSame( '1', $row['warnings'] );
		$this->assertSame( '2026-01-01 00:00:00', $row['checked'] );
		$this->assertSame( 3, $this->rows( Lifecycle::problems_table() ) );

		Items::write( 10, 10, 'simple', $this->problems( array( 'error' ) ), '2026-01-02 00:00:00' );
		$this->assertSame( 1, $this->rows( Lifecycle::problems_table() ) );
		$this->assertSame( 1, $this->rows( Lifecycle::items_table() ) );
	}

	public function test_delete_products_takes_two_queries() {
		$this->bulk( 450, 5, '2026-01-01 00:00:00', 1000 );
		$this->bulk( 3, 6, '2026-01-01 00:00:00', 5000 );
		$this->track();
		$this->assertTrue( Items::delete_products( array( 5 ) ) );
		$this->assertCount( 2, $this->queries );
		$this->assertSame( 3, $this->rows( Lifecycle::items_table() ) );
		$this->assertSame( 3, $this->rows( Lifecycle::problems_table() ) );
	}

	public function test_delete_rows_takes_two_queries_for_products_and_items() {
		Items::write( 5, 5, 'simple', $this->problems( array( 'error' ) ), '2026-01-01 00:00:00' );
		Items::write( 61, 6, 'variation', $this->problems( array( 'error', 'warning' ) ), '2026-01-01 00:00:00' );
		Items::write( 62, 6, 'variation', $this->problems( array( 'error' ) ), '2026-01-01 00:00:00' );
		Items::write( 7, 7, 'simple', $this->problems( array( 'error' ) ), '2026-01-01 00:00:00' );
		$this->track();
		$this->assertTrue( Items::delete_rows( array( 5 ), array( 61 ) ) );
		$this->assertCount( 2, $this->queries );
		global $wpdb;
		$this->assertSame( array( '7', '62' ), $wpdb->get_col( 'SELECT item_id FROM ' . Lifecycle::items_table() . ' ORDER BY item_id' ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 2, $this->rows( Lifecycle::problems_table() ) );
	}

	public function test_delete_rows_with_only_products_omits_the_item_condition() {
		Items::write( 5, 5, 'simple', array(), '2026-01-01 00:00:00' );
		Items::write( 61, 5, 'variation', array(), '2026-01-01 00:00:00' );
		$this->track();
		$this->assertTrue( Items::delete_rows( array( 5 ), array() ) );
		$this->assertCount( 2, $this->queries );
		$this->assertSame( 0, $this->rows( Lifecycle::items_table() ) );
	}

	public function test_delete_rows_does_nothing_without_ids_or_tables() {
		Items::write( 5, 5, 'simple', array(), '2026-01-01 00:00:00' );
		$this->track();
		$this->assertTrue( Items::delete_rows( array(), array() ) );
		$this->assertCount( 0, $this->queries );
		delete_option( 'perffeed_db_version' );
		$this->track();
		$this->assertTrue( Items::delete_rows( array( 5 ), array() ) );
		$this->assertCount( 0, $this->queries );
	}

	public function test_delete_variations_except_keeps_own_row_and_kept_variation() {
		Items::write( 7, 7, 'variable', array(), '2026-01-01 00:00:00' );
		Items::write( 71, 7, 'variation', $this->problems( array( 'error' ) ), '2026-01-01 00:00:00' );
		Items::write( 72, 7, 'variation', $this->problems( array( 'error' ) ), '2026-01-01 00:00:00' );
		$this->assertTrue( Items::delete_variations_except( 7, array( 71 ) ) );
		global $wpdb;
		$this->assertSame( array( '7', '71' ), $wpdb->get_col( 'SELECT item_id FROM ' . Lifecycle::items_table() . ' ORDER BY item_id' ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 1, $this->rows( Lifecycle::problems_table() ) );
		Items::delete_variations_except( 7, array() );
		$this->assertSame( 1, $this->rows( Lifecycle::items_table() ) );
		$this->assertSame( 0, $this->rows( Lifecycle::problems_table() ) );
	}

	public function test_sweep_chunk() {
		$this->bulk( 2500, 1, '2026-01-01 00:00:00', 1 );
		$this->bulk( 10, 2, '2026-06-01 00:00:00', 10000 );
		foreach ( array( 1000, 1000, 500, 0 ) as $expected ) {
			$this->track();
			$this->assertSame( $expected, Items::sweep_chunk( '2026-03-01 00:00:00' ) );
			$this->assertCount( $expected ? 3 : 1, $this->queries );
			remove_all_filters( 'query' );
		}
		$this->assertSame( 10, $this->rows( Lifecycle::items_table() ) );
		$this->assertSame( 10, $this->rows( Lifecycle::problems_table() ) );
	}

	public function test_cap_and_count() {
		$this->assertSame( 50000, Items::cap() );
		add_filter( 'perffeed_max_items', fn() => 5 );
		$this->assertSame( 5, Items::cap() );
		$this->track();
		Items::count();
		$this->assertCount( 1, $this->queries );
	}

	public function test_counts() {
		Items::write( 1, 1, 'simple', array( $this->p( 'a', 'error' ), $this->p( 'b', 'warning' ) ), '2026-01-01 00:00:00' );
		Items::write( 2, 2, 'simple', array( $this->p( 'a', 'error' ) ), '2026-01-01 00:00:00' );
		Items::write( 3, 3, 'variable', array(), '2026-01-01 00:00:00' );
		Items::write( 31, 3, 'variation', array( $this->p( 'a', 'error' ) ), '2026-01-01 00:00:00' );
		Items::write( 4, 4, 'simple', array( $this->p( 'b', 'warning' ) ), '2026-01-01 00:00:00' );
		Items::write( 5, 5, 'simple', array( $this->p( 'b', 'warning' ) ), '2026-01-01 00:00:00' );
		$this->assertSame(
			array(
				'errors'   => 3,
				'warnings' => 3,
			),
			Items::product_counts()
		);
		$this->assertSame(
			array(
				'a' => 3,
				'b' => 3,
			),
			Items::rule_counts()
		);
		$this->assertSame( 4, Items::kind_counts()['simple'] );
		$this->assertTrue( Items::has_own_row( 3 ) );
		$this->assertFalse( Items::has_own_row( 31 ) );
	}

	public function test_failed_insert_returns_false_silently() {
		add_filter(
			'query',
			function ( $sql ) {
				return str_starts_with( $sql, 'INSERT INTO ' . Lifecycle::problems_table() ) ? 'INSERT INTO nonexistent_perffeed_table VALUES (1)' : $sql;
			}
		);
		ob_start();
		$result = Items::write( 1, 1, 'simple', $this->problems( array( 'error' ) ), '2026-01-01 00:00:00' );
		$this->assertSame( '', ob_get_clean() );
		$this->assertFalse( $result );
	}

	public function test_missing_tables_do_nothing() {
		delete_option( 'perffeed_db_version' );
		$this->track();
		$this->assertTrue( Items::write( 1, 1, 'simple', $this->problems( array( 'error' ) ), '2026-01-01 00:00:00' ) );
		$this->assertSame( array(), $this->queries );
	}

	public function test_box_joins_problems_and_unchecked_counts_variations() {
		Items::write( 5, 5, 'variable', array(), '2026-01-01 00:00:00' );
		Items::write( 6, 5, 'variation', $this->problems( array( 'error' ) ), '2026-01-01 00:00:00' );
		$rows = Items::box( 5 );
		$this->assertCount( 2, $rows );
		$this->assertNull( $rows[0]['rule'] );
		$this->assertSame( 'variation', $rows[1]['kind'] );
		$this->assertSame( 0, Items::unchecked_variations( 5 ) );
	}

	public function test_problem_rows_is_one_ordered_query_with_filters() {
		Items::write( 9, 9, 'simple', array( $this->problems( array( 'warning' ) )[0] ), '2026-01-01 00:00:00' );
		Items::write( 4, 3, 'variation', array( $this->problems( array( 'error' ) )[0] ), '2026-01-01 00:00:00' );
		Items::write( 2, 3, 'variation', array( $this->problems( array( 'error' ) )[0] ), '2026-01-01 00:00:00' );
		$this->track();
		$rows = Items::problem_rows( '', '', 0 );
		$this->assertCount( 1, $this->queries );
		$this->assertSame( array( 2, 4, 9 ), array_map( 'intval', wp_list_pluck( $rows, 'item_id' ) ) );
		$this->assertSame( array( 'product_id', 'item_id', 'kind', 'name', 'rule', 'level', 'detail', 'checked' ), array_keys( $rows[0] ) );
		$this->assertSame( '', $rows[0]['name'] );
		$this->assertCount( 1, Items::problem_rows( 'warning', '', 0 ) );
		$this->assertCount( 2, Items::problem_rows( '', '', 3 ) );
	}

	public function test_search_combines_with_view_and_rule() {
		$e = array( $this->p( 'gtin-invalid', 'error' ) );
		$w = array( $this->p( 'other', 'warning' ) );
		Items::write( 10, 10, 'simple', $e, '2026-01-01 00:00:00' );
		Items::write( 11, 11, 'simple', $w, '2026-01-01 00:00:00' );
		Items::write( 12, 11, 'variation', $e, '2026-01-01 00:00:00' );
		Items::write( 13, 13, 'simple', $e, '2026-01-01 00:00:00' );
		$s = $this->s( array( 11 ), 0 );
		$this->assertSame( 4, Items::page_total( 'all', '', 0 ) );
		$this->assertSame( 2, Items::page_total( 'all', '', 0, $s ) );
		$this->assertSame( 1, Items::page_total( 'all', 'gtin-invalid', 0, $s ) );
		$this->assertSame( array( 12 ), array_map( 'intval', wp_list_pluck( Items::page( 'all', 'gtin-invalid', 0, 1, 50, $s ), 'item_id' ) ) );
		$this->assertCount( 2, Items::problem_rows( '', '', 0, $s ) );
		$this->assertCount( 4, Items::problem_rows( '', '', 0 ) );
		$none = $this->s( array(), 0 );
		$this->assertSame( 0, Items::page_total( 'all', '', 0, $none ) );
		$id = $this->s( array(), 13 );
		$this->assertSame( 1, Items::page_total( 'all', '', 0, $id ) );
	}

	private function s( array $ids, int $item ): array {
		return compact( 'ids', 'item' );
	}
}
