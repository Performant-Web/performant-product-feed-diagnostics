<?php
/**
 * Schedule: the scheduled start (SPEC §8 F8).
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
use Performant\ProductFeedDiagnostics\Schedule;
use Performant\ProductFeedDiagnostics\Sources;
use WC_Product_Simple;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- test-only cleanup.

/**
 * Covers SPEC §8 F8, each on Action Scheduler and on WP-Cron.
 */
class ScheduleTest extends WP_UnitTestCase {

	/**
	 * Outbound requests seen.
	 *
	 * @var string[]
	 */
	private $requests = array();

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::install();
		Jobs::register( 'check', array( 'products' => 50, 'items' => 200, 'seconds' => 20 ) ); // phpcs:ignore
		$this->requests = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = $url;
				return new \WP_Error( 'blocked', 'blocked' );
			},
			10,
			3
		);
	}

	public function tear_down(): void {
		Jobs::use_runner( null );
		remove_all_filters( 'query' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::items_table() . ', ' . Lifecycle::problems_table() );
		delete_option( 'perffeed_db_version' );
		delete_option( Sources::OPTION );
		$wpdb->delete( $wpdb->options, array( 'option_name' => Run::OPTION ) );
		delete_option( Run::LAST );
		delete_option( Events::OPTION );
		Lock::clear( 'check' );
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

	private function set_schedule( string $schedule ): void {
		update_option( Sources::OPTION, wp_json_encode( array( 'schedule' => $schedule ) ), false );
	}

	private function simple(): int {
		$p = new WC_Product_Simple();
		$p->set_name( 'Product ' . wp_generate_password( 6, false ) );
		$p->set_regular_price( '10' );
		$p->set_status( 'publish' );
		return $p->save();
	}

	private function assert_due_in( int $seconds ): void {
		$next = Schedule::next();
		$this->assertNotNull( $next );
		$this->assertEqualsWithDelta( time() + $seconds, $next, 10 );
	}

	/**
	 * Scheduled behaviour on each runner.
	 *
	 * @dataProvider runners
	 * @param string $runner Runner.
	 */
	public function test_apply_daily_weekly_off( string $runner ): void {
		$this->use_runner( $runner );
		$this->assertTrue( Schedule::apply( 'daily' ) );
		$this->assert_due_in( DAY_IN_SECONDS );
		$this->assertNull( Run::read() );

		$this->assertTrue( Schedule::apply( 'weekly' ) );
		$this->assert_due_in( WEEK_IN_SECONDS );

		$this->assertTrue( Schedule::apply( 'off' ) );
		$this->assertNull( Schedule::next() );
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( 'start' ) ) );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Scheduled behaviour on each runner.
	 *
	 * @dataProvider runners
	 * @param string $runner Runner.
	 */
	public function test_fire_starts_a_run_and_queues_the_next( string $runner ): void {
		$this->use_runner( $runner );
		// 51 products need two batches at 50 per batch; time must not end a batch first.
		for ( $i = 0; $i < 51; $i++ ) {
			$this->simple();
		}
		Jobs::register( 'check', array( 'products' => 50, 'items' => 200, 'seconds' => 9999 ) ); // phpcs:ignore
		$this->set_schedule( 'daily' );
		CheckJob::batch( 'start' );
		$run = Run::read();
		$this->assertNotNull( $run );
		$this->assert_due_in( DAY_IN_SECONDS );

		$id = (string) $run['id'];
		Jobs::remove( CheckJob::HOOK, array( $id ) );
		CheckJob::batch( $id );
		$this->assertSame( 50, Run::read()['items'] );
		$this->assertTrue( Jobs::pending( CheckJob::HOOK, array( $id ) ) );

		$n = 0;
		while ( Jobs::pending( CheckJob::HOOK, array( $id ) ) && $n < 200 ) {
			Jobs::remove( CheckJob::HOOK, array( $id ) );
			CheckJob::batch( $id );
			++$n;
		}
		$this->assertNull( Run::read() );
		$last = get_option( Run::LAST );
		$this->assertIsArray( $last );
		$this->assertSame( 51, $last['items'] );
		$this->assert_due_in( DAY_IN_SECONDS );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Scheduled behaviour on each runner.
	 *
	 * @dataProvider runners
	 * @param string $runner Runner.
	 */
	public function test_fire_while_running_is_skipped( string $runner ): void {
		$this->use_runner( $runner );
		$this->simple();
		$this->set_schedule( 'daily' );
		$this->assertSame( 202, CheckJob::start()['status'] );
		$id = Run::read()['id'];
		CheckJob::batch( 'start' );
		$this->assertSame( $id, Run::read()['id'] );
		$this->assert_due_in( DAY_IN_SECONDS );
		$last = Events::recent( 1 )[0];
		$this->assertSame( 'schedule', $last['kind'] );
		$this->assertSame( 'skipped', $last['result'] );
		$this->assertSame( 'Scheduled check skipped: a check is already running.', $last['data']['message'] );
	}

	/**
	 * Scheduled behaviour on each runner.
	 *
	 * @dataProvider runners
	 * @param string $runner Runner.
	 */
	public function test_fire_when_off_does_nothing( string $runner ): void {
		$this->use_runner( $runner );
		$this->simple();
		CheckJob::batch( 'start' );
		$this->assertNull( Run::read() );
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( 'start' ) ) );
	}

	/**
	 * Deactivation removes the pending start but keeps the schedule setting (SPEC §8 F8, design-guidance 9).
	 *
	 * @dataProvider runners
	 * @param string $runner Runner.
	 */
	public function test_deactivation_removes_the_pending_start( string $runner ): void {
		$this->use_runner( $runner );
		$this->set_schedule( 'daily' );
		Schedule::apply( 'daily' );
		$this->assertTrue( Jobs::pending( CheckJob::HOOK, array( 'start' ) ) );

		Lifecycle::deactivate();

		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( 'start' ) ) );
		$this->assertNull( Schedule::next() );
		$this->assertSame( 'daily', Sources::settings()['schedule'] );
	}

	/**
	 * Uninstall removes the pending start, whether or not the data is kept (SPEC §8 F8, §14).
	 *
	 * @dataProvider runners
	 * @param string $runner Runner.
	 */
	public function test_uninstall_removes_the_pending_start( string $runner ): void {
		$this->use_runner( $runner );
		Lifecycle::install();
		$this->set_schedule( 'daily' );
		Schedule::apply( 'daily' );
		Lifecycle::uninstall();
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( 'start' ) ) );
	}

	public function test_unknown_schedule_reads_as_off(): void {
		$this->set_schedule( 'monthly' );
		$this->assertSame( 'off', Sources::settings()['schedule'] );
		$this->set_schedule( 'weekly' );
		$this->assertSame( 'weekly', Sources::settings()['schedule'] );
	}

	/**
	 * The start's budget before start() on each runner (SPEC §10): plain WP-Cron as written; on Action Scheduler, its own lookup and queue on top.
	 *
	 * @return array<string, array{string, int}>
	 */
	public static function fire_budgets(): array {
		return array(
			'wp-cron'          => array( Jobs::WP, 6 ),
			'action scheduler' => array( Jobs::AS, 7 ),
		);
	}

	/**
	 * The start adds at most the budget of queries of ours before start() on each runner.
	 *
	 * @dataProvider fire_budgets
	 * @param string $runner Runner.
	 * @param int    $budget Most queries of ours before start() on this runner.
	 */
	public function test_fire_query_budget( string $runner, int $budget ): void {
		$this->use_runner( $runner );
		$this->simple();
		$this->set_schedule( 'daily' );
		$this->assertSame( 202, CheckJob::start()['status'] ); // A run in progress stubs start().
		wp_cache_flush();
		$queries = array();
		$src     = dirname( __DIR__, 2 ) . '/src/';
		add_filter(
			'query',
			static function ( $sql ) use ( &$queries, $src ) {
				foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
					if ( isset( $frame['file'] ) && 0 === strpos( $frame['file'], $src ) ) {
						$queries[] = $sql;
						break;
					}
				}
				return $sql;
			}
		);
		CheckJob::batch( 'start' );
		remove_all_filters( 'query' );
		// The budget is for what comes before start(), whose first query reads the run or the lock.
		$before = array();
		foreach ( $queries as $sql ) {
			if ( false !== strpos( $sql, "'perffeed_run'" ) || false !== strpos( $sql, 'perffeed_lock_check' ) ) {
				break;
			}
			$before[] = $sql;
		}
		$this->assertLessThan(
			count( $queries ),
			count( $before ),
			'No perffeed_run or perffeed_lock_check query was seen, so the budget was not cut at its marker.'
		);
		$this->assertNotEmpty( $before );
		// On multisite the box's perffeed_cleaned read adds one query (SPEC §10).
		$this->assertLessThanOrEqual( $budget + ( is_multisite() ? 1 : 0 ), count( $before ), implode( "\n", $before ) );
	}
}
