<?php
/**
 * The batch queue (CORE C5, SPEC §8 F1 G2).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Core\Lock;
use WP_UnitTestCase;

/**
 * Covers Jobs.
 */
class JobsTest extends WP_UnitTestCase {

	const HOOK = 'perffeed_check_batch';

	/**
	 * Outbound requests seen.
	 *
	 * @var array
	 */
	private $requests = array();

	/**
	 * Record requests.
	 */
	public function set_up(): void {
		parent::set_up();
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

	/**
	 * Reset the runner.
	 */
	public function tear_down(): void {
		Jobs::remove( self::HOOK, array( 1 ) );
		Jobs::use_runner( null );
		parent::tear_down();
	}

	/**
	 * Both runners.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function runners(): array {
		return array(
			'action scheduler' => array( Jobs::AS ),
			'wp-cron'          => array( Jobs::WP ),
		);
	}

	/**
	 * Queue, pending, remove.
	 *
	 * @dataProvider runners
	 * @param string $runner Runner.
	 */
	public function test_queue_pending_remove( string $runner ): void {
		Jobs::use_runner( $runner );
		$this->assertTrue( Jobs::queue( self::HOOK, array( 1 ), 60 ) );
		$this->assertTrue( Jobs::pending( self::HOOK, array( 1 ) ) );
		$this->assertFalse( Jobs::pending( self::HOOK, array( 2 ) ) );
		Jobs::remove( self::HOOK, array( 1 ) );
		$this->assertFalse( Jobs::pending( self::HOOK, array( 1 ) ) );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * When a pending batch is due.
	 *
	 * @dataProvider runners
	 * @param string $runner Runner.
	 */
	public function test_next( string $runner ): void {
		Jobs::use_runner( $runner );
		$this->assertNull( Jobs::next( self::HOOK, array( 1 ) ) );
		Jobs::queue( self::HOOK, array( 1 ), 600 );
		$this->assertEqualsWithDelta( time() + 600, Jobs::next( self::HOOK, array( 1 ) ), 5 );
		$this->assertNull( Jobs::next( self::HOOK, array( 2 ) ) );
	}

	/**
	 * Nothing recurring.
	 *
	 * @dataProvider runners
	 * @param string $runner Runner.
	 */
	public function test_single_not_recurring( string $runner ): void {
		Jobs::use_runner( $runner );
		Jobs::queue( self::HOOK, array( 1 ), 60 );
		if ( Jobs::WP === $runner ) {
			$event = wp_get_scheduled_event( self::HOOK, array( 1 ) );
			$this->assertFalse( $event->schedule );
		} else {
			$this->assertFalse( as_has_scheduled_action( self::HOOK, array( 1 ) ) ? false : true );
			$action = \ActionScheduler::store()->fetch_action( (string) as_get_scheduled_actions( array( 'hook' => self::HOOK, 'per_page' => 1 ), 'ids' )[0] ); // phpcs:ignore
			$this->assertInstanceOf( \ActionScheduler_SimpleSchedule::class, $action->get_schedule() );
		}
	}

	/**
	 * An in-progress action is not pending.
	 */
	public function test_in_progress_is_not_pending(): void {
		Jobs::use_runner( Jobs::AS );
		Jobs::queue( self::HOOK, array( 1 ) );
		$ids = as_get_scheduled_actions( array( 'hook' => self::HOOK, 'args' => array( 1 ), 'per_page' => 1 ), 'ids' ); // phpcs:ignore
		\ActionScheduler::store()->log_execution( (string) $ids[0] );
		$this->assertFalse( Jobs::pending( self::HOOK, array( 1 ) ) );
	}

	/**
	 * Limits are kept per job.
	 */
	public function test_limits(): void {
		Jobs::register( 'x', array( 'products' => 5, 'items' => 6, 'seconds' => 7 ) ); // phpcs:ignore
		$this->assertSame( 7, Jobs::limits( 'x' )['seconds'] );
	}

	/**
	 * Uninstall removes everything.
	 */
	public function test_uninstall(): void {
		global $wpdb;
		Lock::take( 'check' );
		Jobs::use_runner( Jobs::AS );
		Jobs::queue( self::HOOK, array( 1 ) );
		$ids = as_get_scheduled_actions( array( 'hook' => self::HOOK, 'args' => array( 1 ), 'per_page' => 1 ), 'ids' ); // phpcs:ignore
		\ActionScheduler::store()->log_execution( (string) $ids[0] );
		Jobs::queue( self::HOOK, array( 2 ) );
		Jobs::use_runner( Jobs::WP );
		Jobs::queue( self::HOOK, array( 3 ) );

		Jobs::uninstall( self::HOOK, 'check' );

		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'perffeed\_lock\_%'" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertFalse( wp_next_scheduled( self::HOOK, array( 3 ) ) );
		$this->assertSame( array(), as_get_scheduled_actions( array( 'hook' => self::HOOK, 'status' => '', 'per_page' => 10 ), 'ids' ) ); // phpcs:ignore
		$this->assertSame( array(), $this->requests );
	}
}
