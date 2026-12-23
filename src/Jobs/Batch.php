<?php
/**
 * One batch of the check run: the walk and the sweep (SPEC §8 F1 steps 2 to 7).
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
final class Batch {

	// phpcs:disable Generic.Commenting.DocComment.MissingShort -- One-line @var notes.
	/** @var array<string, mixed> The run, as last written by this batch. */
	private $run = array();
	/** @var string|null Why the batch must stop: 'gone' (the run was deleted) or 'error' (a write failed). */
	private $halt = null;
	/** @var int Products whose turn ended in this batch. */
	private $products = 0;
	/** @var int Items written in this batch. */
	private $items = 0;
	/** @var float When the batch started. */
	private $began = 0.0;
	/** @var array<string, int> This batch's limits. */
	private $limits = array();
	// phpcs:enable Generic.Commenting.DocComment.MissingShort

	/**
	 * One batch, holding the lock (steps 3 to 7).
	 *
	 * @param string $run_id The run's id.
	 * @param string $token  The lock's token.
	 * @param bool   $queue  Whether to queue the next batch (the CLI drives its own).
	 * @return string more (a limit was reached), ended, or gone (the run is not this one any more).
	 * @throws RuntimeException When a non-stop exception reaches it.
	 */
	public function run( string $run_id, string $token, bool $queue = true ): string {
		$run = Run::read();
		if ( ! is_array( $run ) || ( $run['id'] ?? '' ) !== $run_id ) {
			return 'gone';
		}
		Jobs::remove( CheckJob::HOOK, array( $run_id ) );
		Lock::renew( CheckJob::JOB, $token );
		$this->run    = $run;
		$this->limits = Jobs::limits( CheckJob::JOB );
		$this->began  = microtime( true );

		try {
			$this->save( array( 'beat' => gmdate( 'Y-m-d H:i:s' ) ) );
			if ( ( 'walk' === $this->run['phase'] && ! $this->walk() ) || ! $this->sweep() ) {
				if ( $queue ) {
					Jobs::queue( CheckJob::HOOK, array( $run_id ) );
				}
				return 'more';
			}
			Run::end( (string) $this->run['stopped'] );
			return 'ended';
		} catch ( RuntimeException $e ) {
			if ( null === $this->halt ) {
				throw $e;
			}
			if ( 'error' === $this->halt ) {
				Run::end( 'error', $e->getMessage() );
			}
			return 'error' === $this->halt ? 'ended' : 'gone';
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
		$this->stop( null === $result ? 'gone' : 'error' );
	}

	/**
	 * Stop the batch.
	 *
	 * @param string $halt gone or error.
	 * @throws RuntimeException Always; run() catches it.
	 */
	private function stop( string $halt ): void {
		global $wpdb;
		$this->halt = $halt;
		throw new RuntimeException( '' !== $wpdb->last_error ? $wpdb->last_error : 'A database write failed.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught in run(), never printed.
	}

	/** Whether the batch's item or time limit has been reached. */
	private function item_limit(): bool {
		return $this->items >= $this->limits['items'] || ( microtime( true ) - $this->began ) >= $this->limits['seconds'];
	}

	/** Steps 3 to 5: the products, highest ID first. */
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
	 * @throws \Throwable When the batch must stop.
	 */
	private function turn( int $id ): string {
		$this->save( array( 'current' => $id ) );
		$resume = $this->run['resume'];
		$resume = is_array( $resume ) && (int) $resume['product'] === $id ? $resume : null;
		try {
			$result = $this->check_product( $id, $resume );
		} catch ( \Throwable $e ) {
			if ( null !== $this->halt ) {
				throw $e;
			}
			Events::failure( 'product', $e->getMessage(), $id );
			$this->run['failed'] = DeadRun::add_failed( $this->run['failed'], $id );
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
			$this->stop( 'error' );
		}
	}

	/** Step 6: delete the rows this run did not reach, a chunk at a time. */
	private function sweep(): bool {
		$swept = (int) $this->run['swept'];
		while ( true ) {
			$this->save( array( 'swept' => $swept ) );
			if ( ( microtime( true ) - $this->began ) >= $this->limits['seconds'] ) {
				return false;
			}
			$count = Items::sweep_chunk( (string) $this->run['started'], 1000 );
			if ( false === $count ) {
				$this->stop( 'error' );
			}
			$swept += (int) $count;
			if ( $count < 1000 ) {
				$this->save( array( 'swept' => $swept ) );
				return true;
			}
		}
	}
}
