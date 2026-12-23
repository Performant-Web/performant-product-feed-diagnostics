<?php
/**
 * Run: the option perffeed_run and its ending.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use WP_UnitTestCase;

/**
 * Covers SPEC §8 F1 "The run".
 */
class RunTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		$this->clean();
	}

	public function tear_down(): void {
		$this->clean();
		parent::tear_down();
	}

	private function clean(): void {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => Run::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		delete_option( Run::LAST );
		delete_option( Events::OPTION );
	}

	private function run_fields(): array {
		return array(
			'id'      => 'abc',
			'started' => '2026-01-01 00:00:00',
			'total'   => 3,
			'done'    => 2,
			'items'   => 4,
			'failed'  => array(
				'count' => 1,
				'ids'   => array( 7 ),
			),
			'seq'     => 0,
		);
	}

	public function test_write_raises_seq_and_is_null_after_a_delete_elsewhere(): void {
		global $wpdb;
		$this->assertTrue( Run::create( $this->run_fields() ) );
		$this->assertFalse( Run::create( $this->run_fields() ) );
		$run = Run::read();
		$this->assertTrue( Run::write( $run ) );
		$this->assertSame( 1, $run['seq'] );
		$this->assertSame( 1, Run::read()['seq'] );
		$run = Run::read();
		$wpdb->delete( $wpdb->options, array( 'option_name' => Run::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertNull( Run::write( $run ) );
		$this->assertNull( Run::raw() );
	}

	public function test_end_twice_records_once(): void {
		Run::create( $this->run_fields() );
		Run::read();
		$this->assertTrue( Run::end( 'none' ) );
		$this->assertFalse( Run::end( 'none' ) );
		$last = get_option( Run::LAST );
		$this->assertSame( 'none', $last['stopped'] );
		$this->assertSame( 2, $last['done'] );
		$this->assertSame( array( 7 ), $last['failed_ids'] );
		$this->assertSame( 1, Events::count() );
		$this->assertNull( Run::raw() );
	}
}
