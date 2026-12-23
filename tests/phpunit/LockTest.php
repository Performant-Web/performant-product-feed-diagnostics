<?php
/**
 * The per-job lock (CORE C5, SPEC §8 F1 G1).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Core\Lock;
use WP_UnitTestCase;

/**
 * Covers Lock.
 */
class LockTest extends WP_UnitTestCase {

	/**
	 * Expire the stored lock.
	 */
	private function expire(): void {
		global $wpdb;
		$wpdb->update( $wpdb->options, array( 'option_value' => 'old|' . ( time() - 5 ) ), array( 'option_name' => 'perffeed_lock_check' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A second take fails while held.
	 */
	public function test_take_is_exclusive(): void {
		$token = Lock::take( 'check' );
		$this->assertIsString( $token );
		$this->assertNull( Lock::take( 'check' ) );
		$this->assertTrue( Lock::held( 'check' ) );
		$this->assertTrue( Lock::renew( 'check', $token ) );
	}

	/**
	 * An expired lock can be taken and the old holder loses it.
	 */
	public function test_expired_lock_is_taken_over(): void {
		$first = Lock::take( 'check' );
		$this->expire();
		$this->assertFalse( Lock::held( 'check' ) );
		$second = Lock::take( 'check' );
		$this->assertIsString( $second );
		$this->assertFalse( Lock::renew( 'check', $first ) );
		$this->assertFalse( Lock::release( 'check', $first ) );
		$this->assertTrue( Lock::held( 'check' ) );
	}

	/**
	 * Release with the right token deletes the row.
	 */
	public function test_release(): void {
		global $wpdb;
		$token = Lock::take( 'check' );
		$this->assertFalse( Lock::release( 'check', 'wrong' ) );
		$this->assertTrue( Lock::release( 'check', $token ) );
		$this->assertFalse( Lock::held( 'check' ) );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = 'perffeed_lock_check'" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A cached value changes nothing.
	 */
	public function test_object_cache_is_ignored(): void {
		wp_cache_set( 'perffeed_lock_check', 'x|' . ( time() + 999 ), 'options' );
		$token = Lock::take( 'check' );
		$this->assertIsString( $token );
		wp_cache_set( 'perffeed_lock_check', 'x|' . ( time() - 999 ), 'options' );
		$this->assertNull( Lock::take( 'check' ) );
		$this->assertTrue( Lock::held( 'check' ) );
		$this->assertTrue( Lock::release( 'check', $token ) );
		wp_cache_set( 'perffeed_lock_check', 'x|' . ( time() + 999 ), 'options' );
		$this->assertFalse( Lock::held( 'check' ) );
	}
}
