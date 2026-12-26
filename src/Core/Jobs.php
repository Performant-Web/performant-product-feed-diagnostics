<?php
/**
 * The batch queue on Action Scheduler or WP-Cron (CORE C5, SPEC §8 F1 G2).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Core;

/**
 * Queues single batches by hook and arguments. Never spawns cron, never makes an HTTP request,
 * never schedules anything recurring.
 */
final class Jobs {

	const AS = 'action-scheduler';
	const WP = 'wp-cron';

	/**
	 * Forced runner, for tests.
	 *
	 * @var string|null
	 */
	private static $runner = null;

	/**
	 * Batch limits per job, for this request.
	 *
	 * @var array<string, array<string, int>>
	 */
	private static $limits = array();

	/**
	 * Force a runner.
	 *
	 * @internal For tests.
	 * @param string|null $runner 'action-scheduler', 'wp-cron' or null for automatic.
	 */
	public static function use_runner( ?string $runner ): void {
		self::$runner = $runner;
	}

	/**
	 * Remember a job's batch limits for this request.
	 *
	 * @param string             $job    Job name.
	 * @param array<string, int> $limits products, items, seconds.
	 */
	public static function register( string $job, array $limits ): void {
		self::$limits[ $job ] = array(
			'products' => (int) ( $limits['products'] ?? 0 ),
			'items'    => (int) ( $limits['items'] ?? 0 ),
			'seconds'  => (int) ( $limits['seconds'] ?? 0 ),
		);
	}

	/**
	 * A job's batch limits.
	 *
	 * @param string $job Job name.
	 * @return array<string, int>
	 */
	public static function limits( string $job ): array {
		return self::$limits[ $job ] ?? array(
			'products' => 0,
			'items'    => 0,
			'seconds'  => 0,
		);
	}

	/**
	 * Queue one batch.
	 *
	 * @param string $hook  Hook.
	 * @param array  $args  Arguments.
	 * @param int    $delay Seconds from now.
	 * @phpstan-param list<mixed> $args
	 */
	public static function queue( string $hook, array $args, int $delay = 0 ): bool {
		$when = time() + max( 0, $delay );
		if ( self::uses_action_scheduler() ) {
			return 0 !== (int) as_schedule_single_action( $when, $hook, $args );
		}
		$result = wp_schedule_single_event( $when, $hook, $args, true );
		return true === $result;
	}

	/**
	 * Whether a batch with these arguments is pending.
	 *
	 * @param string $hook  Hook.
	 * @param array  $args  Arguments.
	 * @phpstan-param list<mixed> $args
	 */
	public static function pending( string $hook, array $args ): bool {
		if ( self::uses_action_scheduler() ) {
			$ids = as_get_scheduled_actions(
				array(
					'hook'     => $hook,
					'args'     => $args,
					'status'   => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => 1,
				),
				'ids'
			);
			return ! empty( $ids );
		}
		return false !== wp_next_scheduled( $hook, $args );
	}

	/**
	 * When a pending batch with these arguments is due.
	 *
	 * @param string $hook  Hook.
	 * @param array  $args  Arguments.
	 * @return int|null Unix time, or null when none is pending (or it is already running).
	 * @phpstan-param list<mixed> $args
	 */
	public static function next( string $hook, array $args ): ?int {
		$when = self::uses_action_scheduler() ? as_next_scheduled_action( $hook, $args ) : wp_next_scheduled( $hook, $args );
		return is_int( $when ) ? $when : null;
	}

	/**
	 * Remove a pending batch.
	 *
	 * @param string $hook  Hook.
	 * @param array  $args  Arguments.
	 * @phpstan-param list<mixed> $args
	 */
	public static function remove( string $hook, array $args ): void {
		if ( self::uses_action_scheduler() ) {
			as_unschedule_all_actions( $hook, $args );
			return;
		}
		wp_clear_scheduled_hook( $hook, $args );
	}

	/**
	 * Remove the one pending batch of a hook. Only for a hook that has at most one pending batch, so the
	 * single cancel is enough: on Action Scheduler it costs one lookup and one cancel, not a sweep of every action.
	 *
	 * @param string $hook  Hook.
	 * @param array  $args  Arguments.
	 * @phpstan-param list<mixed> $args
	 */
	public static function remove_next( string $hook, array $args ): void {
		if ( self::uses_action_scheduler() ) {
			as_unschedule_action( $hook, $args );
			return;
		}
		wp_clear_scheduled_hook( $hook, $args );
	}

	/**
	 * Uninstall: the lock, every cron event of the hook, and every Action Scheduler action of it.
	 *
	 * @param string $hook Hook.
	 * @param string $job  Job name.
	 */
	public static function uninstall( string $hook, string $job ): void {
		Lock::clear( $job );
		wp_unschedule_hook( $hook );

		if ( ! function_exists( 'as_get_scheduled_actions' ) || ! class_exists( '\ActionScheduler' ) ) {
			return;
		}
		$store = \ActionScheduler::store();
		for ( $i = 0; $i < 1000; $i++ ) {
			$ids = as_get_scheduled_actions(
				array(
					'hook'     => $hook,
					'status'   => '',
					'per_page' => 100,
				),
				'ids'
			);
			if ( empty( $ids ) ) {
				return;
			}
			foreach ( $ids as $id ) {
				$store->delete_action( $id );
			}
		}
	}

	/**
	 * Which runner is in use: AS or WP.
	 */
	public static function runner(): string {
		return self::uses_action_scheduler() ? self::AS : self::WP;
	}

	/**
	 * Whether Action Scheduler is the runner.
	 */
	private static function uses_action_scheduler(): bool {
		if ( null !== self::$runner ) {
			return self::AS === self::$runner;
		}
		return function_exists( 'as_schedule_single_action' );
	}
}
