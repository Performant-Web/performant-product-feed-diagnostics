<?php
/**
 * Lifecycle: the two tables, their version, activation and uninstall.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers SPEC §9, §11 and §14 for the tables.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Real tables, so SHOW TABLES and SHOW INDEX see them.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->wipe();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		$this->wipe();
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::items_table() . ', ' . Lifecycle::problems_table() ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perffeed_db_version', 'perffeed_table_error', 'perffeed_settings', 'perffeed_run', 'perffeed_last_run', 'perffeed_log' ) as $option ) {
			delete_option( $option );
		}
	}

	private function exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB
	}

	private function indexes( string $table ): array {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB
			$out[ $row['Key_name'] ][ (int) $row['Seq_in_index'] ] = $row['Column_name'] . ( $row['Non_unique'] ? '' : '!' );
		}
		return array_map( 'array_values', $out );
	}

	public function test_install_creates_tables_columns_and_indexes() {
		$this->assertSame( '', Lifecycle::install() );
		$this->assertSame( '', Lifecycle::install() );
		global $wpdb;
		$this->assertSame(
			array( 'item_id', 'product_id', 'kind', 'errors', 'warnings', 'checked' ),
			$wpdb->get_col( 'SHOW COLUMNS FROM ' . Lifecycle::items_table() ) // phpcs:ignore WordPress.DB
		);
		$this->assertSame( array( 'id', 'item_id', 'product_id', 'rule', 'level', 'detail' ), $wpdb->get_col( 'SHOW COLUMNS FROM ' . Lifecycle::problems_table() ) ); // phpcs:ignore WordPress.DB
		$this->assertSame(
			array(
				'PRIMARY'          => array( 'item_id!' ),
				'product_item'     => array( 'product_id', 'item_id' ),
				'errors_product'   => array( 'errors', 'product_id' ),
				'warnings_product' => array( 'warnings', 'product_id' ),
				'checked'          => array( 'checked' ),
			),
			$this->indexes( Lifecycle::items_table() )
		);
		$this->assertSame(
			array(
				'PRIMARY'      => array( 'id!' ),
				'item_rule'    => array( 'item_id!', 'rule!' ),
				'rule_product' => array( 'rule', 'product_id' ),
				'product_id'   => array( 'product_id' ),
			),
			$this->indexes( Lifecycle::problems_table() )
		);
		$this->assertSame( 1, (int) get_option( 'perffeed_db_version' ) );
	}

	public function test_db_version_is_the_only_autoloaded_option() {
		global $wpdb;
		Lifecycle::install();
		$this->wipe_cache();
		$autoloaded = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'perffeed\\_%' AND autoload IN ('yes','on','auto-on','auto')" ); // phpcs:ignore WordPress.DB
		$this->assertSame( array( 'perffeed_db_version' ), $autoloaded );
	}

	private function wipe_cache(): void {
		wp_cache_flush();
	}

	public function test_ensure_costs_no_query_when_current_and_installs_when_missing() {
		global $wpdb;
		Lifecycle::install();
		get_option( 'perffeed_db_version' );
		Lifecycle::cleaned(); // On a network: one query once per request (SPEC §11).
		$before = $wpdb->num_queries;
		$this->assertSame( '', Lifecycle::ensure() );
		$this->assertSame( $before, $wpdb->num_queries );

		delete_option( 'perffeed_db_version' );
		$this->assertSame( '', Lifecycle::ensure() );
		$this->assertSame( 1, (int) get_option( 'perffeed_db_version' ) );
	}

	public function test_failed_creation_is_recorded_and_retried() {
		$reject = static function ( $query ) {
			return false !== strpos( $query, 'CREATE TABLE' ) && false !== strpos( $query, 'perffeed_problems' ) ? 'SELECT 1' : $query;
		};
		add_filter( 'query', $reject );
		$error = Lifecycle::install();
		$this->assertNotSame( '', $error );
		$this->assertSame( $error, get_option( 'perffeed_table_error' ) );
		$this->assertFalse( get_option( 'perffeed_db_version' ) );

		remove_filter( 'query', $reject );
		$this->assertSame( '', Lifecycle::ensure() );
		$this->assertFalse( get_option( 'perffeed_table_error' ) );
		$this->assertTrue( $this->exists( Lifecycle::problems_table() ) );
	}

	public function test_activation_keeps_existing_version_and_rows() {
		global $wpdb;
		Lifecycle::install();
		$item    = array(
			'item_id'    => 7,
			'product_id' => 7,
			'kind'       => 'simple',
			'checked'    => '2026-01-01 00:00:00',
		);
		$problem = array(
			'item_id'    => 7,
			'product_id' => 7,
			'rule'       => 'x',
			'level'      => 'error',
		);
		$wpdb->insert( Lifecycle::items_table(), $item ); // phpcs:ignore WordPress.DB
		$wpdb->insert( Lifecycle::problems_table(), $problem ); // phpcs:ignore WordPress.DB
		Lifecycle::activate( false );
		$this->assertSame( 1, (int) get_option( 'perffeed_db_version' ) );
		$this->assertSame( '1', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::items_table() ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( '1', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::problems_table() ) ); // phpcs:ignore WordPress.DB
	}

	public function test_network_activation_installs_nothing() {
		Lifecycle::activate( true );
		$this->assertFalse( $this->exists( Lifecycle::items_table() ) );
	}

	public function test_uninstall_removes_everything() {
		Lifecycle::install();
		$this->set_options( false );
		Lifecycle::uninstall();
		$this->assertFalse( $this->exists( Lifecycle::items_table() ) );
		$this->assertFalse( $this->exists( Lifecycle::problems_table() ) );
		foreach ( array( 'perffeed_settings', 'perffeed_db_version', 'perffeed_run', 'perffeed_last_run', 'perffeed_table_error', 'perffeed_log' ) as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
	}

	public function test_uninstall_keeps_data_when_asked() {
		Lifecycle::install();
		$this->set_options( true );
		Lifecycle::uninstall();
		$this->assertTrue( $this->exists( Lifecycle::items_table() ) );
		$this->assertTrue( $this->exists( Lifecycle::problems_table() ) );
		foreach ( array( 'perffeed_settings', 'perffeed_db_version', 'perffeed_last_run', 'perffeed_log' ) as $option ) {
			$this->assertNotFalse( get_option( $option ), $option );
		}
		$this->assertFalse( get_option( 'perffeed_run' ) );
		$this->assertFalse( get_option( 'perffeed_table_error' ) );
	}

	private function set_options( bool $keep ): void {
		update_option( 'perffeed_settings', wp_json_encode( array( 'keep_data' => $keep ) ), false );
		update_option( 'perffeed_run', 'x', false );
		update_option( 'perffeed_last_run', 'x', false );
		update_option( 'perffeed_table_error', 'x', false );
		update_option( 'perffeed_log', '[]', false );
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
}
