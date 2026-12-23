<?php
/**
 * The dead-run test and its read-only twin (SPEC §8 F1 steps 8 and 10).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Jobs;

use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Core\Lock;

/**
 * Finds a run that stopped without a batch pending, and resumes or ends it.
 */
final class DeadRun {

	/**
	 * The lock token kept by revive( true ) for the CLI.
	 *
	 * @var string|null
	 */
	private static $cli_token = null;

	/**
	 * Keep a token for the CLI, which releases the lock itself.
	 *
	 * @param string $token The lock's token.
	 */
	public static function keep_cli_token( string $token ): void {
		self::$cli_token = $token;
	}

	/**
	 * Take over the token revive( true ) kept; the CLI releases the lock itself.
	 */
	public static function take_cli_token(): ?string {
		$token           = self::$cli_token;
		self::$cli_token = null;
		return $token;
	}

	/**
	 * Whether a run exists, a batch is pending and the last beat is over 5 minutes old (step 10). Read only.
	 */
	public static function waiting(): bool {
		$run = Run::read();
		if ( null === $run ) {
			return false;
		}
		$beat = strtotime( (string) $run['beat'] . ' UTC' );
		return Jobs::pending( CheckJob::HOOK, array( (string) $run['id'] ) ) && false !== $beat && time() - $beat > 300;
	}

	/**
	 * The dead-run test (step 8).
	 *
	 * @param bool $for_cli Keep the lock and queue nothing when the run is resumed.
	 * @return string none, resumed or ended.
	 */
	public static function revive( bool $for_cli = false ): string {
		if ( ! self::dead_candidate() ) {
			return 'none';
		}
		$token = Lock::take( CheckJob::JOB );
		if ( null === $token ) {
			return 'none';
		}
		$keep = false;
		try {
			$run = Run::read();
			if ( null === $run || Jobs::pending( CheckJob::HOOK, array( (string) $run['id'] ) ) ) {
				return 'none';
			}
			$progress = (int) $run['done'] + (int) $run['items'] + (int) $run['swept'];
			if ( 0 === (int) $run['current'] && (int) $run['revived'] === $progress ) {
				Run::end( 'error', __( 'The check stopped unexpectedly.', 'performant-product-feed-diagnostics' ) );
				return 'ended';
			}
			$run         = self::bury( $run, $progress );
			$run['beat'] = gmdate( 'Y-m-d H:i:s' );
			if ( true !== Run::write( $run ) ) {
				return 'none';
			}
			if ( $for_cli ) {
				$keep            = true;
				self::$cli_token = $token;
			} else {
				Jobs::queue( CheckJob::HOOK, array( (string) $run['id'] ) );
			}
			return 'resumed';
		} finally {
			if ( ! $keep ) {
				Lock::release( CheckJob::JOB, $token );
			}
		}
	}

	/**
	 * Whether a run exists with no pending batch and no live lock (the cheap first look).
	 */
	private static function dead_candidate(): bool {
		$run = Run::read();
		return null !== $run && ! Lock::held( CheckJob::JOB ) && ! Jobs::pending( CheckJob::HOOK, array( (string) $run['id'] ) );
	}

	/**
	 * Apply the `current` rule or set `revived`; returns the run to write.
	 *
	 * @param array<string, mixed> $run      The run.
	 * @param int                  $progress done + items + swept.
	 * @return array<string, mixed>
	 */
	private static function bury( array $run, int $progress ): array {
		$id = (int) $run['current'];
		if ( 0 === $id ) {
			$run['revived'] = $progress;
			return $run;
		}
		Events::record( 'product', 'died', $id, array( 'message' => 'The check stopped while reading this product' ) );
		$run['failed']  = self::add_failed( $run['failed'], $id );
		$run['current'] = 0;
		$run['resume']  = null;
		$run['done']    = (int) $run['done'] + 1;
		$run['after']   = $id;
		return $run;
	}

	/**
	 * Count a failed product, keeping the first 20 IDs.
	 *
	 * @param array{count:int,ids:array<int,int>} $failed The run's failed record.
	 * @param int                                 $id     The product.
	 * @return array{count:int,ids:array<int,int>}
	 */
	public static function add_failed( array $failed, int $id ): array {
		$failed['count'] = (int) $failed['count'] + 1;
		if ( count( $failed['ids'] ) < 20 ) {
			$failed['ids'][] = $id;
		}
		return $failed;
	}
}
