<?php
/**
 * Batch::run(): the entry point the CLI drives (SPEC §8 F1, F6).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Core\Lock;
use Performant\ProductFeedDiagnostics\Jobs\Batch;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use WC_Product_Simple;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- test-only lookups.

/**
 * Covers Batch::run() with and without queueing.
 */
class BatchTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::install();
		Jobs::register( 'check', array( 'products' => 50, 'items' => 1, 'seconds' => 20 ) ); // phpcs:ignore
	}

	public function tear_down(): void {
		remove_all_filters( 'query' );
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
		Jobs::uninstall( CheckJob::HOOK, 'check' );
		$posts = get_posts( array( 'post_type' => array( 'product', 'product_variation' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ); // phpcs:ignore
		foreach ( $posts as $id ) {
			wp_delete_post( $id, true );
		}
	}

	private function rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::items_table() );
	}

	/**
	 * One call of Batch::run() holding the lock, as the CLI does.
	 *
	 * @param string $id The run's id.
	 */
	private function run_batch( string $id ): string {
		$token = CheckJob::take_cli_token() ?? Lock::take( 'check' );
		$this->assertNotNull( $token );
		try {
			return ( new Batch() )->run( $id, $token, false );
		} finally {
			Lock::release( 'check', $token );
		}
	}

	public function test_run_without_queueing_goes_more_more_ended(): void {
		for ( $i = 0; $i < 3; $i++ ) {
			$p = new WC_Product_Simple();
			$p->set_name( 'P' . $i );
			$p->set_regular_price( '10' );
			$p->save();
		}
		$this->assertSame( 202, CheckJob::start( false )['status'] );
		$id = (string) Run::read()['id'];

		$this->assertSame( 'more', $this->run_batch( $id ) );
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( $id ) ) );
		$this->assertSame( 'more', $this->run_batch( $id ) );
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( $id ) ) );
		$this->assertSame( 'ended', $this->run_batch( $id ) );
		$this->assertSame( 3, $this->rows() );
		$this->assertSame( 3, get_option( Run::LAST )['done'] );
	}

	public function test_run_after_cancel_is_gone_and_writes_nothing(): void {
		$p = new WC_Product_Simple();
		$p->set_name( 'P' );
		$p->set_regular_price( '10' );
		$p->save();
		CheckJob::start( false );
		$id = (string) Run::read()['id'];
		Run::cancel();
		$this->assertSame( 'gone', $this->run_batch( $id ) );
		$this->assertSame( 0, $this->rows() );

		// A stale id must not touch a newer run: the id check, not the missing run, is what stops it.
		$this->assertSame( 202, CheckJob::start( false )['status'] );
		$newer = (string) Run::read()['id'];
		$this->assertNotSame( $id, $newer );
		$this->assertSame( 'gone', $this->run_batch( $id ) );
		$this->assertSame( 0, $this->rows() );
		$this->assertSame( $newer, (string) Run::read()['id'] );
	}
}
