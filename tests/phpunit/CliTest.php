<?php
/**
 * The wp performant-feed commands (SPEC §8 F6).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Cli;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Core\Lock;
use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Jobs\Run;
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

	private function simples( int $n ): void {
		for ( $i = 0; $i < $n; $i++ ) {
			$p = new \WC_Product_Simple();
			$p->set_name( 'Bulk ' . $i );
			$p->set_regular_price( '10' );
			$p->set_status( 'publish' );
			$p->save();
		}
	}

	private function small_batches(): void {
		Jobs::register( 'check', array( 'products' => 50, 'items' => 50, 'seconds' => 20 ) ); // phpcs:ignore
	}

	public function test_check_is_busy_while_a_run_exists(): void {
		$this->assertSame( 202, CheckJob::start()['status'] );
		$before = Run::raw();
		$this->assertSame( 1, $this->run_cli( 'check', array() ) );
		$this->assertSame( array( 'A check is already running.' ), WP_CLI::$errors );
		$this->assertSame( $before, Run::raw() );
	}

	public function test_check_survives_a_throwing_product(): void {
		$ids = array_column( $this->lab, 'product' );
		FeedLab::throw_on( $ids[0] );
		$this->assertSame( 1, $this->run_cli( 'check', array() ) );
		$this->assertStringContainsString( 'could not be checked: #' . $ids[0], end( WP_CLI::$errors ) );
		global $wpdb;
		// Catalogue skips drafts, groups and password-protected products, so those have no rows. Other products in the DB are not the lab's.
		$expected = array();
		$lab_ids  = array();
		foreach ( $this->lab as $case => $data ) {
			$lab_ids[] = $data['product'];
			if ( ! in_array( $case, array( 'draft', 'grouped', 'password' ), true ) && $data['product'] !== $ids[0] ) {
				$expected[] = $data['product'];
			}
		}
		sort( $expected );
		$written = array_map( 'intval', $wpdb->get_col( 'SELECT DISTINCT product_id FROM ' . Lifecycle::items_table() ) );
		$written = array_values( array_intersect( $written, $lab_ids ) );
		sort( $written );
		$this->assertSame( $expected, $written );
		$this->assertFalse( Lock::held( 'check' ) );
	}

	public function test_nothing_can_start_or_revive_mid_run_and_cancel_stops_it(): void {
		$this->wipe_lab();
		$this->simples( 120 );
		$this->small_batches();
		add_filter( 'perffeed_max_items', static fn() => 1000 );
		$seen = array();
		$cb   = static function () use ( &$seen ) {
			static $n = 0;
			if ( 60 === ++$n ) {
				$seen = array( CheckJob::revive(), CheckJob::start()['status'] );
			}
		};
		add_action( 'perffeed_item_checked', $cb );
		$this->assertSame( 0, $this->run_cli( 'check', array() ) );
		remove_action( 'perffeed_item_checked', $cb );
		$this->assertSame( array( 'none', 409 ), $seen );

		$n      = 0;
		$cancel = static function () use ( &$n ) {
			if ( 60 === ++$n ) {
				CheckJob::cancel();
			}
		};
		add_action( 'perffeed_item_checked', $cancel );
		$this->assertSame( 1, $this->run_cli( 'check', array() ) );
		remove_action( 'perffeed_item_checked', $cancel );
		$this->assertSame( 'The check was cancelled.', end( WP_CLI::$errors ) );
		$this->assertLessThan( 70, $n );
	}

	public function test_a_long_run_queues_nothing(): void {
		$this->wipe_lab();
		$this->simples( 200 );
		$this->small_batches();
		// Batches queued by earlier tests stay in the store; clear them so the end-of-run check sees only this run.
		as_unschedule_all_actions( CheckJob::HOOK );
		add_filter( 'perffeed_max_items', static fn() => 1000 );
		$pending = array();
		$cb      = static function () use ( &$pending ) {
			$run       = Run::read();
			$pending[] = $run ? Jobs::pending( CheckJob::HOOK, array( (string) $run['id'] ) ) : false;
		};
		add_action( 'perffeed_item_checked', $cb );
		$this->assertSame( 0, $this->run_cli( 'check', array() ) );
		remove_action( 'perffeed_item_checked', $cb );
		$this->assertNotContains( true, $pending );
		$this->assertSame( array(), as_get_scheduled_actions( array( 'hook' => CheckJob::HOOK, 'status' => \ActionScheduler_Store::STATUS_PENDING ), 'ids' ) ); // phpcs:ignore
		$this->assertNotEmpty( WP_CLI::$successes );
		$this->assertSame( 200, get_option( Run::LAST )['done'] );
		$this->assertFalse( Lock::held( 'check' ) );
	}

	public function test_a_dead_run_is_taken_over(): void {
		$this->wipe_lab();
		$this->simples( 10 );
		$this->assertSame( 202, CheckJob::start()['status'] );
		$ids            = wc_get_products( array( 'limit' => -1, 'return' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) ); // phpcs:ignore
		$dead           = $ids[4];
		$run            = Run::read();
		$run['current'] = $dead;
		Run::write( $run );
		Jobs::remove( CheckJob::HOOK, array( (string) $run['id'] ) );
		$checked = array();
		$cb      = static function ( $id ) use ( &$checked ) {
			$checked[] = $id;
		};
		add_action( 'perffeed_item_checked', $cb );
		$this->assertSame( 1, $this->run_cli( 'check', array() ) );
		remove_action( 'perffeed_item_checked', $cb );
		$this->assertStringContainsString( '#' . $dead, end( WP_CLI::$errors ) );
		$this->assertSame( array_reverse( array_slice( $ids, 0, 4 ) ), $checked );
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( (string) $run['id'] ) ) );
		$this->assertNull( Run::read() );
	}

	public function test_the_cap_gives_a_warning_and_exit_0(): void {
		add_filter( 'perffeed_max_items', static fn() => 5 );
		$this->assertSame( 0, $this->run_cli( 'check', array() ) );
		$this->assertStringContainsString( 'the check stops at 5 items', WP_CLI::$warnings[0] );
	}

	private function search_product( string $title ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'  => 'product',
				'post_title' => $title,
			)
		);
		Items::write( $id, $id, 'simple', array( array( 'rule' => 'price-missing', 'level' => 'error', 'detail' => '' ) ), '2026-01-01 00:00:00' );
		return $id;
	}

	public function test_list_search_matches_product_names_only(): void {
		$blue   = $this->search_product( 'Blue Mug' );
		$red    = $this->search_product( 'Red mug' );
		$teapot = $this->search_product( 'Teapot' );
		$this->assertSame( 0, $this->run_cli( 'list_', array( 'search' => 'mug', 'format' => 'json' ) ) );
		$ids = array_unique( array_map( 'intval', wp_list_pluck( json_decode( WP_CLI::$lines[0], true ), 'product_id' ) ) );
		sort( $ids );
		$this->assertSame( array( min( $blue, $red ), max( $blue, $red ) ), $ids );
		$this->assertNotContains( $teapot, $ids );
	}

	public function test_list_empty_search_is_no_search(): void {
		$this->search_product( 'Blue Mug' );
		$this->run_cli( 'list_', array( 'format' => 'json' ) );
		$plain = WP_CLI::$lines;
		$this->assertSame( 0, $this->run_cli( 'list_', array( 'search' => '', 'format' => 'json' ) ) );
		$this->assertSame( $plain, WP_CLI::$lines );
	}

	public function test_list_search_with_no_match_is_empty_and_exits_0(): void {
		$this->search_product( 'Blue Mug' );
		$this->assertSame( 0, $this->run_cli( 'list_', array( 'search' => 'zzz', 'format' => 'json' ) ) );
		$this->assertSame( array( '[]' ), WP_CLI::$lines );
		$this->assertSame( 0, $this->run_cli( 'list_', array( 'search' => 'zzz' ) ) );
		$this->assertSame( array( 'No problems found.' ), WP_CLI::$lines );
	}

	public function test_list_search_combines_with_level_and_stays_csv_parseable_past_200(): void {
		$ids = array();
		for ( $n = 1; $n <= 250; $n++ ) {
			$ids[] = $this->search_product( "Mug $n" );
		}
		$this->assertSame( 0, $this->run_cli( 'list_', array( 'search' => 'Mug', 'level' => 'error', 'format' => 'json' ) ) );
		$this->assertNotEmpty( WP_CLI::$warnings );
		$this->assertStringContainsString( 'Showing problems for the first 200 products that match.', WP_CLI::$warnings[0] );
		$rows = json_decode( WP_CLI::$lines[0], true );
		$this->assertSame( array_slice( $ids, -200 ), array_values( array_unique( array_map( 'intval', wp_list_pluck( $rows, 'product_id' ) ) ) ) );

		WP_CLI::reset();
		$this->assertSame( 0, $this->run_cli( 'list_', array( 'search' => 'Mug', 'format' => 'csv' ) ) );
		$this->assertCount( 1 + 200, WP_CLI::$lines );
		foreach ( WP_CLI::$lines as $line ) {
			$this->assertCount( 8, str_getcsv( $line, ',', '"', '' ) );
		}
	}

	public function test_failed_search_exits_1(): void {
		$this->search_product( 'Blue Mug' );
		$break = static fn( $sql ) => false !== strpos( $sql, 'LIKE LOWER' ) ? 'SELECT FROM' : $sql;
		add_filter( 'query', $break );
		try {
			$code = $this->run_cli( 'list_', array( 'search' => 'mug' ) );
		} finally {
			remove_filter( 'query', $break );
		}
		$this->assertSame( 1, $code );
		$this->assertSame( array( 'The search could not be done.' ), WP_CLI::$errors );
	}

	private function wipe_lab(): void {
		FeedLab::reset();
		$this->lab = array();
	}
}
