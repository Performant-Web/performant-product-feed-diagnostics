<?php
/**
 * CheckJob: start, batches, the walk, the cap, resume, the sweep and the ending.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Core\Lock;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/feed-lab/FeedLab.php';

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- test-only lookups.

/**
 * Covers SPEC §8 F1, each on Action Scheduler and on WP-Cron.
 */
class CheckJobTest extends WP_UnitTestCase {

	/**
	 * Outbound requests seen.
	 *
	 * @var string[]
	 */
	private $requests = array();

	/**
	 * Items reported by perffeed_item_checked.
	 *
	 * @var int[]
	 */
	private $checked = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::install();
		Jobs::register( 'check', array( 'products' => 50, 'items' => 200, 'seconds' => 20 ) ); // phpcs:ignore
		$this->requests = array();
		$this->checked  = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = $url;
				return new \WP_Error( 'blocked', 'blocked' );
			},
			10,
			3
		);
		add_action(
			'perffeed_item_checked',
			function ( $id ) {
				$this->checked[] = $id;
			}
		);
	}

	public function tear_down(): void {
		if ( class_exists( 'Performant\ProductFeedDiagnostics\Tests\FeedLab' ) ) {
			FeedLab::reset();
		}
		Jobs::use_runner( null );
		remove_all_filters( 'query' );
		remove_all_filters( 'perffeed_max_items' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::items_table() . ', ' . Lifecycle::problems_table() );
		delete_option( 'perffeed_db_version' );
		$wpdb->delete( $wpdb->options, array( 'option_name' => Run::OPTION ) );
		delete_option( Run::LAST );
		delete_option( Events::OPTION );
		Lock::clear( 'check' );
		// Deletes the actions of every status: Action Scheduler's tables outlive a test's transaction.
		Jobs::uninstall( CheckJob::HOOK, 'check' );
		$posts = get_posts( array( 'post_type' => array( 'product', 'product_variation' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ); // phpcs:ignore
		foreach ( $posts as $id ) {
			wp_delete_post( $id, true );
		}
	}

	/**
	 * The two runners.
	 *
	 * @return array<string, array{string}>
	 */
	public static function runners(): array {
		return array(
			'action scheduler' => array( Jobs::AS ),
			'wp-cron'          => array( Jobs::WP ),
		);
	}

	private function use_runner( string $runner ): void {
		if ( Jobs::AS === $runner && ! function_exists( 'as_schedule_single_action' ) ) {
			$this->markTestSkipped( 'Action Scheduler is not loaded.' );
		}
		Jobs::use_runner( $runner );
	}

	private function simple( string $status = 'publish' ): int {
		$p = new WC_Product_Simple();
		$p->set_name( 'Product ' . wp_generate_password( 6, false ) );
		$p->set_regular_price( '10' );
		$p->set_status( $status );
		return $p->save();
	}

	/**
	 * A variable product with variations.
	 *
	 * @param int $enabled  Enabled variations.
	 * @param int $disabled Disabled variations.
	 * @return array{int, int[]}
	 */
	private function variable( int $enabled, int $disabled = 0 ): array {
		$p = new WC_Product_Variable();
		$p->set_name( 'Variable' );
		$p->set_status( 'publish' );
		$pid = $p->save();
		$ids = array();
		for ( $i = 0; $i < $enabled + $disabled; $i++ ) {
			$v = new WC_Product_Variation();
			$v->set_parent_id( $pid );
			$v->set_regular_price( '5' );
			$v->set_status( $i < $enabled ? 'publish' : 'private' );
			$id = $v->save();
			if ( $i < $enabled ) {
				$ids[] = $id;
			}
		}
		return array( $pid, $ids );
	}

	/**
	 * Run batches to the end, returning how many ran.
	 *
	 * @param string $id The run's id.
	 */
	private function drive( string $id ): int {
		$n = 0;
		while ( Jobs::pending( CheckJob::HOOK, array( $id ) ) && $n < 200 ) {
			Jobs::remove( CheckJob::HOOK, array( $id ) );
			CheckJob::batch( $id );
			++$n;
		}
		return $n;
	}

	private function start(): string {
		$this->assertSame( 202, CheckJob::start()['status'] );
		return (string) Run::read()['id'];
	}

	private function rows( string $where = '1=1' ): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::items_table() . " WHERE {$where}" );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_kinds_and_counts( string $runner ): void {
		$this->use_runner( $runner );
		for ( $i = 0; $i < 6; $i++ ) {
			$this->simple();
		}
		$this->variable( 3, 1 );
		$this->simple( 'draft' );
		$g = new \WC_Product_Grouped();
		$g->set_name( 'Group' );
		$g->set_status( 'publish' );
		$g->save();
		wp_insert_post(
			array(
				'post_type'     => 'product',
				'post_status'   => 'publish',
				'post_title'    => 'pw',
				'post_password' => 'x',
			)
		);

		$this->drive( $this->start() );

		$this->assertSame( 10, $this->rows() );
		$this->assertSame( 6, $this->rows( "kind = 'simple'" ) );
		$this->assertSame( 1, $this->rows( "kind = 'variable'" ) );
		$this->assertSame( 3, $this->rows( "kind = 'variation'" ) );
		$last = get_option( Run::LAST );
		$this->assertSame( 8, $last['done'] );
		$this->assertSame( 8, $last['total'] );
		$this->assertSame( 'none', $last['stopped'] );
		$this->assertNull( Run::raw() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_cap( string $runner ): void {
		$this->use_runner( $runner );
		$ids = array();
		for ( $i = 0; $i < 8; $i++ ) {
			$ids[] = $this->simple();
		}
		add_filter( 'perffeed_max_items', static fn() => 5 );
		$this->drive( $this->start() );
		$this->assertSame( 5, $this->rows() );
		$this->assertSame( 5, $this->rows( 'item_id IN (' . implode( ',', array_slice( $ids, 3 ) ) . ')' ) );
		$last = get_option( Run::LAST );
		$this->assertSame( 'cap', $last['stopped'] );
		$this->assertSame( 5, $last['done'] );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_450_variations_in_three_batches( string $runner ): void {
		$this->use_runner( $runner );
		list( $pid, $vars ) = $this->variable( 450 );
		Jobs::register( 'check', array( 'products' => 50, 'items' => 200, 'seconds' => 9999 ) ); // phpcs:ignore
		$id = $this->start();

		CheckJob::batch( $id );
		$run = Run::read();
		$this->assertSame( 200, $run['items'] );
		$this->assertSame(
			array(
				'product'   => $pid,
				'variation' => $vars[198],
			),
			$run['resume']
		);
		$this->assertSame( 0, $run['current'] );
		$this->assertSame( 0, $run['done'] );

		CheckJob::batch( $id );
		$run = Run::read();
		$this->assertSame( 400, $run['items'] );
		$this->assertSame( $vars[398], $run['resume']['variation'] );

		CheckJob::batch( $id );
		$this->assertNull( Run::raw() );
		$last = get_option( Run::LAST );
		$this->assertSame( 451, $last['items'] );
		$this->assertSame( 1, $last['done'] );
		$this->assertSame( 'none', $last['stopped'] );
		$this->assertSame( 0, $last['failed_count'] );
		$this->assertSame( 451, $this->rows() );
		$this->assertCount( 451, $this->checked );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_resume_product_drafted_or_made_simple( string $runner ): void {
		$this->use_runner( $runner );
		foreach ( array( 'draft', 'simple' ) as $change ) {
			$this->wipe();
			Lifecycle::install();
			list( $pid ) = $this->variable( 250 );
			$id          = $this->start();
			CheckJob::batch( $id );
			$this->assertIsArray( Run::read()['resume'] );
			if ( 'draft' === $change ) {
				wp_update_post(
					array(
						'ID'          => $pid,
						'post_status' => 'draft',
					)
				);
			} else {
				$simple = new WC_Product_Simple( $pid );
				$simple->save();
				wp_cache_flush();
			}
			$this->drive( $id );
			$last = get_option( Run::LAST );
			$this->assertSame( 1, $last['done'] );
			if ( 'draft' === $change ) {
				$this->assertSame( 0, $this->rows( "product_id = {$pid}" ) );
			} else {
				$this->assertSame( 1, $this->rows( "product_id = {$pid}" ) );
				$this->assertSame( 1, $this->rows( "kind = 'simple'" ) );
			}
		}
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_sweep_in_chunks( string $runner ): void {
		global $wpdb;
		$this->use_runner( $runner );
		$items = Lifecycle::items_table();
		$rows  = array();
		for ( $i = 1; $i <= 2500; $i++ ) {
			$rows[] = "({$i}, {$i}, 'simple', 0, 0, '2020-01-01 00:00:00')";
		}
		$wpdb->query( "INSERT INTO {$items} (item_id, product_id, kind, errors, warnings, checked) VALUES " . implode( ',', $rows ) );
		$sizes = array();
		add_filter(
			'query',
			static function ( $sql ) use ( &$sizes, $items ) {
				if ( preg_match( "/^SELECT item_id FROM {$items} WHERE checked/", $sql ) ) {
					$sizes[] = $sql;
				}
				return $sql;
			}
		);
		$this->drive( $this->start() );
		$this->assertSame( 0, $this->rows() );
		$this->assertSame( 3, count( $sizes ) );
		$this->assertSame( 2500, get_option( Run::LAST )['done'] + 2500 );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_a_throwing_product( string $runner ): void {
		$this->use_runner( $runner );
		$ids = array( $this->simple(), $this->simple(), $this->simple() );
		FeedLab::throw_on( $ids[1] );
		$this->drive( $this->start() );
		$this->assertSame( 2, $this->rows() );
		$this->assertSame( 0, $this->rows( "item_id = {$ids[1]}" ) );
		$last = get_option( Run::LAST );
		$this->assertSame( array( $ids[1] ), $last['failed_ids'] );
		$product_entries = array_filter( Events::recent( 50 ), static fn( $e ) => 'product' === $e['kind'] );
		$this->assertCount( 1, $product_entries );
		$this->assertSame( $ids[1], array_values( $product_entries )[0]['product_id'] );
		$runs = array_values( array_filter( Events::recent( 50 ), static fn( $e ) => 'run' === $e['kind'] ) );
		$this->assertCount( 1, $runs );
		$this->assertArrayNotHasKey( 'ids', $runs[0]['data'] );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_busy( string $runner ): void {
		$this->use_runner( $runner );
		$this->assertSame( 202, CheckJob::start()['status'] );
		$second = CheckJob::start();
		$this->assertSame( 409, $second['status'] );
		$this->assertSame( 'perffeed_busy', $second['code'] );

		$this->wipe();
		Lifecycle::install();
		$token = Lock::take( 'check' );
		$this->assertSame( 409, CheckJob::start()['status'] );
		$this->assertNull( Run::raw() );
		Lock::release( 'check', (string) $token );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_a_failing_write_ends_with_error( string $runner ): void {
		$this->use_runner( $runner );
		$ids = array( $this->simple(), $this->simple(), $this->simple() );
		$id  = $this->start();
		$n   = 0;
		add_filter(
			'query',
			static function ( $sql ) use ( &$n ) {
				if ( str_starts_with( $sql, 'REPLACE INTO' ) && 2 === ++$n ) {
					return 'REPLACE INTO nonexistent_perffeed_table (a) VALUES (1)';
				}
				return $sql;
			}
		);
		$this->drive( $id );
		$last = get_option( Run::LAST );
		$this->assertSame( 'error', $last['stopped'] );
		$this->assertNotSame( '', $last['message'] );
		$this->assertSame( 1, $this->rows() );
		$this->assertNull( Run::raw() );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_empty_store( string $runner ): void {
		$this->use_runner( $runner );
		$id = $this->start();
		CheckJob::batch( $id );
		$last = get_option( Run::LAST );
		$this->assertSame( 0, $last['done'] );
		$this->assertSame( 'none', $last['stopped'] );
		$this->assertNull( Run::raw() );
	}
	/**
	 * Make the lock row's expiry past.
	 */
	private function expire_lock(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s", 'dead|' . ( time() - 10 ), Lock::PREFIX . 'check' ) );
	}

	/**
	 * Write the run with changes, as another process would.
	 *
	 * @param array<string, mixed> $changes Fields.
	 */
	private function poke( array $changes ): void {
		global $wpdb;
		$run = array_merge( Run::read(), $changes );
		$wpdb->update( $wpdb->options, array( 'option_value' => wp_json_encode( $run ) ), array( 'option_name' => Run::OPTION ) );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_cancel_during_a_batch( string $runner ): void {
		global $wpdb;
		$this->use_runner( $runner );
		$this->simple();
		$this->simple();
		$id        = $this->start();
		$cancelled = false;
		add_action(
			'perffeed_item_checked',
			static function () use ( &$cancelled, $wpdb ) {
				if ( ! $cancelled ) {
					$cancelled = true;
					$wpdb->delete( $wpdb->options, array( 'option_name' => Run::OPTION ) );
					update_option( Run::LAST, array( 'stopped' => 'cancelled' ) );
				}
			}
		);
		CheckJob::batch( $id );
		$this->assertSame( 'cancelled', get_option( Run::LAST )['stopped'] );
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( $id ) ) );
		$this->assertFalse( Lock::held( 'check' ) );
		$this->assertNull( Run::raw() );
		$this->assertSame( 202, CheckJob::start()['status'] );
		$new = (string) Run::read()['id'];
		CheckJob::batch( $id );
		$this->assertSame( $new, Run::read()['id'] );
		$this->assertSame( 0, Run::read()['done'] );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_cancel( string $runner ): void {
		$this->use_runner( $runner );
		CheckJob::cancel();
		$this->assertFalse( get_option( Run::LAST ) );
		$id = $this->start();
		CheckJob::cancel();
		$this->assertSame( 'cancelled', get_option( Run::LAST )['stopped'] );
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( $id ) ) );
		$count = Events::count();
		CheckJob::cancel();
		$this->assertSame( $count, Events::count() );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_a_run_that_died_in_a_product( string $runner ): void {
		$this->use_runner( $runner );
		$p  = array( $this->simple(), $this->simple(), $this->simple(), $this->simple() );
		$id = $this->start();
		Jobs::remove( CheckJob::HOOK, array( $id ) );
		$this->poke(
			array(
				'current' => $p[2],
				'done'    => 1,
				'after'   => $p[3],
			)
		);
		$token = Lock::take( 'check' );
		$this->assertSame( 'none', CheckJob::revive() );
		Lock::release( 'check', (string) $token );
		$this->assertSame( 'resumed', CheckJob::revive() );
		$run = Run::read();
		$this->assertSame( array( $p[2] ), $run['failed']['ids'] );
		$this->assertSame( 2, $run['done'] );
		$this->assertSame( $p[2], $run['after'] );
		$this->assertSame( 0, $run['current'] );
		$this->assertTrue( Jobs::pending( CheckJob::HOOK, array( $id ) ) );
		$this->assertSame( 1, count( array_filter( Events::recent( 50 ), static fn( $e ) => 'died' === ( $e['result'] ?? '' ) ) ) );
		$this->assertFalse( Lock::held( 'check' ) );
		$this->assertSame( 'none', CheckJob::revive() );
		$this->drive( $id );
		$this->assertSame( 4, get_option( Run::LAST )['done'] );
		$this->assertSame( 2, $this->rows() );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_a_run_that_died_between_products( string $runner ): void {
		$this->use_runner( $runner );
		$this->simple();
		$id = $this->start();
		Jobs::remove( CheckJob::HOOK, array( $id ) );
		$this->poke( array( 'done' => 1 ) );
		$this->assertSame( 'resumed', CheckJob::revive() );
		$this->assertSame( 1, Run::read()['revived'] );
		$this->assertTrue( Jobs::pending( CheckJob::HOOK, array( $id ) ) );
		Jobs::remove( CheckJob::HOOK, array( $id ) );
		$this->assertSame( 'ended', CheckJob::revive() );
		$last = get_option( Run::LAST );
		$this->assertSame( 'error', $last['stopped'] );
		$this->assertSame( 'The check stopped unexpectedly.', $last['message'] );
		$this->assertSame( 202, CheckJob::start()['status'] );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_the_lock_held_and_the_cli( string $runner ): void {
		$this->use_runner( $runner );
		$id = $this->start();
		Jobs::remove( CheckJob::HOOK, array( $id ) );
		$token = Lock::take( 'check' );
		$this->assertSame( 'none', CheckJob::revive() );
		$this->assertSame( -1, Run::read()['revived'] );
		Lock::release( 'check', (string) $token );
		$this->assertSame( 'resumed', CheckJob::revive( true ) );
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( $id ) ) );
		$this->assertTrue( Lock::held( 'check' ) );
		$this->assertNotNull( CheckJob::take_cli_token() );
	}

	/**
	 * A run on each runner.
	 *
	 * @param string $runner The runner.
	 * @dataProvider runners
	 */
	public function test_a_run_that_waits( string $runner ): void {
		$this->use_runner( $runner );
		$id = $this->start();
		$this->assertFalse( CheckJob::waiting() );
		$this->poke( array( 'beat' => gmdate( 'Y-m-d H:i:s', time() - 360 ) ) );
		$this->assertTrue( CheckJob::waiting() );
		$this->assertSame( 'none', CheckJob::revive() );
		$this->assertSame( $id, Run::read()['id'] );
		$this->assertTrue( Jobs::pending( CheckJob::HOOK, array( $id ) ) );
	}

	public function test_deactivation(): void {
		$this->use_runner( Jobs::WP );
		$this->simple();
		$id = $this->start();
		Lifecycle::deactivate();
		$this->assertNull( Run::raw() );
		$this->assertSame( 'cancelled', get_option( Run::LAST )['stopped'] );
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( $id ) ) );
		CheckJob::batch( $id );
		$this->assertNull( Run::raw() );
		$this->assertSame( 'cancelled', get_option( Run::LAST )['stopped'] );
	}

	public function test_network_deactivation(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$this->use_runner( Jobs::WP );
		$other = self::factory()->blog->create();
		$this->start();
		switch_to_blog( $other );
		Lifecycle::install();
		$this->assertSame( 202, CheckJob::start()['status'] );
		restore_current_blog();
		Lifecycle::deactivate( true );
		$this->assertNull( Run::raw() );
		switch_to_blog( $other );
		$this->assertNull( Run::raw() );
		$this->assertSame( 'cancelled', get_option( Run::LAST )['stopped'] );
		restore_current_blog();
		$this->assertSame( 'cancelled', get_option( Run::LAST )['stopped'] );
	}

	public function test_start_without_queue_keeps_the_lock_for_the_cli(): void {
		$this->simple();
		$this->assertSame( 202, CheckJob::start( false )['status'] );
		$this->assertTrue( Lock::held( 'check' ) );
		$this->assertSame( 'none', CheckJob::revive() );
		$token = CheckJob::take_cli_token();
		$this->assertNotNull( $token );
		$this->assertTrue( Lock::release( 'check', $token ) );
		$this->assertFalse( Lock::held( 'check' ) );
	}

	public function test_start_with_queue_releases_the_lock(): void {
		$this->simple();
		$this->assertSame( 202, CheckJob::start()['status'] );
		$this->assertFalse( Lock::held( 'check' ) );
	}
}
