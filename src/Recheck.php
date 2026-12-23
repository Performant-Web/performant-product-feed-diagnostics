<?php
/**
 * Deletes a product's or variation's rows when it leaves publish or is deleted (SPEC §9, F1).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

use WP_Post;

/**
 * The hooks only collect IDs; one shutdown callback deletes them, so a request costs at most 2 queries.
 * Registered by Plugin only in wp-admin and WP-CLI; the front end never runs these hooks.
 */
final class Recheck {

	/**
	 * Product IDs whose rows go at shutdown.
	 *
	 * @var int[]
	 */
	private static array $product_ids = array();

	/**
	 * Item IDs (variations) whose rows go at shutdown.
	 *
	 * @var int[]
	 */
	private static array $item_ids = array();

	/**
	 * Whether these hooks belong on this request: wp-admin or WP-CLI.
	 */
	public static function applies(): bool {
		return is_admin() || ( defined( 'WP_CLI' ) && WP_CLI );
	}

	/**
	 * Hook the status change and the permanent delete.
	 */
	public static function register(): void {
		add_action( 'transition_post_status', array( self::class, 'on_transition' ), 10, 3 );
		add_action( 'before_delete_post', array( self::class, 'on_delete' ), 10, 2 );
		// Priority 100: after WooCommerce stored the product (SPEC §15 Q1).
		add_action( 'woocommerce_process_product_meta', array( self::class, 'on_product_saved' ), 100, 1 );
		add_action( 'woocommerce_save_product_variation', array( self::class, 'on_variation_saved' ), 100, 1 );
		add_action( 'woocommerce_product_quick_edit_save', array( self::class, 'on_quick_edit' ), 10, 1 );
	}

	/**
	 * The product edit screen was saved.
	 *
	 * @param int $post_id The product.
	 */
	public static function on_product_saved( $post_id ): void {
		self::saved_product( (int) $post_id );
	}

	/**
	 * A variation was saved from the Variations panel.
	 *
	 * @param int $variation_id The variation.
	 */
	public static function on_variation_saved( $variation_id ): void {
		self::saved_variation( (int) $variation_id );
	}

	/**
	 * Quick Edit was saved.
	 *
	 * @param mixed $product The WC_Product.
	 */
	public static function on_quick_edit( $product ): void {
		if ( $product instanceof \WC_Product ) {
			self::saved_product( $product->get_id() );
		}
	}

	/**
	 * Re-check a saved product's own item, and drop variation rows that no longer apply (SPEC §8 F4).
	 * Variations' own rows are written by their own save. At most 10 queries of ours.
	 *
	 * @param int $id The product.
	 */
	public static function saved_product( int $id ): void {
		if ( ! Items::ready() ) {
			return;
		}
		$product = wc_get_product( $id );
		$kind    = $product && Catalogue::is_product( $product ) ? Catalogue::kind( $product ) : null;
		if ( null === $kind ) {
			Items::delete_products( array( $id ) );
			return;
		}
		if ( ! Items::has_own_row( $id ) && Items::count() >= Items::cap() ) {
			return;
		}
		Items::delete_variations_except( $id, Catalogue::VARIABLE === $kind ? Catalogue::variation_ids( $id ) : array() );
		self::write_item( $product, $kind, (bool) Sources::settings()['warn_missing_gtin'] );
	}

	/**
	 * Re-check one saved variation, only when its product has been checked. At most 6 queries of ours.
	 *
	 * @param int $id The variation.
	 */
	public static function saved_variation( int $id ): void {
		if ( ! Items::ready() ) {
			return;
		}
		$variation = wc_get_product( $id );
		if ( ! $variation instanceof \WC_Product_Variation ) {
			Items::delete_items( array( $id ) );
			return;
		}
		$parent_id = $variation->get_parent_id();
		if ( ! Items::has_own_row( $parent_id ) ) {
			return;
		}
		$parent = wc_get_product( $parent_id );
		if ( 'publish' !== $variation->get_status( 'edit' ) || ! $parent || ! Catalogue::is_product( $parent ) || Catalogue::VARIABLE !== Catalogue::kind( $parent ) ) {
			Items::delete_items( array( $id ) );
			return;
		}
		self::write_item( $variation, Catalogue::VARIATION, (bool) Sources::settings()['warn_missing_gtin'], $parent_id );
	}

	/**
	 * A post's status changed to something other than publish (trash, draft, private, ...).
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       The post.
	 */
	public static function on_transition( string $new_status, string $old_status, $post ): void {
		if ( 'publish' === $new_status || $new_status === $old_status ) {
			return;
		}
		self::collect( $post );
	}

	/**
	 * A post is being deleted permanently.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    The post.
	 */
	public static function on_delete( $post_id, $post ): void {
		self::collect( $post );
	}

	/**
	 * Remember a product or variation for the shutdown delete. Other post types return at once.
	 *
	 * @param mixed $post The post.
	 */
	private static function collect( $post ): void {
		if ( ! $post instanceof WP_Post || ! Items::ready() ) {
			return;
		}
		if ( 'product' === $post->post_type ) {
			self::$product_ids[] = (int) $post->ID;
		} elseif ( 'product_variation' === $post->post_type ) {
			self::$item_ids[] = (int) $post->ID;
		} else {
			return;
		}
		if ( ! has_action( 'shutdown', array( self::class, 'flush' ) ) ) {
			add_action( 'shutdown', array( self::class, 'flush' ) );
		}
	}

	const ACTION    = 'perffeed_check_product';
	const MAX_ITEMS = 200;

	/**
	 * The address of the "Check this product" link, nonce included.
	 *
	 * @param int $product_id The product.
	 * @param int $item       A variation to include even past the 200th; 0 for none.
	 */
	public static function link( int $product_id, int $item = 0 ): string {
		$args = array(
			'action'  => self::ACTION,
			'product' => $product_id,
		);
		if ( $item > 0 ) {
			$args['item'] = $item;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::ACTION . '_' . $product_id );
	}

	/**
	 * Check one product by hand: its own item and up to 200 enabled variations (SPEC §8 F4). No HTTP, no queue.
	 *
	 * @param int $product_id The product.
	 * @param int $item       A variation to include even past the limit; 0 for none.
	 * @param int $limit      Most variations to check; 0 for every enabled one (WP-CLI).
	 * @return array{result: string, more: bool} result is checked, removed or cap.
	 */
	public static function product( int $product_id, int $item = 0, int $limit = self::MAX_ITEMS ): array {
		$out = array(
			'result' => 'removed',
			'more'   => false,
		);
		if ( ! Items::ready() ) {
			return $out;
		}
		$product = wc_get_product( $product_id );
		$kind    = $product && Catalogue::is_product( $product ) ? Catalogue::kind( $product ) : null;
		if ( null === $kind ) {
			Items::delete_products( array( $product_id ) );
			return $out;
		}
		if ( ! Items::has_own_row( $product_id ) && Items::count() >= Items::cap() ) {
			$out['result'] = 'cap';
			return $out;
		}
		$enabled = Catalogue::VARIABLE === $kind ? Catalogue::variation_ids( $product_id ) : array();
		Items::delete_variations_except( $product_id, $enabled );

		$ids = $limit > 0 ? array_slice( $enabled, 0, $limit ) : $enabled;
		if ( $item > 0 && in_array( $item, $enabled, true ) && ! in_array( $item, $ids, true ) ) {
			$ids[] = $item;
		}
		$warn = (bool) Sources::settings()['warn_missing_gtin'];
		self::write_item( $product, $kind, $warn );
		foreach ( $ids as $id ) {
			$variation = wc_get_product( $id );
			if ( $variation ) {
				self::write_item( $variation, Catalogue::VARIATION, $warn, $product_id );
			}
		}
		$out['result'] = 'checked';
		$out['more']   = $limit > 0 && count( $enabled ) > $limit;
		return $out;
	}

	/**
	 * Check and store one item.
	 *
	 * @param \WC_Product $item       The product or variation.
	 * @param string      $kind       simple, variable or variation.
	 * @param bool        $warn       Whether a missing GTIN is a warning.
	 * @param int         $product_id The parent product for a variation; 0 when $item is the product.
	 */
	private static function write_item( $item, string $kind, bool $warn, int $product_id = 0 ): void {
		$problems = Checker::check( Values::for( $item, $kind ), $warn );
		Items::write( $item->get_id(), $product_id > 0 ? $product_id : $item->get_id(), $kind, $problems, gmdate( 'Y-m-d H:i:s' ) );
	}

	/**
	 * The admin-post.php handler behind the link, in SPEC F4's order: nonce, product exists, capability.
	 */
	public static function handle(): void {
		$id = isset( $_GET['product'] ) ? absint( $_GET['product'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified next.
		check_admin_referer( self::ACTION . '_' . $id );
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || 'product' !== $post->post_type ) {
			wp_die(
				esc_html( sprintf( /* translators: %d: a product ID */ __( 'Product #%d was not found.', 'performant-product-feed-diagnostics' ), $id ) ),
				'',
				array(
					'response'  => 404,
					'back_link' => true,
					'link_url'  => esc_url( admin_url( 'edit.php?post_type=product' ) ),
					'link_text' => esc_html__( 'Back to Products', 'performant-product-feed-diagnostics' ),
				)
			);
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to check this product.', 'performant-product-feed-diagnostics' ), '', array( 'response' => 403 ) );
		}
		$item   = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above.
		$done   = self::product( $id, $item );
		$back   = wp_get_referer();
		$admin  = admin_url();
		$target = ( $back && str_starts_with( $back, $admin ) ) ? $back : (string) get_edit_post_link( $id, 'raw' );
		$target = remove_query_arg( array( 'perffeed_more', 'perffeed_cap' ), $target );
		if ( $done['more'] ) {
			$target = add_query_arg( 'perffeed_more', '1', $target );
		}
		if ( 'cap' === $done['result'] ) {
			$target = add_query_arg( 'perffeed_cap', '1', $target );
		}
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * Delete the collected rows: at most 2 queries, then forget the IDs.
	 */
	public static function flush(): void {
		Items::delete_rows( array_values( array_unique( self::$product_ids ) ), array_values( array_unique( self::$item_ids ) ) );
		self::$product_ids = array();
		self::$item_ids    = array();
	}
}
