<?php
/**
 * The feed lab of SPEC §12.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use RuntimeException;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.SlowDBQuery, WordPress.DB.DirectDatabaseQuery -- test-only lookups of the lab's marker.

require_once dirname( __DIR__ ) . '/fixtures/feed-lab/FeedLab.php';

/**
 * Covers FeedLab.
 */
class FeedLabTest extends WP_UnitTestCase {

	/**
	 * What build() returned.
	 *
	 * @var array
	 */
	private $lab = array();

	/**
	 * Build the lab.
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$this->lab = FeedLab::build();
	}

	/**
	 * Remove the lab.
	 */
	public function tear_down(): void {
		FeedLab::reset();
		parent::tear_down();
	}

	/**
	 * Every case is built, has an expectation, and null ones give no item.
	 */
	public function test_every_case_is_built_and_expected(): void {
		$this->assertSame( array_keys( FeedLab::EXPECTED ), array_keys( $this->lab ) );
		foreach ( array( 'grouped', 'draft', 'password' ) as $case ) {
			$this->assertNull( FeedLab::EXPECTED[ $case ] );
		}
		$this->assertCount( count( $this->lab ), array_filter( FeedLab::EXPECTED ) + array_fill_keys( array( 'grouped', 'draft', 'password' ), 1 ) );
		$products = get_posts(
			array(
				'post_type'   => 'product',
				'post_status' => 'any',
				'numberposts' => -1,
				'meta_key'    => FeedLab::MARKER,
				'fields'      => 'ids',
			)
		);
		$this->assertCount( count( $this->lab ), $products );
	}

	/**
	 * The stored facts the rules read.
	 */
	public function test_stored_facts(): void {
		$this->assertSame( '', get_post( $this->lab['title-missing']['product'] )->post_title );
		$this->assertStringContainsString( '&amp;', wc_get_product( $this->lab['title-entity']['product'] )->get_name( 'edit' ) );
		// The raw meta is what the lab stores; WooCommerce's getter gives '123' for it, and that is what the core source reads.
		$this->assertSame( 'ABC123', get_post_meta( $this->lab['gtin-format']['product'], '_global_unique_id', true ) );
		$this->assertSame( '123', wc_get_product( $this->lab['gtin-format']['product'] )->get_global_unique_id( 'edit' ) );

		$file = get_attached_file( (int) get_post_thumbnail_id( $this->lab['image-499']['product'] ) );
		$this->assertFileExists( $file );
		$this->assertSame( array( 499, 800 ), array_slice( getimagesize( $file ), 0, 2 ) );

		$meta = wp_get_attachment_metadata( (int) get_post_thumbnail_id( $this->lab['image-9000']['product'] ) );
		$this->assertSame( 19084083, $meta['filesize'] );

		$ids = $this->lab['variable']['variations'];
		$this->assertCount( 4, $ids );
		$sorted = $ids;
		sort( $sorted );
		$this->assertSame( $sorted, $ids );
		$this->assertSame( array( 'publish', 'publish', 'publish', 'private' ), array_map( 'get_post_status', $ids ) );
	}

	/**
	 * Reset removes the posts, files and writes no plugin rows.
	 */
	public function test_reset_removes_everything(): void {
		global $wpdb;
		$files = array();
		foreach ( get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
				'meta_key'    => FeedLab::MARKER,
				'fields'      => 'ids',
			)
		) as $id ) {
			$files[] = get_attached_file( $id );
		}
		$this->assertNotEmpty( $files );
		$this->assertSame( '0', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perffeed_' ) . '%' ) ) );

		FeedLab::reset();

		$this->assertSame( '0', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", FeedLab::MARKER ) ) );
		foreach ( $files as $file ) {
			$this->assertFileDoesNotExist( $file );
		}
		$this->assertNull( term_exists( 'Zeta', 'product_brand' ) );
	}

	/**
	 * Make throw_on() throw for one product only.
	 */
	public function test_throw_on(): void {
		$id    = $this->lab['throws']['product'];
		$other = $this->lab['clean']['product'];
		FeedLab::throw_on( $id );
		$this->assertFalse( apply_filters( 'perffeed_skip_product', false, wc_get_product( $other ) ) );
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Feed lab: deliberate failure' );
		apply_filters( 'perffeed_skip_product', false, wc_get_product( $id ) );
	}
}
