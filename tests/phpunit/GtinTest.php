<?php
/**
 * The GTIN cases of SPEC §8 F2: cleaning, the four tests and their order.
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics\Tests;

use Performant\ProductFeedDiagnostics\Gtin;
use WP_UnitTestCase;

/**
 * Covers Gtin::clean() and Gtin::verify().
 */
class GtinTest extends WP_UnitTestCase {

	/**
	 * Values that clean and verify with no problem.
	 *
	 * @return array<string, array{string}>
	 */
	public function valid_gtin_provider(): array {
		return array(
			'EAN-13'  => array( '4006381333931' ),
			'UPC-A'   => array( '036000291452' ),
			'EAN-8'   => array( '73513537' ),
			'GTIN-14' => array( '10614141000415' ),
			'dashed'  => array( '4006-3813 33931' ),
		);
	}

	/**
	 * Each valid value is accepted once cleaned.
	 *
	 * @dataProvider valid_gtin_provider
	 *
	 * @param string $raw The value as stored.
	 */
	public function test_valid_gtins_verify( string $raw ): void {
		$this->assertSame( '', Gtin::verify( Gtin::clean( $raw ) ) );
	}

	/**
	 * Values that fail, each with the first test it fails.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function failing_gtin_provider(): array {
		return array(
			'check digit wrong'        => array( '4006381333932', Gtin::CHECK_DIGIT ),
			'13 digits, one short'     => array( '40063813339', Gtin::LENGTH ),
			'10-digit ISBN-like value' => array( '0306406152', Gtin::LENGTH ),
			'letters'                  => array( 'ABC123', Gtin::FORMAT ),
			'format before length'     => array( '12345678901A', Gtin::FORMAT ),
		);
	}

	/**
	 * Each invalid value names the first test it fails, in SPEC order.
	 *
	 * @dataProvider failing_gtin_provider
	 *
	 * @param string $clean    The value as stored.
	 * @param string $expected The detail Gtin::verify() must return.
	 */
	public function test_invalid_gtins_name_the_first_failing_test( string $clean, string $expected ): void {
		$this->assertSame( $expected, Gtin::verify( Gtin::clean( $clean ) ) );
	}

	public function test_dashes_and_whitespace_are_removed(): void {
		$this->assertSame( '', Gtin::clean( '-' ) );
		$this->assertSame( '', Gtin::clean( ' - ' ) );
		$this->assertSame( '4006381333931', Gtin::clean( " 4006381333931\u{00A0}" ) );
		$this->assertSame( '4006381333931', Gtin::clean( "4006\t381333931\n" ) );
	}

	/**
	 * SPEC §8 F2: a letter in a GTIN is a format error, not a length error.
	 */
	public function test_abc123_is_a_format_error(): void {
		$this->assertSame( Gtin::FORMAT, Gtin::verify( Gtin::clean( 'ABC123' ) ) );
	}

	public function test_other_characters_are_kept(): void {
		$this->assertSame( 'ABC123', Gtin::clean( 'ABC123' ) );
	}

	public function test_empty_gtin_is_not_invalid(): void {
		$this->assertSame( '', Gtin::verify( '' ) );
		$this->assertSame( '', Gtin::verify( Gtin::clean( '-' ) ) );
	}

	public function test_exactly_one_last_digit_verifies_for_a_12_digit_body(): void {
		$valid = array();
		for ( $digit = 0; $digit <= 9; $digit++ ) {
			$candidate = '400638133393' . $digit;
			if ( '' === Gtin::verify( $candidate ) ) {
				$valid[] = $candidate;
			}
		}
		$this->assertSame( array( '4006381333931' ), $valid );
	}
}
