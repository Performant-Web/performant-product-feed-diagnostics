<?php
/**
 * The wp performant-feed commands (SPEC §8 F6).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Cli;
use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Recheck;
use WP_CLI;
use WP_CLI_Exit;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/feed-lab/FeedLab.php';

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- test-only counts and short option arrays.

/**
 * Cli on the feed lab.
 */
class CliTest extends WP_UnitTestCase {

	/**
	 * What FeedLab::build() returned.
	 *
	 * @var array
	 */
	private $lab = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::install();
		$this->wipe();
		WP_CLI::reset();
		$this->lab = FeedLab::build();
	}

	public function tear_down(): void {
		remove_all_filters( 'perffeed_max_items' );
		FeedLab::reset();
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::items_table() );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::problems_table() );
	}

	private function check_lab(): void {
		foreach ( $this->lab as $case ) {
			Recheck::product( $case['product'] );
		}
	}

	private function rows_total(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::items_table() ) + (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::problems_table() );
	}

	/**
	 * Run a command and return its exit code.
	 *
	 * @param string $method list_ or check.
	 * @param array  $assoc  Options.
	 */
	private function run_cli( string $method, array $assoc ): int {
		WP_CLI::reset();
		try {
			( new Cli() )->$method( array(), $assoc );
		} catch ( WP_CLI_Exit $e ) {
			return $e->getCode();
		}
		return 0;
	}

	public function test_list_errors_as_csv(): void {
		$this->check_lab();
		global $wpdb;
		$expected = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::problems_table() . " WHERE level = 'error'" );
		$this->assertGreaterThan( 0, $expected );
		$this->assertSame( 0, $this->run_cli( 'list_', array( 'level' => 'error', 'format' => 'csv' ) ) );
		$header = str_getcsv( WP_CLI::$lines[0], ',', '"', '' );
		$this->assertSame( Cli::COLUMNS, $header );
		$this->assertCount( $expected, array_slice( WP_CLI::$lines, 1 ) );
		foreach ( array_slice( WP_CLI::$lines, 1 ) as $line ) {
			$row = str_getcsv( $line, ',', '"', '' );
			$this->assertCount( 8, $row );
			$this->assertSame( 'error', $row[5] );
		}
	}

	public function test_list_one_rule_as_json_and_bad_arguments_exit_2(): void {
		$this->check_lab();
		$this->assertSame( 0, $this->run_cli( 'list_', array( 'rule' => 'gtin-invalid', 'format' => 'json' ) ) );
		$rows = json_decode( WP_CLI::$lines[0], true );
		$this->assertNotEmpty( $rows );
		$this->assertSame( array( 'gtin-invalid' ), array_unique( wp_list_pluck( $rows, 'rule' ) ) );
		$this->assertSame( 2, $this->run_cli( 'list_', array( 'rule' => 'nope' ) ) );
		$this->assertSame( 2, $this->run_cli( 'list_', array( 'level' => 'info' ) ) );
		$this->assertSame( 2, $this->run_cli( 'list_', array( 'format' => 'xml' ) ) );
		$this->assertSame( 2, $this->run_cli( 'list_', array( 'product' => '0' ) ) );
	}

	public function test_empty_list_formats(): void {
		$this->assertSame( 0, $this->run_cli( 'list_', array() ) );
		$this->assertSame( array( 'No problems found.' ), WP_CLI::$lines );
		$this->run_cli( 'list_', array( 'format' => 'json' ) );
		$this->assertSame( array( '[]' ), WP_CLI::$lines );
		$this->run_cli( 'list_', array( 'format' => 'csv' ) );
		$this->assertCount( 1, WP_CLI::$lines );
	}

	public function test_deleted_product_rows_are_listed_with_empty_name(): void {
		$id = $this->lab['clean']['product'];
		Items::write( $id, $id, 'simple', array( array( 'rule' => 'price-missing', 'level' => 'error', 'detail' => '' ) ), '2026-01-01 00:00:00' );
		wp_delete_post( $id, true );
		$this->assertSame( 0, $this->run_cli( 'list_', array( 'product' => (string) $id, 'format' => 'json' ) ) );
		$rows = json_decode( WP_CLI::$lines[0], true );
		$this->assertCount( 1, $rows );
		$this->assertSame( '', $rows[0]['name'] );
	}

	public function test_check_refuses_a_draft_and_a_grouped_product(): void {
		foreach ( array( 'draft', 'grouped' ) as $case ) {
			$before = $this->rows_total();
			$this->assertSame( 2, $this->run_cli( 'check', array( 'product' => (string) $this->lab[ $case ]['product'] ) ), $case );
			$this->assertSame( $before, $this->rows_total() );
		}
	}

	public function test_check_variable_product_writes_four_rows(): void {
		$id = $this->lab['variable']['product'];
		$this->assertSame( 0, $this->run_cli( 'check', array( 'product' => (string) $id ) ) );
		$this->assertSame( 4, Items::count() );
		$this->assertStringContainsString( 'Checked product #' . $id . ' and 3 variations', WP_CLI::$successes[0] );
	}

	public function test_check_at_the_cap_warns_and_writes_nothing(): void {
		$this->check_lab();
		$id = $this->lab['variable']['product'];
		Items::delete_products( array( $id ) );
		$count = Items::count();
		add_filter( 'perffeed_max_items', static fn() => $count );
		$this->assertSame( 0, $this->run_cli( 'check', array( 'product' => (string) $id ) ) );
		$this->assertStringContainsString( 'cap of ' . $count . ' items', WP_CLI::$warnings[0] );
		$this->assertSame( $count, Items::count() );
	}

	public function test_missing_tables_exit_1(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::items_table() . ', ' . Lifecycle::problems_table() );
		delete_option( Lifecycle::VERSION_OPT );
		add_filter(
			'query',
			static fn( $sql ) => str_starts_with( ltrim( $sql ), 'CREATE TABLE' ) ? 'SELECT 1 FROM nonexistent_perffeed_table' : $sql
		);
		ob_start();
		$list  = $this->run_cli( 'list_', array() );
		$check = $this->run_cli( 'check', array( 'product' => '1' ) );
		ob_end_clean();
		remove_all_filters( 'query' );
		$this->assertSame( 1, $list );
		$this->assertSame( 1, $check );
		Lifecycle::install();
	}
}
