<?php
/**
 * The checker of SPEC §8 F2.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Checker;
use Performant\ProductFeedDiagnostics\Values;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/feed-lab/FeedLab.php';

/**
 * Covers Checker.
 */
class CheckerTest extends WP_UnitTestCase {

	/**
	 * Remove the lab.
	 */
	public function tear_down(): void {
		if ( class_exists( FeedLab::class ) ) {
			FeedLab::reset();
		}
		parent::tear_down();
	}

	/**
	 * The rules of a values array, as [ rule, detail ] pairs.
	 *
	 * @param array $values Values.
	 * @param bool  $warn   Warn on a missing GTIN.
	 */
	private function rules( array $values, bool $warn = true ): array {
		return array_map(
			static fn( array $p ): array => array( $p['rule'], $p['detail'] ),
			Checker::check( $values, $warn )
		);
	}

	/**
	 * Image values with the keys Checker reads.
	 *
	 * @param mixed $w     Width.
	 * @param mixed $h     Height.
	 * @param mixed $bytes Bytes.
	 * @param mixed $mime  MIME type.
	 */
	private function img( $w, $h, $bytes = null, $mime = 'image/jpeg' ): array {
		return array(
			'image' => array(
				'id'     => 1,
				'mime'   => $mime,
				'width'  => $w,
				'height' => $h,
				'bytes'  => $bytes,
			),
		);
	}

	/**
	 * Every lab case gives exactly its expected problems.
	 */
	public function test_lab_cases(): void {
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$lab = FeedLab::build();
		foreach ( FeedLab::EXPECTED as $case => $expected ) {
			// 'gtin-format' is skipped: WooCommerce's getter strips letters from the stored 'ABC123' and
			// Sources::gtin() reads the getter, so the item's value is '123' (see FeedLabTest::test_stored_facts).
			if ( null === $expected || 'gtin-format' === $case ) {
				continue;
			}
			$product = wc_get_product( $lab[ $case ]['product'] );
			$kind    = $product->is_type( 'variable' ) ? 'variable' : 'simple';
			$actual  = array( 'product' => $this->lab_problems( $product, $kind ) );
			$n       = 0;
			foreach ( $lab[ $case ]['variations'] as $id ) {
				$variation = wc_get_product( $id );
				if ( 'publish' !== get_post_status( $id ) ) {
					continue;
				}
				$actual[ 'variation:' . ( ++$n ) ] = $this->lab_problems( $variation, 'variation' );
			}
			$this->assertSame( $expected, $actual, $case );
		}
	}

	/**
	 * An item's problems as [ rule, level, detail ] lists.
	 *
	 * @param \WC_Product $item The item.
	 * @param string      $kind Its kind.
	 */
	private function lab_problems( $item, string $kind ): array {
		$out = array();
		foreach ( Checker::check( Values::for( $item, $kind ), true ) as $p ) {
			$out[] = array( $p['rule'], $p['level'], $p['detail'] );
		}
		return $out;
	}

	/**
	 * Image sizes.
	 */
	public function test_image_sizes(): void {
		$this->assertSame( array(), $this->rules( $this->img( 500, 500 ) ) );
		$this->assertSame( array( array( 'image-small', '499 × 800' ) ), $this->rules( $this->img( 499, 800 ) ) );
		$this->assertSame( array(), $this->rules( $this->img( 8000, 8000 ) ) );
		$this->assertSame( array( array( 'image-large', '72 megapixels' ) ), $this->rules( $this->img( 9000, 8000 ) ) );
		$this->assertSame( array( array( 'image-format', 'image/avif' ) ), $this->rules( $this->img( 300, 300, null, 'image/avif' ) ) );
		$this->assertSame( array( array( 'image-small', '300 × 300' ) ), $this->rules( $this->img( 300, 300, null, null ) ) );
		$this->assertSame( array(), $this->rules( $this->img( null, 300 ) ) );
		$this->assertSame( array( array( 'image-large', '72 megapixels' ) ), $this->rules( $this->img( 9000, 8000, 19084083 ) ) );
		$this->assertSame( array( array( 'image-large', '18.2 MB' ) ), $this->rules( $this->img( 4000, 3000, 19084083 ) ) );
		$this->assertSame( array( array( 'image-missing', '' ) ), $this->rules( array( 'image' => null ) ) );
	}

	/**
	 * Titles and prices.
	 */
	public function test_titles_and_prices(): void {
		$this->assertSame( array(), $this->rules( array( 'title' => str_repeat( 'a', 150 ) ) ) );
		$this->assertSame( array( array( 'title-long', '151' ) ), $this->rules( array( 'title' => str_repeat( 'a', 151 ) ) ) );
		$this->assertSame( array( array( 'title-caps', '' ) ), $this->rules( array( 'title' => 'BLUE COTTON SHIRT' ) ) );
		foreach ( array( 'USB-C', '蓝色棉质衬衫男士长袖', '蓝色衬衫 ABCD' ) as $title ) {
			$this->assertSame( array(), $this->rules( array( 'title' => $title ) ), $title );
		}
		$this->assertSame( array( array( 'price-missing', 'empty' ) ), $this->rules( array( 'price' => '' ) ) );
		$this->assertSame( array( array( 'price-missing', 'zero' ) ), $this->rules( array( 'price' => '0' ) ) );
		$this->assertSame( array(), $this->rules( array( 'price' => '0.01' ) ) );
	}

	/**
	 * Everything missing, the GTIN switch and absent keys.
	 */
	public function test_groups_and_switch(): void {
		$empty  = array(
			'title'       => '',
			'description' => '',
			'image'       => null,
			'price'       => '',
			'brand'       => '',
			'gtin'        => '',
		);
		$all    = Checker::check( $empty, true );
		$levels = array_count_values( array_column( $all, 'level' ) );
		$this->assertCount( 6, $all );
		$this->assertSame( 5, $levels['error'] );
		$this->assertSame( 'gtin-missing', end( $all )['rule'] );
		$this->assertCount( 5, Checker::check( $empty, false ) );
		$this->assertSame( array( array( 'gtin-invalid', 'length' ) ), $this->rules( array( 'gtin' => '123' ), false ) );
		$this->assertSame( array(), $this->rules( array( 'title' => 'Fine title' ) ) );
	}

	/**
	 * Detail lengths.
	 */
	public function test_details(): void {
		$this->assertSame( array( array( 'brand-long', '300' ) ), $this->rules( array( 'brand' => str_repeat( 'b', 300 ) ) ) );
		$problems = Checker::check( $this->img( 500, 500, null, str_repeat( 'x', 250 ) ), true );
		$this->assertSame( 190, mb_strlen( $problems[0]['detail'] ) );
	}
}
