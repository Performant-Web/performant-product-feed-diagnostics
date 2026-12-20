<?php
/**
 * The 15 rules with their texts and links (SPEC §8 F2, F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

/**
 * The rules as data. Which rule an item fails is decided by Checker; showing them is the screen's.
 */
final class Rules {

	/**
	 * "Learn more" guides: rule slug => address on performantweb.com. Empty until a guide exists
	 * (SPEC §15 question 3); a rule with no guide shows no link.
	 */
	public const GUIDES = array();

	private const SPEC_PAGE  = 'https://support.google.com/merchants/answer/7052112';
	private const IMAGE_PAGE = 'https://support.google.com/merchants/answer/6324350';
	private const GTIN_PAGE  = 'https://support.google.com/merchants/answer/6324461';

	private const ALL_KINDS   = array( 'simple', 'variable' );
	private const IMAGE_KINDS = array( 'simple', 'variable', 'variation' );
	private const PRICE_KINDS = array( 'simple', 'variation' );

	/**
	 * Every rule, in the order of the table in SPEC §8 F2, each with its texts and links.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$texts   = self::texts();
		$entries = array();
		foreach ( self::table() as $entry ) {
			$slug      = $entry['rule'];
			$entries[] = $entry + $texts[ $slug ] + array( 'guide' => self::guide( $slug ) );
		}
		return $entries;
	}

	/**
	 * One rule, or null for a slug that is not a rule.
	 *
	 * @param string $rule The rule's slug.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $rule ): ?array {
		foreach ( self::all() as $entry ) {
			if ( $rule === $entry['rule'] ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * The slugs, in table order.
	 *
	 * @return string[]
	 */
	public static function slugs(): array {
		return array_column( self::table(), 'rule' );
	}

	/**
	 * The six group names, in order.
	 *
	 * @return string[]
	 */
	public static function groups(): array {
		return array( 'title', 'description', 'image', 'price', 'brand', 'gtin' );
	}

	/**
	 * The fix for a rule. Only brand-missing depends on where the brand is read from.
	 *
	 * @param string $rule         The rule's slug.
	 * @param string $brand_source `brands`, `attribute:<taxonomy>` or `meta:<key>`.
	 * @return string The fix, or '' for an unknown rule.
	 */
	public static function fix( string $rule, string $brand_source = 'brands' ): string {
		if ( 'brand-missing' === $rule ) {
			return self::brand_fix( $brand_source );
		}
		$texts = self::texts();
		return $texts[ $rule ]['fix'] ?? '';
	}

	/**
	 * The note shown beside every result (F5).
	 */
	public static function note(): string {
		return __( 'This compares your products with the rules Google publishes. Google decides in Merchant Center what it accepts, and can refuse a product for reasons that can\'t be seen here.', 'performant-product-feed-diagnostics' );
	}

	/**
	 * The guide address of a rule, or '' when it has none.
	 *
	 * @param string $slug The rule's slug.
	 * @return string
	 */
	private static function guide( string $slug ): string {
		$guides = self::GUIDES;
		return isset( $guides[ $slug ] ) ? (string) $guides[ $slug ] : ''; // @phpstan-ignore-line isset.offset
	}

	/**
	 * The brand fix, naming the chosen source.
	 *
	 * @param string $source The brand source setting.
	 */
	private static function brand_fix( string $source ): string {
		if ( 0 === strpos( $source, 'attribute:' ) ) {
			$taxonomy = substr( $source, strlen( 'attribute:' ) );
			$label    = wc_attribute_label( $taxonomy ); // @phpstan-ignore-line function.notFound
			/* translators: %s: the name of a product attribute */
			$first = sprintf( __( 'Add the attribute %s to the product.', 'performant-product-feed-diagnostics' ), $label );
		} elseif ( 0 === strpos( $source, 'meta:' ) ) {
			/* translators: %s: the key of a custom field */
			$first = sprintf( __( 'Fill the custom field %s on the product.', 'performant-product-feed-diagnostics' ), substr( $source, strlen( 'meta:' ) ) );
		} else {
			$first = __( 'Choose a brand in the Brands box on the product.', 'performant-product-feed-diagnostics' );
		}
		return $first . ' ' . __( 'If your feed sets the brand another way, change the source on the Sources tab.', 'performant-product-feed-diagnostics' );
	}

	/**
	 * The data part of each rule.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function table(): array {
		$rows = array(
			array( 'title-missing', 'title', 'error', self::ALL_KINDS, self::SPEC_PAGE ),
			array( 'title-long', 'title', 'warning', self::ALL_KINDS, self::SPEC_PAGE ),
			array( 'title-caps', 'title', 'warning', self::ALL_KINDS, self::SPEC_PAGE ),
			array( 'description-missing', 'description', 'error', self::ALL_KINDS, self::SPEC_PAGE ),
			array( 'description-long', 'description', 'warning', self::ALL_KINDS, self::SPEC_PAGE ),
			array( 'image-missing', 'image', 'error', self::IMAGE_KINDS, self::IMAGE_PAGE ),
			array( 'image-format', 'image', 'error', self::IMAGE_KINDS, self::IMAGE_PAGE ),
			array( 'image-small', 'image', 'error', self::IMAGE_KINDS, self::IMAGE_PAGE ),
			array( 'image-large', 'image', 'error', self::IMAGE_KINDS, self::IMAGE_PAGE ),
			array( 'price-missing', 'price', 'error', self::PRICE_KINDS, self::SPEC_PAGE ),
			array( 'brand-missing', 'brand', 'error', self::ALL_KINDS, self::SPEC_PAGE ),
			array( 'brand-placeholder', 'brand', 'error', self::ALL_KINDS, self::SPEC_PAGE ),
			array( 'brand-long', 'brand', 'warning', self::ALL_KINDS, self::SPEC_PAGE ),
			array( 'gtin-invalid', 'gtin', 'error', self::PRICE_KINDS, self::GTIN_PAGE ),
			array( 'gtin-missing', 'gtin', 'warning', self::PRICE_KINDS, self::GTIN_PAGE ),
		);
		return array_map(
			static fn( array $row ): array => array(
				'rule'   => $row[0],
				'group'  => $row[1],
				'level'  => $row[2],
				'kinds'  => $row[3],
				'google' => $row[4],
			),
			$rows
		);
	}

	/**
	 * The translated label, cause and fix of every rule.
	 *
	 * @return array<string, array{label: string, cause: string, fix: string}>
	 */
	private static function texts(): array {
		return array_merge(
			self::title_texts(),
			self::description_texts(),
			self::image_texts(),
			self::price_and_brand_texts(),
			self::gtin_texts()
		);
	}

	/**
	 * Texts of rules 1 to 3.
	 *
	 * @return array<string, array{label: string, cause: string, fix: string}>
	 */
	private static function title_texts(): array {
		return array(
			'title-missing' => array(
				'label' => __( 'No title', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The product has no name.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Give the product a name.', 'performant-product-feed-diagnostics' ),
			),
			'title-long'    => array(
				'label' => __( 'Title longer than 150 characters', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The name has more than 150 characters.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Shorten the name. Google\'s limit for a title is 150 characters.', 'performant-product-feed-diagnostics' ),
			),
			'title-caps'    => array(
				'label' => __( 'Title in capital letters', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The name is written entirely in capital letters.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Write the name in ordinary case.', 'performant-product-feed-diagnostics' ),
			),
		);
	}

	/**
	 * Texts of rules 4 and 5.
	 *
	 * @return array<string, array{label: string, cause: string, fix: string}>
	 */
	private static function description_texts(): array {
		return array(
			'description-missing' => array(
				'label' => __( 'No description', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The product has neither a description nor a short description.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Write a product description or a short description.', 'performant-product-feed-diagnostics' ),
			),
			'description-long'    => array(
				'label' => __( 'Description longer than 5,000 characters', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The description has more than 5,000 characters.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Google\'s limit is 5,000 characters. Put what matters first.', 'performant-product-feed-diagnostics' ),
			),
		);
	}

	/**
	 * Texts of rules 6 to 9.
	 *
	 * @return array<string, array{label: string, cause: string, fix: string}>
	 */
	private static function image_texts(): array {
		return array(
			'image-missing' => array(
				'label' => __( 'No product image', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The product has no image, or its image is no longer in the media library.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Set a product image.', 'performant-product-feed-diagnostics' ),
			),
			'image-format'  => array(
				'label' => __( 'Image format Google doesn\'t accept', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The image is not a JPEG, WebP, PNG, GIF, BMP or TIFF file.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Upload the image as JPEG, WebP, PNG, GIF, BMP or TIFF.', 'performant-product-feed-diagnostics' ),
			),
			'image-small'   => array(
				'label' => __( 'Image smaller than 500 × 500 pixels', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The image is smaller than 500 pixels on at least one side.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Upload an image at least 500 pixels wide and 500 high. Google enforces this for every product from 31 January 2027.', 'performant-product-feed-diagnostics' ),
			),
			'image-large'   => array(
				'label' => __( 'Image too large for Google', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The image has more than 64 megapixels or is larger than 16 MB.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Upload a smaller file: at most 64 megapixels and 16 MB.', 'performant-product-feed-diagnostics' ),
			),
		);
	}

	/**
	 * Texts of rules 10 to 13.
	 *
	 * @return array<string, array{label: string, cause: string, fix: string}>
	 */
	private static function price_and_brand_texts(): array {
		return array(
			'price-missing'     => array(
				'label' => __( 'No price', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The regular price is empty or not above zero.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Enter a regular price above zero: Product data → General, or the variation\'s settings.', 'performant-product-feed-diagnostics' ),
			),
			'brand-missing'     => array(
				'label' => __( 'No brand', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The product has no brand in the place you chose for it.', 'performant-product-feed-diagnostics' ),
				'fix'   => self::brand_fix( 'brands' ),
			),
			'brand-placeholder' => array(
				'label' => __( 'Brand is a placeholder', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The brand is "n/a", "generic" or "no brand".', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Use the brand name shoppers know.', 'performant-product-feed-diagnostics' ),
			),
			'brand-long'        => array(
				'label' => __( 'Brand longer than 70 characters', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The brand has more than 70 characters.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Shorten it. Google\'s limit is 70 characters.', 'performant-product-feed-diagnostics' ),
			),
		);
	}

	/**
	 * Texts of rules 14 and 15.
	 *
	 * @return array<string, array{label: string, cause: string, fix: string}>
	 */
	private static function gtin_texts(): array {
		return array(
			'gtin-invalid' => array(
				'label' => __( 'GTIN is not valid', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The GTIN is not made of digits, has the wrong length, or its check digit is wrong.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Copy the number under the barcode again: Product data → Inventory → "GTIN, UPC, EAN, or ISBN" (for a variation, in its settings). A 10-digit ISBN must be converted to 13 digits. If the product has no manufacturer\'s barcode, leave the field empty.', 'performant-product-feed-diagnostics' ),
			),
			'gtin-missing' => array(
				'label' => __( 'No GTIN', 'performant-product-feed-diagnostics' ),
				'cause' => __( 'The GTIN field is empty.', 'performant-product-feed-diagnostics' ),
				'fix'   => __( 'Enter the manufacturer\'s barcode number if the product has one. If it has none (your own brand, handmade, made to order), leave it empty; the warning can be switched off on the Sources tab.', 'performant-product-feed-diagnostics' ),
			),
		);
	}
}
