<?php
/**
 * Cleans a GTIN and checks it against the GS1 rules (SPEC §8 F2).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

/**
 * Pure functions: no WordPress or WooCommerce calls, nothing logged, nothing thrown.
 */
final class Gtin {

	/** Detail of rule 14 when a character is not a digit. */
	public const FORMAT = 'format';

	/** Detail of rule 14 when the length is not 8, 12, 13 or 14. */
	public const LENGTH = 'length';

	/** Detail of rule 14 when the last digit is not the GS1 check digit. */
	public const CHECK_DIGIT = 'check-digit';

	/** Lengths GS1 uses: EAN-8, UPC-A, EAN-13 and GTIN-14. A 10-digit ISBN is not converted. */
	private const LENGTHS = array( 8, 12, 13, 14 );

	/**
	 * Removes spaces, tabs, line breaks, non-breaking spaces and dashes. Nothing else is removed, so
	 * a value with letters keeps them and fails `format`.
	 *
	 * The non-breaking space is matched as its two UTF-8 bytes, not with the /u flag, so that a value
	 * with invalid UTF-8 is still cleaned instead of making preg_replace() fail.
	 *
	 * @param string $raw The GTIN as the store holds it.
	 * @return string The cleaned GTIN, or '' when nothing is left.
	 */
	public static function clean( string $raw ): string {
		return (string) preg_replace( '/\s|-|\xC2\xA0/', '', $raw );
	}

	/**
	 * Checks a cleaned GTIN in SPEC order and names the first test it fails.
	 *
	 * @param string $clean A value from clean().
	 * @return string '' when valid or empty (an empty GTIN is gtin-missing, decided by Checker),
	 *                otherwise FORMAT, LENGTH or CHECK_DIGIT.
	 */
	public static function verify( string $clean ): string {
		if ( '' === $clean ) {
			return '';
		}
		if ( ! ctype_digit( $clean ) ) {
			return self::FORMAT;
		}
		if ( ! in_array( strlen( $clean ), self::LENGTHS, true ) ) {
			return self::LENGTH;
		}
		return self::has_valid_check_digit( $clean ) ? '' : self::CHECK_DIGIT;
	}

	/**
	 * GS1 check digit: from the right, the digits before the check digit are weighted 3, 1, 3, 1 …;
	 * the check digit brings the weighted sum to a multiple of 10.
	 *
	 * @param string $gtin A digits-only GTIN of a valid length.
	 */
	private static function has_valid_check_digit( string $gtin ): bool {
		$body   = substr( $gtin, 0, -1 );
		$sum    = 0;
		$weight = 3;
		for ( $i = strlen( $body ) - 1; $i >= 0; $i-- ) {
			$sum   += (int) $body[ $i ] * $weight;
			$weight = 4 - $weight;
		}
		$expected = ( 10 - ( $sum % 10 ) ) % 10;

		return (int) substr( $gtin, -1 ) === $expected;
	}
}
