<?php
/**
 * The screen shell (SPEC §8 F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Admin\Screen;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use WP_UnitTestCase;

/**
 * Menu, access, rendering and script loading.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		global $submenu, $_wp_submenu_nopriv, $admin_page_hooks, $_registered_pages;
		unset( $submenu['woocommerce'], $_wp_submenu_nopriv['woocommerce'] );
		delete_option( Run::LAST );
		$this->admin();
		Lifecycle::install();
	}

	public function tear_down(): void {
		remove_all_filters( 'perffeed_capability' );
		delete_option( Run::LAST );
		parent::tear_down();
	}

	private function admin(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
	}

	private function html(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_menu_is_under_woocommerce_with_the_filtered_capability(): void {
		add_filter(
			'perffeed_capability',
			static function () {
				return 'edit_products';
			}
		);
		wp_get_current_user()->add_cap( 'edit_products' );
		Screen::add_menu();
		global $submenu;
		$entries = wp_list_filter( $submenu['woocommerce'], array( 2 => 'perffeed' ) );
		$this->assertCount( 1, $entries );
		$this->assertSame( 'edit_products', reset( $entries )[1] );
	}

	public function test_a_subscriber_is_refused(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		Screen::add_menu();
		$this->assertFalse( current_user_can( \Performant\ProductFeedDiagnostics\Plugin::capability() ) );
		global $submenu;
		$this->assertEmpty( wp_list_filter( $submenu['woocommerce'] ?? array(), array( 2 => 'perffeed' ) ) );
	}

	/**
	 * The notice class follows the header colour.
	 */
	public function test_empty_state_is_a_grey_notice_with_check_now(): void {
		$html = $this->html();
		$this->assertStringContainsString( 'notice-info', $html );
		$this->assertStringContainsString( 'Nothing checked yet.', $html );
		$this->assertMatchesRegularExpression( '/id="perffeed-check" class="button button-primary">/', $html );
		$this->assertMatchesRegularExpression( '/id="perffeed-cancel" class="button" hidden/', $html );
	}

	public function test_green_line_and_escaping(): void {
		update_option(
			Run::LAST,
			array(
				'started'  => '2026-01-01 00:00:00',
				'finished' => '2026-01-01 00:01:00',
				'done'     => 3,
				'total'    => 3,
			)
		);
		$html = $this->html();
		$this->assertStringContainsString( 'notice-success', $html );
		$this->assertStringContainsString( '3 products checked.', $html );

		update_option(
			Run::LAST,
			array(
				'stopped' => 'error',
				'message' => '<script>x</script>',
				'done'    => 1,
				'total'   => 3,
			)
		);
		$html = $this->html();
		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_red_line(): void {
		update_option( Lifecycle::ERROR_OPT, 'boom <b>' );
		delete_option( Lifecycle::VERSION_OPT );
		$html = $this->html();
		delete_option( Lifecycle::ERROR_OPT );
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringNotContainsString( 'boom <b>', $html );
	}

	public function test_cleaned_state_renders_no_button(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The cleaned line is for multisite.' );
		}
		update_site_option( 'perffeed_cleaned', 1 );
		$html = $this->html();
		delete_site_option( 'perffeed_cleaned' );
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringNotContainsString( '<button', $html );
	}

	public function test_a_running_check_shows_progress_and_cancel(): void {
		\Performant\ProductFeedDiagnostics\Jobs\CheckJob::start( false );
		$html = $this->html();
		$this->assertStringContainsString( 'id="perffeed-check" class="button button-primary" hidden', $html );
		$this->assertMatchesRegularExpression( '/id="perffeed-cancel" class="button">/', $html );
		$this->assertStringContainsString( 'products checked', $html );
		\Performant\ProductFeedDiagnostics\Jobs\CheckJob::cancel();
	}

	public function test_loading_the_screen_runs_ensure_and_revive_and_stays_within_budget(): void {
		global $wpdb;
		wp_get_theme()->get( 'Name' ); // A real admin request has read the theme and the active plugins before the screen starts.
		wp_get_active_and_valid_plugins();
		is_multisite() && wp_get_active_network_plugins();
		$before = $wpdb->num_queries;
		Screen::load();
		$html = $this->html();
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
		$this->assertStringContainsString( 'perffeed-header', $html );
	}

	/**
	 * F1 step 8: loading the screen resumes a dead run, the same way a status request does.
	 */
	public function test_loading_the_screen_resumes_a_dead_run(): void {
		\Performant\ProductFeedDiagnostics\Jobs\CheckJob::start();
		$run = \Performant\ProductFeedDiagnostics\Jobs\Run::read();
		$this->assertNotNull( $run, 'The check did not start.' );
		$id = array( (string) $run['id'] );

		$run['current'] = 99;
		\Performant\ProductFeedDiagnostics\Jobs\Run::write( $run );
		\Performant\ProductFeedDiagnostics\Core\Jobs::remove( \Performant\ProductFeedDiagnostics\Jobs\CheckJob::HOOK, $id );
		$this->assertFalse( \Performant\ProductFeedDiagnostics\Core\Jobs::pending( \Performant\ProductFeedDiagnostics\Jobs\CheckJob::HOOK, $id ) );

		Screen::load();

		$this->assertTrue( \Performant\ProductFeedDiagnostics\Core\Jobs::pending( \Performant\ProductFeedDiagnostics\Jobs\CheckJob::HOOK, $id ) );
		\Performant\ProductFeedDiagnostics\Jobs\CheckJob::cancel();
	}

	public function test_the_script_loads_on_our_screen_only(): void {
		wp_dequeue_script( 'perffeed-screen' );
		Screen::add_menu();
		$hook = get_plugin_page_hookname( 'perffeed', 'woocommerce' );
		Screen::enqueue( 'edit.php' );
		Screen::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'perffeed-screen', 'enqueued' ) );
		Screen::enqueue( $hook );
		$this->assertTrue( wp_script_is( 'perffeed-screen', 'enqueued' ) );
	}
}
