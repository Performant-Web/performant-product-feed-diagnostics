<?php
/**
 * The network cleanup, the perffeed_cleaned guard and uninstall's skip (SPEC §8 F6, §14).
 *
 * @package Performant\ProductFeedDiagnostics
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Arrays.ArrayDeclarationSpacing -- Test fixtures on our own tables.

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Cli;
use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Recheck;
use WP_CLI;
use WP_CLI_Exit;
use WP_UnitTestCase;

/**
 * Multisite tests skip on the single-site leg.
 */
class CleanupTest extends WP_UnitTestCase {

	/**
	 * Site IDs: plain, keep-data, running.
	 *
	 * @var int[]
	 */
	private $sites = array();

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		WP_CLI::reset();
	}

	public function tear_down(): void {
		delete_site_option( 'perffeed_cleaned' );
		foreach ( $this->sites as $id ) {
			wp_delete_site( $id );
		}
		parent::tear_down();
	}

	private function need_multisite(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
	}

	/**
	 * Three sites with tables and a row each; the second keeps data, the third has a run in progress.
	 */
	private function build(): void {
		foreach ( array( 'plain', 'keep', 'running' ) as $kind ) {
			$id            = self::factory()->blog->create();
			$this->sites[] = $id;
			switch_to_blog( $id );
			Lifecycle::install();
			Items::write( 11, 11, 'simple', array( array( 'rule' => 'gtin-format', 'level' => 'error', 'detail' => '' ) ), '2026-01-01 00:00:00' );
			if ( 'keep' === $kind ) {
				update_option( Lifecycle::SETTINGS_OPT, wp_json_encode( array( 'keep_data' => true ) ) );
			}
			if ( 'running' === $kind ) {
				Run::create( $this->run_fields() );
			}
			restore_current_blog();
		}
	}

	/**
	 * A run in progress.
	 *
	 * @return array<string, mixed>
	 */
	private function run_fields(): array {
		return array(
			'id'      => 'abc',
			'total'   => 5,
			'done'    => 1,
			'items'   => 1,
			'started' => '2026-01-01 00:00:00',
			'seq'     => 0,
		);
	}

	private function has_table( int $site, string $name ): bool {
		global $wpdb;
		$table = $wpdb->get_blog_prefix( $site ) . $name;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	private function rows( int $site ): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->get_blog_prefix( $site ) . 'perffeed_items' );
	}

	public function test_cleanup_network_walks_every_site(): void {
		$this->need_multisite();
		$this->build();
		global $wpdb;
		$before = array();
		foreach ( $this->sites as $id ) {
			$before[ $id ] = $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->get_blog_prefix( $id ) . 'posts' ) . '|' . $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->get_blog_prefix( $id ) . 'postmeta' ) . '|' . $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->get_blog_prefix( $id ) . 'terms' );
		}
		$ticks  = 0;
		$result = Lifecycle::cleanup_network(
			static function () use ( &$ticks ) {
				++$ticks;
			}
		);
		$this->assertSame( 1, $result['kept'] );
		$this->assertGreaterThanOrEqual( 3, $result['sites'] );
		$this->assertSame( $result['sites'], $ticks );
		$this->assertNotEmpty( get_site_option( 'perffeed_cleaned' ) );

		foreach ( array( 0, 2 ) as $i ) {
			$id = $this->sites[ $i ];
			$this->assertFalse( $this->has_table( $id, 'perffeed_items' ) );
			$this->assertFalse( $this->has_table( $id, 'perffeed_problems' ) );
			$this->assertSame( array(), $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->get_blog_prefix( $id )}options WHERE option_name LIKE %s", 'perffeed\_%' ) ) );
		}
		$keep = $this->sites[1];
		$this->assertTrue( $this->has_table( $keep, 'perffeed_items' ) );
		$this->assertTrue( $this->has_table( $keep, 'perffeed_problems' ) );
		switch_to_blog( $keep );
		$this->assertNotFalse( get_option( Lifecycle::SETTINGS_OPT ) );
		$this->assertNotFalse( get_option( Lifecycle::VERSION_OPT ) );
		restore_current_blog();
		foreach ( $this->sites as $id ) {
			$this->assertSame( $before[ $id ], $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->get_blog_prefix( $id ) . 'posts' ) . '|' . $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->get_blog_prefix( $id ) . 'postmeta' ) . '|' . $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->get_blog_prefix( $id ) . 'terms' ) );
		}
	}

	public function test_cancels_a_running_check_on_a_keep_data_site(): void {
		$this->need_multisite();
		$this->build();
		switch_to_blog( $this->sites[1] );
		Run::create( $this->run_fields() );
		restore_current_blog();
		Lifecycle::cleanup_network();
		switch_to_blog( $this->sites[1] );
		$this->assertFalse( get_option( 'perffeed_run' ) );
		$last = get_option( Run::LAST );
		$this->assertSame( 'cancelled', $last['stopped'] ?? '' );
		restore_current_blog();
	}

	public function test_writes_do_nothing_while_cleaned(): void {
		$this->need_multisite();
		$this->build();
		$keep = $this->sites[1];
		switch_to_blog( $keep );
		$this->assertTrue( Items::ready() );
		update_site_option( 'perffeed_cleaned', time() );
		$this->assertFalse( Items::ready() );
		Recheck::flush();
		$post = self::factory()->post->create( array( 'post_type' => 'product' ) );
		wp_trash_post( $post );
		Recheck::flush();
		$this->assertSame( 1, $this->rows( $keep ) );
		restore_current_blog();

		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->get_blog_prefix( $this->sites[0] ) . 'perffeed_items' );
		switch_to_blog( $this->sites[0] );
		delete_option( Lifecycle::VERSION_OPT );
		$this->assertNotSame( '', Lifecycle::ensure() );
		$this->assertFalse( $this->has_table( $this->sites[0], 'perffeed_items' ) );
		restore_current_blog();

		$active = static function () {
			return array(
				plugin_basename( PERFFEED_FILE ) => time(),
				'woocommerce/woocommerce.php'    => time(),
			);
		};
		add_filter( 'pre_site_option_active_sitewide_plugins', $active );
		$id            = self::factory()->blog->create();
		$this->sites[] = $id;
		remove_filter( 'pre_site_option_active_sitewide_plugins', $active );
		$this->assertFalse( $this->has_table( $id, 'perffeed_items' ) );
	}

	public function test_activation_clears_the_option(): void {
		$this->need_multisite();
		update_site_option( 'perffeed_cleaned', time() );
		Lifecycle::activate( true );
		$this->assertFalse( get_site_option( 'perffeed_cleaned' ) );
	}

	public function test_uninstall_skips_the_walk_while_cleaned(): void {
		$this->need_multisite();
		$this->build();
		update_site_option( 'perffeed_cleaned', time() );
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'x' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own constant.
		}
		include dirname( __DIR__, 2 ) . '/uninstall.php';
		$this->assertTrue( $this->has_table( $this->sites[1], 'perffeed_items' ) );
		$this->assertTrue( $this->has_table( $this->sites[0], 'perffeed_items' ) );
		$this->assertFalse( get_site_option( 'perffeed_cleaned' ) );
	}

	/**
	 * Exit code of the cleanup command.
	 *
	 * @param array $assoc Options.
	 */
	private function run_cleanup( array $assoc ): int {
		WP_CLI::reset();
		try {
			( new Cli() )->cleanup( array(), $assoc );
		} catch ( WP_CLI_Exit $e ) {
			return $e->getCode();
		}
		return 0;
	}

	public function test_command_needs_network_flag_and_a_network(): void {
		$this->assertSame( 2, $this->run_cleanup( array() ) );
		if ( ! is_multisite() ) {
			$this->assertSame( 2, $this->run_cleanup( array( 'network' => true ) ) );
		} else {
			$this->assertSame( 0, $this->run_cleanup( array( 'network' => true ) ) );
			$this->assertNotEmpty( WP_CLI::$successes );
		}
	}
}
