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

	/**
	 * Delete the collected rows: at most 2 queries, then forget the IDs.
	 */
	public static function flush(): void {
		Items::delete_rows( array_values( array_unique( self::$product_ids ) ), array_values( array_unique( self::$item_ids ) ) );
		self::$product_ids = array();
		self::$item_ids    = array();
	}
}
