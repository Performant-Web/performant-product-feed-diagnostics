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
use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Schedule;
use Performant\ProductFeedDiagnostics\Sources;
use WP_REST_Request;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- test-only cleanup.

/**
 * Covers the three routes under performant-feed/v1.
 */
class RestTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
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
		delete_option( Sources::OPTION );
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

	private function post_settings( array $params ) {
		$request = new WP_REST_Request( 'POST', '/performant-feed/v1/settings' );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	public function test_settings_access(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->post_settings( array( 'keep_data' => true ) )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post_settings( array( 'keep_data' => true ) )->get_status() );
	}

	public function test_settings_rejects_bad_sources_and_types(): void {
		$this->admin();
		foreach ( array( 'attribute:pa_nope', 'meta:', 'meta:has space' ) as $bad ) {
			$response = $this->post_settings( array( 'brand_source' => $bad ) );
			$this->assertSame( 400, $response->get_status(), $bad );
			$this->assertSame( 'perffeed_invalid_source', $response->get_data()['code'] );
		}
		$this->assertFalse( get_option( Sources::OPTION ) );
		$this->assertSame( 400, $this->post_settings( array( 'warn_missing_gtin' => 'maybe' ) )->get_status() );
		$this->assertSame( 400, $this->post_settings( array() )->get_status() );
	}

	public function test_settings_stores_an_attribute_and_logs_only_its_kind(): void {
		$this->admin();
		$attribute = wc_create_attribute(
			array(
				'name' => 'Maker',
				'slug' => 'maker',
			)
		);
		register_taxonomy( 'pa_maker', 'product' );
		$response = $this->post_settings( array( 'brand_source' => 'attribute:pa_maker' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'attribute:pa_maker', Sources::settings()['brand_source'] );
		$this->assertNotNull( Sources::settings()['sources_changed'] );
		$entries = Events::recent();
		$this->assertCount( 1, $entries );
		$this->assertSame( 'attribute', $entries[0]['data']['brand_source'] );
		$this->assertStringNotContainsString( 'maker', strtolower( (string) wp_json_encode( $entries ) ) );
		wc_delete_attribute( $attribute );
	}

	public function test_settings_while_a_check_runs(): void {
		$this->admin();
		$this->call( 'POST', '/check' );
		$before = get_option( Sources::OPTION );
		$busy   = $this->post_settings( array( 'gtin_source' => 'meta:_my_gtin' ) );
		$this->assertSame( 409, $busy->get_status() );
		$this->assertSame( 'perffeed_busy', $busy->get_data()['code'] );
		$this->assertSame( $before, get_option( Sources::OPTION ) );
		$this->assertSame( 200, $this->post_settings( array( 'keep_data' => true ) )->get_status() );
		$this->assertTrue( Sources::settings()['keep_data'] );
		$this->assertNull( Sources::settings()['sources_changed'] );
		$same = $this->post_settings(
			array(
				'brand_source'      => 'brands',
				'gtin_source'       => 'core',
				'warn_missing_gtin' => true,
				'keep_data'         => false,
			)
		);
		$this->assertSame( 200, $same->get_status() );
		$this->assertFalse( Sources::settings()['keep_data'] );
	}

	public function test_settings_schedule_daily_weekly_off(): void {
		$this->admin();
		$response = $this->post_settings( array( 'schedule' => 'daily' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'daily', Sources::settings()['schedule'] );
		$this->assertStringStartsWith( 'Next check:', $response->get_data()['schedule_line'] );
		$this->assertEqualsWithDelta( time() + DAY_IN_SECONDS, Schedule::next(), 10 );
		$this->assertNull( Run::read() );
		$this->post_settings( array( 'schedule' => 'weekly' ) );
		$this->assertEqualsWithDelta( time() + WEEK_IN_SECONDS, Schedule::next(), 10 );
		$this->post_settings( array( 'schedule' => 'off' ) );
		$this->assertNull( Schedule::next() );
	}

	public function test_settings_schedule_rejects_monthly(): void {
		$this->admin();
		$this->post_settings( array( 'keep_data' => true ) );
		$before   = get_option( Sources::OPTION );
		$response = $this->post_settings( array( 'schedule' => 'monthly' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perffeed_invalid_schedule', $response->get_data()['code'] );
		$this->assertSame( $before, get_option( Sources::OPTION ) );
	}

	public function test_settings_schedule_during_a_run(): void {
		$this->admin();
		$this->call( 'POST', '/check' );
		$this->assertSame( 200, $this->post_settings( array( 'schedule' => 'daily' ) )->get_status() );
		$this->assertSame( 'daily', Sources::settings()['schedule'] );
		$before = get_option( Sources::OPTION );
		$busy   = $this->post_settings(
			array(
				'schedule'    => 'weekly',
				'gtin_source' => 'meta:_my_gtin',
			)
		);
		$this->assertSame( 409, $busy->get_status() );
		$this->assertSame( 'perffeed_busy', $busy->get_data()['code'] );
		$this->assertSame( $before, get_option( Sources::OPTION ) );
	}

	public function test_settings_schedule_when_the_job_runner_cannot_queue(): void {
		$this->admin();
		Jobs::use_runner( Jobs::WP );
		add_filter( 'pre_schedule_event', '__return_false' );
		$response = $this->post_settings( array( 'schedule' => 'daily' ) );
		remove_filter( 'pre_schedule_event', '__return_false' );
		Jobs::use_runner( null );
		$this->assertSame( 500, $response->get_status() );
		$this->assertSame( 'perffeed_cannot_schedule', $response->get_data()['code'] );
		$this->assertSame( 'off', Sources::settings()['schedule'] );
		$this->assertNull( Schedule::next() );
	}

	/**
	 * The save's budget on each runner (SPEC §10): plain WP-Cron as written; on Action Scheduler, the same plus its own cancel and queue.
	 *
	 * @return array<string, array{string, int}>
	 */
	public static function schedule_save_budgets(): array {
		return array(
			'wp-cron'          => array( Jobs::WP, 8 ),
			'action scheduler' => array( Jobs::AS, 16 ), // Measured on #131: 16 with Action Scheduler's own cancel and queue.
		);
	}

	/**
	 * The save adds at most the budget of queries on each runner.
	 *
	 * @dataProvider schedule_save_budgets
	 * @param string $runner Runner.
	 * @param int    $budget Most added queries the save may make on this runner.
	 */
	public function test_settings_schedule_query_budget( string $runner, int $budget ): void {
		if ( Jobs::AS === $runner && ! function_exists( 'as_schedule_single_action' ) ) {
			$this->markTestSkipped( 'Action Scheduler is not loaded.' );
		}
		Jobs::use_runner( $runner );
		$this->admin();
		$this->post_settings( array( 'schedule' => 'weekly' ) );
		$queries = array();
		$src     = dirname( __DIR__, 2 ) . '/src/';
		add_filter(
			'query',
			static function ( $sql ) use ( &$queries, $src ) {
				foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
					if ( isset( $frame['file'] ) && 0 === strpos( $frame['file'], $src ) ) {
						$queries[] = $sql;
						break;
					}
				}
				return $sql;
			}
		);
		$this->post_settings( array( 'schedule' => 'daily' ) );
		remove_all_filters( 'query' );
		Jobs::use_runner( null );
		// On multisite the box's perffeed_cleaned read adds one query (SPEC §10).
		$this->assertLessThanOrEqual( $budget + ( is_multisite() ? 1 : 0 ), count( $queries ), implode( "\n", $queries ) );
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
