<?php
/**
 * The plugin changes no product, post, term or option but its own, and adds no file or rewrite rule
 * (SPEC §6 Must never 3 and 4, §12).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Cli;
use Performant\ProductFeedDiagnostics\Core\Lock;
use Performant\ProductFeedDiagnostics\Jobs\Batch;
use Performant\ProductFeedDiagnostics\Jobs\CheckJob;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Recheck;
use WP_CLI;
use WP_CLI_Exit;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/feed-lab/FeedLab.php';

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification, WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test-only.

/**
 * Snapshot, run a path, snapshot again.
 */
class ReadOnlyTest extends WP_UnitTestCase {

	/**
	 * What FeedLab::build() returned.
	 *
	 * @var array
	 */
	private $lab = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::install();
		WP_CLI::reset();
		$this->lab = FeedLab::build();
	}

	public function tear_down(): void {
		remove_all_filters( 'wp_die_handler' );
		remove_all_filters( 'wp_redirect' );
		$_GET = array();
		FeedLab::reset();
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::items_table() );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::problems_table() );
		parent::tear_down();
	}

	/**
	 * Assert two snapshots are the same, naming the table that differs.
	 *
	 * @param array $before First snapshot.
	 * @param array $after  Second snapshot.
	 */
	private function assert_unchanged( array $before, array $after ): void {
		foreach ( $before['tables'] as $table => $hash ) {
			$this->assertSame( $hash, $after['tables'][ $table ], "The {$table} table changed." );
		}
		$this->assertSame( $before['files'], $after['files'], 'The uploads folder changed.' );
		$this->assertSame( $before['rewrite'], $after['rewrite'], 'The rewrite rules changed.' );
	}

	public function test_a_whole_check_run_changes_nothing(): void {
		$before = ReadOnlyChecksum::take();
		$this->assertSame( 202, CheckJob::start( false )['status'] );
		$token = CheckJob::take_cli_token();
		$this->assertNotNull( $token );
		$id = (string) Run::read()['id'];
		try {
			do {
				$outcome = ( new Batch() )->run( $id, $token, false );
			} while ( 'more' === $outcome );
		} finally {
			Lock::release( CheckJob::JOB, $token );
		}
		$this->assertSame( 'ended', $outcome );
		$this->assertGreaterThan( 0, get_option( Run::LAST )['done'] );
		$this->assert_unchanged( $before, ReadOnlyChecksum::take() );
	}

	public function test_the_check_this_product_link_changes_nothing(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( 'edit_products', 'edit_others_products', 'edit_published_products' ) as $cap ) {
			wp_get_current_user()->add_cap( $cap );
		}
		$pid              = $this->lab['variable']['product'];
		$before           = ReadOnlyChecksum::take();
		$_GET['product']  = (string) $pid;
		$_GET['_wpnonce'] = wp_create_nonce( Recheck::ACTION . '_' . $pid );
		$_REQUEST         = $_GET;
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new \RuntimeException( 'redirect:' . $location );
			}
		);
		try {
			Recheck::handle();
			$this->fail( 'The handler did not redirect.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringStartsWith( 'redirect:', $e->getMessage() );
		}
		$this->assertGreaterThan( 0, \Performant\ProductFeedDiagnostics\Items::count() );
		$this->assert_unchanged( $before, ReadOnlyChecksum::take() );
	}

	public function test_check_product_on_the_command_line_changes_nothing(): void {
		$before = ReadOnlyChecksum::take();
		try {
			( new Cli() )->check( array(), array( 'product' => (string) $this->lab['variable']['product'] ) );
		} catch ( WP_CLI_Exit $e ) {
			$this->fail( 'The command exited with ' . $e->getCode() );
		}
		$this->assertGreaterThan( 0, \Performant\ProductFeedDiagnostics\Items::count() );
		$this->assert_unchanged( $before, ReadOnlyChecksum::take() );
	}

	public function test_the_checksum_sees_a_real_write(): void {
		$before = ReadOnlyChecksum::take();
		update_post_meta( $this->lab['clean']['product'], '_some_other_plugin_value', 'x' );
		$after = ReadOnlyChecksum::take();
		$this->assertNotSame( $before['tables']['postmeta'], $after['tables']['postmeta'] );
		$this->assertSame( $before['tables']['posts'], $after['tables']['posts'] );
	}
}
