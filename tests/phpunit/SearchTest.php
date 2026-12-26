<?php
/**
 * Search: a text in, matching product IDs out (F7).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Lifecycle;
use Performant\ProductFeedDiagnostics\Search;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB -- Counting and timing our own queries in a test.

require_once dirname( __DIR__ ) . '/fixtures/items/ItemsFixture.php';

/**
 * Covers SPEC §8 F7 and §9 Search.
 */
class SearchTest extends WP_UnitTestCase {

	private function product( string $title, string $type = 'product', int $owner = 0 ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => $type,
				'post_title'  => $title,
				'post_parent' => $owner,
			)
		);
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		parent::tear_down();
	}

	public function test_match_is_case_blind_and_newest_first() {
		$a = $this->product( 'Blue Mug' );
		$b = $this->product( 'Red mug' );
		$this->product( 'Teapot' );
		$this->assertSame( array( $b, $a ), Search::match( 'mug' )['ids'] );
		$this->assertSame( array( $b, $a ), Search::match( 'MUG' )['ids'] );
	}

	public function test_variation_is_found_through_its_product_only() {
		$shirt = $this->product( 'Shirt' );
		$this->product( 'Zebra stripe', 'product_variation', $shirt );
		$this->assertSame( array( $shirt ), Search::match( 'shirt' )['ids'] );
		$this->assertSame( array(), Search::match( 'Zebra stripe' )['ids'] );
	}

	public function test_digits_set_item_and_still_match_names() {
		$id    = $this->product( 'Plain' );
		$named = $this->product( 'Pack of ' . $id );
		$found = Search::match( (string) $id );
		$this->assertSame( $id, $found['item'] );
		$this->assertSame( array( $named ), $found['ids'] );
		$this->assertSame( 0, Search::match( 'abc' )['item'] );
	}

	public function test_more_than_200_gives_the_newest_200_in_one_query() {
		$ids = array();
		for ( $i = 1; $i <= 250; $i++ ) {
			$ids[] = $this->product( "Mug $i" );
		}
		$queries = 0;
		add_filter(
			'query',
			function ( $sql ) use ( &$queries ) {
				++$queries;
				return $sql;
			}
		);
		$found = Search::match( 'Mug' );
		$this->assertSame( 1, $queries );
		$this->assertTrue( $found['more'] );
		$this->assertSame( array_slice( array_reverse( $ids ), 0, 200 ), $found['ids'] );
	}

	public function test_text_trims_cuts_and_keeps_markup() {
		$this->assertSame( 100, mb_strlen( Search::text( str_repeat( 'é', 300 ) ) ) );
		$this->assertSame( '', Search::text( '  ' ) );
		$this->assertSame( '', Search::text( array( 'x' ) ) );
		$this->assertSame( '<b>"x"</b>', Search::text( '  <b>\"x\"</b> ' ) );
	}

	public function test_wildcards_and_markup_match_as_plain_text() {
		global $wpdb;
		$exact = $this->product( 'placeholder' );
		$wpdb->update( $wpdb->posts, array( 'post_title' => 'Sale 50%_off"><script> now' ), array( 'ID' => $exact ) ); // Stored as written, as an import would.
		$this->product( 'Sale 50xyoff' );
		$found = Search::match( '50%_off"><script>' );
		$this->assertFalse( $found['failed'] );
		$this->assertSame( array( $exact ), $found['ids'] );
	}

	public function test_a_database_error_gives_failed_and_no_ids() {
		$this->product( 'Mug' );
		add_filter(
			'query',
			function ( $sql ) {
				return 0 === strpos( $sql, 'SELECT ID FROM' ) ? 'SELECT broken FROM nowhere_at_all' : $sql;
			}
		);
		$found = Search::match( 'Mug' );
		$this->assertTrue( $found['failed'] );
		$this->assertSame( array(), $found['ids'] );
	}

	public function test_match_time_on_the_50000_row_fixture() {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::install();
		ItemsFixture::build( 50000 );
		$start = microtime( true );
		$found = Search::match( 'a' );
		$ms    = round( ( microtime( true ) - $start ) * 1000 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fwrite( STDERR, "\nSearch::match() on 50,000 rows: {$ms} ms\n" );
		$this->assertFalse( $found['failed'] );
		ItemsFixture::reset();
	}
}
