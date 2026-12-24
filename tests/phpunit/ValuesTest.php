<?php
/**
 * The values of SPEC §8 F2.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Sources;
use Performant\ProductFeedDiagnostics\Values;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Covers Values.
 */
class ValuesTest extends WP_UnitTestCase {

	/**
	 * Outgoing requests seen.
	 *
	 * @var int
	 */
	private $requests = 0;

	/**
	 * Make sure Brands exists and record requests.
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! taxonomy_exists( Sources::BRAND_TAXONOMY ) ) {
			register_taxonomy( Sources::BRAND_TAXONOMY, 'product' );
		}
		$this->requests = 0;
		add_filter( 'pre_http_request', array( $this, 'record' ), 10, 3 );
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		remove_all_filters( 'perffeed_item_values' );
		remove_all_filters( 'woocommerce_product_get_regular_price' );
		delete_option( Sources::OPTION );
		parent::tear_down();
	}

	/**
	 * Count a request and block it.
	 *
	 * @param mixed $pre The pre value.
	 */
	public function record( $pre ) {
		++$this->requests;
		return $pre;
	}

	/**
	 * Every test ends with no request seen.
	 */
	public function assert_post_conditions(): void {
		$this->assertSame( 0, $this->requests );
		parent::assert_post_conditions();
	}

	/**
	 * Make a simple product.
	 *
	 * @param array<string, mixed> $props Setters to call.
	 */
	private function simple( array $props = array() ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Shirt' );
		$product->set_props( $props );
		$product->save();
		return $product;
	}

	/**
	 * Make a variation of a new variable product.
	 *
	 * @param array<string, mixed> $props       Setters to call.
	 * @param string               $parent_gtin GTIN of the parent. WooCommerce refuses a repeated GTIN, so only one test sets it.
	 */
	private function variation( array $props = array(), string $parent_gtin = '' ): WC_Product_Variation {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Parent' );
		$parent->set_global_unique_id( $parent_gtin );
		$parent->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_props( $props );
		$variation->save();
		return $variation;
	}

	/**
	 * Make an image attachment.
	 */
	private function attachment(): int {
		return self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
	}

	/**
	 * Keys per kind.
	 */
	public function test_keys_per_kind(): void {
		$keys = array_keys( Values::for( $this->simple(), 'simple' ) );
		$this->assertEqualsCanonicalizing( array( 'title', 'description', 'image', 'price', 'brand', 'gtin' ), $keys );

		$parent = new WC_Product_Variable();
		$parent->save();
		$keys = array_keys( Values::for( $parent, 'variable' ) );
		$this->assertEqualsCanonicalizing( array( 'title', 'description', 'image', 'brand' ), $keys );

		$keys = array_keys( Values::for( $this->variation(), 'variation' ) );
		$this->assertEqualsCanonicalizing( array( 'price', 'gtin' ), $keys );

		$own  = $this->variation( array( 'image_id' => $this->attachment() ) );
		$keys = array_keys( Values::for( $own, 'variation' ) );
		$this->assertEqualsCanonicalizing( array( 'price', 'gtin', 'image' ), $keys );
	}

	/**
	 * Cleaning.
	 */
	public function test_title_cleaning(): void {
		$product = $this->simple( array( 'name' => str_repeat( 'a', 147 ) . '&amp;' ) );
		$this->assertSame( 148, mb_strlen( Values::for( $product, 'simple' )['title'] ) );

		$nbsp    = "\xC2\xA0";
		$product = $this->simple( array( 'name' => "BLUE{$nbsp}COTTON{$nbsp}SHIRT" ) );
		$this->assertSame( 'BLUE COTTON SHIRT', Values::for( $product, 'simple' )['title'] );
		$this->assertSame( '', Values::clean( "\xff\xfe" ) );
	}

	/**
	 * Description and its fallback.
	 */
	public function test_description_fallback(): void {
		$product = $this->simple(
			array(
				'description'       => '[gallery]<p></p>',
				'short_description' => 'Soft cotton.',
			)
		);
		$this->assertSame( 'Soft cotton.', Values::for( $product, 'simple' )['description'] );
		$product = $this->simple(
			array(
				'description'       => '[gallery]<p></p>',
				'short_description' => '',
			)
		);
		$this->assertSame( '', Values::for( $product, 'simple' )['description'] );
	}

	/**
	 * The stored price, not a filtered one.
	 */
	public function test_price_is_stored_value(): void {
		$product = $this->simple( array( 'regular_price' => '12' ) );
		add_filter( 'woocommerce_product_get_regular_price', '__return_zero' );
		$this->assertSame( '12', Values::for( $product, 'simple' )['price'] );
	}

	/**
	 * GTIN is the item's own.
	 */
	public function test_gtin(): void {
		$variation = $this->variation( array(), '4006381333931' );
		$parent    = wc_get_product( $variation->get_parent_id() );
		$this->assertSame( '4006381333931', $parent->get_global_unique_id( 'edit' ) );
		$this->assertSame( '', Values::for( $variation, 'variation' )['gtin'] );
		$product = $this->simple( array( 'global_unique_id' => '-' ) );
		$this->assertSame( '', Values::for( $product, 'simple' )['gtin'] );
		$product = $this->simple( array( 'global_unique_id' => ' 4006-3813 33931 ' ) );
		$this->assertSame( '4006381333931', Values::for( $product, 'simple' )['gtin'] );
	}

	/**
	 * A deleted attachment.
	 */
	public function test_deleted_image(): void {
		$id = $this->attachment();
		wp_delete_attachment( $id, true );
		$variation = $this->variation( array( 'image_id' => $id ) );
		$this->assertArrayNotHasKey( 'image', Values::for( $variation, 'variation' ) );
		$product = $this->simple( array( 'image_id' => $id ) );
		$this->assertNull( Values::for( $product, 'simple' )['image'] );
	}

	/**
	 * The filter.
	 */
	public function test_filter(): void {
		$set_brand = static function ( $values ) {
			$values['brand'] = '  Acme&amp;Co ';
			return $values;
		};
		add_filter( 'perffeed_item_values', $set_brand );
		$product = $this->simple();
		$this->assertSame( 'Acme&Co', Values::for( $product, 'simple' )['brand'] );

		update_option( Sources::OPTION, wp_json_encode( array( 'brand_source' => 'none' ) ) );
		$this->assertArrayNotHasKey( 'brand', Values::for( $product, 'simple' ) );
		remove_all_filters( 'perffeed_item_values' );

		add_filter( 'perffeed_item_values', static fn( $v ) => array_merge( $v, array( 'image' => 'x' ) ) );
		$this->assertNull( Values::for( $product, 'simple' )['image'] );
		remove_all_filters( 'perffeed_item_values' );

		add_filter( 'perffeed_item_values', '__return_empty_string' );
		$values = Values::for( $product, 'simple' );
		$this->assertSame( 'Shirt', $values['title'] );
	}
}
