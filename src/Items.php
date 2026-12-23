<?php
/**
 * Reads and writes of the two tables, the cap and the counts (SPEC §9, F1, F5).
 *
 * @package Performant\ProductFeedDiagnostics
 */

namespace Performant\ProductFeedDiagnostics;

/**
 * Every write and delete on the items and problems tables.
 *
 * Each write returns false on a database error; the caller reads $wpdb->last_error.
 * When the tables are missing (no schema version), writes do nothing and return true (SPEC §11).
 */
final class Items {

	const DEFAULT_CAP = 50000;

	/**
	 * Whether the tables are known to exist. An autoloaded option, no query.
	 */
	public static function ready(): bool {
		return false !== get_option( Lifecycle::VERSION_OPT, false );
	}

	/**
	 * Run a write without printing errors.
	 *
	 * @param string $sql Prepared statement.
	 */
	private static function run( string $sql ): bool {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$result     = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Prepared by the caller, our own tables.
		$wpdb->suppress_errors( $suppressed );
		return false !== $result;
	}

	/**
	 * A comma list of integers for an IN clause.
	 *
	 * @param array<int, int|string> $ids IDs.
	 */
	private static function int_list( array $ids ): string {
		return implode( ',', array_map( 'intval', array_values( $ids ) ) );
	}

	/**
	 * Store one item and its problems, replacing what was there (at most 3 queries).
	 *
	 * @param int                              $item_id       Product or variation ID.
	 * @param int                              $product_id The product the item belongs to.
	 * @param string                           $kind             simple, variable or variation.
	 * @param array<int, array<string, mixed>> $problems   Each with rule, level, detail.
	 * @param string                           $checked       UTC Y-m-d H:i:s.
	 */
	public static function write( int $item_id, int $product_id, string $kind, array $problems, string $checked ): bool {
		if ( ! self::ready() ) {
			return true;
		}
		global $wpdb;
		$items  = Lifecycle::items_table();
		$probs  = Lifecycle::problems_table();
		$errors = 0;
		$warns  = 0;
		foreach ( $problems as $problem ) {
			'error' === ( $problem['level'] ?? '' ) ? ++$errors : ++$warns;
		}

		$ok = self::run( $wpdb->prepare( "REPLACE INTO {$items} (item_id, product_id, kind, errors, warnings, checked) VALUES (%d, %d, %s, %d, %d, %s)", $item_id, $product_id, $kind, min( $errors, 255 ), min( $warns, 255 ), $checked ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Our table names.
			&& self::run( $wpdb->prepare( "DELETE FROM {$probs} WHERE item_id = %d", $item_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table name.

		if ( $ok && $problems ) {
			$rows = array();
			foreach ( $problems as $problem ) {
				$rows[] = $wpdb->prepare( '(%d, %d, %s, %s, %s)', $item_id, $product_id, (string) $problem['rule'], (string) $problem['level'], mb_substr( (string) ( $problem['detail'] ?? '' ), 0, 190 ) );
			}
			$ok = self::run( "INSERT INTO {$probs} (item_id, product_id, rule, level, detail) VALUES " . implode( ', ', $rows ) );
		}
		if ( ! $ok ) {
			return false;
		}

		do_action( 'perffeed_item_checked', $item_id, $problems );
		return true;
	}

	/**
	 * Delete every item and problem of the given products (2 queries).
	 *
	 * @param array<int, int|string> $product_ids Product IDs.
	 */
	public static function delete_products( array $product_ids ): bool {
		return self::delete_by( 'product_id', $product_ids );
	}

	/**
	 * Delete the given items and their problems (2 queries).
	 *
	 * @param array<int, int|string> $item_ids Item IDs.
	 */
	public static function delete_items( array $item_ids ): bool {
		return self::delete_by( 'item_id', $item_ids );
	}

	/**
	 * Delete every row of the given products, and the given items, from both tables (2 queries).
	 *
	 * One statement per table for both lists, so a request that trashes a product and a variation
	 * still takes 2 queries. A product's variations carry its product_id, so they go with it.
	 *
	 * @param array<int, int|string> $product_ids Product IDs.
	 * @param array<int, int|string> $item_ids    Items (simple, variable or variation) IDs.
	 */
	public static function delete_rows( array $product_ids, array $item_ids ): bool {
		if ( ! self::ready() ) {
			return true;
		}
		$conditions = array();
		if ( $product_ids ) {
			$conditions[] = 'product_id IN (' . self::int_list( $product_ids ) . ')';
		}
		if ( $item_ids ) {
			$conditions[] = 'item_id IN (' . self::int_list( $item_ids ) . ')';
		}
		if ( ! $conditions ) {
			return true;
		}
		$where = implode( ' OR ', $conditions );
		return self::run( 'DELETE FROM ' . Lifecycle::problems_table() . " WHERE {$where}" )
			&& self::run( 'DELETE FROM ' . Lifecycle::items_table() . " WHERE {$where}" );
	}

	/**
	 * Delete from both tables where a column is in a list; problems first.
	 *
	 * @param string                 $column product_id or item_id (both exist in both tables).
	 * @param array<int, int|string> $ids    IDs.
	 */
	private static function delete_by( string $column, array $ids ): bool {
		if ( ! self::ready() || ! $ids ) {
			return true;
		}
		$list = self::int_list( $ids );
		return self::run( 'DELETE FROM ' . Lifecycle::problems_table() . " WHERE {$column} IN ({$list})" )
			&& self::run( 'DELETE FROM ' . Lifecycle::items_table() . " WHERE {$column} IN ({$list})" );
	}

	/**
	 * Delete a product's variation rows except the ones to keep, with their problems.
	 *
	 * @param int                    $product_id Parent product.
	 * @param array<int, int|string> $keep_ids   Variation IDs to keep; empty deletes all.
	 */
	public static function delete_variations_except( int $product_id, array $keep_ids ): bool {
		if ( ! self::ready() ) {
			return true;
		}
		global $wpdb;
		$items = Lifecycle::items_table();
		$probs = Lifecycle::problems_table();
		$not   = $keep_ids ? ' AND i.item_id NOT IN (' . self::int_list( $keep_ids ) . ')' : '';

		return self::run( $wpdb->prepare( "DELETE p FROM {$probs} p INNER JOIN {$items} i ON i.item_id = p.item_id WHERE i.product_id = %d AND i.kind = 'variation'{$not}", $product_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table names and int list.
			&& self::run( $wpdb->prepare( "DELETE i FROM {$items} i WHERE i.product_id = %d AND i.kind = 'variation'{$not}", $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table name and int list.
	}

	/**
	 * Delete up to $limit items last checked before $before, with their problems (3 queries).
	 *
	 * @param string $before UTC Y-m-d H:i:s.
	 * @param int    $limit   Chunk size.
	 * @return int|false Items deleted, false on error.
	 */
	public static function sweep_chunk( string $before, int $limit = 1000 ) {
		if ( ! self::ready() ) {
			return 0;
		}
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$ids        = $wpdb->get_col( $wpdb->prepare( 'SELECT item_id FROM ' . Lifecycle::items_table() . ' WHERE checked < %s ORDER BY item_id LIMIT %d', $before, max( 1, $limit ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
		$failed     = '' !== $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );
		if ( $failed ) {
			return false;
		}
		if ( ! $ids ) {
			return 0;
		}
		return self::delete_by( 'item_id', $ids ) ? count( $ids ) : false;
	}

	/**
	 * The most rows the items table may hold.
	 */
	public static function cap(): int {
		return max( 1, (int) apply_filters( 'perffeed_max_items', self::DEFAULT_CAP ) );
	}

	/**
	 * Rows in the items table (one query).
	 */
	public static function count(): int {
		if ( ! self::ready() ) {
			return 0;
		}
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::items_table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
	}

	/**
	 * Whether the product has its own simple or variable row (one query).
	 *
	 * @param int $product_id Product ID.
	 */
	public static function has_own_row( int $product_id ): bool {
		if ( ! self::ready() ) {
			return false;
		}
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . Lifecycle::items_table() . " WHERE item_id = %d AND kind IN ('simple', 'variable') LIMIT 1", $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
	}

	/**
	 * Products with at least one error item, and with at least one warning item (one query).
	 *
	 * @return array{errors:int,warnings:int}
	 */
	public static function product_counts(): array {
		$counts = array(
			'errors'   => 0,
			'warnings' => 0,
		);
		if ( ! self::ready() ) {
			return $counts;
		}
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT COUNT(DISTINCT CASE WHEN errors > 0 THEN product_id END) AS errors, COUNT(DISTINCT CASE WHEN warnings > 0 THEN product_id END) AS warnings FROM ' . Lifecycle::items_table(), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
		if ( $row ) {
			$counts['errors']   = (int) $row['errors'];
			$counts['warnings'] = (int) $row['warnings'];
		}
		return $counts;
	}

	/**
	 * Items with each rule's problem; a rule with none is absent (one query).
	 *
	 * @return array<string,int>
	 */
	public static function rule_counts(): array {
		if ( ! self::ready() ) {
			return array();
		}
		global $wpdb;
		return self::pairs( $wpdb->get_results( 'SELECT rule AS k, COUNT(*) AS n FROM ' . Lifecycle::problems_table() . ' GROUP BY rule', ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
	}

	/**
	 * Rows per kind (one query).
	 *
	 * @return array<string,int>
	 */
	public static function kind_counts(): array {
		if ( ! self::ready() ) {
			return array();
		}
		global $wpdb;
		return self::pairs( $wpdb->get_results( 'SELECT kind AS k, COUNT(*) AS n FROM ' . Lifecycle::items_table() . ' GROUP BY kind', ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
	}

	/**
	 * Turn k/n rows into k => n.
	 *
	 * @param array<int, array<string, string>>|null $rows Query rows.
	 * @return array<string,int>
	 */
	private static function pairs( $rows ): array {
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['k'] ] = (int) $row['n'];
		}
		return $out;
	}
}
