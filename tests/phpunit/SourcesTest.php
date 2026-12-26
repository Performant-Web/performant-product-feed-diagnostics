<?php
/**
 * The sources of SPEC §8 F3, reading side.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Checker;
use Performant\ProductFeedDiagnostics\Sources;
use Performant\ProductFeedDiagnostics\Core\Events;
use Performant\ProductFeedDiagnostics\Schedule;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Covers Sources.
 */
class SourcesTest extends WP_UnitTestCase {

	/**
	 * Whether the Brands taxonomy was registered before the test.
	 *
	 * @var bool
	 */
	private $had_brands = false;

	/**
	 * Make sure the Brands taxonomy exists.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->had_brands = taxonomy_exists( Sources::BRAND_TAXONOMY );
		if ( ! $this->had_brands ) {
			register_taxonomy( Sources::BRAND_TAXONOMY, 'product' );
		}
	}

	/**
	 * Restore the taxonomy and the option.
	 */
	public function tear_down(): void {
		delete_option( Sources::OPTION );
		if ( ! taxonomy_exists( Sources::BRAND_TAXONOMY ) ) {
			register_taxonomy( Sources::BRAND_TAXONOMY, 'product' );
		}
		parent::tear_down();
	}

	/**
	 * Store settings as milestone 3 will.
	 *
	 * @param array<string, mixed> $settings The settings.
	 */
	private function store( array $settings ): void {
		update_option( Sources::OPTION, wp_json_encode( $settings ) );
	}

	/**
	 * Make a simple product.
	 */
	private function simple(): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Shirt' );
		$product->save();
		return $product;
	}

	/**
	 * A saved schedule is logged and is not a source change.
	 */
	public function test_saving_schedule_logs_and_does_not_set_sources_changed(): void {
		$before = count( Events::recent() );
		$saved  = Sources::save( array( 'schedule' => 'weekly' ) );
		$this->assertSame( 'weekly', $saved['schedule'] );
		$this->assertNull( $saved['sources_changed'] );
		$entries = Events::recent();
		$this->assertCount( $before + 1, $entries );
		$this->assertSame( 'weekly', $entries[0]['data']['schedule'] );
		Schedule::apply( 'off' );
	}

	/**
	 * Defaults, bad JSON and an invalid source.
	 */
	public function test_settings_defaults_and_fallbacks(): void {
		$expected = array(
			'brand_source'      => 'brands',
			'gtin_source'       => 'core',
			'warn_missing_gtin' => true,
			'keep_data'         => false,
			'schedule'          => 'off',
			'sources_changed'   => null,
		);
		$this->assertSame( $expected, Sources::settings() );
		$this->store( array( 'brand_source' => 'meta:has space' ) );
		$this->assertSame( 'brands', Sources::settings()['brand_source'] );
		update_option( Sources::OPTION, 'not json' );
		$this->assertSame( $expected, Sources::settings() );
		$this->store(
			array(
				'gtin_source'       => 'meta:_g',
				'warn_missing_gtin' => false,
			)
		);
		$this->assertSame( 'meta:_g', Sources::settings()['gtin_source'] );
		$this->assertFalse( Sources::settings()['warn_missing_gtin'] );
	}

	/**
	 * The default sources.
	 */
	public function test_defaults_read_brand_and_gtin(): void {
		$product = $this->simple();
		wp_set_object_terms( $product->get_id(), array( 'Zeta', 'Acme' ), Sources::BRAND_TAXONOMY );
		$product->set_global_unique_id( '4006381333931' );
		$product->save();
		$this->assertSame( 'Acme', Sources::brand( $product ) );
		$this->assertSame( '4006381333931', Sources::gtin( $product ) );
	}

	/**
	 * A letter in a meta GTIN reaches Checker as a format error.
	 */
	public function test_meta_gtin_with_letters_is_a_format_error(): void {
		$this->store( array( 'gtin_source' => 'meta:_lab_gtin' ) );
		$product = $this->simple();
		$product->update_meta_data( '_lab_gtin', 'ABC123' );
		$product->save();
		$this->assertSame( 'ABC123', Sources::gtin( $product ) );
		$this->assertSame( 'format', Checker::check( array( 'gtin' => Sources::gtin( $product ) ), true )[0]['detail'] );
	}

	/**
	 * An attribute brand and a meta GTIN on a variation.
	 */
	public function test_attribute_brand_and_meta_gtin(): void {
		$id = wc_create_attribute(
			array(
				'name' => 'Make',
				'slug' => 'make',
			)
		);
		register_taxonomy( 'pa_make', 'product' );
		$this->store(
			array(
				'brand_source' => 'attribute:pa_make',
				'gtin_source'  => 'meta:_my_gtin',
			)
		);

		$with = $this->simple();
		wp_set_object_terms( $with->get_id(), array( 'Acme' ), 'pa_make' );
		$this->assertSame( 'Acme', Sources::brand( $with ) );
		$this->assertSame( '', Sources::brand( $this->simple() ) );

		$parent = new WC_Product_Variable();
		$parent->set_name( 'Parent' );
		$parent->set_global_unique_id( '4006381333931' );
		$parent->save();
		wp_set_object_terms( $parent->get_id(), array( 'Acme' ), 'pa_make' );
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->update_meta_data( '_my_gtin', '4006381333932' );
		$variation->save();
		$this->assertSame( '4006381333932', Sources::gtin( $variation ) );
		$this->assertSame( 'Acme', Sources::brand( $variation ) );
		wc_delete_attribute( $id );
	}

	/**
	 * No fallback to the parent's GTIN.
	 */
	public function test_variation_gtin_does_not_fall_back_to_parent(): void {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Parent' );
		$parent->set_global_unique_id( '4006381333931' );
		$parent->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->save();
		$this->assertSame( '', Sources::gtin( $variation ) );
	}

	/**
	 * Which sources validate.
	 */
	public function test_validate(): void {
		foreach ( array( 'attribute:pa_nope', 'meta:', 'meta:has space', 'meta:' . str_repeat( 'a', 65 ), 'core' ) as $bad ) {
			$this->assertFalse( Sources::validate( 'brand', $bad ), $bad );
		}
		$this->assertFalse( Sources::validate( 'gtin', 'brands' ) );
		$this->assertFalse( Sources::validate( 'gtin', 'attribute:pa_make' ) );
		$this->assertTrue( Sources::validate( 'gtin', 'meta:_my_gtin' ) );
		$this->assertTrue( Sources::validate( 'brand', 'brands' ) );
		$this->assertTrue( Sources::validate( 'brand', 'none' ) );
		$this->assertTrue( Sources::validate( 'gtin', 'core' ) );
		$this->assertTrue( Sources::validate( 'gtin', 'none' ) );
	}

	/**
	 * Unavailable sources and the groups that are not checked.
	 */
	public function test_unavailable_and_checks(): void {
		$product = $this->simple();
		unregister_taxonomy( Sources::BRAND_TAXONOMY );
		$this->assertSame( array( 'source' => 'brands' ), Sources::unavailable( 'brand' ) );
		$this->assertFalse( Sources::checks( 'brand' ) );
		$this->assertNull( Sources::brand( $product ) );
		$this->assertTrue( Sources::checks( 'gtin' ) );

		$id = wc_create_attribute(
			array(
				'name' => 'Maker',
				'slug' => 'maker',
			)
		);
		$this->store( array( 'brand_source' => 'attribute:pa_maker' ) );
		$this->assertNull( Sources::unavailable( 'brand' ) );
		wc_delete_attribute( $id );
		$this->assertSame(
			array(
				'source'   => 'attribute',
				'taxonomy' => 'pa_maker',
				'label'    => 'maker',
			),
			Sources::unavailable( 'brand' )
		);
		$this->assertFalse( Sources::checks( 'brand' ) );

		$this->store(
			array(
				'brand_source' => 'none',
				'gtin_source'  => 'none',
			)
		);
		$this->assertFalse( Sources::checks( 'brand' ) );
		$this->assertFalse( Sources::checks( 'gtin' ) );
	}
}
