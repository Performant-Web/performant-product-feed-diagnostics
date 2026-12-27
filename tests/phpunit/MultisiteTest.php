<?php
/**
 * Multisite: separate sites, tables on first use, a deleted site, network deactivation, a site without WooCommerce.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Admin\Screen;
use Performant\ProductFeedDiagnostics\Core\Jobs;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Plugin;
use Performant\ProductFeedDiagnostics\Recheck;
use Performant\ProductFeedDiagnostics\Schedule;
use Performant\ProductFeedDiagnostics\Sources;
use WC_Product_Simple;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- test-only lookups.

/**
 * Covers SPEC §11 (Multisite).
 *
 * @group multisite
 */
class MultisiteTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		// Real tables, so SHOW TABLES sees them.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Jobs::register( 'check', array( 'products' => 50, 'items' => 200, 'seconds' => 20 ) ); // phpcs:ignore
		Jobs::use_runner( Jobs::WP );
	}

	public function tear_down() {
		Jobs::use_runner( null );
		remove_action( 'transition_post_status', array( Recheck::class, 'on_transition' ), 10 );
		remove_action( 'before_delete_post', array( Recheck::class, 'on_delete' ), 10 );
		remove_all_filters( 'query' );
		parent::tear_down();
	}

	private function exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	private function rows( string $table ): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	private function product( string $status = 'publish' ): int {
		$p = new WC_Product_Simple();
		$p->set_name( 'Product ' . wp_generate_password( 6, false ) );
		$p->set_regular_price( '10' );
		$p->set_status( $status );
		return $p->save();
	}

	/**
	 * A finished check on the current site, over a few products.
	 */
	private function run_check(): void {
		$this->product();
		$this->product();
		$this->assertSame( 202, CheckJob::start()['status'] );
		CheckJob::batch( (string) Run::read()['id'] );
	}

	public function test_sites_keep_separate_tables_and_settings(): void {
		$a = self::factory()->blog->create();
		$b = self::factory()->blog->create();
		foreach ( array( $a, $b ) as $id ) {
			switch_to_blog( $id );
			Lifecycle::install();
			restore_current_blog();
		}

		switch_to_blog( $a );
		$this->run_check();
		$this->assertNotWPError( Sources::save( array( 'keep_data' => true ) ) );
		$this->assertGreaterThan( 0, $this->rows( Lifecycle::items_table() ) );
		restore_current_blog();

		switch_to_blog( $b );
		$this->assertSame( 0, $this->rows( Lifecycle::items_table() ) );
		$this->assertSame( 0, $this->rows( Lifecycle::problems_table() ) );
		$this->assertSame( false, Sources::settings()['keep_data'] );
		$this->run_check();
		restore_current_blog();

		switch_to_blog( $a );
		$this->assertSame( true, Sources::settings()['keep_data'] );
		restore_current_blog();
		switch_to_blog( $b );
		$this->assertSame( false, Sources::settings()['keep_data'] );
		restore_current_blog();
	}

	public function test_older_site_gets_tables_when_our_screen_opens(): void {
		$id = self::factory()->blog->create();
		global $wpdb;
		$items = $wpdb->get_blog_prefix( $id ) . 'perffeed_items';
		// DDL outlives a test's rollback, and a blog id is reused.
		$wpdb->query( "DROP TABLE IF EXISTS {$items}, " . $wpdb->get_blog_prefix( $id ) . 'perffeed_problems' );
		switch_to_blog( $id );
		$this->assertFalse( $this->exists( $items ) );

		// The hooks only exist in admin; without them the guard below proves nothing.
		set_current_screen( 'edit-product' );
		Recheck::register();
		$this->assertNotFalse( has_action( 'transition_post_status', array( Recheck::class, 'on_transition' ) ) );
		$this->assertNotFalse( has_action( 'before_delete_post', array( Recheck::class, 'on_delete' ) ) );

		$product = $this->product();
		wp_trash_post( $product );
		wp_delete_post( $product, true );
		Recheck::flush();
		$this->assertFalse( $this->exists( $items ) );
		$this->assertFalse( get_option( 'perffeed_db_version', false ) );

		Screen::load();
		$this->assertTrue( $this->exists( $items ) );
		$this->assertNotFalse( get_option( 'perffeed_db_version', false ) );
		restore_current_blog();
	}

	public function test_a_site_without_woocommerce_has_no_hooks(): void {
		$hooks = array( 'admin_menu', 'rest_api_init', 'transition_post_status', 'before_delete_post', CheckJob::HOOK );
		global $wp_filter;
		$saved = array();
		foreach ( $hooks as $hook ) {
			$saved[ $hook ] = $wp_filter[ $hook ] ?? null;
			unset( $wp_filter[ $hook ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		}
		try {
			Plugin::wire( false );
			foreach ( $hooks as $hook ) {
				$this->assertFalse( has_action( $hook ), $hook . ' has a callback.' );
			}
			Plugin::wire( true );
			$this->assertNotFalse( has_action( 'rest_api_init' ) );
			$this->assertNotFalse( has_action( CheckJob::HOOK ) );
		} finally {
			foreach ( $hooks as $hook ) {
				unset( $wp_filter[ $hook ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				if ( null !== $saved[ $hook ] ) {
					$wp_filter[ $hook ] = $saved[ $hook ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				}
			}
		}
	}

	/**
	 * Site hooks, on a network only.
	 */
	public function test_multisite_site_hooks() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$network_active = static function () {
			return array(
				plugin_basename( PERFFEED_FILE ) => time(),
				'woocommerce/woocommerce.php'    => time(),
			);
		};
		add_filter( 'pre_site_option_active_sitewide_plugins', $network_active );
		$id = self::factory()->blog->create();
		switch_to_blog( $id );
		$this->assertTrue( $this->exists( Lifecycle::items_table() ) );
		restore_current_blog();
		wp_delete_site( $id );
		global $wpdb;
		$this->assertFalse( $this->exists( $wpdb->get_blog_prefix( $id ) . 'perffeed_items' ) );
		remove_filter( 'pre_site_option_active_sitewide_plugins', $network_active );

		$id2 = self::factory()->blog->create();
		$this->assertFalse( $this->exists( $wpdb->get_blog_prefix( $id2 ) . 'perffeed_items' ) );
	}

	public function test_network_deactivation(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$other = self::factory()->blog->create();
		$this->assertSame( 202, CheckJob::start()['status'] );
		switch_to_blog( $other );
		Lifecycle::install();
		$this->assertSame( 202, CheckJob::start()['status'] );
		restore_current_blog();
		Lifecycle::deactivate( true );
		$this->assertNull( Run::raw() );
		switch_to_blog( $other );
		$this->assertNull( Run::raw() );
		$this->assertSame( 'cancelled', get_option( Run::LAST )['stopped'] );
		restore_current_blog();
		$this->assertSame( 'cancelled', get_option( Run::LAST )['stopped'] );
	}

	public function test_network_deactivation_removes_each_scheduled_start(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$other = self::factory()->blog->create();
		Lifecycle::install();
		Schedule::apply( 'daily' );
		switch_to_blog( $other );
		Lifecycle::install();
		Schedule::apply( 'daily' );
		restore_current_blog();

		Lifecycle::deactivate( true );

		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( 'start' ) ) );
		switch_to_blog( $other );
		$this->assertFalse( Jobs::pending( CheckJob::HOOK, array( 'start' ) ) );
		restore_current_blog();
	}
}
