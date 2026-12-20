<?php
/**
 * One item's values, read, cleaned, filtered and cleaned again (SPEC §8 F2).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

use WC_Product;

/**
 * Reads through the product getters in 'edit' context only. A variation's price, GTIN and image are
 * its own and never fall back to its parent's.
 */
final class Values {

	/**
	 * The values read for one item, ready for Checker.
	 *
	 * @param WC_Product $item The product or variation.
	 * @param string     $kind 'simple', 'variable' or 'variation'.
	 * @return array<string, mixed>
	 */
	public static function for( WC_Product $item, string $kind ): array {
		$values = array();
		if ( 'variation' !== $kind ) {
			$values['title']       = self::clean( (string) $item->get_name( 'edit' ) );
			$values['description'] = self::description( $item );
		}
		$image = ImageFacts::for( (int) $item->get_image_id( 'edit' ) );
		if ( 'variation' !== $kind || null !== $image ) {
			$values['image'] = $image;
		}
		if ( 'variable' !== $kind ) {
			$values['price'] = (string) $item->get_regular_price( 'edit' );
		}
		if ( 'variation' !== $kind && Sources::checks( 'brand' ) ) {
			$values['brand'] = self::clean( (string) Sources::brand( $item ) );
		}
		if ( 'variable' !== $kind && Sources::checks( 'gtin' ) ) {
			$values['gtin'] = Gtin::clean( (string) Sources::gtin( $item ) );
		}

		$filtered = apply_filters( 'perffeed_item_values', $values, $item );
		if ( ! is_array( $filtered ) ) {
			return $values;
		}
		$result = array();
		foreach ( $values as $key => $unused ) {
			if ( array_key_exists( $key, $filtered ) ) {
				$result[ $key ] = self::treat( $key, $filtered[ $key ] );
			}
		}
		return $result;
	}

	/**
	 * Decodes entities, collapses whitespace (non-breaking spaces too) and trims. Invalid UTF-8 counts as empty.
	 *
	 * @param string $text The text.
	 */
	public static function clean( string $text ): string {
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/[\s\x{00A0}]+/u', ' ', $text );
		return null === $text ? '' : trim( $text );
	}

	/**
	 * Text without shortcodes and tags, cleaned.
	 *
	 * @param string $text The text.
	 */
	private static function text( string $text ): string {
		return self::clean( wp_strip_all_tags( strip_shortcodes( $text ) ) );
	}

	/**
	 * The description, or the short description when it is empty.
	 *
	 * @param WC_Product $item The item.
	 */
	private static function description( WC_Product $item ): string {
		$text = self::text( (string) $item->get_description( 'edit' ) );
		return '' !== $text ? $text : self::text( (string) $item->get_short_description( 'edit' ) );
	}

	/**
	 * Gives a value a filter returned the same treatment as a stored one.
	 *
	 * @param string $key   The value's key.
	 * @param mixed  $value What the filter returned.
	 * @return mixed
	 */
	private static function treat( string $key, $value ) {
		if ( 'image' === $key ) {
			return self::image( $value );
		}
		$string = is_scalar( $value ) ? (string) $value : '';
		switch ( $key ) {
			case 'description':
				return self::text( $string );
			case 'gtin':
				return Gtin::clean( $string );
			case 'price':
				return $string;
			default:
				return self::clean( $string );
		}
	}

	/**
	 * An image value: null, or an array of the five known facts.
	 *
	 * @param mixed $value What the filter returned.
	 * @return array<string, mixed>|null
	 */
	private static function image( $value ): ?array {
		if ( ! is_array( $value ) ) {
			return null;
		}
		$mime = $value['mime'] ?? null;
		return array(
			'id'     => self::positive( $value['id'] ?? null ),
			'mime'   => is_string( $mime ) && '' !== $mime ? $mime : null,
			'width'  => self::positive( $value['width'] ?? null ),
			'height' => self::positive( $value['height'] ?? null ),
			'bytes'  => self::positive( $value['bytes'] ?? null ),
		);
	}

	/**
	 * An integer above 0 from a number or numeric string, else null.
	 *
	 * @param mixed $value The value.
	 */
	private static function positive( $value ): ?int {
		$number = is_numeric( $value ) ? (int) $value : 0;
		return $number > 0 ? $number : null;
	}
}
