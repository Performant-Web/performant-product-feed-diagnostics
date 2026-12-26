<?php
/**
 * The search on the Problems tab and in WP-CLI: a text in, matching product IDs out (SPEC §8 F7, §9).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

/**
 * Matches a text against product names. Never loads a product and never writes.
 */
final class Search {

	const MAX_LENGTH = 100;
	const MAX_IDS    = 200;

	/**
	 * The search text: unslashed, trimmed and cut to 100 characters. '' means no search.
	 * Not sanitized on purpose: the text is matched as written; the caller escapes output.
	 *
	 * @param mixed $raw The request value.
	 */
	public static function text( $raw ): string {
		$raw = is_scalar( $raw ) ? (string) $raw : '';
		return mb_substr( trim( wp_unslash( $raw ) ), 0, self::MAX_LENGTH );
	}

	/**
	 * Products whose name contains the text, in any case, newest ID first (one query).
	 *
	 * @param string $text A text from text().
	 * @return array{ids: array<int>, item: int, more: bool, failed: bool}
	 */
	public static function match( string $text ): array {
		global $wpdb;
		$result = array(
			'ids'    => array(),
			'item'   => ( '' !== $text && ctype_digit( $text ) ) ? (int) $text : 0,
			'more'   => false,
			'failed' => false,
		);
		if ( '' === $text ) {
			return $result;
		}
		$suppressed = $wpdb->suppress_errors( true );
		$ids        = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND LOWER(post_title) LIKE LOWER(%s) ORDER BY ID DESC LIMIT %d", '%' . $wpdb->esc_like( $text ) . '%', self::MAX_IDS + 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core's table, prepared.
		$failed     = '' !== $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );
		if ( $failed || ! is_array( $ids ) ) {
			$result['failed'] = true;
			return $result;
		}
		$result['more'] = count( $ids ) > self::MAX_IDS;
		$result['ids']  = array_map( 'intval', array_slice( $ids, 0, self::MAX_IDS ) );
		return $result;
	}

	/**
	 * The SQL condition a search adds to a read of the items or problems table (every value an integer).
	 *
	 * @param array{ids: array<int>, item: int}|null $search A match() result, or null for no search.
	 * @param string                                 $alias  Column prefix, such as 'p.' or ''.
	 * @return string '' or ' AND ( … )'.
	 */
	public static function condition( ?array $search, string $alias = '' ): string {
		if ( null === $search ) {
			return '';
		}
		$parts = array();
		if ( $search['ids'] ) {
			$parts[] = $alias . 'product_id IN (' . implode( ',', array_map( 'intval', $search['ids'] ) ) . ')';
		}
		if ( $search['item'] > 0 ) {
			$item    = (int) $search['item'];
			$parts[] = $alias . 'item_id = ' . $item;
			$parts[] = $alias . 'product_id = ' . $item;
		}
		return $parts ? ' AND ( ' . implode( ' OR ', $parts ) . ' )' : ' AND 0 = 1';
	}
}
