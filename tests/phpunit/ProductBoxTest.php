<?php
/**
 * The product box (SPEC §8 F4).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Admin\ProductBox;
use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Recheck;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Every state of the box, with its exact text.
 */
class ProductBoxTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::install();
		$this->wipe();
		$this->reset_meta_boxes();
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		// The suite's roles do not carry WooCommerce's product capabilities, so grant them as RecheckProductTest does.
		foreach ( array( 'edit_products', 'edit_others_products', 'edit_published_products' ) as $cap ) {
			wp_get_current_user()->add_cap( $cap );
		}
	}

	/**
	 * Empty add_meta_box()'s registrations so one test's box cannot show in the next.
	 */
	private function reset_meta_boxes(): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- add_meta_box() keeps its registrations in this global; tests reset it.
		$GLOBALS['wp_meta_boxes'] = array();
	}

	public function tear_down(): void {
		$_GET = array();
		remove_all_filters( 'perffeed_max_items' );
		// A test may have dropped the tables to make creation fail; put them back before the wipe.
		Lifecycle::install();
		$this->wipe();
		delete_site_option( Lifecycle::CLEANED_OPT );
		$this->reset_meta_boxes();
		parent::tear_down();
	}

	/**
	 * The box add() registered on the product screen, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	private function registered_box(): ?array {
		global $wp_meta_boxes;
		return $wp_meta_boxes['product']['normal']['low']['perffeed-product-box'] ?? null;
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::items_table() ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'DELETE FROM ' . Lifecycle::problems_table() ); // phpcs:ignore WordPress.DB
	}

	private function simple( string $status = 'publish', string $price = '' ): int {
		$p = new WC_Product_Simple();
		$p->set_name( 'Box ' . wp_generate_password( 6, false ) );
		$p->set_status( $status );
		if ( '' !== $price ) {
			$p->set_regular_price( $price );
		}
		return $p->save();
	}

	/**
	 * A published variable product with enabled variations.
	 *
	 * @param int $n How many.
	 * @return array{int, int[]}
	 */
	private function variable( int $n ): array {
		$p = new WC_Product_Variable();
		$p->set_name( 'Var ' . wp_generate_password( 6, false ) );
		$p->set_status( 'publish' );
		$pid = $p->save();
		$ids = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$v = new WC_Product_Variation();
			$v->set_parent_id( $pid );
			$v->set_regular_price( '5' );
			$v->set_status( 'publish' );
			$ids[] = $v->save();
		}
		return array( $pid, $ids );
	}

	private function html( int $id ): string {
		ob_start();
		ProductBox::render( get_post( $id ) );
		return html_entity_decode( (string) ob_get_clean(), ENT_QUOTES );
	}

	private function add_problems( int $item, int $product, string $kind, int $n, string $level = 'error' ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Test fixtures.
		$wpdb->insert(
			Lifecycle::items_table(),
			array(
				'item_id'    => $item,
				'product_id' => $product,
				'kind'       => $kind,
				'errors'     => 'error' === $level ? $n : 0,
				'warnings'   => 'warning' === $level ? $n : 0,
				'checked'    => '2026-01-02 03:04:05',
			)
		);
		if ( $n > 0 ) {
			$wpdb->insert(
				Lifecycle::problems_table(),
				array(
					'item_id'    => $item,
					'product_id' => $product,
					'rule'       => 'price-missing',
					'level'      => $level,
					'detail'     => '',
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	public function test_not_checked_yet_has_the_link_and_note(): void {
		$id   = $this->simple();
		$html = $this->html( $id );
		$this->assertStringContainsString( 'Not checked yet.', $html );
		$this->assertStringContainsString( 'Check this product', $html );
		$this->assertStringContainsString( 'Google decides in Merchant Center', $html );
	}

	public function test_draft_password_and_grouped_products(): void {
		$this->assertStringContainsString( 'Only published products without a password are checked.', $this->html( $this->simple( 'draft' ) ) );
		$id = $this->simple();
		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => 'x',
			)
		);
		$this->assertStringContainsString( 'Only published products without a password are checked.', $this->html( $id ) );
		$g = new \WC_Product_Grouped();
		$g->set_name( 'G' );
		$g->set_status( 'publish' );
		$html = $this->html( $g->save() );
		$this->assertStringContainsString( 'Grouped products are not checked; the products in the group are.', $html );
		$this->assertStringNotContainsString( 'Check this product', $html );
		$this->assertStringContainsString( 'Google decides', $html );
	}

	public function test_no_problems(): void {
		$id = $this->simple( 'publish', '10' );
		$this->add_problems( $id, $id, 'simple', 0 );
		$html = $this->html( $id );
		$this->assertStringContainsString( 'No problems found. Checked', $html );
		$this->assertStringContainsString( 'Check this product', $html );
	}

	public function test_problems_are_listed_with_fix_and_rule_link(): void {
		$id = $this->simple();
		Recheck::product( $id );
		$html = $this->html( $id );
		$this->assertStringContainsString( 'No price', $html );
		$this->assertStringContainsString( 'Enter a regular price above zero', $html );
		$this->assertStringContainsString( "Google's rule", $html );
		$this->assertStringContainsString( '<h4>Errors</h4>', $html );
	}

	public function test_variation_problem_names_the_variation_and_unchecked_line(): void {
		list( $pid, $ids ) = $this->variable( 3 );
		$this->add_problems( $pid, $pid, 'variable', 0 );
		$this->add_problems( $ids[0], $pid, 'variation', 1 );
		wp_update_post(
			array(
				'ID'           => $ids[0],
				'post_excerpt' => 'Colour: Red',
			)
		);
		$html = $this->html( $pid );
		$this->assertStringContainsString( "Variation #{$ids[0]}: Colour: Red", $html );
		$this->assertStringContainsString( '2 variations have not been checked yet.', $html );
	}

	public function test_all_clear_with_one_unchecked_variation_and_three_queries(): void {
		list( $pid, $ids ) = $this->variable( 3 );
		$this->add_problems( $pid, $pid, 'variable', 0 );
		$this->add_problems( $ids[0], $pid, 'variation', 0 );
		$this->add_problems( $ids[1], $pid, 'variation', 0 );
		global $wpdb;
		$before = count( $wpdb->queries ?? array() );
		$html   = $this->html( $pid );
		$this->assertStringContainsString( 'No problems found in the checked items.', $html );
		$this->assertStringContainsString( '1 variation has not been checked yet.', $html );
		$ours = array_filter(
			array_slice( (array) $wpdb->queries, $before ),
			static fn( $q ) => false !== strpos( $q[0], 'perffeed_' ) || false !== strpos( $q[0], 'post_parent' )
		);
		$this->assertLessThanOrEqual( 3, count( $ours ) );
	}

	public function test_more_and_cap_lines(): void {
		$id = $this->simple();
		Recheck::product( $id );
		$_GET['perffeed_more'] = '1';
		$_GET['perffeed_cap']  = '1';
		$html                  = $this->html( $id );
		$this->assertStringContainsString( 'This product has more than 200 variations. Check now checks them all.', $html );
		$this->assertStringContainsString( 'This store has more than 50,000 items, so this product was not checked.', $html );
	}

	public function test_tables_line_without_queries_when_creation_fails(): void {
		$id = $this->simple();
		delete_option( Lifecycle::VERSION_OPT );
		global $wpdb;
		$before = count( $wpdb->queries ?? array() );
		$html   = $this->html( $id );
		$this->assertStringContainsString( 'The plugin\'s tables could not be created', $html );
		$this->assertStringNotContainsString( 'Check this product', $html );
		foreach ( array_slice( (array) $wpdb->queries, $before ) as $q ) {
			$this->assertStringNotContainsString( 'perffeed_items', $q[0] );
		}
		update_option( Lifecycle::VERSION_OPT, Lifecycle::DB_VERSION );
	}

	public function test_no_script_or_style_enqueued_by_us(): void {
		$id = $this->simple();
		set_current_screen( 'product' );
		ProductBox::add( get_post( $id ) );
		$this->assertNotNull( $this->registered_box(), 'add() must register the box, or this proves nothing.' );
		$this->html( $id );
		$this->assertFalse( wp_script_is( 'perffeed', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'perffeed', 'enqueued' ) );
	}

	public function test_25_problems_show_20_and_a_link_for_the_screen_user(): void {
		list( $pid, $ids ) = $this->variable( 25 );
		$this->add_problems( $pid, $pid, 'variable', 0 );
		foreach ( $ids as $vid ) {
			$this->add_problems( $vid, $pid, 'variation', 1 );
		}
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
		$html = $this->html( $pid );
		$this->assertSame( 20, substr_count( $html, 'No price' ) );
		$this->assertStringContainsString( 'and 5 more', $html );
		$this->assertStringContainsString( "view=all&product={$pid}", $html );
	}

	public function test_and_more_is_plain_text_without_the_screen_capability(): void {
		list( $pid, $ids ) = $this->variable( 25 );
		$this->add_problems( $pid, $pid, 'variable', 0 );
		foreach ( $ids as $vid ) {
			$this->add_problems( $vid, $pid, 'variation', 1 );
		}
		$user = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_user_by( 'id', $user )->add_cap( 'edit_products' );
		wp_set_current_user( $user );
		$html = $this->html( $pid );
		$this->assertStringContainsString( 'and 5 more', $html );
		$this->assertStringNotContainsString( 'view=all', $html );
	}

	public function test_add_registers_the_box_in_normal_context_at_low_priority(): void {
		$id = $this->simple();
		set_current_screen( 'product' );
		ProductBox::add( get_post( $id ) );
		$box = $this->registered_box();
		$this->assertNotNull( $box );
		$this->assertSame( array( ProductBox::class, 'render' ), $box['callback'] );
	}

	public function test_user_who_cannot_edit_the_product_gets_no_box(): void {
		$id          = $this->simple();
		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $contributor );
		$this->assertFalse( current_user_can( 'edit_post', $id ), 'The fixture must be a user who cannot edit the product.' );
		set_current_screen( 'product' );
		ProductBox::add( get_post( $id ) );
		$this->assertNull( $this->registered_box() );
	}

	public function test_multisite_after_cleanup_gets_no_box(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'perffeed_cleaned is network-wide; this case needs multisite.' );
		}
		$id = $this->simple();
		update_site_option( Lifecycle::CLEANED_OPT, 1 );
		$this->assertTrue( current_user_can( 'edit_post', $id ), 'Without the cleanup flag the admin would get the box.' );
		set_current_screen( 'product' );
		ProductBox::add( get_post( $id ) );
		$this->assertNull( $this->registered_box() );
	}

	public function test_add_with_failing_creation_renders_tables_line_and_no_items_query(): void {
		$id = $this->simple();
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- Our own tables, dropped on purpose.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::items_table() . ', ' . Lifecycle::problems_table() );
		// phpcs:enable
		delete_option( Lifecycle::VERSION_OPT );
		$reject = static function ( $query ) {
			return false !== strpos( $query, 'CREATE TABLE' ) && false !== strpos( $query, 'perffeed_problems' ) ? 'SELECT 1' : $query;
		};
		add_filter( 'query', $reject );
		set_current_screen( 'product' );
		ProductBox::add( get_post( $id ) );
		remove_filter( 'query', $reject );
		$box = $this->registered_box();
		$this->assertNotNull( $box, 'add() must register the box even when creation fails.' );
		$this->assertFalse( get_option( Lifecycle::VERSION_OPT, false ), 'The failed creation must leave the version option absent.' );

		$seen   = array();
		$record = static function ( $query ) use ( &$seen ) {
			$seen[] = $query;
			return $query;
		};
		add_filter( 'query', $record );
		ob_start();
		call_user_func( $box['callback'], get_post( $id ) );
		$html = html_entity_decode( (string) ob_get_clean(), ENT_QUOTES );
		remove_filter( 'query', $record );

		$this->assertStringContainsString( 'The plugin\'s tables could not be created', $html );
		$this->assertStringNotContainsString( 'Check this product', $html );
		foreach ( $seen as $query ) {
			$this->assertStringNotContainsString( 'perffeed_items', $query );
		}
		Lifecycle::install();
	}
}
