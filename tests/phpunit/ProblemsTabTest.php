<?php
/**
 * The Problems tab (SPEC §8 F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Admin\ProblemsTab;
use Performant\ProductFeedDiagnostics\Items;
use Performant\ProductFeedDiagnostics\Jobs\Run;
use Performant\ProductFeedDiagnostics\Lifecycle;
use WP_UnitTestCase;

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

/**
 * Paging, views, filters, rows and empty states.
 */
class ProblemsTabTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::install();
		$this->wipe();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( 'edit_products', 'edit_others_products', 'edit_published_products' ) as $cap ) {
			wp_get_current_user()->add_cap( $cap );
		}
		update_option( Run::LAST, array( 'finished' => time() ) );
	}

	public function tear_down(): void {
		remove_all_filters( 'query' );
		delete_option( Run::LAST );
		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::items_table() ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'DELETE FROM ' . Lifecycle::problems_table() ); // phpcs:ignore WordPress.DB
	}

	private function problem( string $rule, string $level, string $detail ): array {
		return array(
			'rule'   => $rule,
			'level'  => $level,
			'detail' => $detail,
		);
	}

	private function add( int $id, string $rule = 'price-missing', string $level = 'error', string $detail = '', int $product = 0 ): void {
		Items::write( $id, $product ? $product : $id, 'simple', array( $this->problem( $rule, $level, $detail ) ), '2026-01-02 03:04:05' );
	}

	private function html( array $request = array() ): string {
		ob_start();
		ProblemsTab::render( $request );
		return (string) ob_get_clean();
	}

	public function test_120_items_make_three_pages_in_order(): void {
		$posts = self::factory()->post->create_many( 120, array( 'post_type' => 'product' ) );
		foreach ( $posts as $id ) {
			$this->add( $id );
		}
		$this->assertSame( 120, Items::page_total( 'errors', '', 0 ) );
		$sizes = array();
		foreach ( array( 1, 2, 3 ) as $page ) {
			$rows    = Items::page( 'errors', '', 0, $page );
			$sizes[] = count( $rows );
			$this->assertSame( array_column( $rows, 'product_id' ), array_column( $rows, 'item_id' ) );
		}
		$this->assertSame( array( 50, 50, 20 ), $sizes );
		$first  = array_map( 'intval', array_column( Items::page( 'errors', '', 0, 1 ), 'item_id' ) );
		$sorted = $first;
		rsort( $sorted );
		$this->assertSame( $sorted, $first );
		$this->assertSame( max( $posts ), $first[0] );
		$this->assertSame( 50, substr_count( $this->html(), 'perffeed-problem"' ) );
	}

	public function test_variations_of_a_product_are_ordered_by_item_id(): void {
		Items::write( 30, 9, 'variation', array( $this->problem( 'price-missing', 'error', '' ) ), '2026-01-02 03:04:05' );
		Items::write( 20, 9, 'variation', array( $this->problem( 'price-missing', 'error', '' ) ), '2026-01-02 03:04:05' );
		$this->assertSame( array( '20', '30' ), array_column( Items::page( 'errors', '', 0, 1 ), 'item_id' ) );
	}

	public function test_views_and_filters(): void {
		$this->add( 1, 'gtin-invalid' );
		$this->add( 2, 'title-long', 'warning' );
		$this->add( 3, 'gtin-invalid', 'error', '', 3 );
		Items::write( 4, 3, 'variation', array( $this->problem( 'price-missing', 'error', '' ) ), '2026-01-02 03:04:05' );

		$this->assertSame( 3, Items::page_total( 'errors', '', 0 ) );
		$this->assertSame( 1, Items::page_total( 'warnings', '', 0 ) );
		$this->assertSame( 4, Items::page_total( 'all', '', 0 ) );
		$this->assertSame( Items::rule_counts()['gtin-invalid'], Items::page_total( 'all', 'gtin-invalid', 0 ) );
		$this->assertSame( 2, Items::page_total( 'all', '', 3 ) );
		$this->assertSame( 3, count( Items::page( 'errors', '', 0, 1 ) ) );

		$bogus = $this->html( array( 'view' => 'bogus' ) );
		$this->assertStringNotContainsString( 'Title longer', $bogus );
		$this->assertSame( 3, substr_count( $bogus, 'perffeed-problem"' ) );
		$this->assertMatchesRegularExpression( '/href="[^"]*view=errors[^"]*"[^>]*aria-current="page"/', $bogus );

		$rule = $this->html(
			array(
				'view' => 'all',
				'rule' => 'gtin-invalid',
			)
		);
		preg_match_all( '/Product #(\d+) \(no longer exists\)/', $rule, $matches );
		$ids = array_map( 'intval', $matches[1] );
		sort( $ids );
		$this->assertSame( array( 1, 3 ), $ids );
		$this->assertSame( 2, substr_count( $rule, 'perffeed-problem"' ) );

		$product = $this->html(
			array(
				'view'    => 'all',
				'product' => 3,
			)
		);
		preg_match_all( '/Product #(\d+) \(no longer exists\)/', $product, $matches );
		$this->assertSame( array( '3', '3' ), $matches[1] );
		$this->assertSame( 2, substr_count( $product, 'perffeed-problem"' ) );
	}

	public function test_pagination_links_keep_rule_product_and_view(): void {
		$parent = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$posts  = self::factory()->post->create_many( 120, array( 'post_type' => 'product' ) );
		foreach ( $posts as $id ) {
			Items::write( $id, $parent, 'variation', array( $this->problem( 'price-missing', 'error', '' ) ), '2026-01-02 03:04:05' );
		}
		// WP_List_Table builds the page links from the request URI, so the request must carry the filters.
		$server                 = $_SERVER;
		$_SERVER['HTTP_HOST']   = 'example.org';
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=perffeed&tab=problems&view=errors&rule=price-missing&product=' . $parent;
		try {
			$html = $this->html(
				array(
					'view'    => 'errors',
					'rule'    => 'price-missing',
					'product' => $parent,
				)
			);
		} finally {
			// A failed render must not leak the request into later tests.
			$_SERVER = $server;
		}

		$this->assertSame( 50, substr_count( $html, 'perffeed-problem"' ) );
		preg_match_all( '/href=["\']([^"\']*paged=2[^"\']*)["\']/', $html, $links );
		$this->assertNotEmpty( $links[1] );
		foreach ( $links[1] as $link ) {
			$this->assertStringContainsString( 'rule=price-missing', $link );
			$this->assertStringContainsString( 'product=' . $parent, $link );
			$this->assertStringContainsString( 'view=errors', $link );
		}
	}

	public function test_deleted_product_row_has_no_link(): void {
		$this->add( 987654 );
		$html = $this->html();
		$this->assertStringContainsString( 'Product #987654 (no longer exists)', $html );
		$this->assertStringNotContainsString( 'post=987654', $html );
	}

	public function test_check_again_names_the_variation_and_is_absent_for_a_deleted_product(): void {
		$parent = self::factory()->post->create( array( 'post_type' => 'product' ) );
		Items::write( 777, $parent, 'variation', array( $this->problem( 'price-missing', 'error', '' ) ), '2026-01-02 03:04:05' );
		$html = $this->html();
		$this->assertStringContainsString( 'Check again', $html );
		$this->assertStringContainsString( 'item=777', $html );
		$this->assertStringContainsString( 'product=' . $parent, $html );

		$this->wipe();
		$this->add( 987654 );
		$this->assertStringNotContainsString( 'Check again', $this->html() );
	}

	public function test_detail_is_escaped_and_errors_come_first(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'product' ) );
		Items::write(
			$id,
			$id,
			'simple',
			array(
				$this->problem( 'title-long', 'warning', '' ),
				$this->problem( 'price-missing', 'error', '<script>x</script>' ),
			),
			'2026-01-02 03:04:05'
		);
		$html = $this->html( array( 'view' => 'all' ) );
		$this->assertStringNotContainsString( '<script>x', $html );
		$this->assertStringContainsString( '&lt;script&gt;x', $html );
		$this->assertLessThan( strpos( $html, 'Title longer' ), strpos( $html, 'No price' ) );
		$this->assertStringContainsString( 'post=' . $id, $html );
	}

	public function test_empty_states(): void {
		delete_option( Run::LAST );
		$this->assertSame( '', $this->html() );
		update_option( Run::LAST, array( 'finished' => time() ) );
		$this->assertStringContainsString( 'No products with errors.', $this->html() );
		$this->assertStringContainsString( 'No products with warnings.', $this->html( array( 'view' => 'warnings' ) ) );
		$this->assertStringContainsString( 'No products with problems.', $this->html( array( 'view' => 'all' ) ) );
	}

	public function test_page_costs_at_most_five_queries(): void {
		$posts = self::factory()->post->create_many( 120, array( 'post_type' => 'product' ) );
		foreach ( $posts as $id ) {
			$this->add( $id );
		}
		wp_cache_flush();
		delete_option( 'perffeed_settings' );
		$queries = array();
		add_filter(
			'query',
			static function ( $sql ) use ( &$queries ) {
				$queries[] = $sql;
				return $sql;
			}
		);
		$this->html();
		remove_all_filters( 'query' );
		$ours = array_filter( $queries, static fn( $q ) => false !== strpos( $q, 'perffeed' ) || false !== strpos( $q, 'wp_posts' ) );
		$this->assertLessThanOrEqual( 5, count( $ours ), implode( "\n", $queries ) );
	}

	/**
	 * Digits in the search match an item ID and product names that contain them (SPEC §8 F7).
	 */
	public function test_search_by_digits_lists_the_id_and_names_containing_them(): void {
		$first = $this->product( 'Plain thing' );
		$this->product( 'Mug ' . $first );
		$this->product( 'Unrelated' );
		$html = $this->search( (string) $first );
		$this->assertStringContainsString( 'Plain thing', $html );
		$this->assertStringContainsString( 'Mug ' . $first, $html );
		$this->assertStringNotContainsString( 'Unrelated', $html );
	}

	/**
	 * The search, a rule filter and paging work together, and the paging links keep them.
	 */
	public function test_search_with_filter_and_paging_keeps_all_of_them(): void {
		$mug = array(
			'post_type'  => 'product',
			'post_title' => 'Big mug',
		);
		foreach ( self::factory()->post->create_many( 60, $mug ) as $id ) {
			$this->add( (int) $id, 'gtin-invalid' );
		}
		$tea               = $mug;
		$tea['post_title'] = 'Teapot';
		$this->add( self::factory()->post->create( $tea ), 'gtin-invalid' );
		$small               = $mug;
		$small['post_title'] = 'Small mug';
		$this->add( self::factory()->post->create( $small ), 'price-missing' );

		// The pager builds its links from the request URI, as in wp-admin (see the product-filter test above).
		$server                 = $_SERVER;
		$_SERVER['HTTP_HOST']   = 'example.org';
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=perffeed&tab=problems&view=all&rule=gtin-invalid&s=mug';
		try {
			$html = $this->html(
				array(
					's'    => 'mug',
					'view' => 'all',
					'rule' => 'gtin-invalid',
				)
			);
		} finally {
			$_SERVER = $server;
		}
		$this->assertSame( 50, substr_count( $html, 'perffeed-problem"' ) );
		$this->assertStringNotContainsString( 'Teapot', $html );
		$this->assertStringNotContainsString( 'Small mug', $html );
		preg_match_all( '/href=["\']([^"\']*paged=[^"\']*)["\']/', $html, $links );
		$this->assertNotEmpty( $links[1] );
		foreach ( $links[1] as $link ) {
			$link = html_entity_decode( $link );
			$this->assertStringContainsString( 's=mug', $link );
			$this->assertStringContainsString( 'rule=gtin-invalid', $link );
			$this->assertStringContainsString( 'view=all', $link );
		}
	}

	/**
	 * Make a product with a problem and return its ID.
	 *
	 * @param string $title Its name.
	 * @param string $type  Post type.
	 */
	private function product( string $title, string $type = 'product' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'  => $type,
				'post_title' => $title,
			)
		);
		if ( 'product' === $type ) {
			$this->add( $id );
		}
		return $id;
	}

	private function search( string $text, string $view = 'errors' ): string {
		return $this->html(
			array(
				's'    => $text,
				'view' => $view,
			)
		);
	}

	public function test_search_lists_matching_products_in_any_case(): void {
		$this->product( 'Blue Mug' );
		$this->product( 'Red mug' );
		$this->product( 'Teapot' );
		foreach ( array( 'mug', 'MUG' ) as $text ) {
			$html = $this->search( $text );
			$this->assertStringContainsString( 'Blue Mug', $html );
			$this->assertStringContainsString( 'Red mug', $html );
			$this->assertStringNotContainsString( 'Teapot', $html );
			$this->assertStringContainsString( 'Clear search', $html );
		}
		$this->assertStringNotContainsString( 'Clear search', $this->html() );
	}

	public function test_variation_is_found_by_its_parent_name_only(): void {
		$parent    = $this->product( 'Shirt' );
		$variation = $this->product( 'Zebra variation', 'product_variation' );
		Items::write( $variation, $parent, 'variation', array( $this->problem( 'price-missing', 'error', '' ) ), '2026-01-02 03:04:05' );
		$this->assertStringContainsString( 'Variation #' . $variation, $this->search( 'shirt' ) );
		$this->assertStringContainsString( 'No products match &quot;Zebra variation&quot;.', $this->search( 'Zebra variation' ) );
	}

	public function test_empty_states_of_a_search(): void {
		$this->product( 'Teapot' );
		$this->assertStringContainsString( 'No products match &quot;zzz&quot;.', $this->search( 'zzz' ) );
		$this->assertStringContainsString( 'No products with warnings match &quot;teapot&quot;.', $this->search( 'teapot', 'warnings' ) );
	}

	public function test_more_than_200_matches_show_the_line(): void {
		$ids = self::factory()->post->create_many(
			201,
			array(
				'post_type'  => 'product',
				'post_title' => 'Mug N',
			)
		);
		foreach ( $ids as $id ) {
			$this->add( (int) $id );
		}
		$this->assertStringContainsString( 'Showing problems for the first 200 products that match.', $this->search( 'Mug' ) );
	}

	public function test_search_text_is_escaped_and_cut(): void {
		$this->assertStringNotContainsString( '<script>', $this->search( '50%_off"><script>' ) );
		$this->assertStringContainsString( 'value="' . str_repeat( 'a', 100 ) . '"', $this->search( str_repeat( 'a', 300 ) ) );
	}

	public function test_failed_search_lists_the_unsearched_view(): void {
		$this->product( 'Teapot' );
		$break = static fn( $sql ) => false !== strpos( $sql, 'LIKE LOWER' ) ? 'SELECT FROM' : $sql;
		add_filter( 'query', $break );
		try {
			$html = $this->search( 'mug' );
		} finally {
			remove_filter( 'query', $break );
		}
		$this->assertStringContainsString( 'The search could not be done.', $html );
		$this->assertStringContainsString( 'Teapot', $html );
	}
}
