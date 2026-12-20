<?php
/**
 * Where the brand and the GTIN are read from (SPEC §8 F3, reading side).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

use WC_Product;

/**
 * Reads the settings, validates a source, reads a product's brand and GTIN, says when a source is unavailable.
 * Saving the settings is the REST controller's job.
 */
final class Sources {

	public const OPTION         = 'perffeed_settings';
	public const BRAND_TAXONOMY = 'product_brand'; // Confirmed in WooCommerce 11.4.1 (SPEC §15 question 2).

	private const KEY_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

	/**
	 * The settings, each falling back to its default when missing, malformed or invalid.
	 *
	 * @return array{brand_source: string, gtin_source: string, warn_missing_gtin: bool, keep_data: bool, sources_changed: ?string}
	 */
	public static function settings(): array {
		$defaults = array(
			'brand_source'      => 'brands',
			'gtin_source'       => 'core',
			'warn_missing_gtin' => true,
			'keep_data'         => false,
			'sources_changed'   => null,
		);
		$stored   = get_option( self::OPTION, '' );
		$stored   = is_string( $stored ) ? json_decode( $stored, true ) : null;
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}
		$settings = $defaults;
		foreach ( array( 'brand', 'gtin' ) as $group ) {
			$value = $stored[ $group . '_source' ] ?? null;
			if ( is_string( $value ) && self::is_well_formed( $group, $value ) ) {
				$settings[ $group . '_source' ] = $value;
			}
		}
		foreach ( array( 'warn_missing_gtin', 'keep_data' ) as $flag ) {
			if ( isset( $stored[ $flag ] ) && is_bool( $stored[ $flag ] ) ) {
				$settings[ $flag ] = $stored[ $flag ];
			}
		}
		if ( isset( $stored['sources_changed'] ) && is_string( $stored['sources_changed'] ) ) {
			$settings['sources_changed'] = $stored['sources_changed'];
		}
		return $settings;
	}

	/**
	 * Whether a stored source is of a known shape. An attribute that has since been deleted still is, so
	 * that unavailable() can name it instead of the setting silently reverting to the default.
	 *
	 * @param string $group  'brand' or 'gtin'.
	 * @param string $source The source string.
	 */
	private static function is_well_formed( string $group, string $source ): bool {
		if ( 'brand' === $group && 0 === strpos( $source, 'attribute:' ) ) {
			return 1 === preg_match( '/^[a-z0-9_-]{1,64}$/', substr( $source, 10 ) );
		}
		return self::validate( $group, $source );
	}

	/**
	 * Whether a source string is allowed for a group.
	 *
	 * @param string $group  'brand' or 'gtin'.
	 * @param string $source The source string.
	 */
	public static function validate( string $group, string $source ): bool {
		if ( 'none' === $source ) {
			return in_array( $group, array( 'brand', 'gtin' ), true );
		}
		if ( 'brand' === $group && 'brands' === $source ) {
			return true;
		}
		if ( 'gtin' === $group && 'core' === $source ) {
			return true;
		}
		if ( 'brand' === $group && 0 === strpos( $source, 'attribute:' ) ) {
			return in_array( substr( $source, 10 ), self::attribute_taxonomies(), true );
		}
		if ( in_array( $group, array( 'brand', 'gtin' ), true ) && 0 === strpos( $source, 'meta:' ) ) {
			return 1 === preg_match( self::KEY_PATTERN, substr( $source, 5 ) );
		}
		return false;
	}

	/**
	 * Why a group's source can't be read now, or null when it can.
	 *
	 * @param string $group 'brand' or 'gtin'.
	 * @return array<string, string>|null
	 */
	public static function unavailable( string $group ): ?array {
		if ( 'brand' !== $group ) {
			return null; // The GTIN sources (core, meta) are always there.
		}
		$source = self::settings()['brand_source'];
		if ( 'brands' === $source && ! taxonomy_exists( self::BRAND_TAXONOMY ) ) {
			return array( 'source' => 'brands' );
		}
		if ( 0 === strpos( $source, 'attribute:' ) ) {
			$taxonomy = substr( $source, 10 );
			if ( ! in_array( $taxonomy, self::attribute_taxonomies(), true ) ) {
				return array(
					'source'   => 'attribute',
					'taxonomy' => $taxonomy,
					'label'    => 0 === strpos( $taxonomy, 'pa_' ) ? substr( $taxonomy, 3 ) : $taxonomy,
				);
			}
		}
		return null;
	}

	/**
	 * Whether a group is checked at all: its source is not 'none' and not unavailable (Must never 7).
	 *
	 * @param string $group 'brand' or 'gtin'.
	 */
	public static function checks( string $group ): bool {
		$source = self::settings()[ $group . '_source' ] ?? 'none';
		return 'none' !== $source && null === self::unavailable( $group );
	}

	/**
	 * The product's brand, raw; null when the group is not checked. A variation reads its parent's.
	 *
	 * @param WC_Product $product The product, or a variation.
	 */
	public static function brand( WC_Product $product ): ?string {
		if ( ! self::checks( 'brand' ) ) {
			return null;
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( ! $parent instanceof WC_Product ) {
				return '';
			}
			$product = $parent;
		}
		$source = self::settings()['brand_source'];
		if ( 0 === strpos( $source, 'meta:' ) ) {
			return self::meta( $product, substr( $source, 5 ) );
		}
		$taxonomy = 'brands' === $source ? self::BRAND_TAXONOMY : substr( $source, 10 );
		$names    = wp_get_post_terms(
			$product->get_id(),
			$taxonomy,
			array(
				'orderby' => 'name',
				'order'   => 'ASC',
				'fields'  => 'names',
			)
		);
		if ( is_wp_error( $names ) || empty( $names ) ) {
			return '';
		}
		return trim( (string) reset( $names ) );
	}

	/**
	 * The item's own GTIN, raw, never its parent's; null when the group is not checked.
	 *
	 * @param WC_Product $item A product or a variation.
	 */
	public static function gtin( WC_Product $item ): ?string {
		if ( ! self::checks( 'gtin' ) ) {
			return null;
		}
		$source = self::settings()['gtin_source'];
		if ( 0 === strpos( $source, 'meta:' ) ) {
			return self::meta( $item, substr( $source, 5 ) );
		}
		return (string) $item->get_global_unique_id( 'edit' );
	}

	/**
	 * A custom field as a trimmed string; '' when it is not a scalar.
	 *
	 * @param WC_Product $item The item.
	 * @param string     $key  The meta key.
	 */
	private static function meta( WC_Product $item, string $key ): string {
		$value = $item->get_meta( $key, true, 'edit' );
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * The taxonomy names of the store's global attributes.
	 *
	 * @return string[]
	 */
	private static function attribute_taxonomies(): array {
		return function_exists( 'wc_get_attribute_taxonomy_names' ) ? wc_get_attribute_taxonomy_names() : array();
	}
}
