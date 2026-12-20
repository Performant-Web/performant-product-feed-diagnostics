<?php
/**
 * An item's values in, its problems out (SPEC §8 F2).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

/**
 * Pure: no database, option, HTTP or WooCommerce call. Within a group the first matching line is the
 * item's problem for that group, so an item has at most one problem per group.
 */
final class Checker {

	private const MIME_TYPES   = array( 'image/jpeg', 'image/webp', 'image/png', 'image/gif', 'image/bmp', 'image/tiff' );
	private const PLACEHOLDERS = array( 'n/a', 'generic', 'no brand' );
	private const DETAIL_MAX   = 190;

	/**
	 * The problems of one item, in the order of the F2 table.
	 *
	 * @param array<string, mixed> $values            From Values::for().
	 * @param bool                 $warn_missing_gtin Whether an empty GTIN is a warning.
	 * @return array<int, array{rule: string, level: string, detail: string}>
	 */
	public static function check( array $values, bool $warn_missing_gtin ): array {
		$found    = array(
			array_key_exists( 'title', $values ) ? self::title( self::text( $values['title'] ) ) : null,
			array_key_exists( 'description', $values ) ? self::description( self::text( $values['description'] ) ) : null,
			array_key_exists( 'image', $values ) ? self::image( $values['image'] ) : null,
			array_key_exists( 'price', $values ) ? self::price( self::text( $values['price'] ) ) : null,
			array_key_exists( 'brand', $values ) ? self::brand( self::text( $values['brand'] ) ) : null,
			array_key_exists( 'gtin', $values ) ? self::gtin( self::text( $values['gtin'] ), $warn_missing_gtin ) : null,
		);
		$problems = array();
		foreach ( $found as $problem ) {
			if ( null !== $problem ) {
				$problems[] = self::problem( $problem[0], $problem[1] );
			}
		}
		return $problems;
	}

	/**
	 * A value as a string.
	 *
	 * @param mixed $value The value.
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * A problem with its level and a detail cut to 190 characters.
	 *
	 * @param string $rule   The rule's slug.
	 * @param string $detail The detail.
	 * @return array{rule: string, level: string, detail: string}
	 */
	private static function problem( string $rule, string $detail ): array {
		$entry = Rules::get( $rule );
		return array(
			'rule'   => $rule,
			'level'  => null === $entry ? 'error' : (string) $entry['level'],
			'detail' => mb_substr( $detail, 0, self::DETAIL_MAX, 'UTF-8' ),
		);
	}

	/**
	 * Title rules.
	 *
	 * @param string $title The title.
	 * @return array{0: string, 1: string}|null
	 */
	private static function title( string $title ): ?array {
		if ( '' === $title ) {
			return array( 'title-missing', '' );
		}
		$length = mb_strlen( $title, 'UTF-8' );
		if ( $length > 150 ) {
			return array( 'title-long', (string) $length );
		}
		if ( preg_match_all( '/[\p{Lu}\p{Ll}\p{Lt}]/u', $title ) >= 8 && ! preg_match( '/\p{Ll}/u', $title ) ) {
			return array( 'title-caps', '' );
		}
		return null;
	}

	/**
	 * Description rules.
	 *
	 * @param string $description The description.
	 * @return array{0: string, 1: string}|null
	 */
	private static function description( string $description ): ?array {
		if ( '' === $description ) {
			return array( 'description-missing', '' );
		}
		$length = mb_strlen( $description, 'UTF-8' );
		return $length > 5000 ? array( 'description-long', (string) $length ) : null;
	}

	/**
	 * Image rules.
	 *
	 * @param mixed $image Null or the image facts.
	 * @return array{0: string, 1: string}|null
	 */
	private static function image( $image ): ?array {
		if ( ! is_array( $image ) ) {
			return array( 'image-missing', '' );
		}
		$mime = $image['mime'] ?? null;
		if ( is_string( $mime ) && '' !== $mime && ! in_array( $mime, self::MIME_TYPES, true ) ) {
			return array( 'image-format', $mime );
		}
		$width  = isset( $image['width'] ) && is_numeric( $image['width'] ) ? (int) $image['width'] : null;
		$height = isset( $image['height'] ) && is_numeric( $image['height'] ) ? (int) $image['height'] : null;
		$bytes  = isset( $image['bytes'] ) && is_numeric( $image['bytes'] ) ? (int) $image['bytes'] : null;
		$known  = null !== $width && null !== $height;
		if ( $known && ( $width < 500 || $height < 500 ) ) {
			return array( 'image-small', $width . ' × ' . $height );
		}
		if ( $known && $width * $height > 64000000 ) {
			return array( 'image-large', round( $width * $height / 1000000 ) . ' megapixels' );
		}
		if ( null !== $bytes && $bytes > 16777216 ) {
			return array( 'image-large', number_format( $bytes / 1048576, 1, '.', '' ) . ' MB' );
		}
		return null;
	}

	/**
	 * Price rule: the stored regular price against zero, nothing else.
	 *
	 * @param string $price The regular price.
	 * @return array{0: string, 1: string}|null
	 */
	private static function price( string $price ): ?array {
		if ( '' === trim( $price ) ) {
			return array( 'price-missing', 'empty' );
		}
		return ( ! is_numeric( $price ) || (float) $price <= 0 ) ? array( 'price-missing', 'zero' ) : null;
	}

	/**
	 * Brand rules.
	 *
	 * @param string $brand The brand.
	 * @return array{0: string, 1: string}|null
	 */
	private static function brand( string $brand ): ?array {
		if ( '' === $brand ) {
			return array( 'brand-missing', '' );
		}
		if ( in_array( mb_strtolower( trim( $brand ), 'UTF-8' ), self::PLACEHOLDERS, true ) ) {
			return array( 'brand-placeholder', $brand );
		}
		$length = mb_strlen( $brand, 'UTF-8' );
		return $length > 70 ? array( 'brand-long', (string) $length ) : null;
	}

	/**
	 * GTIN rules.
	 *
	 * @param string $gtin              The cleaned GTIN.
	 * @param bool   $warn_missing_gtin Whether an empty GTIN is a warning.
	 * @return array{0: string, 1: string}|null
	 */
	private static function gtin( string $gtin, bool $warn_missing_gtin ): ?array {
		if ( '' === $gtin ) {
			return $warn_missing_gtin ? array( 'gtin-missing', '' ) : null;
		}
		$result = Gtin::verify( $gtin );
		return '' !== $result ? array( 'gtin-invalid', $result ) : null;
	}
}
