<?php
/**
 * The screen's query budget under the large fixture (SPEC §10).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Admin\Screen;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB -- Counting rows of our own tables in a test.

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
require_once dirname( __DIR__ ) . '/fixtures/items/ItemsFixture.php';

/**
 * 14 queries of ours or fewer on a single site and 16 on multisite, at 5,000 and at 50,000 rows;
 * the time is reported, not asserted. The numbers are the lead's (2026-12-24, SPEC §10).
 */
class ScreenBudgetTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::install();
		ItemsFixture::reset();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( 'manage_woocommerce', 'edit_products', 'edit_others_products', 'edit_published_products' ) as $cap ) {
			wp_get_current_user()->add_cap( $cap );
		}
		update_option( Run::LAST, array( 'finished' => time() ) );
	}

	public function tear_down(): void {
		$_GET = array();
		remove_all_filters( 'query' );
		ItemsFixture::reset();
		delete_option( Run::LAST );
		parent::tear_down();
	}

	public function test_fixture_shape_at_5000_rows(): void {
		global $wpdb;
		$made  = ItemsFixture::build( 5000 );
		$items = Lifecycle::items_table();
		$probs = Lifecycle::problems_table();
		$this->assertSame( 5000, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$items}" ) );
		$this->assertSame( 10000, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$probs}" ) );
		$this->assertSame( 2500, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$items} WHERE kind = 'simple'" ) );
		$this->assertSame( 2500, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$items} WHERE kind = 'variation'" ) );
		$this->assertSame( 50, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$items} i LEFT JOIN {$wpdb->posts} p ON p.ID = i.product_id WHERE p.ID IS NULL" ) );
		$this->assertCount( 50, $made['deleted'] );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation') AND post_title = ''" ) );

		ItemsFixture::reset();
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$items}" ) );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$probs}" ) );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_name LIKE 'perffeed-items-%'" ) );
	}

	public function test_screen_budget_at_5000_rows(): void {
		$made = ItemsFixture::build( 5000 );
		$this->measure( 5000, true, $made['deleted'] );
	}

	public function test_screen_budget_at_50000_rows(): void {
		ItemsFixture::build( 50000 );
		$this->measure( 50000, false, array() );
	}

	public function test_search_budget_at_5000_rows(): void {
		ItemsFixture::build( 5000 );
		$this->measure_search( 5000 );
	}

	public function test_search_budget_at_50000_rows(): void {
		ItemsFixture::build( 50000 );
		$this->measure_search( 50000 );
	}

	/**
	 * Render the Problems tab with a search that matches 200 products: one more query, no product object, nothing written.
	 *
	 * @param int $rows Item rows built.
	 */
	private function measure_search( int $rows ): void {
		global $wpdb;
		$text    = 'Items fixture product 1';
		$matches = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM (SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_title LIKE %s LIMIT 200) m", $wpdb->esc_like( $text ) . '%' ) );
		$this->assertSame( 200, $matches, 'The search text must match at least 200 products.' );
		$loaded = 0;
		add_filter(
			'woocommerce_product_class',
			static function ( $product_class ) use ( &$loaded ) {
				++$loaded;
				return $product_class;
			}
		);
		$before = ReadOnlyChecksum::take();
		$html   = $this->render(
			$rows,
			'search',
			array(
				'tab'  => 'problems',
				'view' => 'all',
				's'    => $text,
			)
		);
		$this->assertStringContainsString( 'Clear search', $html );
		$this->assertSame( 0, $loaded, 'No product object is loaded.' );
		$this->assertSame( $before, ReadOnlyChecksum::take() );
	}

	/**
	 * Render the screen's views and check the query budget and, at 5,000 rows, the names.
	 *
	 * @param int   $rows        Item rows built.
	 * @param bool  $check_names Whether to check names and the deleted-product text.
	 * @param int[] $deleted     Products whose posts were deleted; the names check needs at least one.
	 */
	private function measure( int $rows, bool $check_names, array $deleted ): void {
		$last  = (int) ceil( $rows / 50 );
		$views = array(
			'default page'      => array(),
			'errors, last page' => array( 'paged' => (string) $last ),
		);
		if ( $check_names ) {
			$views['page of a deleted product'] = array( 'paged' => (string) $this->page_of_product( $deleted[0] ) );
		}
		foreach ( $views as $label => $get ) {
			$html = $this->render( $rows, $label, $get );
			$this->assertSame( 50, preg_match_all( "/<th class='product column-product/", $html ), $label );
			if ( ! $check_names ) {
				continue;
			}
			$this->assertStringContainsString( 'Items fixture product ', $html, $label );
			$this->assertStringContainsString( 'Size: S', $html, $label );
			if ( 'page of a deleted product' === $label ) {
				$this->assertStringContainsString( sprintf( 'Product #%d (no longer exists)', $deleted[0] ), $html, $label );
			}
		}
	}

	/**
	 * The 1-based page that holds the first row of a product: rows sort by product_id DESC, item_id ASC.
	 *
	 * @param int $product_id The product.
	 */
	private function page_of_product( int $product_id ): int {
		global $wpdb;
		$ahead = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Lifecycle::items_table() . ' WHERE product_id > %d', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Our table.
		return intdiv( $ahead, 50 ) + 1;
	}

	/**
	 * Render the screen with a request and count our queries.
	 *
	 * @param int    $rows  Item rows built.
	 * @param string $label What is rendered.
	 * @param array  $get   The request.
	 */
	private function render( int $rows, string $label, array $get ): string {
		$_GET    = $get + array( 'page' => 'perffeed' );
		$queries = array();
		$user    = get_current_user_id();
		wp_cache_flush();
		wp_set_current_user( 0 );
		wp_set_current_user( $user ); // A real request has the user loaded before the screen starts.
		is_super_admin();
		delete_option( 'perffeed_settings' );
		update_option( Run::LAST, array( 'finished' => time() ) );
		$src = dirname( __DIR__, 2 ) . '/src/';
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
		$start = microtime( true );
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		$ms   = ( microtime( true ) - $start ) * 1000;
		remove_all_filters( 'query' );
		fwrite( STDERR, sprintf( "screen %d rows, %s: %.0f ms\n", $rows, $label, $ms ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$budget = ( isset( $get['s'] ) ? 1 : 0 ) + ( is_multisite() ? 16 : 14 );
		// A capture that saw nothing would pass the budget below, so require at least one query first.
		$this->assertGreaterThan( 0, count( $queries ), "No queries were captured for {$label}." );
		$this->assertLessThanOrEqual( $budget, count( $queries ), implode( "\n", $queries ) );
		return $html;
	}
}
