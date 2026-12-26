<?php
/**
 * The check run's public entry points: start, cancel, the job runner's batch (SPEC §8 F1).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Jobs;

use Performant\ProductFeedDiagnostics\Catalogue;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Core\Lock;
use Performant\ProductFeedDiagnostics\Schedule;

/**
 * The stable API; the batch lives in Batch, the dead-run test in DeadRun.
 */
final class CheckJob {

	const JOB  = 'check';
	const HOOK = 'perffeed_check_batch';

	/**
	 * Start a run (step 1), minus the dead-run test.
	 *
	 * @param bool $queue Whether to queue the first batch; false keeps the lock for the CLI (take_cli_token()).
	 * @return array{status: int, code?: string}
	 */
	public static function start( bool $queue = true ): array {
		DeadRun::revive();
		$busy  = array(
			'status' => 409,
			'code'   => 'perffeed_busy',
		);
		$token = Lock::take( self::JOB );
		if ( null === $token ) {
			return $busy;
		}
		$keep = false;
		try {
			if ( null !== Run::read() ) {
				return $busy;
			}
			$totals = Catalogue::totals();
			$now    = gmdate( 'Y-m-d H:i:s' );
			$id     = wp_generate_uuid4();
			$made   = Run::create(
				array(
					'id'      => $id,
					'started' => $now,
					'total'   => $totals['total'],
					'done'    => 0,
					'items'   => 0,
					'after'   => $totals['max_id'] + 1,
					'resume'  => null,
					'current' => 0,
					'failed'  => array(
						'count' => 0,
						'ids'   => array(),
					),
					'swept'   => 0,
					'revived' => -1,
					'beat'    => $now,
					'phase'   => 'walk',
					'stopped' => 'none',
					'message' => '',
					'seq'     => 0,
				)
			);
			if ( ! $made ) {
				return $busy;
			}
			if ( $queue ) {
				Jobs::queue( self::HOOK, array( $id ) );
			} else {
				// The CLI drives the run, so the lock stays held from the moment the run exists (F6).
				$keep = true;
				DeadRun::keep_cli_token( $token );
			}
			return array( 'status' => 202 );
		} finally {
			if ( ! $keep ) {
				Lock::release( self::JOB, $token );
			}
		}
	}

	/**
	 * The lock token kept by revive( true ) for the CLI.
	 */
	public static function take_cli_token(): ?string {
		return DeadRun::take_cli_token();
	}

	/**
	 * Whether a run exists, a batch is pending and the last beat is over 5 minutes old (step 10).
	 */
	public static function waiting(): bool {
		return DeadRun::waiting();
	}

	/**
	 * The dead-run test (step 8).
	 *
	 * @param bool $for_cli Keep the lock and queue nothing when the run is resumed.
	 * @return string none, resumed or ended.
	 */
	public static function revive( bool $for_cli = false ): string {
		return DeadRun::revive( $for_cli );
	}

	/**
	 * Cancel (step 9): no lock; a batch in flight stops at its next conditional write.
	 */
	public static function cancel(): void {
		$id = Run::cancel();
		if ( null !== $id ) {
			Jobs::remove( self::HOOK, array( $id ) );
		}
	}

	/**
	 * The job runner's action (step 2).
	 *
	 * @param string $run_id The run's id.
	 */
	public static function batch( string $run_id ): void {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		if ( Schedule::ARG === $run_id ) {
			Schedule::fire();
			return;
		}
		$token = Lock::take( self::JOB );
		if ( null === $token ) {
			$run = Run::read();
			if ( is_array( $run ) && ( $run['id'] ?? '' ) === $run_id && ! Jobs::pending( self::HOOK, array( $run_id ) ) ) {
				Jobs::queue( self::HOOK, array( $run_id ), 30 );
			}
			return;
		}
		try {
			( new Batch() )->run( $run_id, $token );
		} finally {
			Lock::release( self::JOB, $token );
		}
	}
}
