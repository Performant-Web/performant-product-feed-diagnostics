<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\ProductFeedDiagnostics
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-product-feed-diagnostics/performant-product-feed-diagnostics.php' );

/*
 * The few WooCommerce members Sources uses; WooCommerce ships no stubs and we add no dependency.
 */
// phpcs:disable Generic.Files.OneObjectStructurePerFile, Squiz.Commenting, WordPress.NamingConventions.ValidFunctionName
class WC_Product {
	public function get_id(): int {
		return 0;
	}
	/** @param string $context The context. */
	public function get_status( $context = 'view' ): string {
		return $context;
	}
	public function get_parent_id(): int {
		return 0;
	}
	/** @param string $type The type. */
	public function is_type( $type ): bool {
		return (bool) $type;
	}
	/** @param string $context The context. */
	public function get_global_unique_id( $context = 'view' ): string {
		return $context;
	}
	/** @param string $context The context. */
	public function get_name( $context = 'view' ): string {
		return $context;
	}
	/** @param string $context The context. */
	public function get_description( $context = 'view' ): string {
		return $context;
	}
	/** @param string $context The context. */
	public function get_short_description( $context = 'view' ): string {
		return $context;
	}
	/** @param string $context The context. */
	public function get_regular_price( $context = 'view' ): string {
		return $context;
	}
	/** @param string $context The context. */
	public function get_image_id( $context = 'view' ): int {
		return (int) $context;
	}
	/**
	 * @param string $key     The key.
	 * @param bool   $single  Single.
	 * @param string $context The context.
	 * @return mixed
	 */
	public function get_meta( $key = '', $single = true, $context = 'view' ) {
		return array( $key, $single, $context );
	}
}

class WC_Product_Variable extends WC_Product {
}

class WC_Product_Variation extends WC_Product {
}

class WC_Product_Grouped extends WC_Product {
}

/**
 * @param mixed $id The id.
 * @return WC_Product|false
 */
function wc_get_product( $id ) {
	return $id ? new WC_Product() : false;
}

/** @return string[] */
function wc_get_attribute_taxonomy_names() {
	return array();
}
