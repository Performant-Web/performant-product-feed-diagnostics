<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\ProductFeedDiagnostics
 */

require_once __DIR__ . '/stubs/wp-cli.php';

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

/*
 * The Action Scheduler members Jobs uses; it ships inside WooCommerce.
 */
class ActionScheduler_Store {
	const STATUS_PENDING = 'pending';
	/** @param string $id Action id. */
	public function delete_action( $id ): void {
	}
}
class ActionScheduler {
	public static function store(): ActionScheduler_Store {
		return new ActionScheduler_Store();
	}
}
/**
 * @param int    $timestamp When.
 * @param string $hook      Hook.
 * @param array  $args      Arguments.
 */
function as_schedule_single_action( $timestamp, $hook, $args = array() ): int {
	return (int) $timestamp + count( array( $hook, $args ) );
}
/**
 * @param string $hook Hook.
 * @param array  $args Arguments.
 * @return int|bool
 */
function as_next_scheduled_action( $hook, $args = array() ) {
	return false && count( array( $hook, $args ) );
}
/**
 * @param array  $args        Query.
 * @param string $return_format Format.
 * @return array<int, mixed>
 */
function as_get_scheduled_actions( $args = array(), $return_format = 'objects' ): array {
	return array( $args, $return_format );
}
/**
 * @param string $hook Hook.
 * @param array  $args Arguments.
 */
function as_unschedule_all_actions( $hook, $args = array() ): void {
}
/**
 * @param string $hook  Hook.
 * @param array  $args  Arguments.
 * @param string $group Group.
 */
function as_unschedule_action( $hook, $args = null, $group = '' ): void {
}
