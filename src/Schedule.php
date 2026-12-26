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
		Jobs::remove( CheckJob::HOOK, array( self::ARG ) );
		if ( ! isset( self::INTERVALS[ $schedule ] ) ) {
			return true;
		}
		return Jobs::queue( CheckJob::HOOK, array( self::ARG ), self::INTERVALS[ $schedule ] );
	}

	/**
	 * When the next start is due, as a Unix time.
	 */
	public static function next(): ?int {
		return Jobs::next( CheckJob::HOOK, array( self::ARG ) );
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
