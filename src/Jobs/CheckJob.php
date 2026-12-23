<?php
/**
 * The check run: start, batches, the walk, the sweep (SPEC §8 F1 steps 1 to 7).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Jobs;

use Performant\ProductFeedDiagnostics\Catalogue;
use Performant\ProductFeedDiagnostics\Checker;
use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Core\Lock;
use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Sources;
use Performant\ProductFeedDiagnostics\Values;
use RuntimeException;
use WC_Product;

/**
 * One instance is one batch. Writes only our tables and our options, never a product (SPEC §6.3).
 */
final class CheckJob {

	const JOB  = 'check';
	const HOOK = 'perffeed_check_batch';

	/**
	 * The run, as last written by this batch.
	 *
	 * @var array<string, mixed>
	 */
	private $run = array();

	/**
	 * Why the batch must stop: 'gone' (the run was deleted) or 'error' (a write failed).
	 *
	 * @var string|null
	 */
	private $halt = null;

	/**
	 * The database's message when halt is 'error'.
	 *
	 * @var string
	 */
	private $message = '';

	/**
	 * Products whose turn ended, and items written, in this batch.
	 *
	 * @var int
	 */
	private $products = 0;

	/**
	 * Items written in this batch.
	 *
	 * @var int
	 */
	private $items = 0;

	/**
	 * When the batch started.
	 *
	 * @var float
	 */
	private $began = 0.0;

	/**
	 * This batch's limits.
	 *
	 * @var array<string, int>
	 */
	private $limits = array();

	/**
	 * Start a run (step 1), minus the dead-run test.
	 *
	 * @param bool $queue Whether to queue the first batch (the CLI drives its own).
	 * @return array{status: int, code?: string}
	 */
	public static function start( bool $queue = true ): array {
		self::revive();
		$busy  = array(
			'status' => 409,
			'code'   => 'perffeed_busy',
		);
		$token = Lock::take( self::JOB );
		if ( null === $token ) {
			return $busy;
		}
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
			}
			return array( 'status' => 202 );
		} finally {
			Lock::release( self::JOB, $token );
		}
	}

	/**
	 * The lock token kept by revive( true ) for the CLI.
	 *
	 * @var string|null
	 */
	private static $cli_token = null;

	/**
	 * Take over the token revive( true ) kept; the CLI releases the lock itself.
	 */
	public static function take_cli_token(): ?string {
		$token           = self::$cli_token;
		self::$cli_token = null;
		return $token;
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
	 * Whether a run exists, a batch is pending and the last beat is over 5 minutes old (step 10). Read only.
	 */
	public static function waiting(): bool {
		$run = Run::read();
		if ( null === $run ) {
			return false;
		}
		$beat = strtotime( (string) $run['beat'] . ' UTC' );
		return Jobs::pending( self::HOOK, array( (string) $run['id'] ) ) && false !== $beat && time() - $beat > 300;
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
		$token = Lock::take( self::JOB );
		if ( null === $token ) {
			return 'none';
		}
		$keep = false;
		try {
			$run = Run::read();
			if ( null === $run || Jobs::pending( self::HOOK, array( (string) $run['id'] ) ) ) {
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
				Jobs::queue( self::HOOK, array( (string) $run['id'] ) );
			}
			return 'resumed';
		} finally {
			if ( ! $keep ) {
				Lock::release( self::JOB, $token );
			}
		}
	}

	/**
	 * Whether a run exists with no pending batch and no live lock (the cheap first look).
	 */
	private static function dead_candidate(): bool {
		$run = Run::read();
		return null !== $run && ! Lock::held( self::JOB ) && ! Jobs::pending( self::HOOK, array( (string) $run['id'] ) );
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
		$failed          = $run['failed'];
		$failed['count'] = (int) $failed['count'] + 1;
		if ( count( $failed['ids'] ) < 20 ) {
			$failed['ids'][] = $id;
		}
		Events::record( 'product', 'died', $id, array( 'message' => 'The check stopped while reading this product' ) );
		$run['failed']  = $failed;
		$run['current'] = 0;
		$run['resume']  = null;
		$run['done']    = (int) $run['done'] + 1;
		$run['after']   = $id;
		return $run;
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
		$token = Lock::take( self::JOB );
		if ( null === $token ) {
			$run = Run::read();
			if ( is_array( $run ) && ( $run['id'] ?? '' ) === $run_id && ! Jobs::pending( self::HOOK, array( $run_id ) ) ) {
				Jobs::queue( self::HOOK, array( $run_id ), 30 );
			}
			return;
		}
		try {
			( new self() )->execute( $run_id, $token );
		} finally {
			Lock::release( self::JOB, $token );
		}
	}

	/**
	 * One batch, holding the lock.
	 *
	 * @param string $run_id The run's id.
	 * @param string $token  The lock's token.
	 * @throws RuntimeException When a non-stop exception reaches it.
	 */
	private function execute( string $run_id, string $token ): void {
		$run = Run::read();
		if ( ! is_array( $run ) || ( $run['id'] ?? '' ) !== $run_id ) {
			return;
		}
		Jobs::remove( self::HOOK, array( $run_id ) );
		Lock::renew( self::JOB, $token );
		$this->run    = $run;
		$this->limits = Jobs::limits( self::JOB );
		$this->began  = microtime( true );

		try {
			$this->save( array( 'beat' => gmdate( 'Y-m-d H:i:s' ) ) );
			if ( ( 'walk' === $this->run['phase'] && ! $this->walk() ) || ! $this->sweep() ) {
				Jobs::queue( self::HOOK, array( $run_id ) );
				return;
			}
			Run::end( (string) $this->run['stopped'] );
		} catch ( RuntimeException $e ) {
			if ( null === $this->halt ) {
				throw $e;
			}
			if ( 'error' === $this->halt ) {
				Run::end( 'error', $this->message );
			}
		}
	}

	/**
	 * Write the run with some fields changed. Stops the batch when the run is gone or the write failed.
	 *
	 * @param array<string, mixed> $changes Fields to change.
	 */
	private function save( array $changes ): void {
		$run    = array_merge( $this->run, $changes );
		$result = Run::write( $run );
		if ( true === $result ) {
			$this->run = $run;
			return;
		}
		$this->stop( null === $result ? 'gone' : 'error', 'A database write failed.' );
	}

	/**
	 * Stop the batch.
	 *
	 * @param string $halt    gone or error.
	 * @param string $fallback The message when the database gave none.
	 * @return never
	 * @throws RuntimeException Always; execute() catches it.
	 */
	private function stop( string $halt, string $fallback ): void {
		global $wpdb;
		$this->halt    = $halt;
		$this->message = '' !== $wpdb->last_error ? $wpdb->last_error : $fallback;
		throw new RuntimeException( $this->message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught in execute(), never printed.
	}

	/**
	 * Whether the batch has been told to stop.
	 */
	private function halted(): bool {
		return null !== $this->halt;
	}

	/**
	 * Whether the batch's item or time limit has been reached.
	 */
	private function item_limit(): bool {
		return $this->items >= $this->limits['items'] || ( microtime( true ) - $this->began ) >= $this->limits['seconds'];
	}

	/**
	 * Steps 3 to 5: the products, highest ID first.
	 *
	 * @return bool True when the walk is over (the run is now in its sweep); false when a limit was reached.
	 */
	private function walk(): bool {
		$resume = $this->run['resume'];
		$queue  = is_array( $resume ) ? array( (int) $resume['product'] ) : array();
		$short  = false;
		while ( true ) {
			if ( ! $queue ) {
				$want  = max( 1, $this->limits['products'] - $this->products );
				$queue = Catalogue::next_ids( (int) $this->run['after'], $want );
				$short = count( $queue ) < $want;
				if ( ! $queue ) {
					break;
				}
			}
			$outcome = $this->turn( (int) array_shift( $queue ) );
			++$this->products;
			if ( 'cap' === $outcome ) {
				return true;
			}
			if ( 'split' === $outcome ) {
				return false;
			}
			if ( ! $queue && $short ) {
				break;
			}
			if ( $this->products >= $this->limits['products'] || $this->item_limit() ) {
				return false;
			}
		}
		$this->save(
			array(
				'phase'   => 'sweep',
				'stopped' => 'none',
			)
		);
		return true;
	}

	/**
	 * One product's turn (step 3).
	 *
	 * @param int $id Product ID.
	 * @return string end, cap or split.
	 * @throws \Throwable When the batch must stop.
	 */
	private function turn( int $id ): string {
		$this->save( array( 'current' => $id ) );
		$resume = $this->run['resume'];
		$resume = is_array( $resume ) && (int) $resume['product'] === $id ? $resume : null;
		try {
			$result = $this->check_product( $id, $resume );
		} catch ( \Throwable $e ) {
			if ( $this->halted() ) {
				throw $e;
			}
			Events::failure( 'product', $e->getMessage(), $id );
			$failed          = $this->run['failed'];
			$failed['count'] = (int) $failed['count'] + 1;
			if ( count( $failed['ids'] ) < 20 ) {
				$failed['ids'][] = $id;
			}
			$this->run['failed'] = $failed;
			$result              = 'end';
		}
		if ( 'end' === $result ) {
			$this->save(
				array(
					'current' => 0,
					'resume'  => null,
					'done'    => (int) $this->run['done'] + 1,
					'after'   => $id,
				)
			);
		}
		return $result;
	}

	/**
	 * Steps 3.2 to 3.5.
	 *
	 * @param int                     $id     Product ID.
	 * @param array<string, int>|null $resume The resume record when this product is it.
	 * @return string end, cap or split.
	 */
	private function check_product( int $id, ?array $resume ): string {
		$product = wc_get_product( $id );
		$kind    = null;
		if ( $product && Catalogue::is_product( $product ) ) {
			$kind = Catalogue::kind( $product );
		}
		if ( ! $product || null === $kind ) {
			$this->must( Items::delete_products( array( $id ) ) );
			return 'end';
		}
		$after = 0;
		if ( null !== $resume && Catalogue::VARIABLE === $kind ) {
			$after = (int) $resume['variation'];
		} elseif ( null !== $resume ) {
			$this->must( Items::delete_variations_except( $id, array() ) );
		}
		$items = Catalogue::items( $product, $after );
		if ( $after <= 0 && null !== $resume && Catalogue::VARIABLE === $kind ) {
			array_shift( $items );
		}
		if ( null === $resume && (int) $this->run['items'] + count( $items ) > Items::cap() ) {
			$this->save(
				array(
					'phase'   => 'sweep',
					'stopped' => 'cap',
					'current' => 0,
				)
			);
			return 'cap';
		}
		if ( Catalogue::VARIABLE !== $kind ) {
			$this->must( Items::delete_variations_except( $id, array() ) );
		}
		return $this->check_items( $product, $items );
	}

	/**
	 * Step 3.5: read, check and write each item; split the product when a limit is reached inside it.
	 *
	 * @param WC_Product                                               $product The product.
	 * @param array<int,array{item_id:int,product_id:int,kind:string}> $items   Its items.
	 * @return string end or split.
	 */
	private function check_items( WC_Product $product, array $items ): string {
		$warn      = (bool) Sources::settings()['warn_missing_gtin'];
		$last      = count( $items ) - 1;
		$variation = 0;
		foreach ( array_values( $items ) as $i => $item ) {
			$object = $item['item_id'] === $product->get_id() ? $product : wc_get_product( $item['item_id'] );
			if ( ! $object ) {
				continue;
			}
			$problems = Checker::check( Values::for( $object, $item['kind'] ), $warn );
			$this->must( Items::write( $item['item_id'], $item['product_id'], $item['kind'], $problems, gmdate( 'Y-m-d H:i:s' ) ) );
			++$this->items;
			$this->run['items'] = (int) $this->run['items'] + 1;
			if ( Catalogue::VARIATION === $item['kind'] ) {
				$variation = $item['item_id'];
			}
			if ( $i < $last && $this->item_limit() ) {
				$this->save(
					array(
						'resume'  => array(
							'product'   => $product->get_id(),
							'variation' => $variation,
						),
						'current' => 0,
					)
				);
				return 'split';
			}
		}
		return 'end';
	}

	/**
	 * Stop the batch with an error when a write to our tables failed (step 5).
	 *
	 * @param bool $ok The write's result.
	 */
	private function must( bool $ok ): void {
		if ( ! $ok ) {
			$this->stop( 'error', 'A database write failed.' );
		}
	}

	/**
	 * Step 6: delete the rows this run did not reach, a chunk at a time.
	 *
	 * @return bool True when nothing is left; false when time ran out.
	 */
	private function sweep(): bool {
		$swept = (int) $this->run['swept'];
		while ( true ) {
			if ( ( microtime( true ) - $this->began ) >= $this->limits['seconds'] ) {
				$this->save( array( 'swept' => $swept ) );
				return false;
			}
			$this->save( array( 'swept' => $swept ) );
			$count = Items::sweep_chunk( (string) $this->run['started'], 1000 );
			if ( false === $count ) {
				$this->stop( 'error', 'A database write failed.' );
			}
			$swept += (int) $count;
			if ( $count < 1000 ) {
				$this->save( array( 'swept' => $swept ) );
				return true;
			}
		}
	}
}
