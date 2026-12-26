<?php
/**
 * The scheduled check: one pending start on the job hook, daily or weekly (SPEC §8 F8).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;

/**
 * Applies the schedule setting and fires a start. It checks products only; it updates no feed.
 */
final class Schedule {

	const ARG       = 'start';
	const INTERVALS = array(
		'daily'  => DAY_IN_SECONDS,
		'weekly' => WEEK_IN_SECONDS,
	);

	/**
	 * Replace the pending start to match a schedule. The first start is one interval away, never at once.
	 *
	 * @param string $schedule off, daily or weekly.
	 */
	public static function apply( string $schedule ): bool {
		// At most one start is ever pending, so replacing it needs only the single cancel (SPEC §10).
		Jobs::remove_next( CheckJob::HOOK, array( self::ARG ) );
		if ( ! isset( self::INTERVALS[ $schedule ] ) ) {
			return true;
		}
		return Jobs::queue( CheckJob::HOOK, array( self::ARG ), self::INTERVALS[ $schedule ] );
	}

	/**
	 * Remove the pending start, keeping the schedule setting: deactivation stops the schedule without losing it.
	 */
	public static function remove(): void {
		Jobs::remove( CheckJob::HOOK, array( self::ARG ) );
	}

	/**
	 * When the next start is due, as a Unix time.
	 */
	public static function next(): ?int {
		return Jobs::next( CheckJob::HOOK, array( self::ARG ) );
	}

	/**
	 * The plain-text line under the control (SPEC §8 F8).
	 */
	public static function line(): string {
		if ( ! isset( self::INTERVALS[ Sources::settings()['schedule'] ] ) ) {
			return __( 'Not scheduled. Press Check now on the Problems tab to check.', 'performant-product-feed-diagnostics' );
		}
		$next = self::next();
		if ( null === $next ) {
			return __( 'No check is scheduled. Save this setting to schedule it.', 'performant-product-feed-diagnostics' );
		}
		/* translators: %s: date and time of the next scheduled check. */
		return sprintf( __( 'Next check: %s', 'performant-product-feed-diagnostics' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) );
	}

	/**
	 * The job runner reached a scheduled start: queue the next one, then start a run.
	 */
	public static function fire(): void {
		// A start left behind after the data was removed does nothing (SPEC §14).
		if ( false === get_option( Lifecycle::VERSION_OPT, false ) || Lifecycle::cleaned() ) {
			return;
		}
		$schedule = Sources::settings()['schedule'];
		if ( ! isset( self::INTERVALS[ $schedule ] ) ) {
			return;
		}
		if ( ! Jobs::pending( CheckJob::HOOK, array( self::ARG ) ) ) {
			Jobs::queue( CheckJob::HOOK, array( self::ARG ), self::INTERVALS[ $schedule ] );
		}
		$result = CheckJob::start();
		if ( 409 === $result['status'] ) {
			Events::record( 'schedule', 'skipped', 0, array( 'message' => 'Scheduled check skipped: a check is already running.' ) );
		}
	}
}
