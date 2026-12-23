<?php
/**
 * The REST routes: access, start, cancel and status (SPEC §8 F5, F1).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Core\Lock;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use WP_REST_Request;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- test-only cleanup.

/**
 * Covers the three routes under performant-feed/v1.
 */
class RestTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
		Lifecycle::install();
		Jobs::register( 'check', array( 'products' => 50, 'items' => 200, 'seconds' => 20 ) ); // phpcs:ignore
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's hook.
	}

	public function tear_down(): void {
		remove_all_filters( 'perffeed_capability' );
		delete_site_option( 'perffeed_cleaned' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => Run::OPTION ) );
		delete_option( Run::LAST );
		Lock::clear( 'check' );
		Jobs::uninstall( CheckJob::HOOK, 'check' );
	}

	private function call( string $method, string $path ) {
		return rest_do_request( new WP_REST_Request( $method, '/performant-feed/v1' . $path ) );
	}

	/**
	 * The three routes.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function routes(): array {
		return array(
			'check'  => array( 'POST', '/check' ),
			'cancel' => array( 'POST', '/check/cancel' ),
			'status' => array( 'GET', '/status' ),
		);
	}

	/**
	 * Logged out is 401.
	 *
	 * @dataProvider routes
	 * @param string $method HTTP method.
	 * @param string $path   Route path.
	 */
	public function test_logged_out_gets_401( string $method, string $path ): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->call( $method, $path )->get_status() );
	}

	/**
	 * Low capability is 403 until the filter allows it.
	 *
	 * @dataProvider routes
	 * @param string $method HTTP method.
	 * @param string $path   Route path.
	 */
	public function test_low_capability_gets_403_until_the_filter_allows_it( string $method, string $path ): void {
		foreach ( array( 'subscriber', 'author' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertSame( 403, $this->call( $method, $path )->get_status(), $role );
		}
		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user );
		wp_get_current_user()->add_cap( 'edit_products' );
		$this->assertSame( 403, $this->call( $method, $path )->get_status() );
		add_filter(
			'perffeed_capability',
			static function () {
				return 'edit_products';
			}
		);
		$this->assertLessThan( 300, $this->call( $method, $path )->get_status() );
	}

	private function admin(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
	}

	public function test_check_starts_then_is_busy(): void {
		$this->admin();
		$this->assertSame( 202, $this->call( 'POST', '/check' )->get_status() );
		$this->assertNotNull( Run::read() );
		$second = $this->call( 'POST', '/check' );
		$this->assertSame( 409, $second->get_status() );
		$data = $second->get_data();
		$this->assertSame( 'perffeed_busy', $data['code'] );
		$this->assertNotEmpty( $data['message'] );
		$this->assertSame( 409, $data['data']['status'] );
	}

	public function test_check_is_refused_when_removed(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$this->admin();
		update_site_option( 'perffeed_cleaned', 1 );
		$response = $this->call( 'POST', '/check' );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perffeed_removed', $response->get_data()['code'] );
	}

	public function test_cancel_answers_200_with_and_without_a_run(): void {
		$this->admin();
		$this->assertSame( 200, $this->call( 'POST', '/check/cancel' )->get_status() );
		$this->call( 'POST', '/check' );
		$response = $this->call( 'POST', '/check/cancel' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $response->get_data()['running'] );
		$this->assertSame( 'cancelled', get_option( Run::LAST )['stopped'] );
	}

	public function test_status_without_and_during_a_run(): void {
		$this->admin();
		$idle = $this->call( 'GET', '/status' )->get_data();
		$this->assertFalse( $idle['running'] );
		$this->assertSame( array( 0, 0, 0 ), array( $idle['done'], $idle['total'], $idle['items'] ) );
		$this->assertArrayHasKey( 'colour', $idle['header'] );
		$this->call( 'POST', '/check' );
		$run          = Run::read();
		$run['done']  = 5;
		$run['total'] = 3;
		Run::write( $run );
		$busy = $this->call( 'GET', '/status' )->get_data();
		$this->assertTrue( $busy['running'] );
		$this->assertSame( 3, $busy['done'] );
	}

	public function test_status_resumes_a_dead_run(): void {
		$this->admin();
		$this->call( 'POST', '/check' );
		$run            = Run::read();
		$run['current'] = 99;
		Run::write( $run );
		Jobs::remove( CheckJob::HOOK, array( (string) $run['id'] ) );
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( (string) $run['id'] ) ) );
		$this->call( 'GET', '/status' );
		$this->assertTrue( Jobs::pending( CheckJob::HOOK, array( (string) $run['id'] ) ) );
	}

	public function test_registration_is_the_only_rest_callback_and_runs_no_query(): void {
		global $wp_filter, $wpdb;
		$ours = array();
		foreach ( $wp_filter['rest_api_init']->callbacks as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				if ( is_array( $cb['function'] ) && is_string( $cb['function'][0] ) && 0 === strpos( $cb['function'][0], 'Performant\\ProductFeedDiagnostics' ) ) {
					$ours[] = $cb['function'][1];
				}
			}
		}
		$this->assertSame( array( 'register' ), $ours );
		$before = $wpdb->num_queries;
		\Performant\ProductFeedDiagnostics\Rest::register();
		$this->assertSame( $before, $wpdb->num_queries );
	}
}
