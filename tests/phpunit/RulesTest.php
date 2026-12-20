<?php
/**
 * The rule table of SPEC §8 F2: order, levels, texts and links.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Rules;
use WP_UnitTestCase;

/**
 * Covers Rules.
 */
class RulesTest extends WP_UnitTestCase {

	private const LABELS = array(
		'title-missing'       => 'No title',
		'title-long'          => 'Title longer than 150 characters',
		'title-caps'          => 'Title in capital letters',
		'description-missing' => 'No description',
		'description-long'    => 'Description longer than 5,000 characters',
		'image-missing'       => 'No product image',
		'image-format'        => 'Image format Google doesn\'t accept',
		'image-small'         => 'Image smaller than 500 × 500 pixels',
		'image-large'         => 'Image too large for Google',
		'price-missing'       => 'No price',
		'brand-missing'       => 'No brand',
		'brand-placeholder'   => 'Brand is a placeholder',
		'brand-long'          => 'Brand longer than 70 characters',
		'gtin-invalid'        => 'GTIN is not valid',
		'gtin-missing'        => 'No GTIN',
	);

	public function test_fifteen_rules_in_order_with_groups_and_levels(): void {
		$all = Rules::all();
		$this->assertCount( 15, $all );
		$this->assertSame( array_keys( self::LABELS ), array_column( $all, 'rule' ) );
		$this->assertSame( Rules::slugs(), array_column( $all, 'rule' ) );
		$this->assertSame( array( 'title', 'description', 'image', 'price', 'brand', 'gtin' ), Rules::groups() );

		$warnings = array( 'title-long', 'title-caps', 'description-long', 'brand-long', 'gtin-missing' );
		foreach ( $all as $entry ) {
			$this->assertSame( in_array( $entry['rule'], $warnings, true ) ? 'warning' : 'error', $entry['level'], $entry['rule'] );
			$this->assertSame( strtok( $entry['rule'], '-' ), $entry['group'], $entry['rule'] );
		}
		$this->assertCount( 10, array_filter( $all, fn( $e ) => 'error' === $e['level'] ) );
	}

	public function test_texts_and_google_links(): void {
		foreach ( Rules::all() as $i => $entry ) {
			$this->assertSame( self::LABELS[ $entry['rule'] ], $entry['label'] );
			$this->assertNotSame( '', $entry['cause'], $entry['rule'] );
			$this->assertNotSame( '', $entry['fix'], $entry['rule'] );
			$this->assertSame( '', $entry['guide'] );
			if ( $i <= 4 || ( $i >= 9 && $i <= 12 ) ) {
				$expected = 'https://support.google.com/merchants/answer/7052112';
			} elseif ( $i <= 8 ) {
				$expected = 'https://support.google.com/merchants/answer/6324350';
			} else {
				$expected = 'https://support.google.com/merchants/answer/6324461';
			}
			$this->assertSame( $expected, $entry['google'], $entry['rule'] );
		}
	}

	public function test_unknown_rule(): void {
		$this->assertNull( Rules::get( 'nope' ) );
		$this->assertSame( '', Rules::fix( 'nope' ) );
		$this->assertSame( 'title-long', Rules::get( 'title-long' )['rule'] );
	}

	public function test_brand_fix_names_the_source(): void {
		wc_create_attribute(
			array(
				'name' => 'Brand',
				'slug' => 'brand',
			)
		);
		register_taxonomy( 'pa_brand', 'product' );

		$fix = Rules::fix( 'brand-missing', 'attribute:pa_brand' );
		$this->assertStringContainsString( 'Brand', $fix );
		$this->assertStringContainsString( 'Sources tab', $fix );
		$this->assertStringContainsString( '_my_brand', Rules::fix( 'brand-missing', 'meta:_my_brand' ) );
		$this->assertStringContainsString( 'Brands box', Rules::fix( 'brand-missing' ) );
	}

	public function test_guides_are_on_performantweb(): void {
		foreach ( Rules::GUIDES as $slug => $address ) {
			$this->assertContains( $slug, Rules::slugs() );
			$this->assertSame( 'performantweb.com', wp_parse_url( $address, PHP_URL_HOST ), $slug );
		}
		$this->assertTrue( true );
	}

	public function test_note_is_verbatim(): void {
		$this->assertSame( 'This compares your products with the rules Google publishes. Google decides in Merchant Center what it accepts, and can refuse a product for reasons that can\'t be seen here.', Rules::note() );
	}
}
